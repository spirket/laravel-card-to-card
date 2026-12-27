<?php

namespace Negahi\CardToCard;

use InvalidArgumentException;

/** The config, checked once. Times are in seconds and amounts in rials. */
final class Settings
{
    /** The fonts, styles, and scripts of the pages, which the Go and Rust packages have too. */
    public const RESOURCES = __DIR__.'/../../resources';

    /** @param  list<string>  $smsPatterns */
    public function __construct(
        public readonly string $shop,
        public readonly string $logo,
        public readonly int $payFor,
        public readonly int $reserveFor,
        public readonly int $maxExtra,
        public readonly ?int $reviewAbove,
        public readonly bool $checkBalance,
        public readonly int $phoneTimeout,
        public readonly array $smsPatterns = [],
    ) {}

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(array $config): self
    {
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
            (string) $config['shop'],
            (string) ($config['logo'] ?? ''),
            $minutes * 60,
            $reserve * 60,
            (int) $config['max_extra'],
            $review === null || $review === '' ? null : (int) $review * 10,
            (bool) $config['check_balance'],
            (int) $config['phone_timeout'] * 60,
            array_values($config['sms_patterns'] ?? []),
        );
    }
}
