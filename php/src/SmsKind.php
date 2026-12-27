<?php

namespace Negahi\CardToCard;

/** What a message that an iPhone sent was. */
enum SmsKind: string
{
    /** A request without a text, which only tells that the Shortcut reaches this site. */
    case Test = 'test';
    /** Money came in. */
    case Deposit = 'deposit';
    /** Money went out. */
    case Withdrawal = 'withdrawal';
    /** It tells of another account of the same bank. */
    case AnotherAccount = 'another_account';
    /** It looks like a deposit, but its amount can't be read. It needs one of the config's sms_patterns. */
    case Unreadable = 'unreadable';
    /** It came twice. */
    case Repeated = 'repeated';
    /** It isn't about money that moved. */
    case Other = 'other';
}
