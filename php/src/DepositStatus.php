<?php

namespace Negahi\CardToCard;

/** What became of a deposit. */
enum DepositStatus: string
{
    /** It paid a payment. */
    case Matched = 'matched';
    /** No payment waits for this amount. */
    case Unmatched = 'unmatched';
    /** A payment waits for it, but a person or the application must confirm it. */
    case Review = 'review';
    /** A payment waits for it, but another shop of the phone has the same card, so the app finds out whose it is. */
    case Held = 'held';
    /** The phone said that it isn't for a payment of this shop. */
    case Dismissed = 'dismissed';
    /** The application rejected it. */
    case Rejected = 'rejected';

    /**
     * Those that wait for a decision.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Unmatched, self::Review, self::Held];
    }
}
