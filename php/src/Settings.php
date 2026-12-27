<?php

namespace Negahi\CardToCard;

use InvalidArgumentException;

/** The checked settings of one operation. Times are in seconds and amounts in rials. */
final class Settings
{
    private const KEYS = ['shop', 'logo', 'pay_url', 'confirm', 'minutes', 'reserve_minutes', 'max_extra', 'review_above', 'check_balance', 'phone_timeout', 'sms_patterns'];

    /** @param  list<string>  $smsPatterns */
    private function __construct(
        public readonly string $shop,
        public readonly string $logo,
        public readonly string $payUrl,
        public readonly ConfirmedBy $confirm,
        public readonly int $payFor,
        public readonly int $reserveFor,
        public readonly int $maxExtra,
        public readonly ?int $reviewAbove,
        public readonly bool $checkBalance,
        public readonly int $phoneTimeout,
        public readonly array $smsPatterns,
    ) {}

    /**
     * @param  array<string, mixed>  $given  what the application's resolver gave, by the names in the config
     * @param  array<string, mixed>  $config  what is used for the others
     */
    public static function from(array $given, array $config): self
    {
        $unknown = array_diff(array_keys($given), self::KEYS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('card-to-card: settingsUsing() gave '.implode(', ', $unknown).', which is no setting that it can change.');
        }
        // A setting that the shop left empty is the config's.
        $config = array_filter($given, static fn (mixed $value): bool => $value !== null && $value !== '') + $config;
        $minutes = (int) $config['minutes'];
        $reserve = (int) $config['reserve_minutes'];
        if ($minutes < 1 || $reserve < $minutes) {
            throw new InvalidArgumentException('card-to-card: reserve_minutes must not be less than minutes, which must be at least 1.');
        }
        if ((int) $config['max_extra'] < 1) {
            throw new InvalidArgumentException('card-to-card: max_extra must be at least 1.');
        }
        $payUrl = (string) $config['pay_url'];
        if ($payUrl !== '' && ! str_contains($payUrl, '{token}')) {
            throw new InvalidArgumentException('card-to-card: pay_url must have {token} in it.');
        }
        $confirm = $config['confirm'];
        $review = (int) $config['review_above'];

        return new self(
            (string) ($config['shop'] ?? config('app.name')),
            (string) $config['logo'],
            $payUrl,
            $confirm instanceof ConfirmedBy ? $confirm : ConfirmedBy::tryFrom((string) $confirm)
                ?? throw new InvalidArgumentException('card-to-card: confirm must be phone or application.'),
            $minutes * 60,
            $reserve * 60,
            (int) $config['max_extra'],
            $review < 1 ? null : $review * 10,
            (bool) $config['check_balance'],
            (int) $config['phone_timeout'] * 60,
            array_values($config['sms_patterns'] ?? []),
        );
    }
}
