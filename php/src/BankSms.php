<?php

namespace Negahi\CardToCard;

/**
 * What a bank's message says. Amounts are in rials, and what the message doesn't
 * say is null or empty.
 *
 * @internal
 */
final class BankSms
{
    /** Far more than a bank writes, so that nobody can keep the patterns busy. */
    private const MOST = 2000;

    // The messages of Iranian banks share these words and shapes, so no bank is known by name. The app for Android has the
    // same patterns, and testdata/sms.json has what Go, Rust, and PHP must read alike.

    private const NUMBER = '(?<![\d\/:.])\d{4,15}(?![\d\/:])';

    private const OTP = '/رمز|پویا|کد (?:تایید|تأیید|فعال|ورود)/u';

    private const COMES_IN = '/واریز|نشست|بستانکار/u';

    private const GOES_OUT = '/برداشت|خرید|کسر|بدهکار|انتقال از/u';

    private const MAY_COME_IN = '/واریز|نشست|بستانکار|مانده|موجودی|به حساب/u';

    private const BALANCE = '/(?:مانده|موجودی)[^\d\n+-]{0,20}\+?(-?\d+)-?/u';

    private const ACCOUNT = '/(?:حساب|سپرده|کارت)[\s:#*]{0,6}(?:شماره|شما)?[\s:]{0,4}([\d*xX.-]{4,30})/u';

    private const SIGNED = '/(?<![^\s:])([+-])\s?(?!98\d{10})(\d{4,15})(?![\d\/:])|(?<![\d\/:.*-])(\d{4,15})([+-])(?!\S)/u';

    private const NAMED = '/مبلغ[\s:]*('.self::NUMBER.')/u';

    private const WITH_UNIT = '/('.self::NUMBER.')\s*(?:ریال|تومان)/u';

    private const AFTER_WORD = '/(?:واریز|نشست|بستانکار)[^\d]{0,20}('.self::NUMBER.')/u';

    private const PAYER_CARD = '/(?:از(?: شماره)? کارت|کارت (?:مبدا|مبدأ|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده)))(?: شماره)?[\s:#]{0,4}([\d*xX.-]{4,30}(?: [\d*xX]{4}(?![\d*xX]))*)/u';

    /** The name ends at a number, a line, a mark, or a word that goes on with the message. */
    private const AFTER_NAME = 'به|در|از|مبلغ|واریز|نشست|شد|شماره|کارت|حساب|بابت|با|تاریخ|ساعت|موجودی|مانده|انتقال';

    private const PAYER_NAME = '/(?:از طرف|فرستنده|(?:واریز|انتقال|پرداخت) ?(?:کننده|دهنده))[ :]*((?!(?:'.self::AFTER_NAME.')(?![\p{L}\p{M}]))[\p{L}\p{M}]+(?: +[\p{L}\p{M}]+){0,7}?)(?= +(?:'.self::AFTER_NAME.')(?![\p{L}\p{M}])| *(?:[^\p{L}\p{M} ]|\z))/u';

    private function __construct(
        public readonly bool $deposit,
        public readonly ?int $amount,
        public readonly ?int $balance,
        public readonly string $account,
        public readonly ?string $payerCard = null,
        public readonly ?string $payerName = null,
    ) {}

    /**
     * Returns null when the message isn't about money that moved in an account.
     *
     * @param  list<string>  $patterns  those of the site, which come first
     */
    public static function read(string $message, array $patterns): ?self
    {
        if (mb_strlen($message) > self::MOST) {
            return null;
        }
        $text = self::clean($message);
        if (self::has(self::OTP, $text)) {
            return null;
        }
        foreach ($patterns as $pattern) {
            $sms = self::readOwn($text, $pattern);
            if ($sms !== null) {
                return $sms;
            }
        }

        $sms = self::parse($text);
        if ($sms === null || ! $sms->deposit) {
            return $sms;
        }
        // The card of who paid isn't the shop's own, so the account is looked for without it.
        $own = self::has(self::PAYER_CARD, $text) ? self::parse(self::without($text, self::PAYER_CARD)) ?? $sms : $sms;

        return new self(true, $own->amount, $own->balance, $own->account, self::lastFour(self::part(self::PAYER_CARD, $text)), self::name(self::part(self::PAYER_NAME, $text)));
    }

    /** Whether a message that couldn't be read looks like it tells of a deposit, so that a person should know of it. */
    public static function mayBeDeposit(string $message): bool
    {
        $text = self::clean($message);

        return mb_strlen($message) <= self::MOST && self::has(self::MAY_COME_IN, $text)
            && ! self::has(self::OTP, $text) && ! self::has(self::GOES_OUT, $text) && self::has('/'.self::NUMBER.'/u', $text);
    }

    private static function parse(string $text): ?self
    {
        $inTomans = self::inTomans($text);
        $rest = self::without($text, self::BALANCE);
        $account = trim(self::part(self::ACCOUNT, $rest), '.-');
        $rest = self::without($rest, self::ACCOUNT, 1);

        $sign = [];
        if (preg_match(self::SIGNED, $rest, $sign) === 1) {
            $deposit = $sign[1].($sign[4] ?? '') === '+';
            $amount = $sign[2].($sign[3] ?? '');
        } else {
            $comesIn = self::has(self::COMES_IN, $rest);
            $goesOut = self::has(self::GOES_OUT, $rest);
            if (! $comesIn && ! $goesOut) {
                return null;
            }
            $deposit = ! $goesOut;
            $amount = '';
            foreach ([self::NAMED, self::WITH_UNIT, self::AFTER_WORD] as $place) {
                $amount = $amount === '' ? self::part($place, $rest) : $amount;
            }
        }

        return new self($deposit, self::rials($amount, $inTomans), self::rials(self::part(self::BALANCE, $text), $inTomans), $account);
    }

    /** Reads a deposit with a pattern of the site. One that is wrong is passed over, so that it can't stop the others. */
    private static function readOwn(string $text, string $pattern): ?self
    {
        $found = [];
        if (@preg_match("\x01$pattern\x01u", $text, $found, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }
        $unit = $found['unit'] ?? null;
        $inTomans = $unit === null ? self::inTomans($text) : preg_match('/^[tTت]/u', $unit) === 1;
        $amount = self::rials($found['amount'] ?? '', $inTomans);

        return $amount === null ? null : new self(
            true,
            $amount,
            self::rials($found['balance'] ?? self::part(self::BALANCE, $text), $inTomans),
            $found['account'] ?? trim(self::part(self::ACCOUNT, $text), '.-'),
            self::lastFour($found['payerCard'] ?? self::part(self::PAYER_CARD, $text)),
            self::name($found['payerName'] ?? self::part(self::PAYER_NAME, $text)),
        );
    }

    /** Whether the pattern is in the text, which is no also when it takes too long. */
    private static function has(string $pattern, string $text): bool
    {
        return preg_match($pattern, $text) === 1;
    }

    /** The part of the first match, or an empty text. */
    private static function part(string $pattern, string $text): string
    {
        return preg_match($pattern, $text, $found) === 1 ? $found[1] : '';
    }

    /** The text with a space in place of a group of the first match. */
    private static function without(string $text, string $pattern, int $group = 0): string
    {
        if (preg_match($pattern, $text, $found, PREG_OFFSET_CAPTURE) !== 1) {
            return $text;
        }

        return substr_replace($text, ' ', $found[$group][1], strlen($found[$group][0]));
    }

    /** A message that has both units or none is in rials, as almost all of the banks write. */
    private static function inTomans(string $text): bool
    {
        return str_contains($text, 'تومان') && ! str_contains($text, 'ریال');
    }

    private static function rials(string $digits, bool $inTomans): ?int
    {
        if (preg_match('/^-?\d{1,18}$/D', $digits) !== 1 || abs((int) $digits) > 1_000_000_000_000_000) {
            return null;
        }

        return (int) $digits * ($inTomans ? 10 : 1);
    }

    /** Null when the message hides them, or shows only the first digits. */
    private static function lastFour(string $card): ?string
    {
        return preg_match('/\d{4}$/D', rtrim($card, '.-'), $four) === 1 ? $four[0] : null;
    }

    private static function name(string $text): ?string
    {
        $name = mb_substr((string) preg_replace('/\s+/u', ' ', trim($text)), 0, 100);

        return $name === '' ? null : $name;
    }

    /** The text with Latin digits without separators, Persian letters, and no invisible marks. */
    private static function clean(string $message): string
    {
        $text = strtr(Card::latin($message), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', "\u{200c}" => ' ', "\u{a0}" => ' ', "\t" => ' ', "\r" => '', '−' => '-', '–' => '-']);
        $text = (string) preg_replace('/[\x{61c}\x{200e}\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $text);

        return (string) preg_replace('/(?<=\d)[,٬،](?=\d{3}(?!\d))/u', '', $text);
    }
}
