<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function show(Conversation $conversation): JsonResponse
    {
        return response()->json(Present::conversation($conversation));
    }

    /** Rep takes the chat from the AI. Nothing is shown to the visitor; the AI just stops replying. */
    public function takeOver(Request $request, Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);
        DB::transaction(function () use ($conversation, $request) {
            // Drop AI bubbles still "being typed" so the rep's words are the next thing the visitor sees.
            $conversation->messages()->where('author', 'agent')->where('sent_at', '>', now())->delete();
            $conversation->update(['owner' => 'human', 'user_id' => $request->user()->id, 'reply_due_at' => null, 'needs_rep' => null, 'needs_rep_note' => null]);
        });

        return $this->fresh($conversation);
    }

    public function handBack(Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);
        $conversation->update(['owner' => 'agent']);

        return $this->fresh($conversation);
    }

    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);
        abort_if($conversation->owner !== 'human' || $conversation->user_id !== $request->user()->id, 409,
            'Take over the chat before replying.');

        $data = $request->validate(['text' => ['required', 'string', 'max:4000']]);
        $conversation->messages()->create([
            'author' => 'human', 'user_id' => $request->user()->id, 'body' => $data['text'], 'sent_at' => now(),
        ]);
        $conversation->update(['needs_rep' => null, 'needs_rep_note' => null]);
        $conversation->touch();

        return $this->fresh($conversation);
    }

    /** Internal notes are only visible to reps. */
    public function note(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:4000']]);
        $conversation->messages()->create([
            'author' => 'note', 'user_id' => $request->user()->id, 'body' => $data['text'], 'sent_at' => now(),
        ]);

        return $this->fresh($conversation);
    }

    /** Approve the price the AI wants to offer; the AI then sends it to the visitor. */
    public function approve(Request $request, Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);
        $approval = $conversation->pending_approval;
        abort_if(! $approval, 409, 'Nothing is waiting for approval.');

        DB::transaction(function () use ($conversation, $approval, $request) {
            $conversation->messages()->create([
                'author' => 'note', 'user_id' => $request->user()->id, 'sent_at' => now(),
                'body' => 'Approved '.$approval['formatted'].'.',
            ]);
            // The agent reads the "Approved" note and tells the visitor straight away.
            $conversation->update([
                'pending_approval' => null,
                'needs_rep' => null,
                'needs_rep_note' => null,
                'reply_due_at' => $conversation->owner === 'agent' ? now() : null,
                'user_id' => $conversation->user_id ?? $request->user()->id,
            ]);
        });

        return $this->fresh($conversation);
    }

    public function decline(Request $request, Conversation $conversation): JsonResponse
    {
        abort_if(! $conversation->pending_approval, 409, 'Nothing is waiting for approval.');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $conversation->messages()->create([
            'author' => 'note', 'user_id' => $request->user()->id, 'sent_at' => now(),
            'body' => 'Declined '.$conversation->pending_approval['formatted'].($data['reason'] ?? null ? ': '.$data['reason'] : '.')
                .' Offer the closest plan within the allowed prices instead.',
        ]);
        $conversation->update([
            'pending_approval' => null, 'needs_rep' => null, 'needs_rep_note' => null,
            'reply_due_at' => $conversation->owner === 'agent' ? now() : null,
        ]);

        return $this->fresh($conversation);
    }

    public function close(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:closed,won,lost'],
            'amount' => ['nullable', 'required_if:outcome,won', 'integer', 'min:0'], // minor units
        ]);

        $conversation->update([
            'status' => $data['outcome'],
            'won_amount' => $data['outcome'] === 'won' ? $data['amount'] : null,
            'closed_at' => now(),
            'pending_approval' => null,
            'reply_due_at' => null,
            'needs_rep' => null,
        ]);
        $conversation->messages()->where('author', 'agent')->where('sent_at', '>', now())->delete();

        return $this->fresh($conversation);
    }

    /** History list with search and filters. */
    /** Chats waiting for a person: approvals, "real person?", ready to pay, anything the agent handed over. */
    public function needsYou(): JsonResponse
    {
        $labels = [
            'custom_quote' => 'Custom price to approve', 'approval' => 'Price to approve', 'ready_to_pay' => 'Ready to pay',
            'asked_for_human' => 'Asked for a real person', 'callback' => 'Wants a callback', 'send_details' => 'Wants details sent',
            'complaint' => 'Complaint', 'out_of_scope' => 'Question Emily can\'t answer', 'other' => 'Needs a person',
        ];
        $chats = Conversation::with('visitor', 'brand.region', 'brand.category', 'persona', 'messages')
            ->where('status', 'open')
            ->where(fn ($w) => $w->whereNotNull('needs_rep')->orWhereNotNull('pending_approval'))
            ->latest('updated_at')->limit(100)->get();

        return response()->json([
            'count' => $chats->count(),
            'data' => $chats->map(fn (Conversation $c) => [
                'id' => $c->id,
                'visitor' => $c->visitor->displayName(),
                'visitor_id' => $c->visitor->public_id,
                'brand' => $c->brand->name,
                'agent' => $c->persona->name,
                'reason' => $c->pending_approval ? 'Price to approve: '.($c->pending_approval['formatted'] ?? '') : ($labels[$c->needs_rep] ?? 'Needs a person'),
                'note' => $c->needs_rep_note,
                'can_approve' => (bool) $c->pending_approval,
                'owner' => $c->owner,
                'since' => $c->updated_at->toIso8601String(),
                'summary' => Present::summary($c),
            ])->values(),
        ]);
    }

    /** "Handled": take it off the Needs you list without taking over the chat. */
    public function dismiss(Conversation $conversation): JsonResponse
    {
        $conversation->update(['needs_rep' => null, 'needs_rep_note' => null]);

        return $this->fresh($conversation);
    }

    public function history(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:open,closed,won,lost'],
            'brand_id' => ['nullable', 'integer'],
            'served' => ['nullable', 'in:agent,human'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ]);
        $q = $data['q'] ?? null;

        $page = Conversation::with('visitor', 'brand.region', 'persona', 'rep')
            ->withCount(['messages as message_count' => fn ($m) => $m->where('author', '!=', 'note')])
            ->when($data['status'] ?? null, fn ($w, $s) => $w->where('status', $s))
            ->when($data['brand_id'] ?? null, fn ($w, $b) => $w->where('brand_id', $b))
            ->when(($data['served'] ?? null) === 'human', fn ($w) => $w->whereHas('messages', fn ($m) => $m->where('author', 'human')))
            ->when(($data['served'] ?? null) === 'agent', fn ($w) => $w->whereDoesntHave('messages', fn ($m) => $m->where('author', 'human')))
            ->when($q, fn ($w) => $w->where(fn ($x) => $x
                ->whereHas('visitor', fn ($v) => $v->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))
                ->orWhereHas('messages', fn ($m) => $m->where('body', 'like', "%{$q}%"))))
            ->latest()->paginate($data['per_page'] ?? 25);

        return response()->json([
            'data' => collect($page->items())->map(fn (Conversation $c) => [
                'id' => $c->id,
                'visitor' => $c->visitor->displayName(),
                'brand' => $c->brand->name,
                'served_by' => $c->servedBy(),
                'status' => $c->status,
                'won_amount' => $c->won_amount ? $c->brand->region->money($c->won_amount) : null,
                'messages' => $c->message_count,
                'preview' => str($c->messages()->whereIn('author', ['visitor', 'agent', 'human'])->value('body') ?? '')->limit(120)->toString(),
                'date' => $c->created_at->toIso8601String(),
            ]),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    private function ensureOpen(Conversation $c): void
    {
        abort_if(! $c->isOpen(), 409, 'This chat has ended.');
    }

    private function fresh(Conversation $c): JsonResponse
    {
        return response()->json(Present::conversation($c->fresh()));
    }
}
