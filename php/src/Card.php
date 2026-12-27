<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A card that customers pay to.
 *
 * @implements Arrayable<string, string>
 */
final class Card implements Arrayable, JsonSerializable
{
    public function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly string $holder,
        public readonly string $bank,
        /** The number of the card's account, as the manager wrote it, or an empty text. */
        public readonly string $account = '',
        /** The account's Sheba (IBAN) with its IR, or an empty text. */
        public readonly string $sheba = '',
    ) {}

    /** @return array{id: string, number: string, holder: string, bank: string, account: string, sheba: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'holder' => $this->holder,
            'bank' => $this->bank,
            'account' => $this->account,
            'sheba' => $this->sheba,
        ];
    }

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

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

    /** The card without what people write between the digits, which may be Persian ones. */
    public function cleaned(): self
    {
        return new self(
            $this->id,
            (string) preg_replace('/\D/', '', self::latin($this->number)),
            trim($this->holder),
            trim($this->bank),
            trim(self::latin($this->account)),
            self::cleanSheba(self::latin($this->sheba)),
        );
    }

    /** @throws WrongCard */
    public function check(): void
    {
        if (! self::valid($this->number)) {
            throw new WrongCard('number', "the card's number is wrong. Check each digit, because the customers pay to it");
        }
        if ($this->holder === '' || mb_strlen($this->holder) > 100) {
            throw new WrongCard('holder', 'the card has no holder. The customers compare it with what their bank shows');
        }
        if (mb_strlen($this->bank) > 50) {
            throw new WrongCard('bank', "the bank's name is too long");
        }
        if ($this->account !== '' && (strlen($this->account) > 40 || preg_match('/^\d([-.\/ ]?\d)*$/D', $this->account) !== 1)) {
            throw new WrongCard('account', "the card's account number must have only digits, with dots or dashes between them");
        }
        if ($this->sheba !== '' && ! self::validSheba($this->sheba)) {
            throw new WrongCard('sheba', "the card's Sheba is wrong. Check each digit, because the customers pay to it");
        }
    }

    private static function latin(string $text): string
    {
        return strtr($text, array_combine(mb_str_split('۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'), [...range('0', '9'), ...range('0', '9')]));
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
