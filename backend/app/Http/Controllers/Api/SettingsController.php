<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\AgentPersona;
use App\Models\AppSetting;
use App\Services\Ai\Budget;
use App\Services\Ai\ChatModel;
use App\Models\Category;
use App\Models\PricingRule;
use App\Models\Region;
use App\Models\Shortcut;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index(): JsonResponse
    {
        $personas = AgentPersona::with('category', 'region')->get();

        return response()->json([
            'agents' => Category::all()->map(fn (Category $c) => [
                'category' => $c->slug,
                'label' => $c->name.' agent',
                'names' => $personas->where('category_id', $c->id)
                    ->mapWithKeys(fn ($p) => [$p->region->code => $p->name]),
                'tone' => optional($personas->firstWhere('category_id', $c->id))->tone,
            ]),
            'reps' => User::with('category', 'region')->orderBy('region_id')->get()->map(fn ($u) => Present::rep($u)),
            'shortcuts' => Shortcut::orderBy('trigger')->get(['id', 'trigger', 'body']),
            'pricing_rules' => PricingRule::with('region', 'category')->get()->map(fn (PricingRule $r) => [
                'id' => $r->id,
                'region' => $r->region->code,
                'category' => $r->category->slug,
                'max_discount_pct' => $r->max_discount_pct,
                'approval_over' => $r->approval_over,
                'approval_over_text' => $r->region->money($r->approval_over),
                'description' => $r->description(),
            ]),
            'regions' => Region::all(['code', 'name', 'currency', 'symbol', 'locale']),
        ]);
    }

    public function updatePricingRule(Request $request, PricingRule $rule): JsonResponse
    {
        $this->admin($request);
        $rule->update($request->validate([
            'max_discount_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'approval_over' => ['required', 'integer', 'min:0'],
        ]));

        return response()->json(['id' => $rule->id, 'description' => $rule->fresh()->description()]);
    }

    public function storeRep(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'pseudo_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['nullable', 'in:admin,rep'],
            'category' => ['nullable', Rule::exists('categories', 'slug')],
            'region' => ['nullable', Rule::exists('regions', 'code')],
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ]);

        $rep = User::create([
            ...collect($data)->except(['category', 'region'])->all(),
            'role' => $data['role'] ?? 'rep',
            'category_id' => isset($data['category']) ? Category::where('slug', $data['category'])->value('id') : null,
            'region_id' => isset($data['region']) ? Region::where('code', $data['region'])->value('id') : null,
        ]);

        return response()->json(Present::rep($rep), 201);
    }

    public function saveShortcut(Request $request): JsonResponse
    {
        $data = $request->validate([
            'trigger' => ['required', 'string', 'max:30', 'regex:/^\/[a-z0-9_-]+$/'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $shortcut = Shortcut::updateOrCreate(['trigger' => $data['trigger']], ['body' => $data['body']]);

        return response()->json($shortcut->only('id', 'trigger', 'body'));
    }

    /** Live agent status: which AI is connected, models, and this month's spend against the budget. */
    public function ai(ChatModel $model, Budget $budget): JsonResponse
    {
        return response()->json($this->aiState($model, $budget));
    }

    public function updateAi(Request $request, ChatModel $model, Budget $budget): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['monthly_budget_usd' => ['required', 'numeric', 'min:0', 'max:10000']]);
        AppSetting::put('ai_monthly_budget_usd', round((float) $data['monthly_budget_usd'], 2));

        return response()->json($this->aiState($model, $budget));
    }

    /** Sends one tiny request to the connected AI and reports the result. */
    public function testAi(Request $request, ChatModel $model, Budget $budget): JsonResponse
    {
        $this->admin($request);
        if (! $model->provider()) {
            return response()->json(['ok' => false, 'message' => 'No AI key is connected.'] + $this->aiState($model, $budget));
        }
        try {
            $t = microtime(true);
            $res = $model->complete('chat', 'Reply with the JSON object {"ok": true} and nothing else.', [['role' => 'user', 'content' => 'ping']], 20);
            AppSetting::put('ai_last_error', null);
            $secs = round(microtime(true) - $t, 1);

            return response()->json(['ok' => true, 'message' => "Connected: {$res['model']} answered in {$secs}s."] + $this->aiState($model, $budget));
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300)] + $this->aiState($model, $budget));
        }
    }

    private function aiState(ChatModel $model, Budget $budget): array
    {
        $provider = $model->provider();

        return [
            'provider' => $provider,
            'provider_label' => match ($provider) {
                'anthropic' => 'Claude (paid key)',
                'gemini' => 'Gemini free key (test chats only)',
                default => 'Not connected',
            },
            'chat_model' => $model->model('chat'),
            'smart_model' => $model->model('smart'),
            'budget' => $budget->summary(),
            'last_error' => AppSetting::get('ai_last_error'),
        ];
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change this.');
    }
}
