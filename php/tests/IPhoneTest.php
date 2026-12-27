<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\CardToCard\IPhoneKey;
use Negahi\CardToCard\Phone;
use Negahi\CardToCard\SmsKind;
use Negahi\Pardakht\Code;
use Negahi\Pardakht\Payment;
use Negahi\Pardakht\PaymentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class IPhoneTest extends TestCase
{
    private const ADDRESS = 'card-to-card/iphone';

    /** @param  array<string, mixed>  $case */
    #[DataProvider('cases')]
    public function test_reads_the_messages_of_banks(array $case): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        config(['card-to-card.sms_patterns' => $case['patterns']]);
        CardToCard::changeCard($this->main, 'سارا احمدی', account: $case['account']);
        $iphone = $this->iphone();
        $ids = [];
        foreach ($case['messages'] as $place => $message) {
            $this->travel($message['after'] ?? 1)->seconds();
            self::assertSame($message['sms'], $this->says($iphone, $message['text'])[0], $message['text']);
            if ($message['sms'] !== 'repeated') {
                self::assertSame($message['sms'], $this->onlyPhone()->lastSms?->value);
            }
            if ($message['sms'] !== 'deposit') {
                continue;
            }
            $got = CardToCard::deposits()[0];
            $ids[$place] = $got->id;
            self::assertSame(
                [$message['amount'], $message['follows'], $message['payer_card'], $message['payer_name'], now()->getTimestamp()],
                [$got->amount, $got->balanceFollows, $got->payerCard, $got->payerName, $got->receivedAt],
                $message['text'],
            );
            if (isset($message['confirm'])) {
                self::assertTrue(CardToCard::confirm($ids[$message['confirm']], $this->start()->id));
            }
        }
    }

    /**
     * Go and Rust read the same messages.
     *
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function cases(): iterable
    {
        foreach (json_decode((string) file_get_contents(dirname(__DIR__, 2).'/testdata/sms.json'), true) as $case) {
            yield $case['name'] => [$case];
        }
    }

    public function test_an_iphone_confirms_a_payment(): void
    {
        $iphone = $this->iphone();
        self::assertSame('http://localhost/card-to-card/iphone', $iphone->address);
        self::assertFalse(CardToCard::connected($iphone->phone));
        self::assertFalse(CardToCard::ready());

        self::assertSame(['test', null], $this->says($iphone, ''));
        self::assertTrue(CardToCard::connected($iphone->phone));
        $payment = $this->start();
        self::assertSame(['deposit', 'matched'], $this->says($iphone, self::depositSms(self::payable($payment), 9_000_000)));
        self::assertNull($this->verified($payment));

        // The next one is forged: who wrote it doesn't know the balance.
        $forged = $this->start();
        self::assertSame('review', $this->says($iphone, self::depositSms(self::payable($forged), 9_999_999))[1]);
        self::assertSame(Code::InProgress, $this->verified($forged));
        $genuine = $this->start(300_000);
        self::assertSame('matched', $this->says($iphone, self::depositSms(self::payable($genuine), 9_000_000 + self::payable($genuine)))[1]);
        self::assertNull($this->verified($genuine));
    }

    /** The iPhone sends two messages of one moment at once, and the second one can be faster. */
    public function test_messages_in_another_order_confirm_their_payments(): void
    {
        $iphone = $this->iphone();
        $status = fn (int $rials, int $balance): ?string => $this->says($iphone, self::depositSms($rials, $balance))[1];
        $status(1_000_000, $balance = 5_000_000);
        $payments = $balances = [];
        for ($i = 0; $i < 5; $i++) {
            $payments[] = $payment = $this->start();
            $balances[] = $balance += self::payable($payment);
        }
        foreach ([3, 1, 4, 2] as $i) {
            self::assertSame('review', $status(self::payable($payments[$i]), $balances[$i]));
        }
        self::assertSame(Code::InProgress, $this->verified($payments[3]));
        self::assertSame('matched', $status(self::payable($payments[0]), $balances[0]));
        foreach ($payments as $payment) {
            self::assertNull($this->verified($payment));
        }
        $next = $this->start();
        self::assertSame('matched', $status(self::payable($next), $balance += self::payable($next)));

        // Too late, only a person knows.
        [$late, $early] = [$this->start(300_000), $this->start(300_000)];
        self::assertSame('review', $status(self::payable($early), $balance + self::payable($late) + self::payable($early)));
        $this->travel(11)->minutes();
        self::assertSame('matched', $status(self::payable($late), $balance + self::payable($late)));
        self::assertSame(Code::InProgress, $this->verified($early));
    }

    /** An iPhone is silent while no SMS comes, which says nothing about it. */
    public function test_a_silent_iphone_is_online(): void
    {
        $this->says($this->iphone(), '');
        $this->travel(48)->hours();
        $payment = $this->start();
        $phone = $this->onlyPhone();
        self::assertTrue($phone->online && $phone->iphone);
        self::assertSame(SmsKind::Test, $phone->lastSms);
        self::assertSame('test', $phone->toArray()['last_sms']);
        $this->travel(16)->minutes();
        self::assertSame(Code::NotPaid, $this->verified($payment)); // it sends nothing later
    }

    public function test_an_iphone_needs_its_key(): void
    {
        $iphone = $this->iphone();
        $hash = DB::table('card_to_card_devices')->value('key_hash');
        self::assertSame(64, strlen($hash));
        foreach ([['x' => 1], ['key' => null, 'text' => 'x'], ['key' => $hash], ['key' => [1]]] as $body) {
            $this->postJson(self::ADDRESS, $body)->assertUnauthorized();
        }
        $this->call('POST', self::ADDRESS, server: ['CONTENT_TYPE' => 'application/json'], content: '{')->assertUnprocessable();
        // The Shortcut may send something else in place of a text.
        $this->postJson(self::ADDRESS, ['key' => $iphone->key, 'text' => null, 'sender' => ['a' => 1]])->assertOk();

        self::assertTrue(CardToCard::revoke($iphone->phone));
        $this->send($iphone, self::depositSms(10_000, 20_000))->assertUnauthorized();

        $late = $this->iphone();
        $this->travel(25)->hours();
        $this->send($late, '')->assertUnauthorized();
    }

    public function test_the_application_decides_about_the_deposit_of_an_iphone(): void
    {
        config(['card-to-card.confirm' => 'application']);
        $iphone = $this->iphone();
        $this->says($iphone, '');
        $payment = $this->start();
        self::assertSame('review', $this->says($iphone, self::depositSms(self::payable($payment), 9_000_000))[1]);
        self::assertSame(Code::InProgress, $this->verified($payment));
    }

    public function test_the_manager_connects_an_iphone(): void
    {
        Route::prefix('admin')->middleware('web')->group(static fn () => CardToCard::routes());
        $this->postJson('admin/iphones', ['card' => $this->main])->assertForbidden();
        $this->actingAs((new User)->forceFill(['id' => 7]));
        $this->postJson('admin/iphones', ['card' => '0'])->assertUnprocessable()->assertJsonPath('field', 'card');
        $key = $this->postJson('admin/iphones', ['card' => $this->main, 'name' => ' Sara '])->assertCreated();
        self::assertStringContainsString('no-store', (string) $key->headers->get('Cache-Control'));
        $one = 'admin/phones/'.$key->json('phone');
        $this->getJson($one)->assertJsonPath('connected', false);
        $this->getJson('admin/phones')->assertExactJson(['phones' => []]);
        $this->postJson(self::ADDRESS, ['key' => $key->json('key')])->assertOk();
        $this->getJson($one)->assertJsonPath('connected', true);
        $this->getJson('admin/phones')->assertJsonPath('phones.0.name', 'Sara')->assertJsonPath('phones.0.iphone', true);

        $this->artisan('card-to-card:pair', ['--iphone' => $this->main])->expectsOutputToContain('/card-to-card/iphone')->assertSuccessful();
        $this->artisan('card-to-card:pair', ['--iphone' => '0'])->assertFailed();
    }

    /** Connects an iPhone whose Shortcut sends the SMS of the main card. */
    private function iphone(): IPhoneKey
    {
        $key = CardToCard::pairIPhone($this->main, "Sara's iPhone");
        self::assertNotNull($key);

        return $key;
    }

    private function send(IPhoneKey $iphone, string $text): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->postJson(self::ADDRESS, ['key' => $iphone->key, 'text' => $text, 'sender' => '+98 21 000']);
    }

    /** @return array{string, string|null} what an SMS was, and what became of it */
    private function says(IPhoneKey $iphone, string $text): array
    {
        $answer = $this->send($iphone, $text)->assertOk();

        return [$answer->json('sms'), $answer->json('status')];
    }

    private function onlyPhone(): Phone
    {
        $phones = CardToCard::phones();
        self::assertCount(1, $phones);

        return $phones[0];
    }

    private static function depositSms(int $rials, int $balance): string
    {
        return "واریز به حساب 1234567890\nمبلغ: $rials ریال\nمانده: $balance ریال";
    }

    private static function payable(Payment $payment): int
    {
        return (int) self::row($payment)['payable'];
    }

    /** The code with which a payment isn't paid, or null when it is. */
    private function verified(Payment $payment): ?Code
    {
        try {
            $this->pardakht()->verify($payment, null);

            return null;
        } catch (PaymentException $exception) {
            return $exception->reason;
        }
    }
}
