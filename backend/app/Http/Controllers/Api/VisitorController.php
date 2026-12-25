<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Visitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitorController extends Controller
{
    /** Visitors seen in the last 30 minutes, split into chatting and browsing. */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));

        $visitors = Visitor::with('brand.region')
            // Online now (the widget checks in every 30s), or in a chat that's still open.
            ->where(fn ($q) => $q->where('last_seen_at', '>=', now()->subSeconds(90))
                ->orWhereHas('conversations', fn ($c) => $c->where('status', 'open')->where('updated_at', '>=', now()->subMinutes(30))))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('public_id', 'like', "%{$search}%")))
            ->orderByDesc('lead_score')->get()
            ->map(fn (Visitor $v) => Present::visitor($v));

        return response()->json([
            'served' => $visitors->where('state', 'chatting')->values(),
            'browsing' => $visitors->where('state', 'browsing')->values(),
            'total' => $visitors->count(),
        ]);
    }

    public function update(Request $request, string $publicId): JsonResponse
    {
        $visitor = Visitor::where('public_id', $publicId)->firstOrFail();
        $visitor->update($request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
        ]));

        return response()->json(Present::visitor($visitor));
    }
}
