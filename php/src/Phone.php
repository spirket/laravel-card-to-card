<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A connected phone, which may tell this site about deposits.
 *
 * @implements Arrayable<string, mixed>
 */
final class Phone implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $cards  the ids of the cards whose SMS come to it
     * @param  int  $lastSeenAt  in Unix seconds
     * @param  bool  $online  whether it spoke within the config's phone_timeout. An iPhone always is, because it speaks only when an SMS comes
     * @param  bool  $iphone  whether it was connected with CardToCard::pairIPhone()
     * @param  SmsKind|null  $lastSms  what the last message of an iPhone was, or null for a phone with the app
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly array $cards,
        public readonly int $lastSeenAt,
        public readonly bool $online,
        public readonly bool $iphone = false,
        public readonly ?SmsKind $lastSms = null,
    ) {}

    /** @return array{id: int, name: string, cards: list<string>, last_seen_at: int, online: bool, iphone: bool, last_sms: string|null} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'cards' => $this->cards,
            'last_seen_at' => $this->lastSeenAt,
            'online' => $this->online,
            'iphone' => $this->iphone,
            'last_sms' => $this->lastSms?->value,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
