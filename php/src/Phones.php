<?php

namespace Negahi\CardToCard;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Negahi\CardToCard\Http\PhonesController;
use stdClass;

/** The phones that may tell this site about deposits. */
final class Phones
{
    /** Without the letters and digits that look alike. */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const CODE_LIFE = 600;

    /** How far a phone's clock may be from the server's. The app corrects its own after a refusal. */
    private const CLOCK = 300;

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Adds the page where a manager connects phones and cuts them off, for
     * example in routes/web.php:
     *
     *     Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Phones::routes('admin/phones'));
     *
     * Everyone who can open it can confirm payments, so "auth" alone isn't
     * enough on a site whose customers sign in.
     */
    public static function routes(string $path): void
    {
        Route::prefix($path)->name('card-to-card.phones.')->group(static function (): void {
            Route::get('/', [PhonesController::class, 'index'])->name('index');
            Route::post('/', [PhonesController::class, 'store'])->middleware('throttle:card-to-card-pair')->name('store');
            Route::get('{phone}', [PhonesController::class, 'show'])->whereNumber('phone')->name('show');
            Route::delete('{phone}', [PhonesController::class, 'destroy'])->whereNumber('phone')->name('destroy');
        });
    }

    /** Makes a link, a QR code, and a code that connect one phone in the next ten minutes. Only the code's hash is stored. */
    public function link(string $name): PairingLink
    {
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $expires = now()->getTimestamp() + self::CODE_LIFE;
        $id = $this->db->table('card_to_card_devices')->insertGetId([
            'name' => $name,
            'code_hash' => hash('sha256', $code),
            'code_expires_at' => $expires,
            'cards' => '[]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return new PairingLink((int) $id, route('card-to-card.home'), substr($code, 0, 5).'-'.substr($code, 5), $expires);
    }

    /** Whether the phone of a link has used it. */
    public function connected(int $id): bool
    {
        return $this->db->table('card_to_card_devices')->where('id', $id)->whereNotNull('public_key')->whereNull('revoked_at')->exists();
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
        $id = $this->db->table('card_to_card_devices')->where('code_hash', $hash)->where('code_expires_at', '>=', $now)->whereNull('revoked_at')->value('id');
        $paired = $id === null ? 0 : $this->db->table('card_to_card_devices')->where('id', $id)->where('code_hash', $hash)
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
        $phone = $this->db->table('card_to_card_devices')->where('id', (int) $id)->whereNull('revoked_at')->whereNotNull('public_key')->first();
        $signed = "$action\n$time\n".hash('sha256', $request->getContent());
        if ($phone === null || openssl_verify($signed, $signature, $phone->public_key, OPENSSL_ALGO_SHA256) !== 1) {
            return 'unauthorized';
        }

        return abs(now()->getTimestamp() - (int) $time) > self::CLOCK ? 'clock' : $phone;
    }

    /** @param  list<string>  $cards  the cards whose SMS come to the phone */
    public function seen(int $id, array $cards): void
    {
        $this->db->table('card_to_card_devices')->where('id', $id)
            ->update(['last_seen_at' => now()->getTimestamp(), 'cards' => (string) json_encode($cards), 'updated_at' => now()]);
    }

    /** Cuts a phone off, for example a lost one. */
    public function revoke(int $id): bool
    {
        return $this->db->table('card_to_card_devices')->where('id', $id)->whereNull('revoked_at')
            ->update(['revoked_at' => now()->getTimestamp(), 'updated_at' => now()]) === 1;
    }

    /** @return Collection<int, stdClass> */
    public function all(): Collection
    {
        return $this->db->table('card_to_card_devices')->whereNotNull('public_key')->whereNull('revoked_at')->orderBy('id')->get();
    }
}
