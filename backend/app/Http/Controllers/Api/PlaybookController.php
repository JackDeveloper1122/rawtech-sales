<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentPersona;
use App\Models\PlaybookEntry;
use App\Models\Region;
use App\Models\ZendeskChat;
use App\Services\Ai\Playbook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PlaybookController extends Controller
{
    public function __construct(private Playbook $playbook) {}

    /** Playbook for one agent, plus progress. ?category=ebook&region=US */
    public function show(Request $request): JsonResponse
    {
        [$category, $region] = $this->agent($request);

        $entries = PlaybookEntry::where('category', $category)->where('region_id', $region->id)
            ->orderByRaw("case status when 'approved' then 0 else 1 end")->orderBy('section')->orderBy('sort')->get()
            ->map(fn (PlaybookEntry $e) => [
                'id' => $e->id,
                'section' => $e->section,
                'title' => $e->title,
                'guidance' => $e->guidance,
                'examples' => $e->examples ?? [],
                'sources' => count($e->source_chat_ids ?? []),
                'status' => $e->status,
            ]);

        return response()->json([
            'agents' => AgentPersona::with('category', 'region')->get()->map(fn ($p) => [
                'category' => $p->category->slug, 'region' => $p->region->code, 'name' => $p->name,
            ]),
            'status' => $this->playbook->status($category, $region),
            'entries' => $entries,
        ]);
    }

    /** Mark the team's won chats: emails, Zendesk chat ids or links, one per line. */
    public function markWon(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['items' => ['required', 'array', 'max:5000'], 'items.*' => ['nullable', 'string', 'max:300']]);

        return response()->json($this->playbook->markWon($data['items']));
    }

    /** Read the next batch of chats. The page keeps calling until everything is read. */
    public function analyze(Request $request): JsonResponse
    {
        $this->admin($request);
        [$category, $region] = $this->agent($request);
        @set_time_limit(120);

        return $this->guard(fn () => $this->playbook->analyze($category, $region));
    }

    /** Download chats (personal details removed) to write the playbook outside the app. */
    public function export(Request $request): JsonResponse
    {
        $this->admin($request);
        [$category, $region] = $this->agent($request);
        $limits = $request->validate(['won' => ['nullable', 'integer', 'min:1', 'max:1000'], 'not_won' => ['nullable', 'integer', 'min:0', 'max:1000']]);
        @set_time_limit(120);

        $data = $this->playbook->export($category, $region, $limits['won'] ?? 150, $limits['not_won'] ?? 60);
        $file = "training-chats-{$region->code}-{$category}-".now()->format('Y-m-d').'.json';

        return response()->json($data, 200, ['Content-Disposition' => 'attachment; filename="'.$file.'"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Upload a playbook file: {"entries":[{section,title,guidance,examples,source_chats}]} */
    public function import(Request $request): JsonResponse
    {
        $this->admin($request);
        [$category, $region] = $this->agent($request);
        $data = $request->validate(['entries' => ['required', 'array', 'min:1', 'max:300']]);

        return response()->json(['imported' => $this->playbook->import($category, $region, $data['entries'])]);
    }

    /** Write the draft playbook from the notes. */
    public function build(Request $request): JsonResponse
    {
        $this->admin($request);
        [$category, $region] = $this->agent($request);
        @set_time_limit(180);

        return $this->guard(fn () => $this->playbook->build($category, $region));
    }

    public function update(Request $request, PlaybookEntry $entry): JsonResponse
    {
        $this->admin($request);
        $entry->update($request->validate([
            'title' => ['sometimes', 'string', 'max:250'],
            'guidance' => ['sometimes', 'string', 'max:3000'],
            'examples' => ['sometimes', 'array', 'max:5'],
            'examples.*' => ['string', 'max:500'],
            'section' => ['sometimes', 'in:'.implode(',', PlaybookEntry::SECTIONS)],
            'status' => ['sometimes', 'in:draft,approved'],
        ]));

        return response()->json(['ok' => true, 'status' => $entry->status]);
    }

    public function destroy(Request $request, PlaybookEntry $entry): JsonResponse
    {
        $this->admin($request);
        $entry->delete();

        return response()->json(['ok' => true]);
    }

    /** Add a point by hand. */
    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        [$category, $region] = $this->agent($request);
        $data = $request->validate([
            'section' => ['required', 'in:'.implode(',', PlaybookEntry::SECTIONS)],
            'title' => ['required', 'string', 'max:250'],
            'guidance' => ['required', 'string', 'max:3000'],
        ]);

        $entry = PlaybookEntry::create($data + ['category' => $category, 'region_id' => $region->id, 'status' => 'approved', 'examples' => []]);

        return response()->json(['id' => $entry->id], 201);
    }

    /** @return array{0:string,1:Region} */
    private function agent(Request $request): array
    {
        $data = $request->validate(['category' => ['required', 'in:ebook,website'], 'region' => ['required', 'exists:regions,code']]);

        return [$data['category'], Region::where('code', $data['region'])->firstOrFail()];
    }

    private function guard(callable $fn): JsonResponse
    {
        try {
            return response()->json($fn());
        } catch (RuntimeException $e) {
            Log::warning('Playbook step failed', ['error' => $e->getMessage()]);
            abort(422, $e->getMessage());
        }
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change the playbook.');
    }
}
