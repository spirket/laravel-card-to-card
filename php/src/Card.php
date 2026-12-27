<?php

namespace Negahi\CardToCard;

/** A card that customers pay to. */
final class Card
{
    public function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly string $holder,
        public readonly string $bank,
    ) {}

    /** The number in groups of four, to read. */
    public function grouped(): string
    {
        return implode(' ', str_split($this->number, 4));
    }

    /** What the app needs to tell the cards apart. */
    public function masked(): string
    {
        return substr($this->number, 0, 4).' **** **** '.substr($this->number, -4);
    }

    /** Whether the number has 16 digits and the right last one, which is the Luhn check. */
    public static function valid(string $number): bool
    {
        if (preg_match('/^\d{16}$/', $number) !== 1) {
            return false;
        }
        $sum = 0;
        foreach (str_split($number) as $i => $digit) {
            $value = (int) $digit * ($i % 2 === 0 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
