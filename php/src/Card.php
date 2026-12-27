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
        /** The number of the card's account, as it is written in the config, or an empty text. */
        public readonly string $account = '',
        /** The account's Sheba (IBAN) with its IR, or an empty text. */
        public readonly string $sheba = '',
    ) {}

    /** A number in groups of four, to read. */
    public static function grouped(string $number): string
    {
        return implode(' ', str_split($number, 4));
    }

    /** What the app needs to tell the cards apart. */
    public function masked(): string
    {
        return substr($this->number, 0, 4).' **** **** '.substr($this->number, -4);
    }

    /** A Sheba with its IR, and without what people write between the digits. */
    public static function cleanSheba(string $written): string
    {
        $number = strtoupper(str_replace([' ', '-'], '', $written));

        return $number === '' || str_starts_with($number, 'IR') ? $number : "IR$number";
    }

    /** Whether a Sheba has 24 digits, of which the first two check the others as in every IBAN. */
    public static function validSheba(string $sheba): bool
    {
        if (preg_match('/^IR\d{24}$/D', $sheba) !== 1) {
            return false;
        }
        $rest = 0;
        foreach (str_split(substr($sheba, 4).'1827'.substr($sheba, 2, 2)) as $digit) { // IR is 1827
            $rest = ($rest * 10 + (int) $digit) % 97;
        }

        return $rest === 1;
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
