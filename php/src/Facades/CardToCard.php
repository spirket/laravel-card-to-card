<?php

namespace Negahi\CardToCard\Facades;

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\CardToCard as Service;
use Negahi\CardToCard\Http\CardsController;
use Negahi\CardToCard\Http\PhonesController;

/**
 * @method static list<\Negahi\CardToCard\Card> cards()
 * @method static \Negahi\CardToCard\Card addCard(string $number, string $holder, string $bank = '', string $account = '', string $sheba = '')
 * @method static bool changeCard(string $id, string $holder, string $bank = '', string $account = '', string $sheba = '')
 * @method static bool removeCard(string $id)
 * @method static list<\Negahi\CardToCard\Phone> phones()
 * @method static \Negahi\CardToCard\PairingLink pair(string $name = 'Phone')
 * @method static bool connected(int $phone)
 * @method static bool revoke(int $phone)
 * @method static bool ready()
 * @method static bool automatic()
 * @method static void setAutomatic(bool $on)
 *
 * @see Service
 */
final class CardToCard extends Facade
{
    /** The service is for one request, and so is what the facade has. */
    protected static $cached = false;

    /**
     * Adds a JSON API for the shop's manager, for example in routes/web.php:
     *
     *     Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
     *
     * Everyone who can use it decides where the customers' money goes and can
     * confirm payments, so "auth" alone isn't enough on a site whose
     * customers sign in.
     */
    public static function routes(): void
    {
        Route::get('cards', [CardsController::class, 'index']);
        Route::post('cards', [CardsController::class, 'store']);
        Route::put('cards/{card}', [CardsController::class, 'update']);
        Route::delete('cards/{card}', [CardsController::class, 'destroy']);
        Route::get('phones', [PhonesController::class, 'index']);
        Route::post('phones', [PhonesController::class, 'store'])->middleware('throttle:card-to-card-pair');
        Route::get('phones/{phone}', [PhonesController::class, 'show'])->whereNumber('phone');
        Route::delete('phones/{phone}', [PhonesController::class, 'destroy'])->whereNumber('phone');
    }

    protected static function getFacadeAccessor(): string
    {
        return Service::class;
    }
}
