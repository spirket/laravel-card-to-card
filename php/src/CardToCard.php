<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use Negahi\CardToCard\Events\DepositNeedsReview;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Code;
use Negahi\Pardakht\Payment;
use Negahi\Pardakht\PaymentException;
use Negahi\Pardakht\Status;
use stdClass;

/**
 * What the facade CardToCard has. It gives each payment an amount of its own,
 * and finds the payment of a deposit by that amount.
 */
final class CardToCard
{
    /** How much earlier than the payment a deposit's time may be, for clocks that differ. */
    private const CLOCK = 60;

    /** How long a payment that the customer says they paid waits for a person. */
    private const CLAIM = 86400;

    /** For how many seconds an amount isn't used again, while there are others. */
    private const LATE = 3 * 86400;

    /** What the amounts are kept under, because one amount is for one payment on all the cards. */
    private const ANY = '*';

    /** @internal */
    public function __construct(
        private readonly Connection $db,
        private readonly Dispatcher $events,
        public readonly Settings $settings,
        private readonly Cards $cards,
        private readonly Phones $phones,
    ) {}

    /**
     * The cards that customers pay to. They are cached for a minute, and a
     * change here clears the cache.
     *
     * @return list<Card>
     */
    public function cards(): array
    {
        return $this->cards->all();
    }

    /**
     * Adds a card, or brings back one that was removed. Customers see it when
     * the bank's SMS of the card is chosen in the app.
     *
     * @throws WrongCard
     */
    public function addCard(string $number, string $holder, string $bank = '', string $account = '', string $sheba = ''): Card
    {
        return $this->cards->add($number, $holder, $bank, $account, $sheba);
    }

    /**
     * Changes what is written of a card. Its number stays, because the phone
     * knows the card by it: for another number, add another card.
     *
     * @return bool false when no card has the id
     *
     * @throws WrongCard
     */
    public function changeCard(string $id, string $holder, string $bank = '', string $account = '', string $sheba = ''): bool
    {
        return $this->cards->change($id, $holder, $bank, $account, $sheba);
    }

    /** Takes a card away from new payments. A deposit to it still confirms the payment that it was shown for. */
    public function removeCard(string $id): bool
    {
        return $this->cards->remove($id);
    }

    /** @return list<Phone> the connected phones */
    public function phones(): array
    {
        return $this->phones->all();
    }

    /**
     * Makes a link, a QR code, and a code that connect one phone in the next
     * ten minutes. Whoever has it can confirm payments, so show it only to the
     * shop's manager.
     */
    public function pair(string $name = 'Phone'): PairingLink
    {
        return $this->phones->link($name);
    }

    /** Whether the phone of a link has used it. */
    public function connected(int $phone): bool
    {
        return $this->phones->connected($phone);
    }

    /** Cuts a phone off, for example a lost one. */
    public function revoke(int $phone): bool
    {
        return $this->phones->revoke($phone);
    }

    /** Whether a card has a connected phone, so that a payment can start. */
    public function ready(): bool
    {
        return $this->connectedCards() !== [];
    }

    /**
     * Starts a payment with an amount that no other payment has had in the last
     * minutes, whichever card the customer pays to. It is always more than the order's, never less.
     *
     * @internal
     *
     * @throws PaymentException
     */
    public function reserve(string $paymentId, string $gateway, int $amount, string $callbackUrl): stdClass
    {
        if ($this->db->table('card_to_card_payments')->where(['gateway' => $gateway, 'payment_id' => $paymentId])->exists()) {
            throw new PaymentException(Code::DuplicateOrder);
        }
        $cards = $this->connectedCards();
        if ($cards === []) {
            throw new PaymentException(Code::GatewayUnreachable, '', 'no phone is connected');
        }
        $now = $this->now();
        $payable = $this->uniqueAmount($amount, $now)
            ?? throw new PaymentException(Code::TooManyRequests, '', 'every amount near this one is taken for some minutes');
        $token = Str::random(40);
        $this->db->table('card_to_card_payments')->insert([
            'token' => $token,
            'payment_id' => $paymentId,
            'gateway' => $gateway,
            'card' => $cards[0]->id,
            'cards' => json_encode(array_map(static fn (Card $card): string => $card->id, $cards)),
            'amount' => $amount,
            'payable' => $payable,
            'callback_url' => $callbackUrl,
            'status' => 'pending',
            'started_at' => $now,
            'expires_at' => $now + $this->settings->payFor,
            'reserved_until' => $now + $this->settings->reserveFor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->payment($token) ?? throw new PaymentException(Code::GatewayError);
    }

    /**
     * Writes on the payment that it is paid, or throws why it isn't.
     *
     * @internal
     *
     * @throws PaymentException
     */
    public function check(Payment $payment): void
    {
        $row = $this->payment($payment->token);
        if ($row === null || $row->payment_id !== $payment->id) {
            throw new PaymentException(Code::PaymentNotFound);
        }
        if ((int) $row->amount !== $payment->amount->rials) {
            throw new PaymentException(Code::AmountMismatch, '', "the payment is of $row->amount");
        }
        if ($row->status === 'paid') {
            $payment->status = Status::Paid;
            $payment->trackingCode = self::trackingCode($row);

            return;
        }

        throw new PaymentException($this->undecided($row) ? Code::InProgress : Code::NotPaid);
    }

    /**
     * @internal
     *
     * @return list<string> the cards that the customer may pay to
     */
    public static function cardsOf(stdClass $payment): array
    {
        return $payment->cards === null ? [$payment->card] : array_values((array) json_decode($payment->cards, true));
    }

    /** @internal */
    public function payment(string $token): ?stdClass
    {
        return $this->db->table('card_to_card_payments')->where('token', $token)->first();
    }

    /**
     * Notes that the customer says they paid, which brings the payment to the top
     * of the app's list.
     *
     * @internal
     */
    public function claim(string $token): void
    {
        $this->db->table('card_to_card_payments')->where('token', $token)->where('status', 'pending')->whereNull('claimed_at')
            ->update(['claimed_at' => $this->now(), 'updated_at' => now()]);
    }

    /**
     * Records a deposit that a phone read, and confirms the payment that has its
     * amount. The same SMS changes nothing the second time.
     *
     * @param  array{sms_id: string, card: string, sender: string, amount: int, balance_follows: bool|null, received_at: int}  $deposit
     * @param  bool  $hold  only finds the payment, and leaves it to settle()
     * @return DepositStatus what became of it
     *
     * @internal
     */
    public function deposit(int $deviceId, array $deposit, bool $hold = false): DepositStatus
    {
        $event = null;
        $status = $this->db->transaction(function () use ($deviceId, $deposit, $hold, &$event): DepositStatus {
            $new = $this->db->table('card_to_card_deposits')->insertOrIgnore($deposit + [
                'device_id' => $deviceId,
                'status' => DepositStatus::Unmatched->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $row = $this->db->table('card_to_card_deposits')->where('sms_id', $deposit['sms_id'])->first();
            if ($new === 0 || $row === null) {
                return DepositStatus::from($row->status ?? 'unmatched');
            }

            $found = $this->db->table('card_to_card_payments')
                ->where(['payable' => $deposit['amount'], 'status' => 'pending'])
                ->where('started_at', '<=', $deposit['received_at'] + self::CLOCK)
                ->where('reserved_until', '>=', $deposit['received_at'])
                ->get()->filter(static fn (stdClass $row): bool => in_array($deposit['card'], self::cardsOf($row), true))->values();
            $payment = $found->count() === 1 ? $found[0] : null;
            $trusted = ($deposit['balance_follows'] !== false || ! $this->settings->checkBalance)
                && ($this->settings->reviewAbove === null || $deposit['amount'] < $this->settings->reviewAbove);

            $trusted = $trusted && $payment !== null && $this->automatic();

            if ($trusted && $hold) {
                $this->db->table('card_to_card_deposits')->where('id', $row->id)->update(['status' => DepositStatus::Held->value, 'card_to_card_payment_id' => $payment->id]);

                return DepositStatus::Held;
            }
            if ($trusted && $this->pay($payment, $row)) {
                $event = new PaymentConfirmed($payment->payment_id, $payment->gateway, false);

                return DepositStatus::Matched;
            }
            $event = new DepositNeedsReview((int) $row->id, $deposit['card'], $deposit['amount'], $payment?->payment_id);
            if ($found->isEmpty()) {
                return DepositStatus::Unmatched;
            }
            $this->db->table('card_to_card_deposits')->where('id', $row->id)
                ->update(['status' => DepositStatus::Review->value, 'card_to_card_payment_id' => $payment?->id]);

            return DepositStatus::Review;
        }, 3);
        $this->tell($event);

        return $status;
    }

    /**
     * Ends what deposit() held: pays its payment, or says that the money was for
     * another shop.
     *
     * @internal
     */
    public function settle(string $smsId, bool $ours): bool
    {
        $event = null;
        $done = $this->db->transaction(function () use ($smsId, $ours, &$event): bool {
            $deposit = $this->openDeposits()->where('sms_id', $smsId)->lockForUpdate()->first();
            if ($deposit === null) {
                return false;
            }
            if (! $ours) {
                return $this->dismiss((int) $deposit->id);
            }
            $payment = $deposit->status !== DepositStatus::Held->value ? null
                : $this->db->table('card_to_card_payments')->where('id', $deposit->card_to_card_payment_id)->first();
            if ($payment === null || ! $this->automatic() || ! $this->pay($payment, $deposit)) {
                return false;
            }
            $event = new PaymentConfirmed($payment->payment_id, $payment->gateway, false);

            return true;
        }, 3);
        $this->tell($event);

        return $done;
    }

    /** Whether a deposit confirms its payment by itself. The shop turns it off and on in the app. */
    public function automatic(): bool
    {
        return $this->db->table('card_to_card_options')->where('name', 'automatic')->value('value') !== '0';
    }

    public function setAutomatic(bool $on): void
    {
        $this->db->table('card_to_card_options')->updateOrInsert(['name' => 'automatic'], ['value' => $on ? '1' : '0']);
    }

    /**
     * Confirms a payment by hand, with the deposit that paid it when there is one.
     *
     * @return bool false when the payment or the deposit was already used
     */
    public function confirm(int $paymentRow, ?int $depositId = null): bool
    {
        $event = null;
        $done = $this->db->transaction(function () use ($paymentRow, $depositId, &$event): bool {
            $payment = $this->db->table('card_to_card_payments')->where('id', $paymentRow)->first();
            $deposit = $depositId === null ? null : $this->openDeposits()->where('id', $depositId)->lockForUpdate()->first();
            if ($payment === null || ($depositId !== null && $deposit === null) || ! $this->pay($payment, $deposit)) {
                return false;
            }
            $event = new PaymentConfirmed($payment->payment_id, $payment->gateway, true);

            return true;
        }, 3);
        $this->tell($event);

        return $done;
    }

    /** Says that a deposit isn't for a payment. */
    public function dismiss(int $depositId): bool
    {
        return $this->openDeposits()->where('id', $depositId)
            ->update(['status' => DepositStatus::Dismissed->value, 'updated_at' => now()]) === 1;
    }

    /**
     * What the app shows: the deposits and payments that wait for a person, and
     * the last payments.
     *
     * @internal
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function inbox(): array
    {
        $day = $this->now() - 86400;
        $payment = static fn (stdClass $row): array => [
            'id' => (int) $row->id,
            'order' => $row->payment_id,
            'card' => $row->card,
            'cards' => self::cardsOf($row),
            'amount' => (int) $row->amount,
            'payable' => (int) $row->payable,
            'started_at' => (int) $row->started_at,
            'expires_at' => (int) $row->expires_at,
            'claimed' => $row->claimed_at !== null,
            'paid_at' => $row->paid_at === null ? null : (int) $row->paid_at,
        ];

        return [
            'deposits' => array_values($this->openDeposits()->where('received_at', '>=', $this->now() - 3 * 86400)->orderByDesc('received_at')->limit(50)->get()
                ->map(static fn (stdClass $row): array => [
                    'id' => (int) $row->id,
                    'card' => $row->card,
                    'amount' => (int) $row->amount,
                    'received_at' => (int) $row->received_at,
                    'sms_id' => $row->sms_id,
                    'review' => $row->status !== DepositStatus::Unmatched->value,
                    'payment' => $row->card_to_card_payment_id === null ? null : (int) $row->card_to_card_payment_id,
                ])->all()),
            'waiting' => array_values($this->db->table('card_to_card_payments')->where('status', 'pending')->where('started_at', '>=', $day)
                ->orderByRaw('case when claimed_at is null then 1 else 0 end')->orderByDesc('started_at')->limit(50)->get()->map($payment)->all()),
            'paid' => array_values($this->db->table('card_to_card_payments')->where('status', 'paid')->orderByDesc('paid_at')->limit(20)->get()->map($payment)->all()),
        ];
    }

    /** @internal */
    public static function trackingCode(stdClass $row): string
    {
        return (string) (100000 + (int) $row->id);
    }

    private function now(): int
    {
        return now()->getTimestamp();
    }

    private function openDeposits(): Builder
    {
        return $this->db->table('card_to_card_deposits')->whereIn('status', [DepositStatus::Unmatched->value, DepositStatus::Review->value, DepositStatus::Held->value]);
    }

    /** Pays a payment once, whoever asks at the same time. */
    private function pay(stdClass $payment, ?stdClass $deposit): bool
    {
        $paid = $this->db->table('card_to_card_payments')->where('id', $payment->id)->where('status', 'pending')
            ->update(['card' => $deposit->card ?? $payment->card, 'status' => 'paid', 'paid_at' => $this->now(), 'updated_at' => now()]);
        if ($paid === 1 && $deposit !== null) {
            $this->db->table('card_to_card_deposits')->where('id', $deposit->id)
                ->update(['status' => DepositStatus::Matched->value, 'card_to_card_payment_id' => $payment->id, 'updated_at' => now()]);
        }

        return $paid === 1;
    }

    /** A listener that fails must not make the phone send the deposit again. */
    private function tell(?object $event): void
    {
        if ($event !== null) {
            rescue(fn (): mixed => $this->events->dispatch($event));
        }
    }

    /** Whether the money of a pending payment may still come, or came and waits for a person. */
    private function undecided(stdClass $row): bool
    {
        $now = $this->now();
        if ($now <= $row->reserved_until || ($row->claimed_at !== null && $now <= $row->claimed_at + self::CLAIM)) {
            return true;
        }
        if ($this->openDeposits()->where('card_to_card_payment_id', $row->id)->exists()) {
            return true;
        }

        // A phone that was offline may still bring the deposit.
        $heard = [];
        foreach ($this->phones() as $phone) {
            if ($phone->lastSeenAt > $row->reserved_until) {
                $heard = [...$heard, ...$phone->cards];
            }
        }

        return array_diff(self::cardsOf($row), $heard) !== [] && $now <= $row->reserved_until + self::CLAIM;
    }

    /** @return list<Card> the cards that have a phone which spoke lately */
    private function connectedCards(): array
    {
        $connected = [];
        foreach ($this->phones() as $phone) {
            if ($phone->online) {
                $connected = [...$connected, ...$phone->cards];
            }
        }

        return array_values(array_filter($this->cards(), static fn (Card $card): bool => in_array($card->id, $connected, true)));
    }

    /** Takes an amount of 1 to max_extra tomans more than the order's, or returns null when none is free. */
    private function uniqueAmount(int $amount, int $now): ?int
    {
        $most = $amount + $this->settings->maxExtra * 10;
        $table = fn (): Builder => $this->db->table('card_to_card_amounts')->where('card', self::ANY);
        $taken = $table()->whereBetween('payable', [$amount, $most])->where('reserved_until', '>=', $now)->pluck('payable')
            ->mapWithKeys(static fn (mixed $payable): array => [(int) $payable => true])->all();

        // The amounts of the last days come after the others, because a transfer to a Sheba can take hours, and it must
        // not pay for somebody else's order.
        $late = $table()->whereBetween('payable', [$amount, $most])->where('reserved_until', '>=', $now - self::LATE)->pluck('payable')
            ->mapWithKeys(static fn (mixed $payable): array => [(int) $payable => true])->all();

        $free = [];
        for ($payable = $amount + 10; $payable <= $most; $payable += 10) {
            // People round to hundreds of tomans, so such an amount could be another person's transfer.
            if (! isset($taken[$payable]) && ($payable % 1000 !== 0 || $this->settings->maxExtra < 100)) {
                $free[] = $payable;
            }
        }
        shuffle($free);
        usort($free, static fn (int $a, int $b): int => isset($late[$a]) <=> isset($late[$b]));
        foreach ($free as $payable) {
            $until = $now + $this->settings->reserveFor;
            if ($this->db->table('card_to_card_amounts')->insertOrIgnore(['card' => self::ANY, 'payable' => $payable, 'reserved_until' => $until]) === 1
                || $table()->where('payable', $payable)->where('reserved_until', '<', $now)->update(['reserved_until' => $until]) === 1) {
                return $payable;
            }
        }

        return null;
    }
}
