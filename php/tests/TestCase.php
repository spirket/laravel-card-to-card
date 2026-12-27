<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Negahi\CardToCard\CardToCardServiceProvider;
use Negahi\CardToCard\Phones;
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
        $app['config']->set('card-to-card.cards', [
            'main' => ['number' => '6037-9912-3456-7893', 'holder' => 'سارا احمدی', 'bank' => 'ملی'],
            'second' => ['number' => '6104331234567890', 'holder' => 'سارا احمدی', 'bank' => 'ملت'],
        ]);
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
     * @param  list<string>  $cards
     * @return array{int, OpenSSLAsymmetricKey}
     */
    protected function phone(array $cards = ['main']): array
    {
        [$key, $public] = self::key();
        $id = $this->postJson('card-to-card/app/pair', ['code' => $this->app->make(Phones::class)->link('test')->code, 'public_key' => $public])->assertOk()->json('device');
        $this->app->forgetScopedInstances();
        $this->ask([$id, $key], 'sync', ['cards' => $cards])->assertOk();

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
            'card' => 'main',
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
