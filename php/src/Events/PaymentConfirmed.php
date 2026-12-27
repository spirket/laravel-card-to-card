<?php

namespace Negahi\CardToCard\Events;

/**
 * The money of a payment arrived. The customer may have closed the page, so
 * verify the payment and deliver the order here too.
 */
final class PaymentConfirmed
{
    /**
     * @param  string  $paymentId  the id that the application gave the payment
     * @param  bool  $byHand  a person confirmed it, and not the SMS alone
     */
    public function __construct(
        public readonly string $paymentId,
        public readonly string $gateway,
        public readonly bool $byHand,
    ) {}
}
