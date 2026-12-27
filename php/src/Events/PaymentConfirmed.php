<?php

namespace Negahi\CardToCard\Events;

use Negahi\CardToCard\Deposit;

/**
 * The money of a payment arrived. The customer may have closed the page, so
 * verify the payment and deliver the order here too.
 */
final class PaymentConfirmed
{
    /**
     * @param  string  $paymentId  the id that the application gave the payment
     * @param  bool  $byHand  a person or the application confirmed it, and not the SMS alone
     * @param  Deposit|null  $deposit  what the bank's SMS told, or null when it was confirmed without one
     * @param  string|null  $by  who confirmed it, as CardToCard::confirm() was told, or "phone:" and the phone's id
     */
    public function __construct(
        public readonly string $paymentId,
        public readonly string $gateway,
        public readonly bool $byHand,
        public readonly ?Deposit $deposit,
        public readonly ?string $by,
    ) {}
}
