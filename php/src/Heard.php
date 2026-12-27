<?php

namespace Negahi\CardToCard;

use JsonSerializable;

/**
 * What is kept of an iPhone's messages. The app for Android keeps the same on the
 * phone.
 *
 * @internal
 */
final class Heard implements JsonSerializable
{
    /** For how many seconds the same text counts once, for an iPhone with two automations that both send it. */
    private const REPEATED_WITHIN = 600;

    /** How many seconds a message may come after the next one, and still show that the next one is true. */
    private const LATE_WITHIN = 600;

    /** How many balances that don't follow are kept, and how many deposits of each. */
    private const MOST_APART = 20;

    /**
     * @param  array<string, int>  $texts  when each text of the last minutes came, by its hash
     * @param  int|null  $balance  that of the last message whose balance followed
     * @param  array<int, array{since: int, before: int, balance: int, deposits: list<string>}>  $apart  messages that follow each other, but not the balance, the newest last. They begin with a forged message, with one that came too early, or with the first one after a message that never came
     */
    private function __construct(
        public ?SmsKind $last,
        private array $texts,
        private ?int $balance,
        private array $apart,
    ) {}

    public static function parse(?string $stored): self
    {
        $stored = $stored === null ? [] : json_decode($stored, true, 512, JSON_THROW_ON_ERROR);

        return new self(isset($stored['last']) ? SmsKind::from($stored['last']) : null, $stored['texts'] ?? [], $stored['balance'] ?? null, $stored['apart'] ?? []);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['last' => $this->last, 'texts' => (object) $this->texts, 'balance' => $this->balance, 'apart' => array_values($this->apart)];
    }

    /**
     * What a message is, with what it says when money moved in the account of the card.
     *
     * @param  list<string>  $patterns
     * @param  list<Card>  $cards
     * @return array{SmsKind, BankSms|null}
     */
    public function sort(string $message, array $patterns, string $card, array $cards): array
    {
        $sms = $message === '' ? null : BankSms::read($message, $patterns);
        $kind = match (true) {
            $message === '' => SmsKind::Test,
            $sms === null && ! BankSms::mayBeDeposit($message) => SmsKind::Other,
            $sms === null || $sms->amount === null || $sms->amount <= 0 => SmsKind::Unreadable,
            ! self::belongs($sms->account, $card, $cards) => SmsKind::AnotherAccount,
            $sms->deposit => SmsKind::Deposit,
            default => SmsKind::Withdrawal,
        };
        $moved = $kind === SmsKind::Deposit || $kind === SmsKind::Withdrawal;
        if ($moved) {
            $now = now()->getTimestamp();
            $this->texts = array_filter($this->texts, static fn (int $came): bool => $now - $came < self::REPEATED_WITHIN);
            $text = substr(hash('sha256', $message), 0, 16);
            if (isset($this->texts[$text])) {
                return [SmsKind::Repeated, null];
            }
            $this->texts[$text] = $now;
        }
        $this->last = $kind;

        return [$kind, $moved ? $sms : null];
    }

    /**
     * Whether the balance is the one before it with the amount, or null for the
     * first message. Nobody can make a message that follows without knowing the
     * balance. A balance that doesn't follow isn't trusted, and neither are those
     * after it, until the message between them comes or a person confirms one of
     * them.
     *
     * @return array{bool|null, list<string>} with the deposits that this message shows to be true
     */
    public function follow(BankSms $sms, string $smsId): array
    {
        if ($this->balance === null) {
            $this->balance = $sms->balance;

            return [null, []];
        }
        if ($sms->balance === null) {
            return [false, []];
        }
        $one = [
            'since' => now()->getTimestamp(),
            'before' => $sms->balance - ($sms->deposit ? (int) $sms->amount : -(int) $sms->amount),
            'balance' => $sms->balance,
            'deposits' => $sms->deposit ? [$smsId] : [],
        ];
        if ($one['before'] === $this->balance) {
            return [true, $this->goOn($sms->balance)];
        }
        foreach ($this->apart as $i => $apart) {
            if ($apart['balance'] === $one['before']) {
                $one = self::joined($apart, $one);
                unset($this->apart[$i]);
                break;
            }
        }
        foreach ($this->apart as $i => $apart) {
            if ($apart['before'] === $one['balance']) {
                $one = self::joined($one, $apart);
                unset($this->apart[$i]);
                break;
            }
        }
        $this->apart = array_slice([...$this->apart, $one], -self::MOST_APART);

        return [false, []];
    }

    /** Goes on from the balance of a deposit that a person confirmed, and returns false when it isn't of those that didn't follow. */
    public function trust(string $smsId): bool
    {
        foreach ($this->apart as $i => $apart) {
            if (in_array($smsId, $apart['deposits'], true)) {
                unset($this->apart[$i]);
                $this->goOn($apart['balance']);

                return true;
            }
        }

        return false;
    }

    /**
     * Takes the messages that came before the one that they follow.
     *
     * @return list<string> their deposits
     */
    private function goOn(int $balance): array
    {
        $proven = [];
        $since = now()->getTimestamp() - self::LATE_WITHIN;
        do {
            $next = null;
            foreach ($this->apart as $i => $apart) {
                if ($apart['before'] === $balance && $apart['since'] > $since) {
                    $next = $apart;
                    unset($this->apart[$i]);
                    break;
                }
            }
            $balance = $next['balance'] ?? $balance;
            $proven = [...$proven, ...$next['deposits'] ?? []];
        } while ($next !== null);
        $this->balance = $balance;

        return $proven;
    }

    /**
     * @param  array{since: int, before: int, balance: int, deposits: list<string>}  $first
     * @param  array{since: int, before: int, balance: int, deposits: list<string>}  $next
     * @return array{since: int, before: int, balance: int, deposits: list<string>}
     */
    private static function joined(array $first, array $next): array
    {
        return [
            'since' => min($first['since'], $next['since']),
            'before' => $first['before'],
            'balance' => $next['balance'],
            'deposits' => array_slice([...$first['deposits'], ...$next['deposits']], -self::MOST_APART),
        ];
    }

    /**
     * Whether an account that a message names is that of the card. Without a
     * name, or while the card has no account, nobody can tell, so it is.
     *
     * @param  list<Card>  $cards
     */
    private static function belongs(string $account, string $id, array $cards): bool
    {
        $its = array_values(array_filter($cards, static fn (Card $card): bool => $card->id === $id))[0] ?? null;
        if ($its === null || $account === '' || $its->has($account)) {
            return true;
        }

        return $its->account === '' && $its->sheba === '' && array_filter($cards, static fn (Card $card): bool => $card->has($account)) === [];
    }
}
