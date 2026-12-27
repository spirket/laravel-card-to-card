<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Negahi\CardToCard\CardToCardServiceProvider;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order;
use Negahi\Pardakht\Pardakht;
use Negahi\Pardakht\PardakhtServiceProvider;
use Negahi\Pardakht\Payment;
use OpenSSLAsymmetricKey;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    use RefreshDatabase;

    /** The ids of the two cards that every test starts with. */
    protected string $main;

    protected string $second;

    /** @return list<class-string> */
    protected function getPackageProviders($app): array
    {
        return [CardToCardServiceProvider::class, PardakhtServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $url = getenv('CARD_TO_CARD_TEST_DATABASE_URL');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        if (is_string($url) && $url !== '') {
            $app['config']->set('database.connections.testing', ['driver' => explode(':', $url)[0], 'url' => $url]);
        }
    }

    /** What the application does with the published files. */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
    }

    protected function defineRoutes($router): void
    {
        $router->prefix('card-to-card')->middleware('web')->group(static function (): void {
            CardToCard::phoneRoutes();
            CardToCard::paymentRoutes();
        });
    }

    /** Asks for a payment as the customer's page does. */
    protected function show(Payment $payment): TestResponse
    {
        return $this->getJson("card-to-card/payments/$payment->token");
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = CardToCard::addCard('6037-9912-3456-7893', 'سارا احمدی', 'ملی')->id;
        $this->second = CardToCard::addCard('6104331234567890', 'سارا احمدی', 'ملت')->id;
    }

    protected function pardakht(): Pardakht
    {
        $this->app->forgetScopedInstances();

        return $this->app->make(Pardakht::class);
    }

    protected function start(int $tomans = 250_000, string $id = ''): Payment
    {
        return $this->pardakht()->start(new Order($id === '' ? Str::random() : $id, Money::toman($tomans), 'https://shop.test/callback?order=7', gateway: 'card-to-card'));
    }

    /**
     * Pairs a phone that gets the SMS of the cards.
     *
     * @param  list<string>|null  $cards  the first card when it is null
     * @return array{int, OpenSSLAsymmetricKey}
     */
    protected function phone(?array $cards = null): array
    {
        [$key, $public] = self::key();
        $id = $this->postJson('card-to-card/app/pair', ['code' => CardToCard::pair('test')->code, 'public_key' => $public])->assertOk()->json('device');
        $this->app->forgetScopedInstances();
        $this->ask([$id, $key], 'sync', ['cards' => $cards ?? [$this->main]])->assertOk();

        return [$id, $key];
    }

    /** @return array{OpenSSLAsymmetricKey, string} */
    protected static function key(string $curve = 'prime256v1'): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

        return [$key, (string) preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key'])];
    }

    /**
     * @param  array{int, OpenSSLAsymmetricKey}  $phone
     * @param  array<string, mixed>  $body
     */
    protected function ask(array $phone, string $action, array $body = [], ?int $time = null, ?string $signedAction = null): TestResponse
    {
        $time ??= now()->getTimestamp();
        $json = (string) json_encode($body);
        openssl_sign(($signedAction ?? $action)."\n$time\n".hash('sha256', $json), $signature, $phone[1], OPENSSL_ALGO_SHA256);
        $this->app->forgetScopedInstances();

        return $this->call('POST', "card-to-card/app/$action", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CARD_TO_CARD_DEVICE' => (string) $phone[0],
            'HTTP_X_CARD_TO_CARD_TIME' => (string) $time,
            'HTTP_X_CARD_TO_CARD_SIGNATURE' => base64_encode($signature),
        ], $json);
    }

    /**
     * Tells the site about one deposit, and returns what became of it.
     *
     * @param  array{int, OpenSSLAsymmetricKey}  $phone
     * @param  array<string, mixed>  $with
     */
    protected function deposit(array $phone, int $rials, array $with = []): string
    {
        return $this->ask($phone, 'deposits', ['deposits' => [$with + [
            'sms_id' => hash('sha256', Str::random()),
            'card' => $this->main,
            'sender' => '+989830009417',
            'amount' => $rials,
            'balance_follows' => true,
            'received_at' => now()->getTimestamp(),
        ]]])->assertOk()->json('deposits.0.status');
    }

    /** @return array<string, mixed> */
    protected static function row(Payment $payment): array
    {
        return (array) DB::table('card_to_card_payments')->where('token', $payment->token)->first();
    }
}
