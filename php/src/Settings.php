<?php

namespace Negahi\CardToCard;

use InvalidArgumentException;

/** The config, checked once. Times are in seconds and amounts in rials. */
final class Settings
{
    /** The fonts, styles, and scripts of the pages, which the Go and Rust packages have too. */
    public const RESOURCES = __DIR__.'/../../resources';

    /**
     * @param  array<string, Card>  $cards
     * @param  list<string>  $smsPatterns
     */
    public function __construct(
        public readonly array $cards,
        public readonly string $shop,
        public readonly string $logo,
        public readonly int $payFor,
        public readonly int $reserveFor,
        public readonly int $maxExtra,
        public readonly ?int $reviewAbove,
        public readonly bool $checkBalance,
        public readonly int $phoneTimeout,
        public readonly array $smsPatterns = [],
        public readonly string $appUrl = '',
    ) {}

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(array $config): self
    {
        $cards = [];
        foreach ($config['cards'] as $id => $card) {
            $number = preg_replace('/\D/', '', (string) ($card['number'] ?? ''));
            if ($number === '') {
                continue;
            }
            if (! Card::valid((string) $number)) {
                throw new InvalidArgumentException("card-to-card: the number of the card [$id] is wrong. Check each digit, because the customers pay to it.");
            }
            if (trim((string) ($card['holder'] ?? '')) === '') {
                throw new InvalidArgumentException("card-to-card: the card [$id] has no holder. The customers compare it with what their bank shows.");
            }
            $account = trim((string) ($card['account'] ?? ''));
            if ($account !== '' && preg_match('/^\d([-.\/ ]?\d)*$/D', $account) !== 1) {
                throw new InvalidArgumentException("card-to-card: the account number of the card [$id] must have only digits, with dots or dashes between them.");
            }
            $sheba = Card::cleanSheba((string) ($card['sheba'] ?? ''));
            if ($sheba !== '' && ! Card::validSheba($sheba)) {
                throw new InvalidArgumentException("card-to-card: the Sheba of the card [$id] is wrong. Check each digit, because the customers pay to it.");
            }
            $cards[(string) $id] = new Card((string) $id, (string) $number, trim((string) $card['holder']), (string) ($card['bank'] ?? ''), $account, $sheba);
        }
        $minutes = (int) $config['minutes'];
        $reserve = (int) $config['reserve_minutes'];
        if ($minutes < 1 || $reserve < $minutes) {
            throw new InvalidArgumentException('card-to-card: reserve_minutes must not be less than minutes, which must be at least 1.');
        }
        if ((int) $config['max_extra'] < 1) {
            throw new InvalidArgumentException('card-to-card: max_extra must be at least 1.');
        }
        $review = $config['review_above'];

        return new self(
            $cards,
            (string) $config['shop'],
            (string) ($config['logo'] ?? ''),
            $minutes * 60,
            $reserve * 60,
            (int) $config['max_extra'],
            $review === null || $review === '' ? null : (int) $review * 10,
            (bool) $config['check_balance'],
            (int) $config['phone_timeout'] * 60,
            array_values($config['sms_patterns'] ?? []),
            (string) ($config['app_url'] ?? ''),
        );
    }
}
