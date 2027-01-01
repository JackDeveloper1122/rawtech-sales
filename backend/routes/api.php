<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\PlaybookController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\VisitorController;
use Illuminate\Support\Facades\Route;

// Public half of the key that signs chat leads sent to the CRM (nothing secret).
Route::get('/crm-key', fn () => response(\App\Services\CrmLead::publicKey(), 200, ['Content-Type' => 'text/plain']))->middleware('throttle:30,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me/presence', [AuthController::class, 'presence']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/home', [DashboardController::class, 'home']);
    Route::get('/monitor', [DashboardController::class, 'monitor']);

    Route::get('/visitors', [VisitorController::class, 'index']);
    Route::patch('/visitors/{publicId}', [VisitorController::class, 'update']);

    Route::get('/history', [ConversationController::class, 'history']);
    Route::get('/needs-you', [ConversationController::class, 'needsYou']);
    Route::post('/conversations/{conversation}/dismiss', [ConversationController::class, 'dismiss']);
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::post('/conversations/{conversation}/take-over', [ConversationController::class, 'takeOver']);
    Route::post('/conversations/{conversation}/hand-back', [ConversationController::class, 'handBack']);
    Route::post('/conversations/{conversation}/reply', [ConversationController::class, 'reply']);
    Route::post('/conversations/{conversation}/note', [ConversationController::class, 'note']);
    Route::post('/conversations/{conversation}/approve', [ConversationController::class, 'approve']);
    Route::post('/conversations/{conversation}/decline', [ConversationController::class, 'decline']);
    Route::post('/conversations/{conversation}/close', [ConversationController::class, 'close']);

    Route::get('/brands', [BrandController::class, 'index']);
    Route::post('/brands', [BrandController::class, 'store']);
    Route::get('/brands/{brand}', [BrandController::class, 'show']);
    Route::put('/brands/{brand}', [BrandController::class, 'update']);
    Route::put('/brands/{brand}/status', [BrandController::class, 'status']);
    Route::delete('/brands/{brand}', [BrandController::class, 'destroy']);
    Route::post('/brands/{brand}/quote', [BrandController::class, 'quote']);

    Route::get('/settings', [SettingsController::class, 'index']);
    Route::put('/settings/pricing-rules/{rule}', [SettingsController::class, 'updatePricingRule']);
    Route::post('/settings/reps', [SettingsController::class, 'storeRep']);
    Route::put('/settings/reps/{user}', [SettingsController::class, 'updateRep']);
    Route::delete('/settings/reps/{user}', [SettingsController::class, 'destroyRep']);
    Route::post('/settings/shortcuts', [SettingsController::class, 'saveShortcut']);
    Route::get('/settings/ai', [SettingsController::class, 'ai']);
    Route::put('/settings/ai', [SettingsController::class, 'updateAi']);
    Route::post('/settings/ai/test', [SettingsController::class, 'testAi']);
    Route::get('/settings/crm-test', function (\Illuminate\Http\Request $r) {
        abort_unless($r->user()->isAdmin(), 403);

        return response()->json(\App\Services\CrmLead::check());
    });
    Route::get('/settings/geo-test', function (\Illuminate\Http\Request $r) {
        abort_unless($r->user()->isAdmin(), 403);
        $ip = (string) $r->query('ip', '8.8.8.8');
        $v = \App\Models\Visitor::where('ip', $ip)->latest('id')->first();

        return response()->json(['ip' => $ip, 'visitor_checked' => $v?->geo_checked_at, 'services' => \App\Services\VisitorInfo::diagnose($ip)]);
    });

    Route::get('/integrations', [IntegrationController::class, 'index']);
    Route::post('/integrations/zendesk', [IntegrationController::class, 'store']);
    Route::post('/integrations/zendesk/callback', [IntegrationController::class, 'callback']);
    Route::post('/integrations/{integration}/sync', [IntegrationController::class, 'sync']);
    Route::post('/integrations/{integration}/restart', [IntegrationController::class, 'restart']);
    Route::post('/integrations/{integration}/reread', [IntegrationController::class, 'reread']);
    Route::put('/integrations/{integration}', [IntegrationController::class, 'update']);
    Route::delete('/integrations/{integration}', [IntegrationController::class, 'destroy']);

    Route::get('/playbook', [PlaybookController::class, 'show']);
    Route::post('/playbook/won', [PlaybookController::class, 'markWon']);
    Route::post('/playbook/analyze', [PlaybookController::class, 'analyze']);
    Route::post('/playbook/build', [PlaybookController::class, 'build']);
    Route::get('/playbook/export', [PlaybookController::class, 'export']);
    Route::post('/playbook/import', [PlaybookController::class, 'import']);
    Route::post('/playbook/entries', [PlaybookController::class, 'store']);
    Route::put('/playbook/entries/{entry}', [PlaybookController::class, 'update']);
    Route::delete('/playbook/entries/{entry}', [PlaybookController::class, 'destroy']);
});
