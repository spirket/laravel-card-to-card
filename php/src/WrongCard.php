<?php

namespace Negahi\CardToCard;

use InvalidArgumentException;

/** A card that customers can't pay to. */
final class WrongCard extends InvalidArgumentException
{
    /**
     * @param  string  $field  number, holder, bank, account, or sheba
     * @param  bool  $taken  whether the number is right, but another card has it
     */
    public function __construct(public readonly string $field, string $message, public readonly bool $taken = false)
    {
        parent::__construct($message);
    }
}
