<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Deposit;
use Negahi\CardToCard\Events\DepositNeedsReview;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\Pardakht\Code;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Payment;
use Negahi\Pardakht\PaymentException;
use Negahi\Pardakht\Status;
use RuntimeException;

final class PaymentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 12:00:00');
    }

    public function test_the_amount_is_more_than_the_order_and_never_the_same_for_15_minutes(): void
    {
        config(['card-to-card.max_extra' => 20]);
        $this->phone();

        $amounts = [];
        for ($i = 0; $i < 20; $i++) {
            $amounts[] = (int) $this->start()->meta['payable'];
        }
        self::assertCount(20, array_unique($amounts));
        self::assertGreaterThan(2_500_000, min($amounts));
        self::assertLessThanOrEqual(2_500_200, max($amounts));
        self::assertSame([], array_filter($amounts, static fn (int $rials): bool => $rials % 10 !== 0));

        $this->travel(15)->minutes();
        self::assertSame(Code::TooManyRequests, $this->reasonOf(fn () => $this->start()));

        $this->travel(1)->seconds();
        self::assertContains((int) $this->start()->meta['payable'], $amounts);
    }

    public function test_orders_of_near_amounts_do_not_share_an_amount(): void
    {
        config(['card-to-card.max_extra' => 5]);
        $this->phone();

        $amounts = [];
        foreach ([1000, 1001, 1002, 1000, 1001] as $tomans) {
            $amounts[] = $this->start($tomans)->meta['payable'];
        }
        self::assertCount(5, array_unique($amounts));
    }

    public function test_an_amount_is_not_a_round_number(): void
    {
        config(['card-to-card.max_extra' => 100]);
        $this->phone();
        for ($i = 0; $i < 99; $i++) {
            self::assertNotSame(0, (int) $this->start()->meta['payable'] % 1000);
        }
        self::assertSame(Code::TooManyRequests, $this->reasonOf(fn () => $this->start()));
    }

    public function test_the_customer_pays_to_any_of_the_cards(): void
    {
        $phone = $this->phone([$this->main, $this->second]);
        $payment = $this->start();

        $this->show($payment)->assertOk()->assertJsonPath('cards.0.number', '6037991234567893')->assertJsonPath('cards.1.number', '6104331234567890');
        self::assertSame([$this->main, $this->second], $this->ask($phone, 'inbox')->json('waiting.0.cards'));
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $this->second]));
        self::assertSame($this->second, self::row($payment)['card']);
    }

    public function test_only_the_cards_of_a_connected_phone_are_shown(): void
    {
        $this->phone([$this->second]);
        $this->show($this->start())->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('cards.0.number', '6104331234567890');
    }

    public function test_an_amount_is_for_one_payment_on_all_the_cards(): void
    {
        config(['card-to-card.max_extra' => 1]);
        $this->phone([$this->main, $this->second]);
        $this->start();

        self::assertSame(Code::TooManyRequests, $this->reasonOf(fn () => $this->start()));
    }

    public function test_a_payment_of_the_first_version_keeps_its_one_card(): void
    {
        $phone = $this->phone([$this->main, $this->second]);
        $payment = $this->start();
        DB::table('card_to_card_payments')->update(['cards' => null]);

        self::assertSame('unmatched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $this->second]));
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable']));
    }

    public function test_a_payment_isnt_unpaid_until_the_phones_of_all_its_cards_were_heard(): void
    {
        $first = $this->phone([$this->main]);
        $second = $this->phone([$this->second]);
        $payment = $this->start();
        $this->travel(20)->minutes();

        $this->ask($first, 'sync', ['cards' => [$this->main]]);
        self::assertSame(Code::InProgress, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));
        $this->ask($second, 'sync', ['cards' => [$this->second]]);
        self::assertSame(Code::NotPaid, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));
    }

    public function test_a_deposit_confirms_the_payment(): void
    {
        Event::fake([PaymentConfirmed::class]);
        $phone = $this->phone();
        $payment = $this->start(id: 'order-1');
        $other = $this->start();
        self::assertSame(Code::InProgress, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));

        $this->travel(3)->minutes();
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable']));

        $paid = $this->pardakht()->verify($payment, ['card-to-card' => $payment->token]);
        self::assertSame(Status::Paid, $paid->status);
        self::assertNotSame('', $paid->trackingCode);
        self::assertTrue($paid->amount->equals(Money::toman(250_000)));
        self::assertSame(Code::InProgress, $this->reasonOf(fn () => $this->pardakht()->verify($other, null)));
        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);
        Event::assertDispatched(static fn (PaymentConfirmed $event): bool => $event->paymentId === 'order-1' && ! $event->byHand);
    }

    public function test_the_same_sms_counts_once(): void
    {
        Event::fake([PaymentConfirmed::class]);
        $phone = $this->phone();
        $payment = $this->start();
        $sms = ['sms_id' => hash('sha256', 'one')];

        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], $sms));
        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable'], $sms));
        self::assertSame(1, DB::table('card_to_card_deposits')->count());
        Event::assertDispatchedTimes(PaymentConfirmed::class, 1);

        // Another transfer of the same amount is not for the payment that is already paid.
        self::assertSame('unmatched', $this->deposit($phone, (int) $payment->meta['payable']));
    }

    public function test_a_failing_listener_does_not_lose_the_payment(): void
    {
        Event::listen(static fn (PaymentConfirmed $event) => throw new RuntimeException('no mail server'));
        $phone = $this->phone();
        $payment = $this->start();

        self::assertSame('matched', $this->deposit($phone, (int) $payment->meta['payable']));
        self::assertTrue($this->pardakht()->verify($payment, null)->paid());
    }

    public function test_a_rounded_amount_waits_for_a_person(): void
    {
        Event::fake([DepositNeedsReview::class, PaymentConfirmed::class]);
        $phone = $this->phone();
        $payment = $this->start();

        self::assertSame('unmatched', $this->deposit($phone, 2_500_000));
        Event::assertDispatched(static fn (DepositNeedsReview $event): bool => $event->deposit->amount === 2_500_000 && $event->paymentId === null);

        $inbox = $this->ask($phone, 'inbox')->assertOk();
        $ids = ['payment' => $inbox->json('waiting.0.id'), 'deposit' => $inbox->json('deposits.0.id')];
        self::assertTrue($this->ask($phone, 'confirm', $ids)->json('done'));
        self::assertFalse($this->ask($phone, 'confirm', $ids)->json('done'));

        self::assertTrue($this->pardakht()->verify($payment, null)->paid());
        Event::assertDispatched(static fn (PaymentConfirmed $event): bool => $event->byHand);
        $inbox = $this->ask($phone, 'inbox');
        self::assertSame([], $inbox->json('deposits'));
        self::assertSame([], $inbox->json('waiting'));
        self::assertCount(1, $inbox->json('paid'));
    }

    public function test_one_deposit_cannot_confirm_two_payments(): void
    {
        $phone = $this->phone();
        $this->start();
        $this->start();
        $this->deposit($phone, 2_500_000);
        $inbox = $this->ask($phone, 'inbox');
        $deposit = $inbox->json('deposits.0.id');

        self::assertTrue($this->ask($phone, 'confirm', ['payment' => $inbox->json('waiting.0.id'), 'deposit' => $deposit])->json('done'));
        self::assertFalse($this->ask($phone, 'confirm', ['payment' => $inbox->json('waiting.1.id'), 'deposit' => $deposit])->json('done'));
        self::assertCount(1, $this->ask($phone, 'inbox')->json('waiting'));
    }

    public function test_a_dismissed_deposit_leaves_the_list(): void
    {
        $phone = $this->phone();
        $this->deposit($phone, 999_990);
        $id = $this->ask($phone, 'inbox')->json('deposits.0.id');

        self::assertTrue($this->ask($phone, 'dismiss', ['deposit' => $id])->json('done'));
        self::assertFalse($this->ask($phone, 'dismiss', ['deposit' => $id])->json('done'));
        self::assertSame([], $this->ask($phone, 'inbox')->json('deposits'));
    }

    public function test_a_balance_that_does_not_follow_waits_for_a_person(): void
    {
        $phone = $this->phone();
        $payment = $this->start();

        self::assertSame('review', $this->deposit($phone, (int) $payment->meta['payable'], ['balance_follows' => false]));
        $this->travel(2)->hours();
        $this->ask($phone, 'sync', ['cards' => [$this->main]]);
        // The money may be there, so the payment has not failed.
        self::assertSame(Code::InProgress, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));
        $inbox = $this->ask($phone, 'inbox');
        self::assertTrue($inbox->json('deposits.0.review'));
        self::assertSame($inbox->json('waiting.0.id'), $inbox->json('deposits.0.payment'));
    }

    public function test_the_balance_check_can_be_off_and_an_unknown_balance_is_fine(): void
    {
        $phone = $this->phone();
        self::assertSame('matched', $this->deposit($phone, (int) $this->start()->meta['payable'], ['balance_follows' => null]));
        config(['card-to-card.check_balance' => false]);
        self::assertSame('matched', $this->deposit($phone, (int) $this->start()->meta['payable'], ['balance_follows' => false]));
    }

    public function test_a_large_payment_waits_for_a_person(): void
    {
        config(['card-to-card.review_above' => 200_000]);
        $phone = $this->phone();

        self::assertSame('review', $this->deposit($phone, (int) $this->start(200_000)->meta['payable']));
        self::assertSame('matched', $this->deposit($phone, (int) $this->start(100_000)->meta['payable']));
    }

    public function test_the_time_of_the_sms_decides_and_not_the_time_it_reached_the_site(): void
    {
        $phone = $this->phone();
        $late = $this->start();
        $tooLate = $this->start();
        $started = now()->getTimestamp();

        $this->travel(3)->hours();
        self::assertSame('matched', $this->deposit($phone, (int) $late->meta['payable'], ['received_at' => $started + 14 * 60]));
        self::assertSame('unmatched', $this->deposit($phone, (int) $tooLate->meta['payable'], ['received_at' => $started + 16 * 60]));
        self::assertTrue($this->pardakht()->verify($late, null)->paid());
    }

    public function test_a_deposit_before_the_payment_or_to_another_card_does_not_count(): void
    {
        $phone = $this->phone();
        $payment = $this->start();
        $this->ask($phone, 'sync', ['cards' => [$this->main, $this->second]]); // the page didn't show the second card

        self::assertSame('unmatched', $this->deposit($phone, (int) $payment->meta['payable'], ['received_at' => now()->getTimestamp() - 120]));
        self::assertSame('unmatched', $this->deposit($phone, (int) $payment->meta['payable'], ['card' => $this->second]));
        self::assertSame('unmatched', $this->deposit($phone, (int) $payment->meta['payable'] - 10));
    }

    public function test_an_unpaid_payment_fails_only_after_the_phone_spoke_again(): void
    {
        $phone = $this->phone();
        $payment = $this->start();

        $this->travel(16)->minutes();
        self::assertSame(Code::InProgress, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));
        $this->ask($phone, 'sync', ['cards' => [$this->main]]);
        self::assertSame(Code::NotPaid, $this->reasonOf(fn () => $this->pardakht()->verify($payment, null)));
    }

    public function test_a_payment_that_failed_can_still_be_confirmed_by_hand(): void
    {
        $phone = $this->phone();
        $payment = $this->start();
        $this->travel(16)->minutes();
        $this->ask($phone, 'sync', ['cards' => [$this->main]]);
        try {
            $this->pardakht()->verify($payment, null);
            self::fail();
        } catch (PaymentException $e) {
            $payment = $e->payment;
        }
        self::assertSame(Status::Failed, $payment->status);

        self::assertTrue($this->ask($phone, 'confirm', ['payment' => self::row($payment)['id']])->json('done'));
        self::assertTrue($this->pardakht()->verify($payment, null)->paid());
    }

    public function test_a_payment_does_not_start_without_a_connected_phone(): void
    {
        self::assertSame(Code::GatewayUnreachable, $this->reasonOf(fn () => $this->start()));
        self::assertSame([], $this->pardakht()->available(Money::toman(1000)));

        $this->phone();
        self::assertSame('card-to-card', $this->pardakht()->available(Money::toman(1000))[0]->name);

        $this->travel(61)->minutes();
        self::assertSame(Code::GatewayUnreachable, $this->reasonOf(fn () => $this->start()));
    }

    public function test_a_payment_is_not_verified_as_another(): void
    {
        $phone = $this->phone();
        $paid = $this->start();
        $this->deposit($phone, (int) $paid->meta['payable']);
        $unpaid = $this->start(900_000);

        self::assertSame(Code::CallbackMismatch, $this->reasonOf(fn () => $this->pardakht()->verify($unpaid, ['card-to-card' => $paid->token])));
        $unpaid->token = $paid->token;
        self::assertSame(Code::PaymentNotFound, $this->reasonOf(fn () => $this->pardakht()->verify($unpaid, null)));
    }

    public function test_the_payment_has_the_address_of_the_applications_own_page(): void
    {
        $this->phone();
        CardToCard::settingsUsing(static fn (): array => ['pay_url' => 'https://shop.test/pay/{token}?lang=fa']);
        $payment = $this->start();
        self::assertSame("https://shop.test/pay/$payment->token?lang=fa", $payment->redirectUrl);
    }

    public function test_a_change_of_the_settings_works_in_the_next_operation(): void
    {
        $phone = $this->phone();
        $confirm = 'application';
        CardToCard::settingsUsing(static function () use (&$confirm): array {
            return ['confirm' => $confirm];
        });
        self::assertSame('review', $this->deposit($phone, (int) $this->start()->meta['payable']));
        $confirm = 'phone';
        self::assertSame('matched', $this->deposit($phone, (int) $this->start()->meta['payable']));
    }

    public function test_an_id_is_used_once(): void
    {
        $this->phone();
        $this->start(id: 'a');
        self::assertSame(Code::DuplicateOrder, $this->reasonOf(fn () => $this->start(id: 'a')));
    }

    public function test_an_amount_with_odd_rials_is_refused(): void
    {
        $this->phone();
        self::assertSame([], $this->pardakht()->available(Money::rial(10_005)));
    }

    private function reasonOf(callable $work): ?Code
    {
        try {
            $work();
        } catch (PaymentException $e) {
            return $e->reason;
        }

        return null;
    }

    public function test_an_amount_of_the_last_days_is_used_last(): void
    {
        config(['card-to-card.max_extra' => 3]);
        $this->phone();
        $first = $this->start()->meta['payable'];
        $this->travel(1)->hours();
        $this->phone();
        $others = [$this->start()->meta['payable'], $this->start()->meta['payable']];
        self::assertNotContains($first, $others);
        self::assertSame($first, $this->start()->meta['payable']);
    }

    public function test_the_amount_of_the_longest_ago_is_used_again_first(): void
    {
        config(['card-to-card.max_extra' => 4]);
        $this->phone();
        $used = [];
        for ($i = 0; $i < 3; $i++) {
            $used[] = $this->start();
            $this->travel(1)->minutes();
        }
        CardToCard::claim($used[0]->token);
        $this->travel(20)->minutes();

        // First the one that nobody had, then the one of the longest ago, and last the one whose customer says that they paid.
        self::assertNotContains($this->start()->meta['payable'], array_map(static fn (Payment $payment): string => $payment->meta['payable'], $used));
        foreach ([$used[1], $used[2], $used[0]] as $payment) {
            self::assertSame($payment->meta['payable'], $this->start()->meta['payable']);
        }
        self::assertSame(Code::TooManyRequests, $this->reasonOf(fn () => $this->start()));
    }

    public function test_the_same_order_at_the_same_time_keeps_no_amount(): void
    {
        config(['card-to-card.max_extra' => 1]);
        $this->phone();
        $first = true;
        DB::listen(static function (QueryExecuted $query) use (&$first): void {
            if ($first && str_starts_with($query->sql, 'insert') && str_contains($query->sql, 'card_to_card_amounts')) {
                $first = false; // the other request is faster
                DB::table('card_to_card_payments')->insert([
                    'token' => 'other', 'payment_id' => 'a', 'gateway' => 'card-to-card', 'card' => '1', 'cards' => '[]', 'amount' => 10, 'payable' => 10,
                    'callback_url' => '', 'status' => 'pending', 'started_at' => 1, 'expires_at' => 1, 'reserved_until' => 1,
                ]);
            }
        });

        DB::transaction(fn () => self::assertSame(Code::DuplicateOrder, $this->reasonOf(fn () => $this->start(id: 'a'))));
        self::assertFalse($first);
        $this->start(); // the only amount is free
    }

    public function test_the_open_deposits_of_all_statuses_are_in_the_order_of_their_time(): void
    {
        $phone = $this->phone();
        $rials = (int) $this->start()->meta['payable'];
        $at = now()->getTimestamp();
        $this->deposit($phone, 1230, ['received_at' => $at + 3]);
        $this->deposit($phone, $rials, ['received_at' => $at + 2, 'balance_follows' => false]);
        $this->deposit($phone, 4560, ['received_at' => $at + 1]);
        $this->deposit($phone, $rials, ['received_at' => $at + 4, 'hold' => true]);

        self::assertSame(['held', 'unmatched', 'review', 'unmatched'], array_map(static fn (Deposit $deposit): string => $deposit->status->value, CardToCard::deposits()));
    }

    public function test_an_unstorable_character_does_not_keep_back_the_other_deposits(): void
    {
        self::assertSame('unmatched', $this->deposit($this->phone(), 1230, ['sender' => "Bank\0", 'payer_name' => "Sara\0"]));
        self::assertSame(['Bank', 'Sara'], [CardToCard::deposits()[0]->sender, CardToCard::deposits()[0]->payerName]);
    }

    public function test_the_settings_are_asked_once_for_all_deposits_of_a_request(): void
    {
        $phone = $this->phone();
        $asked = 0;
        CardToCard::settingsUsing(static function () use (&$asked): array {
            $asked++;

            return [];
        });
        $deposit = ['card' => $this->main, 'sender' => 'Bank', 'amount' => 1230, 'balance_follows' => true, 'received_at' => now()->getTimestamp()];
        $this->ask($phone, 'deposits', ['deposits' => array_map(static fn (int $i): array => $deposit + ['sms_id' => hash('sha256', "$i")], range(1, 20))])->assertOk();
        self::assertSame(1, $asked);
    }
}
