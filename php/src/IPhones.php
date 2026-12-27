<?php

namespace Negahi\CardToCard;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

/**
 * The iPhones. They have no app, because apps there can't read SMS. A Shortcut
 * sends the bank's messages, and they are read here.
 *
 * @internal use the facade CardToCard
 */
final class IPhones
{
    private const KEY_LIFE = 86400;

    public function __construct(private readonly Cards $cards) {}

    public function pair(string $card, string $name): ?IPhoneKey
    {
        $address = Phones::address('card-to-card.iphone');
        if (! in_array($card, array_column($this->cards->all(), 'id'), true)) {
            return null;
        }
        $key = Str::random(32);
        $expires = now()->getTimestamp() + self::KEY_LIFE;
        $id = Tables::query('devices')->insertGetId([
            'name' => $name,
            'key_hash' => hash('sha256', $key),
            'code_expires_at' => $expires,
            'cards' => (string) json_encode([$card]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return new IPhoneKey((int) $id, $address, $key, $expires);
    }

    /**
     * Reads what an iPhone sent. Call it in a transaction.
     *
     * @return array{int, SmsKind, array{sms_id: string, card: string, amount: int, balance_follows: bool|null, received_at: int, payer_card: string|null, payer_name: string|null}|null, list<string>}|null the phone, what it was, the deposit, and the earlier deposits that it shows to be true, or null when no iPhone has the key
     */
    public function hear(Settings $settings, string $key, string $message): ?array
    {
        $now = now()->getTimestamp();
        $hash = hash('sha256', $key);
        // The change keeps the row for this transaction, so that two messages of one moment follow each other.
        Tables::query('devices')->where('key_hash', $hash)->whereNull('revoked_at')
            ->where(static fn (Builder $query): Builder => $query->whereNotNull('last_seen_at')->orWhere('code_expires_at', '>=', $now))
            ->update(['last_seen_at' => $now, 'updated_at' => now()]);
        $phone = Phones::connectedOnes()->where('key_hash', $hash)->first();
        if ($phone === null) {
            return null;
        }
        $id = (int) $phone->id;
        $card = json_decode($phone->cards, true)[0];
        $heard = Heard::parse($phone->heard);
        [$kind, $sms] = $heard->sort($message, $settings->smsPatterns, $card, $this->cards->all());
        $smsId = hash('sha256', "$message\n$key\n".now()->format('U.u'));
        [$follows, $proven] = $sms === null ? [null, []] : $heard->follow($sms, $smsId);
        $this->keep($id, $heard);

        return [$id, $kind, $sms === null || ! $sms->deposit ? null : [
            'sms_id' => $smsId,
            'card' => $card,
            'amount' => (int) $sms->amount,
            'balance_follows' => $follows,
            'received_at' => $now,
            'payer_card' => $sms->payerCard,
            'payer_name' => $sms->payerName,
        ], $proven];
    }

    /** Goes on from the balance of a deposit that a person confirmed. */
    public function trust(int $id, string $smsId): void
    {
        $phone = Phones::connectedOnes()->where('id', $id)->whereNotNull('key_hash')->lockForUpdate()->first();
        if ($phone === null) {
            return;
        }
        $heard = Heard::parse($phone->heard);
        if ($heard->trust($smsId)) {
            $this->keep($id, $heard);
        }
    }

    private function keep(int $id, Heard $heard): void
    {
        Tables::query('devices')->where('id', $id)->update(['heard' => (string) json_encode($heard)]);
    }
}
