<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use stdClass;

/**
 * All that the bank's SMS told of a deposit, and what became of it.
 *
 * @implements Arrayable<string, mixed>
 */
final class Deposit implements Arrayable, JsonSerializable
{
    /**
     * @param  string  $card  the id of the shop's card that the money came to
     * @param  string  $sender  who sent the SMS
     * @param  int  $amount  the exact amount that came, in rials
     * @param  int  $receivedAt  the time of the SMS, in Unix seconds
     * @param  string|null  $payerCard  the last four digits of the card that paid, or null when the SMS doesn't have them
     * @param  string|null  $payerName  who paid, or null when the SMS doesn't say it
     * @param  bool|null  $balanceFollows  whether the balance follows from the SMS before, or null when nobody can tell. A false one may be forged
     * @param  string|null  $paymentId  the payment that has this amount, or that it paid
     * @param  string|null  $decidedBy  who confirmed or rejected it, or null when nobody did
     * @param  int|null  $decidedAt  in Unix seconds
     */
    public function __construct(
        public readonly int $id,
        public readonly DepositStatus $status,
        public readonly string $card,
        public readonly string $sender,
        public readonly int $amount,
        public readonly int $receivedAt,
        public readonly ?string $payerCard,
        public readonly ?string $payerName,
        public readonly ?bool $balanceFollows,
        public readonly ?string $paymentId,
        public readonly ?string $decidedBy,
        public readonly ?int $decidedAt,
        public readonly ?string $reason,
    ) {}

    /** @internal */
    public static function of(stdClass $row, ?string $paymentId): self
    {
        return new self(
            (int) $row->id,
            DepositStatus::from($row->status),
            $row->card,
            $row->sender,
            (int) $row->amount,
            (int) $row->received_at,
            $row->payer_card,
            $row->payer_name,
            $row->balance_follows === null ? null : (bool) $row->balance_follows,
            $paymentId,
            $row->decided_by,
            $row->decided_at === null ? null : (int) $row->decided_at,
            $row->reason,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'card' => $this->card,
            'sender' => $this->sender,
            'amount' => $this->amount,
            'received_at' => $this->receivedAt,
            'payer_card' => $this->payerCard,
            'payer_name' => $this->payerName,
            'balance_follows' => $this->balanceFollows,
            'payment' => $this->paymentId,
            'decided_by' => $this->decidedBy,
            'decided_at' => $this->decidedAt,
            'reason' => $this->reason,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
