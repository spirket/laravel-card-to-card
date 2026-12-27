<?php

namespace Negahi\CardToCard;

/** What became of a deposit. */
enum DepositStatus: string
{
    /** It paid a payment. */
    case Matched = 'matched';
    /** No payment waits for this amount. */
    case Unmatched = 'unmatched';
    /** A payment waits for it, but a person must confirm it. */
    case Review = 'review';
    /** A payment waits for it, but another shop of the phone has the same card, so the app decides whose it is. */
    case Held = 'held';
    /** A person said that it isn't for a payment. */
    case Dismissed = 'dismissed';
}
