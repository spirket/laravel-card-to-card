<?php

use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Http\PageController;
use Negahi\CardToCard\Http\PhoneController;

// Without the session: the page is opened by its long token, and the app signs its requests.
Route::prefix(config('card-to-card.path'))->group(static function (): void {
    Route::get('/', static fn () => response()->json(['card-to-card' => 1]))->name('card-to-card.home');
    Route::get('fonts/{font}.woff2', [PageController::class, 'font'])->whereIn('font', ['lalezar', 'vazirmatn'])->name('card-to-card.font');
    Route::get('pay/{token}', [PageController::class, 'show'])->name('card-to-card.pay');
    Route::get('pay/{token}/status', [PageController::class, 'status'])->name('card-to-card.status');
    Route::post('pay/{token}/claim', [PageController::class, 'claim'])->name('card-to-card.claim');

    Route::post('app/pair', [PhoneController::class, 'pair'])->middleware('throttle:card-to-card-pair');
    Route::post('app/{action}', [PhoneController::class, 'handle'])->whereIn('action', ['sync', 'deposits', 'settle', 'inbox', 'confirm', 'dismiss', 'automatic', 'leave']);
});
