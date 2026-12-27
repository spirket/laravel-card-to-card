<?php

namespace Negahi\CardToCard\Events;

use Negahi\CardToCard\Deposit;

/**
 * A deposit came that has the amount of one payment, and the setting `confirm`
 * is `application`. Nothing is paid until the application calls
 * CardToCard::confirm() with the deposit's id, or CardToCard::reject().
 */
final class DepositMatched
{
    /** @param  string  $paymentId  the id that the application gave the payment */
    public function __construct(
        public readonly Deposit $deposit,
        public readonly string $paymentId,
        public readonly string $gateway,
    ) {}
}
