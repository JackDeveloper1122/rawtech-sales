<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Region;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        $brands = Brand::with('category', 'region')
            ->withCount(['plans', 'conversations as chats_today' => fn ($q) => $q->whereDate('created_at', today())])
            ->orderBy('name')->get();

        return response()->json($brands->map(fn (Brand $b) => Present::brand($b)));
    }

    public function show(Brand $brand): JsonResponse
    {
        return response()->json(Present::brand($brand, true));
    }

    /** Saves a brand from the "Add brand" form. Site scanning fills these fields in Phase 2. */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $this->validated($request);
        // New book brands start with the team's plan ladder and a 50-slot promotion, like the reps sell.
        if ($data['category'] === 'ebook' && empty($data['plans'])) {
            $data['plans'] = \App\Support\BookLadder::for($data['region']);
            $data['profile'] = ($data['profile'] ?? []) + ['promo_slots' => 50, 'promo_booked' => 0];
        }

        $brand = DB::transaction(fn () => $this->save(new Brand, $data));

        return response()->json(Present::brand($brand, true), 201);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $this->validated($request, $brand);

        DB::transaction(fn () => $this->save($brand, $data));

        return response()->json(Present::brand($brand->fresh(), true));
    }

    /** Suspend (paused: chat hidden on the site) or resume a brand. */
    public function status(Request $request, Brand $brand): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['status' => ['required', 'in:draft,live,paused']]);
        $brand->update(['status' => $data['status']]);

        return response()->json(Present::brand($brand->fresh(), true));
    }

    /** Delete a brand with its plans, visitors and chats. */
    public function destroy(Request $request, Brand $brand): JsonResponse
    {
        $this->authorizeAdmin($request);
        $brand->delete();

        return response()->json(['ok' => true]);
    }

    /** Price a custom package and say whether it needs a rep's approval. */
    public function quote(Request $request, Brand $brand, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'add_ons' => ['nullable', 'array'],
            'add_ons.*.id' => ['required', 'integer'],
            'add_ons.*.qty' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'discount_pct' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        return response()->json($pricing->quote($brand, $data['plan_id'], $data['add_ons'] ?? [], $data['discount_pct'] ?? 0));
    }

    private function validated(Request $request, ?Brand $brand = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url', 'max:255', Rule::unique('brands', 'url')->ignore($brand?->id)],
            'category' => ['required', Rule::exists('categories', 'slug')],
            'region' => ['required', Rule::exists('regions', 'code')],
            'status' => ['nullable', 'in:draft,live,prices_changed,paused'],
            'profile' => ['nullable', 'array'],
            'profile.*' => ['nullable'],
            'profile.color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'profile.extra_domains' => ['nullable', 'array', 'max:10'],
            'profile.extra_domains.*' => ['string', 'max:120'],
            'plans' => ['nullable', 'array', 'max:20'],
            'plans.*.name' => ['required', 'string', 'max:80'],
            'plans.*.price' => ['required', 'integer', 'min:0'],
            'plans.*.regular_price' => ['nullable', 'integer', 'min:0'],
            'plans.*.floor' => ['nullable', 'integer', 'min:0', 'lte:plans.*.price'],
            'plans.*.features' => ['nullable', 'array'],
            'add_ons' => ['nullable', 'array', 'max:30'],
            'add_ons.*.name' => ['required', 'string', 'max:80'],
            'add_ons.*.price' => ['required', 'integer', 'min:0'],
            'add_ons.*.unit' => ['nullable', 'in:flat,per_page,per_unit'],
        ]);
    }

    private function save(Brand $brand, array $data): Brand
    {
        $brand->fill([
            'name' => $data['name'],
            'url' => $data['url'],
            'category_id' => Category::where('slug', $data['category'])->value('id'),
            'region_id' => Region::where('code', $data['region'])->value('id'),
            'status' => $data['status'] ?? $brand->status ?? 'draft',
            'profile' => $data['profile'] ?? $brand->profile,
        ])->save();

        if (array_key_exists('plans', $data)) {
            $brand->plans()->delete();
            foreach (array_values($data['plans'] ?? []) as $i => $p) {
                $brand->plans()->create(['name' => $p['name'], 'price' => $p['price'], 'floor' => $p['floor'] ?? null, 'regular_price' => $p['regular_price'] ?? null, 'features' => $p['features'] ?? [], 'sort' => $i]);
            }
        }
        if (array_key_exists('add_ons', $data)) {
            $brand->addOns()->delete();
            foreach ($data['add_ons'] ?? [] as $a) {
                $brand->addOns()->create(['name' => $a['name'], 'price' => $a['price'], 'unit' => $a['unit'] ?? 'flat']);
            }
        }

        return $brand;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change brands.');
    }
}
