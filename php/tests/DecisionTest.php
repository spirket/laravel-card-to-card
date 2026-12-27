<?php

namespace Negahi\CardToCard\Tests;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\DepositStatus;
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Events\DepositNeedsReview;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\Pardakht\Code;
use Negahi\Pardakht\Payment;
use Negahi\Pardakht\PaymentException;

/** With `confirm` as `application`, the phone reports and the application decides. */
final class DecisionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 12:00:00');
        config(['card-to-card.confirm' => 'application']);
        Event::fake([DepositMatched::class, DepositNeedsReview::class, PaymentConfirmed::class]);
    }

    public function test_a_deposit_pays_nothing_until_the_application_confirms_it(): void
    {
        $phone = $this->phone();
        $payment = $this->start(id: 'order-1');
        $rials = (int) $payment->meta['payable'];

        self::assertSame('review', $this->deposit($phone, $rials, ['payer_card' => '1234', 'payer_name' => 'مریم رضایی']));
        $event = Event::dispatched(DepositMatched::class)[0][0];
        self::assertSame(['order-1', 'card-to-card'], [$event->paymentId, $event->gateway]);
        self::assertSame([
            'id' => $event->deposit->id,
            'status' => 'review',
            'card' => $this->main,
            'sender' => '+989830009417',
            'amount' => $rials,
            'received_at' => now()->getTimestamp(),
            'payer_card' => '1234',
            'payer_name' => 'مریم رضایی',
            'balance_follows' => true,
            'payment' => 'order-1',
            'decided_by' => null,
            'decided_at' => null,
            'reason' => null,
        ], $event->deposit->toArray());
        Event::assertNotDispatched(PaymentConfirmed::class);
        self::assertSame(Code::InProgress, $this->reasonOf($payment));

        self::assertTrue(CardToCard::confirm($event->deposit->id, by: 'admin:7'));
        self::assertFalse(CardToCard::confirm($event->deposit->id, by: 'admin:8'));
        self::assertFalse(CardToCard::reject($event->deposit->id, 'admin:8'));
        self::assertTrue($this->pardakht()->verify($payment, null)->paid());
        $confirmed = Event::dispatched(PaymentConfirmed::class);
        self::assertCount(1, $confirmed);
        self::assertSame(['order-1', true, 'admin:7'], [$confirmed[0][0]->paymentId, $confirmed[0][0]->byHand, $confirmed[0][0]->by]);
        self::assertEquals(CardToCard::deposits(DepositStatus::Matched), [$confirmed[0][0]->deposit]);
        self::assertSame('admin:7', self::row($payment)['decided_by']);
    }

    public function test_what_the_sms_does_not_have_is_null(): void
    {
        $phone = $this->phone();
        $this->deposit($phone, (int) $this->start()->meta['payable'], ['balance_follows' => null]);
        $deposit = Event::dispatched(DepositMatched::class)[0][0]->deposit;
        self::assertSame([null, null, null], [$deposit->payerCard, $deposit->payerName, $deposit->balanceFollows]);

        self::assertSame('unmatched', $this->deposit($phone, 1230, ['payer_card' => null, 'payer_name' => null]));
        self::assertNull(Event::dispatched(DepositNeedsReview::class)[0][0]->paymentId);
        foreach ([['payer_card' => '12'], ['payer_card' => '6037991234567893'], ['payer_name' => str_repeat('م', 101)]] as $wrong) {
            $this->ask($phone, 'deposits', ['deposits' => [$wrong + [
                'sms_id' => hash('sha256', 'a'), 'card' => $this->main, 'sender' => 'bank', 'amount' => 1000, 'balance_follows' => null, 'received_at' => now()->getTimestamp(),
            ]]])->assertStatus(422);
        }
    }

    public function test_the_application_decides_about_a_suspicious_deposit_too(): void
    {
        config(['card-to-card.review_above' => 1000]);
        $phone = $this->phone();
        self::assertSame('review', $this->deposit($phone, (int) $this->start()->meta['payable'], ['balance_follows' => false]));
        self::assertFalse(Event::dispatched(DepositMatched::class)[0][0]->deposit->balanceFollows);
    }

    public function test_a_rejected_deposit_leaves_the_payment_open_for_its_own(): void
    {
        $phone = $this->phone();
        $payment = $this->start();
        $this->deposit($phone, (int) $payment->meta['payable']);
        $id = CardToCard::deposits()[0]->id;

        self::assertTrue(CardToCard::reject($id, 'admin:7', 'از حساب دیگری است'));
        self::assertFalse(CardToCard::confirm($id));
        self::assertSame([], CardToCard::deposits());
        $rejected = CardToCard::deposits(DepositStatus::Rejected)[0];
        self::assertSame(['admin:7', now()->getTimestamp(), 'از حساب دیگری است'], [$rejected->decidedBy, $rejected->decidedAt, $rejected->reason]);
        $this->show($payment)->assertJson(['status' => 'pending']);

        self::assertSame('review', $this->deposit($phone, (int) $payment->meta['payable']));
        self::assertTrue(CardToCard::confirm(CardToCard::deposits()[0]->id));
        self::assertTrue($this->pardakht()->verify($payment, null)->paid());
    }

    public function test_the_application_chooses_the_payment_of_a_deposit(): void
    {
        $phone = $this->phone();
        $payment = $this->start(id: 'order-1');
        $this->deposit($phone, 2_500_000);
        $id = CardToCard::deposits()[0]->id;

        self::assertFalse(CardToCard::confirm($id));
        self::assertFalse(CardToCard::confirm($id, 'nobody'));
        self::assertSame(['order-1'], array_column(CardToCard::waiting(), 'payment'));
        self::assertTrue(CardToCard::confirm($id, 'order-1'));
        self::assertTrue($this->pardakht()->verify($payment, null)->paid());

        $other = $this->start(id: 'order-2');
        self::assertTrue(CardToCard::confirmPayment('order-2', 'admin:7'));
        self::assertFalse(CardToCard::confirmPayment('order-2', 'admin:7'));
        self::assertTrue($this->pardakht()->verify($other, null)->paid());
        self::assertNull(Event::dispatched(PaymentConfirmed::class)[1][0]->deposit);
    }

    public function test_the_phone_can_only_report(): void
    {
        $phone = $this->phone();
        $payment = $this->start();
        $this->deposit($phone, (int) $payment->meta['payable']);
        $id = CardToCard::deposits()[0]->id;

        $this->ask($phone, 'sync', ['cards' => [$this->main]])->assertJson(['confirm' => 'application', 'automatic' => false]);
        $inbox = $this->ask($phone, 'inbox')->assertJson(['deposits' => []]);
        foreach (['confirm' => ['payment' => $inbox->json('waiting.0.id'), 'deposit' => $id], 'dismiss' => ['deposit' => $id], 'automatic' => ['on' => true]] as $action => $body) {
            $this->ask($phone, $action, $body)->assertForbidden()->assertJson(['error' => 'application']);
        }
        self::assertSame('pending', self::row($payment)['status']);
        self::assertCount(1, CardToCard::deposits());
    }

    public function test_a_held_deposit_is_told_after_the_app_knows_whose_it_is(): void
    {
        $phone = $this->phone();
        [$ours, $theirs] = [$this->start(), $this->start()];
        $sms = static fn (string $name): array => ['sms_id' => hash('sha256', $name), 'hold' => true];
        self::assertSame('held', $this->deposit($phone, (int) $ours->meta['payable'], $sms('a')));
        self::assertSame('held', $this->deposit($phone, (int) $theirs->meta['payable'], $sms('b')));
        Event::assertNotDispatched(DepositMatched::class);

        $this->ask($phone, 'settle', ['sms_id' => $sms('a')['sms_id'], 'ours' => true])->assertJson(['done' => true]);
        $this->ask($phone, 'settle', ['sms_id' => $sms('a')['sms_id'], 'ours' => true])->assertJson(['done' => false]);
        $this->ask($phone, 'settle', ['sms_id' => $sms('b')['sms_id'], 'ours' => false])->assertJson(['done' => true]);
        Event::assertDispatchedTimes(DepositMatched::class, 1);
        self::assertSame('pending', self::row($ours)['status']);
        self::assertSame(['review'], array_column(array_map(static fn ($deposit): array => $deposit->toArray(), CardToCard::deposits()), 'status'));
    }

    public function test_the_manager_decides_with_the_api(): void
    {
        Route::prefix('admin')->middleware('web')->group(static fn () => CardToCard::routes());
        $phone = $this->phone();
        $first = $this->start(id: 'order-1');
        $this->start(id: 'order-2');
        $this->start(id: 'order-3');
        $this->deposit($phone, (int) $first->meta['payable']);
        $this->deposit($phone, 2_500_000);
        $this->deposit($phone, 990);
        foreach (['deposits/1/confirm', 'deposits/1/reject', 'payments/order-1/confirm'] as $path) {
            $this->postJson("admin/$path")->assertForbidden();
        }
        $this->getJson('admin/deposits')->assertForbidden();
        $this->getJson('admin/payments')->assertForbidden();

        $user = new User;
        $user->id = 7;
        $this->actingAs($user);
        [$less, $rounded, $exact] = $this->getJson('admin/deposits')->assertOk()->json('deposits');
        self::assertSame(['order-1', null, null], [$exact['payment'], $rounded['payment'], $less['payment']]);
        $this->getJson('admin/payments')->assertJsonCount(3, 'payments');

        $this->postJson("admin/deposits/{$exact['id']}/confirm")->assertNoContent();
        $this->postJson("admin/deposits/{$exact['id']}/confirm")->assertStatus(409);
        $this->postJson("admin/deposits/{$rounded['id']}/confirm", ['payment' => 'order-2'])->assertNoContent();
        $this->postJson("admin/deposits/{$less['id']}/reject", ['reason' => 'اشتباه'])->assertNoContent();
        $this->postJson('admin/payments/order-3/confirm')->assertNoContent();
        $this->getJson('admin/deposits')->assertExactJson(['deposits' => []]);
        $this->getJson('admin/deposits?status=rejected')->assertJsonPath('deposits.0.decided_by', '7')->assertJsonPath('deposits.0.reason', 'اشتباه');
        $this->getJson('admin/deposits?status=other')->assertStatus(422);
        $this->getJson('admin/payments')->assertExactJson(['payments' => []]);
    }

    private function reasonOf(Payment $payment): ?Code
    {
        try {
            $this->pardakht()->verify($payment, null);
        } catch (PaymentException $e) {
            return $e->reason;
        }

        return null;
    }
}
