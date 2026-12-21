<?php

namespace App\Services\Zendesk;

use App\Models\Integration;
use App\Models\ZendeskChat;
use Illuminate\Support\Carbon;

/**
 * Pulls past chats in small batches (one search page per call) so it works on shared hosting
 * without a queue worker. The dashboard calls sync repeatedly until `done`.
 */
class ZendeskImporter
{
    public function __construct(private ZendeskClient $client) {}

    /** @return array{imported:int, done:bool, total:int} */
    public function batch(Integration $integration): array
    {
        if ($integration->status !== 'connected') {
            throw new \RuntimeException('Connect Zendesk first.');
        }

        $page = $this->client->searchPage($integration, $integration->cursor);
        $imported = 0;

        foreach (array_chunk($page['ids'], 50) as $ids) {
            foreach ($this->client->chats($integration, $ids) as $chat) {
                if ($this->store($integration, $chat)) {
                    $imported++;
                }
            }
        }

        $done = $page['next'] === null || $page['ids'] === [];
        $integration->update([
            'cursor' => $done ? null : $page['next'],
            'import_done' => $done,
            'last_synced_at' => now(),
            'last_error' => null,
        ]);

        return ['imported' => $imported, 'done' => $done, 'total' => $integration->chats()->count()];
    }

    /** Re-tag every stored chat after the won tags change. */
    public function reclassify(Integration $integration): void
    {
        $integration->chats()->chunkById(500, function ($chats) use ($integration) {
            foreach ($chats as $c) {
                $c->update(['outcome' => $this->outcome($integration, $c->tags ?? [], $c->transcript ?? [])]);
            }
        });
    }

    private function store(Integration $integration, array $chat): bool
    {
        $id = (string) ($chat['id'] ?? '');
        if ($id === '' || ($chat['type'] ?? 'chat') !== 'chat') {
            return false;
        }

        $transcript = collect($chat['history'] ?? [])
            ->filter(fn ($h) => ($h['type'] ?? '') === 'chat.msg' && trim((string) ($h['msg'] ?? '')) !== '')
            ->map(fn ($h) => [
                'author' => str_starts_with((string) ($h['nick'] ?? ''), 'agent:') ? 'agent' : 'visitor',
                'name' => $h['name'] ?? null,
                'text' => (string) $h['msg'],
                'at' => $h['timestamp'] ?? null,
            ])->values()->all();

        $tags = array_values(array_map('strval', $chat['tags'] ?? []));

        ZendeskChat::updateOrCreate(
            ['integration_id' => $integration->id, 'zendesk_id' => $id],
            [
                'type' => 'chat',
                'department' => $chat['department_name'] ?? null,
                'visitor_name' => $chat['visitor']['name'] ?? null,
                'visitor_email' => $chat['visitor']['email'] ?? null,
                'agent_names' => $chat['agent_names'] ?? [],
                'tags' => $tags,
                'transcript' => $transcript,
                'message_count' => count($transcript),
                'outcome' => $this->outcome($integration, $tags, $transcript),
                'started_at' => isset($chat['timestamp']) ? Carbon::parse($chat['timestamp']) : null,
            ],
        );

        return true;
    }

    /** Won if a "sold" tag is present; lost if the visitor got replies but nothing sold; unknown if no agent ever replied. */
    private function outcome(Integration $integration, array $tags, array $transcript): string
    {
        $lower = array_map('strtolower', $tags);
        if (array_intersect($lower, $integration->wonTags())) {
            return 'won';
        }

        return collect($transcript)->contains('author', 'agent') ? 'lost' : 'unknown';
    }
}
