<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Facades\CardToCard;
use PHPUnit\Framework\Attributes\DataProvider;

final class PhoneTest extends TestCase
{
    private const SHEBA = 'IR110620000000123456789012';

    public function test_a_code_pairs_one_phone(): void
    {
        $code = CardToCard::pair('test')->code;
        $body = ['code' => strtolower(substr($code, 0, 5).'-'.substr($code, 5)), 'public_key' => self::key()[1]];

        $answer = $this->postJson('card-to-card/app/pair', $body)->assertOk();
        self::assertSame('6037 **** **** 7893', $answer->json('cards.0.number'));
        $this->postJson('card-to-card/app/pair', $body)->assertStatus(422);
        self::assertStringNotContainsString($code, (string) json_encode(DB::table('card_to_card_devices')->get()));
    }

    public function test_a_code_ends_after_ten_minutes(): void
    {
        $code = CardToCard::pair('test')->code;
        $this->travel(11)->minutes();
        $this->postJson('card-to-card/app/pair', ['code' => $code, 'public_key' => self::key()[1]])->assertStatus(422);
    }

    public function test_only_a_p256_key_pairs(): void
    {
        $code = CardToCard::pair('test')->code;
        foreach (['', 'nonsense', self::key('secp384r1')[1]] as $key) {
            $this->postJson('card-to-card/app/pair', ['code' => $code, 'public_key' => $key])->assertStatus(422);
        }
        $this->postJson('card-to-card/app/pair', ['code' => $code, 'public_key' => self::key()[1]])->assertOk();
    }

    public function test_guessing_codes_is_slowed_down(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('card-to-card/app/pair', ['code' => "WRONG$i", 'public_key' => self::key()[1]])->assertStatus(422);
        }
        $this->postJson('card-to-card/app/pair', ['code' => 'WRONG', 'public_key' => self::key()[1]])->assertStatus(429);
    }

    public function test_a_request_needs_the_phones_own_signature(): void
    {
        $phone = $this->phone();
        $this->ask([$phone[0], self::key()[0]], 'inbox')->assertStatus(401);
        $this->ask([$phone[0] + 1, $phone[1]], 'inbox')->assertStatus(401);
        // A signature of one action is not good for another.
        $this->ask($phone, 'inbox', signedAction: 'sync')->assertStatus(401);
        $this->postJson('card-to-card/app/inbox')->assertStatus(401);
        $this->ask($phone, 'inbox')->assertOk();
    }

    public function test_an_old_request_is_refused_with_the_servers_time(): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        $phone = $this->phone();
        $this->ask($phone, 'inbox', time: now()->getTimestamp() - 301)->assertStatus(409)->assertJson(['error' => 'clock', 'time' => now()->getTimestamp()]);
    }

    public function test_a_phone_that_is_cut_off_can_do_nothing(): void
    {
        $phone = $this->phone();
        $this->artisan('card-to-card:phones')->assertSuccessful();
        $this->artisan('card-to-card:phones', ['--revoke' => $phone[0]])->assertSuccessful();
        $this->artisan('card-to-card:phones', ['--revoke' => $phone[0]])->assertFailed();
        $this->ask($phone, 'inbox')->assertStatus(401);
    }

    /** @param  array<string, mixed>  $with */
    #[DataProvider('wrongDeposits')]
    public function test_a_wrong_deposit_is_refused(array $with): void
    {
        $phone = $this->phone();
        $deposit = $with + ['sms_id' => hash('sha256', 'a'), 'card' => $this->main, 'sender' => 'bank', 'amount' => 1000, 'balance_follows' => null, 'received_at' => now()->getTimestamp()];
        $this->ask($phone, 'deposits', ['deposits' => [$deposit]])->assertStatus(422);
        self::assertSame(0, DB::table('card_to_card_deposits')->count());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function wrongDeposits(): iterable
    {
        yield 'no amount' => [['amount' => 0]];
        yield 'a card of nobody' => [['card' => 'other']];
        yield 'a bad id' => [['sms_id' => 'x']];
        yield 'from the future' => [['received_at' => time() + 86400]];
    }

    public function test_the_pair_command_shows_the_address_and_the_code(): void
    {
        $this->artisan('card-to-card:pair')->expectsOutputToContain('/card-to-card')->assertSuccessful();
    }

    public function test_a_link_connects_one_phone_once(): void
    {
        $link = CardToCard::pair('Shop phone');
        $this->assertSame('card-to-card://pair?site=http%3A%2F%2Flocalhost%2Fcard-to-card&code='.$link->code, $link->url());
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $link->toArray()['qr']);
        $this->assertNotFalse(simplexml_load_string($link->qr()));
        $this->assertFalse(CardToCard::connected($link->phone));

        $this->postJson('card-to-card/app/pair', ['code' => $link->code, 'public_key' => self::key()[1]])->assertOk()->assertJson(['device' => $link->phone]);
        $this->assertTrue(CardToCard::connected($link->phone));
        $this->postJson('card-to-card/app/pair', ['code' => $link->code, 'public_key' => self::key()[1]])->assertStatus(422);
    }

    public function test_the_manager_connects_and_cuts_off_a_phone_with_the_api(): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        $this->getJson('admin/phones')->assertNotFound();
        Route::prefix('admin')->middleware('web')->group(static fn () => CardToCard::routes());

        $this->getJson('admin/phones')->assertForbidden();
        $this->postJson('admin/phones')->assertForbidden();
        $this->getJson('admin/phones/1')->assertForbidden();
        $this->deleteJson('admin/phones/1')->assertForbidden();
        $this->assertDatabaseCount('card_to_card_devices', 0);

        $this->actingAs(new User);
        $this->getJson('admin/phones')->assertExactJson(['phones' => []]);
        $answer = $this->postJson('admin/phones', ['name' => ' گوشی '])->assertCreated();
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'));
        $id = $answer->json('phone');
        $this->getJson("admin/phones/$id")->assertExactJson(['connected' => false]);
        $this->postJson('card-to-card/app/pair', ['code' => $answer->json('code'), 'public_key' => self::key()[1]])->assertOk();
        $this->getJson("admin/phones/$id")->assertExactJson(['connected' => true]);
        $this->getJson('admin/phones')->assertExactJson(['phones' => [['id' => $id, 'name' => 'گوشی', 'cards' => [], 'last_seen_at' => now()->getTimestamp(), 'online' => true, 'iphone' => false, 'last_sms' => null]]]);

        $this->deleteJson("admin/phones/$id")->assertNoContent();
        $this->deleteJson("admin/phones/$id")->assertNotFound();
        $this->getJson('admin/phones')->assertExactJson(['phones' => []]);
    }

    public function test_the_customer_follows_the_payment(): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        $phone = $this->phone();
        $payment = $this->start();
        self::assertSame('', $payment->redirectUrl);

        $this->show($payment)->assertOk()->assertExactJson([
            'token' => $payment->token,
            'status' => 'pending',
            'amount' => 2_500_000,
            'payable' => (int) $payment->meta['payable'],
            'cards' => [['id' => $this->main, 'number' => '6037991234567893', 'holder' => 'سارا احمدی', 'bank' => 'ملی', 'account' => '', 'sheba' => '']],
            'started_at' => now()->getTimestamp(),
            'expires_at' => now()->getTimestamp() + 600,
            'seconds_left' => 600,
            'claimed' => false,
            'back_url' => 'https://shop.test/callback?order=7&card-to-card='.$payment->token,
            'shop' => 'Laravel',
            'logo' => '',
        ])->assertHeader('Cache-Control', 'no-store, private');
        $this->travel(10)->minutes();
        $this->show($payment)->assertJson(['status' => 'expired', 'seconds_left' => 0]);
        $this->postJson("card-to-card/payments/$payment->token/claim")->assertJson(['claimed' => true]);
        self::assertTrue($this->ask($phone, 'inbox')->json('waiting.0.claimed'));
        $this->deposit($phone, (int) $payment->meta['payable'], ['balance_follows' => false]);
        $this->show($payment)->assertJson(['status' => 'review']);
        self::assertTrue(CardToCard::confirm(CardToCard::deposits()[0]->id));
        $this->show($payment)->assertJson(['status' => 'paid']);
        $this->getJson('card-to-card/payments/nobody')->assertNotFound();
        $this->postJson('card-to-card/payments/nobody/claim')->assertNotFound();
    }

    public function test_automatic_confirmation_can_be_turned_off_in_the_app(): void
    {
        $phone = $this->phone();
        $this->ask($phone, 'automatic', ['on' => 'false'])->assertStatus(422);
        $this->ask($phone, 'automatic', ['on' => false])->assertOk()->assertJson(['automatic' => false]);

        $payment = $this->start();
        self::assertSame('review', $this->deposit($phone, (int) $payment->meta['payable']));
        $deposit = $this->ask($phone, 'inbox')->json('deposits.0');
        self::assertSame(self::row($payment)['id'], $deposit['payment']);
        $this->ask($phone, 'confirm', ['payment' => $deposit['payment'], 'deposit' => $deposit['id']])->assertJson(['done' => true]);

        $this->ask($phone, 'automatic', ['on' => true])->assertJson(['automatic' => true]);
        self::assertSame('matched', $this->deposit($phone, (int) $this->start()->meta['payable']));
    }

    public function test_a_held_deposit_pays_only_after_the_app_says_that_it_is_for_this_shop(): void
    {
        $phone = $this->phone();
        [$ours, $theirs] = [$this->start(), $this->start()];
        $sms = static fn (string $name): array => ['sms_id' => hash('sha256', $name), 'hold' => true];

        self::assertSame('held', $this->deposit($phone, (int) $ours->meta['payable'], $sms('a')));
        self::assertSame('held', $this->deposit($phone, (int) $ours->meta['payable'], $sms('a')));
        self::assertSame('held', $this->deposit($phone, (int) $theirs->meta['payable'], $sms('b')));
        self::assertSame('unmatched', $this->deposit($phone, 1230, $sms('c')));
        self::assertSame('pending', self::row($ours)['status']);

        $this->ask($phone, 'settle', ['sms_id' => $sms('a')['sms_id'], 'ours' => true])->assertJson(['done' => true]);
        $this->ask($phone, 'settle', ['sms_id' => $sms('a')['sms_id'], 'ours' => true])->assertJson(['done' => false]);
        $this->ask($phone, 'settle', ['sms_id' => $sms('b')['sms_id'], 'ours' => false])->assertJson(['done' => true]);
        $this->ask($phone, 'settle', ['sms_id' => $sms('c')['sms_id'], 'ours' => true])->assertJson(['done' => false]);
        self::assertSame('paid', self::row($ours)['status']);
        self::assertSame('pending', self::row($theirs)['status']);
        self::assertCount(1, $this->ask($phone, 'inbox')->json('deposits'));
    }

    public function test_a_phone_that_leaves_is_cut_off(): void
    {
        $phone = $this->phone();
        $this->ask($phone, 'leave')->assertJson(['done' => true]);
        $this->ask($phone, 'inbox')->assertStatus(401);
        self::assertFalse(CardToCard::ready());
    }

    public function test_the_logo_is_for_the_customer_and_the_app(): void
    {
        $phone = $this->phone();
        self::assertSame('', $this->ask($phone, 'sync', ['cards' => [$this->main]])->json('logo'));
        config(['card-to-card.logo' => 'https://shop.test/logo.png']);
        self::assertSame('https://shop.test/logo.png', $this->ask($phone, 'sync', ['cards' => [$this->main]])->json('logo'));
        $this->show($this->start())->assertJson(['logo' => 'https://shop.test/logo.png']);
    }

    public function test_the_customer_gets_the_account_and_the_sheba(): void
    {
        $this->phone();
        CardToCard::changeCard($this->main, 'سارا احمدی', 'ملی', '0101-234567.001', '11 0620 0000 0012 3456 7890 12');
        $this->show($this->start())->assertJsonPath('cards.0.account', '0101-234567.001')->assertJsonPath('cards.0.sheba', self::SHEBA);
    }
}
