<?php

namespace Negahi\CardToCard;

/** Where a payment stands. */
enum PaymentStatus: string
{
    /** The customer has time to pay. */
    case Pending = 'pending';
    /** A deposit with its amount came, and waits for a decision. */
    case Review = 'review';
    case Paid = 'paid';
    /** The customer's time is over. A deposit that comes late can still pay it. */
    case Expired = 'expired';
}
