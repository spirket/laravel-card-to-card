<?php

namespace Negahi\CardToCard;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Negahi\CardToCard\Events\DepositMatched;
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
        private readonly Dispatcher $events,
        private readonly SettingsResolver $settings,
        private readonly Cards $cards,
        private readonly Phones $phones,
        private readonly IPhones $iphones,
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
        return $this->phones->all($this->settings()->phoneTimeout);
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

    /**
     * Makes a key for an iPhone that gets the bank's SMS of a card, which a
     * Shortcut on it sends to this site. Each card has a key of its own. Whoever
     * has the key can report deposits to the card, so show it only to the shop's
     * manager.
     *
     * @param  string  $card  its id
     * @return IPhoneKey|null null when no card has the id
     */
    public function pairIPhone(string $card, string $name = 'iPhone'): ?IPhoneKey
    {
        return $this->iphones->pair($card, $name);
    }

    /** Whether the phone of a link or of an iPhone's key has used it. */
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
        return $this->connectedCards($this->settings()) !== [];
    }

    /** The settings as they are now. The application is asked each time, so keep them only for one operation. */
    public function settings(): Settings
    {
        return $this->settings->get();
    }

    /** A payment as its customer sees it, by its token, or null when there is none. */
    public function payment(string $token): ?CardPayment
    {
        $row = $this->row($token);
        if ($row === null) {
            return null;
        }
        $settings = $this->settings();
        $now = $this->now();

        return new CardPayment(
            $row->token,
            match (true) {
                $row->status === 'paid' => PaymentStatus::Paid,
                $this->openDeposits()->where('card_to_card_payment_id', $row->id)->exists() => PaymentStatus::Review,
                $now >= (int) $row->expires_at => PaymentStatus::Expired,
                default => PaymentStatus::Pending,
            },
            (int) $row->amount,
            (int) $row->payable,
            // A card that was removed after the payment started isn't shown.
            array_values(array_filter($this->cards(), static fn (Card $card): bool => in_array($card->id, self::cardsOf($row), true))),
            (int) $row->started_at,
            (int) $row->expires_at,
            max(0, (int) $row->expires_at - $now),
            $row->claimed_at !== null,
            self::back($row),
            $settings->shop,
            $settings->logo,
        );
    }

    /**
     * Notes that the customer says they paid, which brings the payment to the top
     * of the lists.
     */
    public function claim(string $token): void
    {
        Tables::query('payments')->where('token', $token)->where('status', 'pending')->whereNull('claimed_at')
            ->update(['claimed_at' => $this->now(), 'updated_at' => now()]);
    }

    /**
     * The newest 100 deposits with this status, or those that wait for a decision.
     *
     * @return list<Deposit>
     */
    public function deposits(?DepositStatus $status = null): array
    {
        // The index has the newest of one status, so each is asked for by itself, and not all that are open are read. A
        // held deposit can go to review, so in this order none is read twice.
        $rows = collect($status === null ? [DepositStatus::Review, DepositStatus::Held, DepositStatus::Unmatched] : [$status])
            ->flatMap(static fn (DepositStatus $one): Collection => Tables::query('deposits')->where('status', $one->value)
                ->orderByDesc('received_at')->orderByDesc('id')->limit(100)->get())
            ->sort(static fn (stdClass $a, stdClass $b): int => [(int) $b->received_at, (int) $b->id] <=> [(int) $a->received_at, (int) $a->id])
            ->take(100);
        $payments = Tables::query('payments')->whereIn('id', $rows->pluck('card_to_card_payment_id')->filter()->unique()->all())->pluck('payment_id', 'id');

        return array_values($rows->map(static fn (stdClass $row): Deposit => Deposit::of($row, $payments[$row->card_to_card_payment_id] ?? null))->all());
    }

    /**
     * The payments of the last three days that wait for their deposit, the
     * newest 100, with those first whose customer says that they paid.
     *
     * @return list<array{payment: string, gateway: string, amount: int, payable: int, cards: list<string>, started_at: int, expires_at: int, claimed: bool}>
     */
    public function waiting(): array
    {
        return array_values($this->waitingRows(3 * 86400, 100)->map(static fn (stdClass $row): array => [
            'payment' => $row->payment_id,
            'gateway' => $row->gateway,
            'amount' => (int) $row->amount,
            'payable' => (int) $row->payable,
            'cards' => self::cardsOf($row),
            'started_at' => (int) $row->started_at,
            'expires_at' => (int) $row->expires_at,
            'claimed' => $row->claimed_at !== null,
        ])->all());
    }

    /**
     * Confirms the payment of a deposit, which PaymentConfirmed tells then.
     *
     * @param  int  $deposit  its id
     * @param  string|null  $payment  the id that the application gave the payment, for a deposit without one or of another one
     * @param  string|null  $by  who decided, to keep with the deposit
     * @return bool false when the deposit or the payment was already decided, or there is no such one
     */
    public function confirm(int $deposit, ?string $payment = null, ?string $by = null): bool
    {
        return $this->decide(function () use ($deposit, $payment): array {
            $row = $this->openDeposits()->where('id', $deposit)->lockForUpdate()->first();

            return [$row === null ? null : ($payment === null ? $this->paymentOf($row) : $this->pending($payment)), $row];
        }, $by);
    }

    /** Confirms a payment whose deposit no SMS told of, such as a transfer to the Sheba. It returns false as confirm() does. */
    public function confirmPayment(string $payment, ?string $by = null): bool
    {
        return $this->decide(fn (): array => [$this->pending($payment), null], $by);
    }

    /**
     * Says that a deposit isn't for the payment. The payment stays open until its
     * time is over, because its own deposit may still come.
     *
     * @return bool false when the deposit was already decided, or there is no such one
     */
    public function reject(int $deposit, ?string $by = null, ?string $reason = null): bool
    {
        return $this->close($this->openDeposits()->where('id', $deposit), DepositStatus::Rejected, $by, $reason);
    }

    /**
     * Starts a payment with an amount that no other payment has had in the last
     * minutes, whichever card the customer pays to. It is always more than the order's, never less.
     *
     * @internal
     *
     * @throws PaymentException
     */
    public function reserve(Settings $settings, string $paymentId, string $gateway, int $amount, string $callbackUrl): stdClass
    {
        if (Tables::query('payments')->where(['gateway' => $gateway, 'payment_id' => $paymentId])->exists()) {
            throw new PaymentException(Code::DuplicateOrder);
        }
        $cards = $this->connectedCards($settings);
        if ($cards === []) {
            throw new PaymentException(Code::GatewayUnreachable, '', 'no phone is connected');
        }
        $now = $this->now();
        [$payable, $before] = $this->uniqueAmount($settings, $amount, $now)
            ?? throw new PaymentException(Code::TooManyRequests, '', 'every amount near this one is taken for some minutes');
        $token = Str::random(40);
        try {
            // In a transaction of its own, because the application may have one, which must survive a duplicate.
            Tables::connection()->transaction(static fn (): bool => Tables::query('payments')->insert([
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
                'expires_at' => $now + $settings->payFor,
                'reserved_until' => $now + $settings->reserveFor,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        } catch (QueryException $e) {
            // Nobody saw the amount, so it goes back to what it was. If this fails too, it is only free some minutes later.
            rescue(static fn (): int => Tables::query('amounts')->where(['card' => self::ANY, 'payable' => $payable])->update(['reserved_until' => $before]), report: false);

            throw $e instanceof UniqueConstraintViolationException ? new PaymentException(Code::DuplicateOrder) : $e; // the same order at the same time
        }

        return $this->row($token) ?? throw new PaymentException(Code::GatewayError);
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
        $row = $this->row($payment->token);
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
    public function row(string $token): ?stdClass
    {
        return Tables::query('payments')->where('token', $token)->first();
    }

    /**
     * Records a deposit that a phone read, and confirms the payment that has its
     * amount, or tells the application about it when that decides. The same SMS
     * changes nothing the second time.
     *
     * @param  array{sms_id: string, card: string, sender: string, amount: int, balance_follows: bool|null, received_at: int, payer_card: string|null, payer_name: string|null}  $deposit
     * @param  bool  $hold  only finds the payment, and leaves it to settle()
     * @return DepositStatus what became of it
     *
     * @internal
     */
    public function deposit(Settings $settings, int $deviceId, array $deposit, bool $hold = false): DepositStatus
    {
        [$status, $event] = Tables::connection()->transaction(fn (): array => $this->store($settings, $deviceId, $deposit, $hold), 3);
        $this->tell($event);

        return $status;
    }

    /**
     * Records what an iPhone sent, and returns what it was, with the status of a deposit.
     *
     * @internal
     *
     * @return array{SmsKind, DepositStatus|null}|null null when no iPhone has the key
     */
    public function hear(string $key, string $message, string $sender): ?array
    {
        $settings = $this->settings();
        [$heard, $events] = Tables::connection()->transaction(function () use ($settings, $key, $message, $sender): array {
            $heard = $this->iphones->hear($settings, $key, $message);
            if ($heard === null) {
                return [null, []];
            }
            [$phone, $kind, $deposit, $proven] = $heard;
            [$status, $event] = $deposit === null ? [null, null] : $this->store($settings, $phone, $deposit + ['sender' => $sender]);

            return [[$kind, $status], [$event, ...array_map(fn (string $smsId): ?object => $this->prove($settings, $smsId), $proven)]];
        }, 3);
        array_map($this->tell(...), $events);

        return $heard;
    }

    /**
     * Notes that the balance of a deposit follows after all, because the message
     * between them came late, and confirms the payment that waited for it.
     */
    private function prove(Settings $settings, string $smsId): ?PaymentConfirmed
    {
        $deposit = $this->openDeposits()->where('sms_id', $smsId);
        (clone $deposit)->update(['balance_follows' => true]);
        $row = $deposit->lockForUpdate()->first();
        $payment = $row === null || $settings->confirm === ConfirmedBy::Application ? null : $this->paymentOf($row);
        if ($row === null || $payment === null || ($settings->reviewAbove !== null && $row->amount >= $settings->reviewAbove) || ! $this->automatic()) {
            return null;
        }

        return $this->pay($payment, $row) ? $this->confirmed($payment, $row, false) : null;
    }

    /**
     * deposit() inside a transaction.
     *
     * @param  array{sms_id: string, card: string, sender: string, amount: int, balance_follows: bool|null, received_at: int, payer_card: string|null, payer_name: string|null}  $deposit
     * @return array{DepositStatus, object|null} with the event to tell after the commit
     */
    private function store(Settings $settings, int $deviceId, array $deposit, bool $hold = false): array
    {
        $new = Tables::query('deposits')->insertOrIgnore($deposit + [
            'device_id' => $deviceId,
            'status' => DepositStatus::Unmatched->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $row = Tables::query('deposits')->where('sms_id', $deposit['sms_id'])->first();
        if ($new === 0 || $row === null) {
            return [DepositStatus::from($row->status ?? 'unmatched'), null];
        }

        $found = Tables::query('payments')
            ->where(['payable' => $deposit['amount'], 'status' => 'pending'])
            ->where('started_at', '<=', $deposit['received_at'] + self::CLOCK)
            ->where('reserved_until', '>=', $deposit['received_at'])
            ->get()->filter(static fn (stdClass $row): bool => in_array($deposit['card'], self::cardsOf($row), true))->values();
        $payment = $found->count() === 1 ? $found[0] : null;
        $reports = $settings->confirm === ConfirmedBy::Application;
        $trusted = $payment !== null && ($reports || (
            ($deposit['balance_follows'] !== false || ! $settings->checkBalance)
            && ($settings->reviewAbove === null || $deposit['amount'] < $settings->reviewAbove)
            && $this->automatic()
        ));

        if ($trusted && ! $hold && ! $reports && $this->pay($payment, $row)) {
            return [DepositStatus::Matched, $this->confirmed($payment, $row, false)];
        }
        $status = match (true) {
            $found->isEmpty() => DepositStatus::Unmatched,
            $trusted && $hold => DepositStatus::Held,
            default => DepositStatus::Review,
        };
        if ($status !== DepositStatus::Unmatched) {
            Tables::query('deposits')->where('id', $row->id)->update(['status' => $status->value, 'card_to_card_payment_id' => $payment?->id]);
            $row->status = $status->value;
        }
        $event = match (true) {
            $status === DepositStatus::Held => null,
            $payment !== null && $reports => $this->matched($payment, $row),
            default => new DepositNeedsReview(Deposit::of($row, $payment?->payment_id), $payment?->payment_id),
        };

        return [$status, $event];
    }

    /**
     * Ends what deposit() held: pays its payment or tells the application about
     * it, or says that the money was for another shop.
     *
     * @internal
     */
    public function settle(string $smsId, bool $ours): bool
    {
        if (! $ours) {
            return $this->close($this->openDeposits()->where('sms_id', $smsId), DepositStatus::Dismissed);
        }
        $reports = $this->settings()->confirm === ConfirmedBy::Application;
        $event = null;
        $done = Tables::connection()->transaction(function () use ($smsId, $reports, &$event): bool {
            $deposit = $this->openDeposits()->where('sms_id', $smsId)->lockForUpdate()->first();
            $payment = $deposit?->status === DepositStatus::Held->value ? $this->paymentOf($deposit) : null;
            if ($deposit === null || $payment === null) {
                return false;
            }
            if ($reports) {
                $deposit->status = DepositStatus::Review->value;
                Tables::query('deposits')->where('id', $deposit->id)->update(['status' => $deposit->status, 'updated_at' => now()]);
                $event = $this->matched($payment, $deposit);

                return true;
            }
            if (! $this->automatic() || ! $this->pay($payment, $deposit)) {
                return false;
            }
            $event = $this->confirmed($payment, $deposit, false);

            return true;
        }, 3);
        $this->tell($event);

        return $done;
    }

    /** Whether a deposit confirms its payment by itself. The shop turns it off and on in the app. */
    public function automatic(): bool
    {
        return Tables::query('options')->where('name', 'automatic')->value('value') !== '0';
    }

    public function setAutomatic(bool $on): void
    {
        Tables::query('options')->updateOrInsert(['name' => 'automatic'], ['value' => $on ? '1' : '0']);
    }

    /**
     * Confirms a payment as a person did in the app, with the deposit that paid
     * it when there is one.
     *
     * @internal
     *
     * @return bool false when the payment or the deposit was already used
     */
    public function confirmInApp(int $phone, int $paymentRow, ?int $depositId): bool
    {
        return $this->decide(function () use ($paymentRow, $depositId): array {
            $deposit = $depositId === null ? null : $this->openDeposits()->where('id', $depositId)->lockForUpdate()->first();
            $payment = $depositId !== null && $deposit === null ? null : Tables::query('payments')->where('id', $paymentRow)->first();

            return [$payment, $deposit];
        }, "phone:$phone");
    }

    /**
     * Says that a deposit isn't for a payment, as a person did in the app.
     *
     * @internal
     */
    public function dismissInApp(int $phone, int $depositId): bool
    {
        return $this->close($this->openDeposits()->where('id', $depositId), DepositStatus::Dismissed, "phone:$phone");
    }

    /**
     * What the app shows: the deposits and payments that wait for a person, and
     * the last payments. It has no deposits when the application decides about
     * them, because then nobody can do it in the app.
     *
     * @internal
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function inbox(): array
    {
        $reports = $this->settings()->confirm === ConfirmedBy::Application;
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
            'deposits' => $reports ? [] : array_values($this->openDeposits()->where('received_at', '>=', $this->now() - 3 * 86400)->orderByDesc('received_at')->limit(50)->get()
                ->map(static fn (stdClass $row): array => [
                    'id' => (int) $row->id,
                    'card' => $row->card,
                    'amount' => (int) $row->amount,
                    'received_at' => (int) $row->received_at,
                    'sms_id' => $row->sms_id,
                    'review' => $row->status !== DepositStatus::Unmatched->value,
                    'payment' => $row->card_to_card_payment_id === null ? null : (int) $row->card_to_card_payment_id,
                ])->all()),
            'waiting' => array_values($this->waitingRows(86400, 50)->map($payment)->all()),
            'paid' => array_values(Tables::query('payments')->where('status', 'paid')->orderByDesc('paid_at')->limit(20)->get()->map($payment)->all()),
        ];
    }

    /** @internal */
    public static function trackingCode(stdClass $row): string
    {
        return (string) (100000 + (int) $row->id);
    }

    /** The shop's own address, with the token by which check() knows the payment. */
    private static function back(stdClass $payment): string
    {
        $url = Str::before($payment->callback_url, '#');
        $fragment = Str::after($payment->callback_url, $url);

        return $url.(str_contains($url, '?') ? '&' : '?').'card-to-card='.$payment->token.$fragment;
    }

    private function now(): int
    {
        return now()->getTimestamp();
    }

    private function openDeposits(): Builder
    {
        return Tables::query('deposits')->whereIn('status', array_map(static fn (DepositStatus $status): string => $status->value, DepositStatus::open()));
    }

    /** @return Collection<int, stdClass> */
    private function waitingRows(int $seconds, int $most): Collection
    {
        return Tables::query('payments')->where('status', 'pending')->where('started_at', '>=', $this->now() - $seconds)
            ->orderByRaw('case when claimed_at is null then 1 else 0 end')->orderByDesc('started_at')->limit($most)->get();
    }

    private function paymentOf(stdClass $deposit): ?stdClass
    {
        return Tables::query('payments')->where('id', $deposit->card_to_card_payment_id)->first();
    }

    /** The open payment with the application's id. Two gateways of this package may both have one, and then it isn't clear which is meant. */
    private function pending(string $payment): ?stdClass
    {
        $rows = Tables::query('payments')->where(['payment_id' => $payment, 'status' => 'pending'])->limit(2)->get();

        return $rows->count() === 1 ? $rows[0] : null;
    }

    /**
     * Pays the payment that $find returns, in one transaction, because somebody decided so.
     *
     * @param  Closure(): array{stdClass|null, stdClass|null}  $find  the payment and the deposit that paid it
     */
    private function decide(Closure $find, ?string $by): bool
    {
        $event = null;
        $done = Tables::connection()->transaction(function () use ($find, $by, &$event): bool {
            [$payment, $deposit] = $find();
            if ($payment === null || ! $this->pay($payment, $deposit, true, $by)) {
                return false;
            }
            $event = $this->confirmed($payment, $deposit, true, $by);

            return true;
        }, 3);
        $this->tell($event);

        return $done;
    }

    /** Ends an open deposit without a payment. */
    private function close(Builder $deposit, DepositStatus $status, ?string $by = null, ?string $reason = null): bool
    {
        return $deposit->update(['status' => $status->value, 'decided_by' => $by, 'decided_at' => $this->now(), 'reason' => $reason, 'updated_at' => now()]) === 1;
    }

    private function matched(stdClass $payment, stdClass $deposit): DepositMatched
    {
        return new DepositMatched(Deposit::of($deposit, $payment->payment_id), $payment->payment_id, $payment->gateway);
    }

    /** The event of a payment that pay() paid. */
    private function confirmed(stdClass $payment, ?stdClass $deposit, bool $byHand, ?string $by = null): PaymentConfirmed
    {
        if ($deposit !== null) {
            $deposit->status = DepositStatus::Matched->value;
            $deposit->decided_by = $by;
            $deposit->decided_at = $byHand ? $this->now() : null;
        }

        return new PaymentConfirmed($payment->payment_id, $payment->gateway, $byHand, $deposit === null ? null : Deposit::of($deposit, $payment->payment_id), $by);
    }

    /** Pays a payment once, whoever asks at the same time. */
    private function pay(stdClass $payment, ?stdClass $deposit, bool $byHand = false, ?string $by = null): bool
    {
        $paid = Tables::query('payments')->where('id', $payment->id)->where('status', 'pending')
            ->update(['card' => $deposit->card ?? $payment->card, 'status' => 'paid', 'paid_at' => $this->now(), 'decided_by' => $by, 'updated_at' => now()]);
        if ($paid === 1 && $deposit !== null) {
            Tables::query('deposits')->where('id', $deposit->id)
                ->update(['status' => DepositStatus::Matched->value, 'card_to_card_payment_id' => $payment->id, 'decided_by' => $by, 'decided_at' => $byHand ? $this->now() : null, 'updated_at' => now()]);
            if ($byHand) {
                $this->iphones->trust((int) $deposit->device_id, $deposit->sms_id);
            }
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

        // A phone that was offline may still bring the deposit. An iPhone doesn't send again.
        $heard = [];
        foreach ($this->phones() as $phone) {
            if ($phone->iphone || $phone->lastSeenAt > $row->reserved_until) {
                $heard = [...$heard, ...$phone->cards];
            }
        }

        return array_diff(self::cardsOf($row), $heard) !== [] && $now <= $row->reserved_until + self::CLAIM;
    }

    /** @return list<Card> the cards that have a phone which spoke lately */
    private function connectedCards(Settings $settings): array
    {
        $connected = [];
        foreach ($this->phones->all($settings->phoneTimeout) as $phone) {
            if ($phone->online) {
                $connected = [...$connected, ...$phone->cards];
            }
        }

        return array_values(array_filter($this->cards(), static fn (Card $card): bool => in_array($card->id, $connected, true)));
    }

    /**
     * Takes an amount of 1 to max_extra tomans more than the order's, or returns null when none is free.
     *
     * @return array{int, int}|null with until when it was reserved before, to give it back
     */
    private function uniqueAmount(Settings $settings, int $amount, int $now): ?array
    {
        $range = [$amount, $amount + $settings->maxExtra * 10];
        $late = array_map(intval(...), Tables::query('amounts')->where('card', self::ANY)->whereBetween('payable', $range)
            ->where('reserved_until', '>=', $now - self::LATE)->pluck('reserved_until', 'payable')->all());
        $free = $again = [];
        for ($payable = $amount + 10; $payable <= $range[1]; $payable += 10) {
            // People round to hundreds of tomans, so such an amount could be another person's transfer.
            if ($payable % 1000 === 0 && $settings->maxExtra >= 100) {
                continue;
            }
            if (! isset($late[$payable])) {
                $free[] = $payable;
            } elseif ($late[$payable] < $now) {
                $again[$payable] = $late[$payable];
            }
        }
        shuffle($free);
        $payable = $this->take($free, $now, $settings->reserveFor);
        if ($payable !== null) {
            return [$payable, 0];
        }

        // The amounts of the last days come after the others, because a transfer to a Sheba can take hours, and it must
        // not pay for somebody else's order. The one that was used the longest ago comes first, and last are those whose
        // customers say that they paid.
        $claimed = Tables::query('payments')->whereBetween('payable', $range)->where('status', 'pending')
            ->where('started_at', '>=', $now - self::LATE)->where('claimed_at', '>=', $now - self::CLAIM)->pluck('payable', 'payable')->all();
        asort($again);
        $quiet = array_keys(array_diff_key($again, $claimed));
        // Payments that start together don't all ask for the same amount.
        $first = array_splice($quiet, 0, intdiv(count($quiet), 10));
        shuffle($first);
        $payable = $this->take([...$first, ...$quiet, ...array_keys(array_intersect_key($again, $claimed))], $now, $settings->reserveFor);

        return $payable === null ? null : [$payable, $late[$payable]];
    }

    /**
     * Reserves the first of the amounts that nobody else took.
     *
     * @param  list<int>  $payables
     */
    private function take(array $payables, int $now, int $seconds): ?int
    {
        foreach ($payables as $payable) {
            if (Tables::query('amounts')->insertOrIgnore(['card' => self::ANY, 'payable' => $payable, 'reserved_until' => $now + $seconds]) === 1
                || Tables::query('amounts')->where(['card' => self::ANY, 'payable' => $payable])->where('reserved_until', '<', $now)->update(['reserved_until' => $now + $seconds]) === 1) {
                return $payable;
            }
        }

        return null;
    }
}
