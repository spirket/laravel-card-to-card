<?php

namespace Negahi\CardToCard\Events;

use Negahi\CardToCard\Deposit;

/**
 * A deposit came that didn't confirm a payment by itself. A person can do it in
 * the app, or in the application with CardToCard::confirm().
 */
final class DepositNeedsReview
{
    /** @param  string|null  $paymentId  the payment that waits for this amount, if there is one */
    public function __construct(
        public readonly Deposit $deposit,
        public readonly ?string $paymentId,
    ) {}
}
