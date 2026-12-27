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
     * @param  bool  $online  whether it spoke within the config's phone_timeout
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly array $cards,
        public readonly int $lastSeenAt,
        public readonly bool $online,
    ) {}

    /** @return array{id: int, name: string, cards: list<string>, last_seen_at: int, online: bool} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'cards' => $this->cards, 'last_seen_at' => $this->lastSeenAt, 'online' => $this->online];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
