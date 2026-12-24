<?php

use App\Http\Controllers\Widget\WidgetController;
use Illuminate\Support\Facades\Route;

// Public endpoints for the chat widget on brand sites. Prefix: /w
Route::options('{any}', fn () => response('', 204))->where('any', '.*');
Route::get('{key}/config', [WidgetController::class, 'config']);
Route::post('{key}/session', [WidgetController::class, 'session']);
Route::post('{key}/messages', [WidgetController::class, 'send'])->middleware('throttle:widget-send');
Route::post('{key}/poll', [WidgetController::class, 'poll']);
Route::post('{key}/end', [WidgetController::class, 'end']);
Route::post('{key}/page', [WidgetController::class, 'page']);
