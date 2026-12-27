<?php

namespace Negahi\CardToCard\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\CardToCard as Service;
use Negahi\CardToCard\Http\CardsController;
use Negahi\CardToCard\Http\CustomerController;
use Negahi\CardToCard\Http\DecisionsController;
use Negahi\CardToCard\Http\PhoneController;
use Negahi\CardToCard\Http\PhonesController;
use Negahi\CardToCard\SettingsResolver;

/**
 * @method static list<\Negahi\CardToCard\Card> cards()
 * @method static \Negahi\CardToCard\Card addCard(string $number, string $holder, string $bank = '', string $account = '', string $sheba = '')
 * @method static bool changeCard(string $id, string $holder, string $bank = '', string $account = '', string $sheba = '')
 * @method static bool removeCard(string $id)
 * @method static list<\Negahi\CardToCard\Phone> phones()
 * @method static \Negahi\CardToCard\PairingLink pair(string $name = 'Phone')
 * @method static \Negahi\CardToCard\IPhoneKey|null pairIPhone(string $card, string $name = 'iPhone')
 * @method static bool connected(int $phone)
 * @method static bool revoke(int $phone)
 * @method static bool ready()
 * @method static \Negahi\CardToCard\Settings settings()
 * @method static \Negahi\CardToCard\CardPayment|null payment(string $token)
 * @method static void claim(string $token)
 * @method static list<\Negahi\CardToCard\Deposit> deposits(\Negahi\CardToCard\DepositStatus|null $status = null)
 * @method static list<array{payment: string, gateway: string, amount: int, payable: int, cards: list<string>, started_at: int, expires_at: int, claimed: bool}> waiting()
 * @method static bool confirm(int $deposit, string|null $payment = null, string|null $by = null)
 * @method static bool confirmPayment(string $payment, string|null $by = null)
 * @method static bool reject(int $deposit, string|null $by = null, string|null $reason = null)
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
     * Gives the package the settings of the application, for example from its
     * database. It is called in each operation, with what its parameters ask of
     * the container, and nothing of it is kept. The names are those in the
     * config, which is used for the ones that aren't given:
     *
     *     CardToCard::settingsUsing(fn () => ['minutes' => ShopSettings::current()->minutes]);
     *
     * @param  (Closure(): (array<string, mixed>|null))|null  $settings
     */
    public static function settingsUsing(?Closure $settings): void
    {
        app(SettingsResolver::class)->using($settings);
    }

    /**
     * Adds what the app on the phone and the Shortcut of an iPhone ask. The
     * address is the one that phones are connected to, so don't change it later:
     *
     *     Route::prefix('card-to-card')->group(fn () => CardToCard::phoneRoutes());
     *
     * It can be in routes/web.php too, because the app signs its requests and
     * these routes leave the session and the CSRF token out.
     */
    public static function phoneRoutes(): void
    {
        Route::withoutMiddleware('web')->group(static function (): void {
            Route::get('/', [PhoneController::class, 'home'])->name('card-to-card.home');
            Route::post('app/pair', [PhoneController::class, 'pair'])->middleware('throttle:card-to-card-pair');
            Route::post('iphone', [PhoneController::class, 'iphone'])->name('card-to-card.iphone');
            Route::post('app/{action}', [PhoneController::class, 'handle'])->whereIn('action', ['sync', 'deposits', 'settle', 'inbox', 'confirm', 'dismiss', 'automatic', 'leave']);
        });
    }

    /**
     * Adds what the customer's page asks, by the payment's long token: GET
     * payments/{token}, and POST payments/{token}/claim. They have no session and
     * no CSRF token.
     */
    public static function paymentRoutes(): void
    {
        Route::withoutMiddleware('web')->group(static function (): void {
            Route::get('payments/{token}', [CustomerController::class, 'show']);
            Route::post('payments/{token}/claim', [CustomerController::class, 'claim']);
        });
    }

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
        Route::get('payments', [DecisionsController::class, 'payments']);
        Route::post('payments/{payment}/confirm', [DecisionsController::class, 'confirmPayment']);
        Route::get('deposits', [DecisionsController::class, 'deposits']);
        Route::post('deposits/{deposit}/confirm', [DecisionsController::class, 'confirm'])->whereNumber('deposit');
        Route::post('deposits/{deposit}/reject', [DecisionsController::class, 'reject'])->whereNumber('deposit');
        Route::get('phones', [PhonesController::class, 'index']);
        Route::post('phones', [PhonesController::class, 'store'])->middleware('throttle:card-to-card-pair');
        Route::post('iphones', [PhonesController::class, 'storeIPhone'])->middleware('throttle:card-to-card-pair');
        Route::get('phones/{phone}', [PhonesController::class, 'show'])->whereNumber('phone');
        Route::delete('phones/{phone}', [PhonesController::class, 'destroy'])->whereNumber('phone');
    }

    protected static function getFacadeAccessor(): string
    {
        return Service::class;
    }
}
