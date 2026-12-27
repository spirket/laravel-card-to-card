<?php

namespace Negahi\CardToCard;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * What connects one iPhone, which has no app but a Shortcut that sends the bank's
 * SMS of one card. Whoever has the key can report deposits to that card, so show
 * it only to the shop's manager.
 *
 * @implements Arrayable<string, mixed>
 */
final class IPhoneKey implements Arrayable, JsonSerializable
{
    /**
     * @param  int  $phone  the phone's id, for CardToCard::connected()
     * @param  string  $address  where the Shortcut sends the SMS
     * @param  string  $key  what is in each request of the Shortcut. Only its hash is stored, so it can't be shown again
     * @param  int  $expiresAt  until when the first request must come, in Unix seconds. After that the key works until CardToCard::revoke()
     */
    public function __construct(
        public readonly int $phone,
        public readonly string $address,
        public readonly string $key,
        public readonly int $expiresAt,
    ) {}

    /** @return array{phone: int, address: string, key: string, expires_at: int} */
    public function toArray(): array
    {
        return ['phone' => $this->phone, 'address' => $this->address, 'key' => $this->key, 'expires_at' => $this->expiresAt];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
