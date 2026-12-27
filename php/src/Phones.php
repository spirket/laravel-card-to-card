<?php

namespace Negahi\CardToCard;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use LogicException;
use stdClass;

/**
 * The phones that may tell this site about deposits.
 *
 * @internal use the facade CardToCard
 */
final class Phones
{
    /** Without the letters and digits that look alike. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const CODE_LIFE = 600;

    /** How far a phone's clock may be from the server's. The app corrects its own after a refusal. */
    private const CLOCK = 300;

    /** Makes a link, a QR code, and a code that connect one phone in the next ten minutes. Only the code's hash is stored. */
    public function link(string $name): PairingLink
    {
        $address = self::address('card-to-card.home');
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $expires = now()->getTimestamp() + self::CODE_LIFE;
        $id = Tables::query('devices')->insertGetId([
            'name' => $name,
            'code_hash' => hash('sha256', $code),
            'code_expires_at' => $expires,
            'cards' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return new PairingLink((int) $id, $address, substr($code, 0, 5).'-'.substr($code, 5), $expires);
    }

    /** The address of one of the phone's routes. */
    public static function address(string $route): string
    {
        if (! Route::has($route)) {
            throw new LogicException('card-to-card: the phone has no address yet. Call CardToCard::phoneRoutes() in the routes of the application.');
        }

        return route($route);
    }

    /** The phones that spoke at least once. */
    public static function connectedOnes(): Builder
    {
        return Tables::query('devices')->whereNotNull('last_seen_at')->whereNull('revoked_at');
    }

    /** Whether the phone of a link or of an iPhone's key has used it. */
    public function connected(int $id): bool
    {
        return self::connectedOnes()->where('id', $id)->exists();
    }

    /**
     * Gives the phone that has the code its place. The phone keeps its private
     * key, so what is stored here can't make a deposit.
     *
     * @param  string  $publicKey  a P-256 key, as base64 of its DER
     * @return int|null the phone's id, or null when the code or the key is wrong
     */
    public function pair(string $code, string $publicKey): ?int
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split($publicKey, 64, "\n").'-----END PUBLIC KEY-----';
        $key = openssl_pkey_get_public($pem);
        if ($key === false || (openssl_pkey_get_details($key)['ec']['curve_name'] ?? '') !== 'prime256v1') {
            return null;
        }
        $hash = hash('sha256', strtoupper((string) preg_replace('/[\s-]/', '', $code)));
        $now = now()->getTimestamp();
        $id = Tables::query('devices')->where('code_hash', $hash)->where('code_expires_at', '>=', $now)->whereNull('revoked_at')->value('id');
        $paired = $id === null ? 0 : Tables::query('devices')->where('id', $id)->where('code_hash', $hash)
            ->update(['public_key' => $pem, 'code_hash' => null, 'code_expires_at' => null, 'last_seen_at' => $now, 'updated_at' => now()]);

        return $paired === 1 ? (int) $id : null;
    }

    /**
     * Returns the phone that signed the request.
     *
     * @param  string  $action  the last part of the address, which is signed too
     * @return stdClass|string the phone, or why it was refused
     */
    public function authenticate(Request $request, string $action): stdClass|string
    {
        $id = $request->headers->get('X-Card-To-Card-Device', '');
        $time = $request->headers->get('X-Card-To-Card-Time', '');
        $signature = base64_decode((string) $request->headers->get('X-Card-To-Card-Signature', ''), true);
        if (preg_match('/^\d{1,18}$/', (string) $id) !== 1 || preg_match('/^\d{1,18}$/', (string) $time) !== 1 || $signature === false) {
            return 'unauthorized';
        }
        $phone = Tables::query('devices')->where('id', (int) $id)->whereNull('revoked_at')->whereNotNull('public_key')->first();
        $signed = "$action\n$time\n".hash('sha256', $request->getContent());
        if ($phone === null || openssl_verify($signed, $signature, $phone->public_key, OPENSSL_ALGO_SHA256) !== 1) {
            return 'unauthorized';
        }

        return abs(now()->getTimestamp() - (int) $time) > self::CLOCK ? 'clock' : $phone;
    }

    /** @param  list<string>  $cards  the cards whose SMS come to the phone */
    public function seen(int $id, array $cards): void
    {
        Tables::query('devices')->where('id', $id)
            ->update(['last_seen_at' => now()->getTimestamp(), 'cards' => (string) json_encode($cards), 'updated_at' => now()]);
    }

    /** Cuts a phone off, for example a lost one. */
    public function revoke(int $id): bool
    {
        return Tables::query('devices')->where('id', $id)->whereNull('revoked_at')
            ->update(['revoked_at' => now()->getTimestamp(), 'updated_at' => now()]) === 1;
    }

    /**
     * @param  int  $timeout  after how many silent seconds a phone isn't online
     * @return list<Phone> the connected phones
     */
    public function all(int $timeout): array
    {
        $since = now()->getTimestamp() - $timeout;

        return array_values(self::connectedOnes()->orderBy('id')->get()
            ->map(static fn (stdClass $row): Phone => new Phone(
                (int) $row->id,
                $row->name,
                array_values((array) json_decode($row->cards, true)),
                (int) $row->last_seen_at,
                $row->key_hash !== null || (int) $row->last_seen_at >= $since,
                $row->key_hash !== null,
                Heard::parse($row->heard)->last,
            ))->all());
    }
}
