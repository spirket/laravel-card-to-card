<?php

namespace Negahi\CardToCard\Events;

/** A deposit came that didn't confirm a payment by itself. A person can do it in the app. */
final class DepositNeedsReview
{
    /**
     * @param  int  $amount  in rials
     * @param  string|null  $paymentId  the payment that waits for this amount, if there is one
     */
    public function __construct(
        public readonly int $depositId,
        public readonly string $card,
        public readonly int $amount,
        public readonly ?string $paymentId,
    ) {}
}
