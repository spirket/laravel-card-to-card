<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A payment as its customer sees it. The JSON of CardToCard::paymentRoutes() is this.
 *
 * @implements Arrayable<string, mixed>
 */
final class CardPayment implements Arrayable, JsonSerializable
{
    /**
     * @param  int  $amount  the order's own amount, in rials
     * @param  int  $payable  the exact amount to pay, in rials, which is a little more
     * @param  list<Card>  $cards  the cards that the customer may pay to
     * @param  int  $startedAt  in Unix seconds
     * @param  int  $expiresAt  in Unix seconds
     * @param  bool  $claimed  whether the customer says that they paid
     * @param  string  $backUrl  the order's callback URL, with what verify() knows the payment by
     */
    public function __construct(
        public readonly string $token,
        public readonly PaymentStatus $status,
        public readonly int $amount,
        public readonly int $payable,
        public readonly array $cards,
        public readonly int $startedAt,
        public readonly int $expiresAt,
        public readonly int $secondsLeft,
        public readonly bool $claimed,
        public readonly string $backUrl,
        public readonly string $shop,
        public readonly string $logo,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'token' => $this->token,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'payable' => $this->payable,
            'cards' => array_map(static fn (Card $card): array => $card->toArray(), $this->cards),
            'started_at' => $this->startedAt,
            'expires_at' => $this->expiresAt,
            'seconds_left' => $this->secondsLeft,
            'claimed' => $this->claimed,
            'back_url' => $this->backUrl,
            'shop' => $this->shop,
            'logo' => $this->logo,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
