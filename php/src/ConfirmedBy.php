<?php

namespace Negahi\CardToCard;

/** Who confirms a deposit that has the amount of a payment. */
enum ConfirmedBy: string
{
    /** The deposit confirms its payment by itself, or a person does it in the app. */
    case Phone = 'phone';
    /** The phone only reports, and the application decides with CardToCard::confirm() or CardToCard::reject(). */
    case Application = 'application';
}
