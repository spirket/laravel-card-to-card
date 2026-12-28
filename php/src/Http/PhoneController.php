<?php

namespace Negahi\CardToCard\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Cards;
use Negahi\CardToCard\CardToCard;
use Negahi\CardToCard\ConfirmedBy;
use Negahi\CardToCard\Phones;

/** What the app asks. Every answer has the server's time, by which the app corrects its own. */
final class PhoneController
{
    /** Tells the app that the address is right. */
    public function home(): JsonResponse
    {
        return new JsonResponse(['card-to-card' => 1]);
    }

    public function pair(Request $request): JsonResponse
    {
        $id = $this->phones()->pair((string) $request->string('code'), (string) $request->string('public_key'));

        return $id === null ? $this->answer(['error' => 'code'], 422) : $this->answer(['device' => $id] + $this->shop());
    }

    /**
     * Takes one SMS of an iPhone. Wrong keys aren't counted, because nobody can
     * guess one, and a refused SMS of the shop would be lost.
     */
    public function iphone(Request $request): JsonResponse
    {
        $sent = json_decode($request->getContent(), true);
        if (! is_array($sent)) {
            return $this->answer(['error' => 'invalid'], 422);
        }
        // The Shortcut may send another type than a text, such as null.
        $text = static fn (string $field): string => is_string($sent[$field] ?? null) ? $sent[$field] : '';
        $heard = $this->cardToCard()->hear($text('key'), $text('text'), mb_substr(trim(str_replace("\0", '', $text('sender'))), 0, 50));

        return $heard === null ? $this->answer(['error' => 'unauthorized'], 401) : $this->answer(['sms' => $heard[0]->value, 'status' => $heard[1]?->value]);
    }

    public function handle(Request $request, string $action): JsonResponse
    {
        $phone = $this->phones()->authenticate($request, $action);
        if (is_string($phone)) {
            return $this->answer(['error' => $phone], $phone === 'clock' ? 409 : 401);
        }
        $id = (int) $phone->id;
        if (in_array($action, ['confirm', 'dismiss', 'automatic'], true) && $this->cardToCard()->settings()->confirm === ConfirmedBy::Application) {
            return $this->answer(['error' => 'application'], 403); // the phone only reports
        }
        $input = self::storable($request->json()->all());
        $validator = Validator::make($input, $this->rules($action));
        if ($validator->fails()) {
            return $this->answer(['error' => 'invalid', 'fields' => $validator->errors()->keys()], 422);
        }
        // Only a sync counts as a word from the phone, because the app sends all earlier deposits before it.
        if ($action === 'sync') {
            // The phone keeps the SMS of a card that was removed, and must not go silent for the other cards.
            $this->phones()->seen($id, array_values(array_intersect($input['cards'], app(Cards::class)->known())));
        }

        return match ($action) {
            'sync' => $this->answer($this->shop()),
            'deposits' => $this->answer(['deposits' => $this->deposits($id, $input['deposits'])]),
            'settle' => $this->answer(['done' => $this->cardToCard()->settle($input['sms_id'], $input['ours'])]),
            'automatic' => $this->automatic($input['on']),
            'leave' => $this->answer(['done' => $this->phones()->revoke($id)]),
            'inbox' => $this->answer($this->cardToCard()->inbox()),
            'confirm' => $this->answer(['done' => $this->cardToCard()->confirmInApp($id, $input['payment'], $input['deposit'] ?? null)]),
            default => $this->answer(['done' => $this->cardToCard()->dismissInApp($id, $input['deposit'])]),
        };
    }

    /**
     * PostgreSQL stores no NUL, and one such text must not keep back the deposits after it.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private static function storable(array $input): array
    {
        array_walk_recursive($input, static function (mixed &$value): void {
            $value = is_string($value) ? str_replace("\0", '', $value) : $value;
        });

        return $input;
    }

    /** @return array<string, mixed> */
    private function rules(string $action): array
    {
        $card = ['required', 'string', Rule::in(app(Cards::class)->known())];

        return match ($action) {
            'sync' => ['cards' => ['present', 'array', 'max:50'], 'cards.*' => ['required', 'string', 'max:255']],
            'deposits' => [
                'deposits' => ['required', 'array', 'max:100'],
                'deposits.*.sms_id' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
                'deposits.*.card' => $card,
                'deposits.*.sender' => ['required', 'string', 'max:50'],
                'deposits.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000000000'],
                'deposits.*.hold' => ['sometimes', 'boolean'],
                'deposits.*.balance_follows' => ['present', 'nullable', 'boolean'],
                'deposits.*.payer_card' => ['nullable', 'string', 'regex:/^[0-9]{4}$/D'],
                'deposits.*.payer_name' => ['nullable', 'string', 'max:100'],
                'deposits.*.received_at' => ['required', 'integer', 'min:1', 'max:'.(now()->getTimestamp() + 300)],
            ],
            'settle' => ['sms_id' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'], 'ours' => ['required', self::yesOrNo()]],
            'automatic' => ['on' => ['required', self::yesOrNo()]],
            'confirm' => ['payment' => ['required', 'integer'], 'deposit' => ['nullable', 'integer']],
            'dismiss' => ['deposit' => ['required', 'integer']],
            default => [],
        };
    }

    /** A real boolean, because the words that PHP takes for one could turn a no into a yes. */
    private static function yesOrNo(): Closure
    {
        return static function (string $field, mixed $value, Closure $fail): void {
            if (! is_bool($value)) {
                $fail('must be true or false');
            }
        };
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $deposits
     * @return list<array{sms_id: string, status: string}>
     */
    private function deposits(int $phone, array $deposits): array
    {
        $settings = $this->cardToCard()->settings();

        return array_map(fn (array $deposit): array => [
            'sms_id' => $deposit['sms_id'],
            'status' => $this->cardToCard()->deposit($settings, $phone, [
                'sms_id' => $deposit['sms_id'],
                'card' => $deposit['card'],
                'sender' => $deposit['sender'],
                'amount' => (int) $deposit['amount'],
                'balance_follows' => $deposit['balance_follows'] === null ? null : (bool) $deposit['balance_follows'],
                'received_at' => (int) $deposit['received_at'],
                'payer_card' => $deposit['payer_card'] ?? null, // an older app doesn't send these two
                'payer_name' => $deposit['payer_name'] ?? null,
            ], (bool) ($deposit['hold'] ?? false))->value,
        ], array_values($deposits));
    }

    private function automatic(bool $on): JsonResponse
    {
        $this->cardToCard()->setAutomatic($on);

        return $this->answer($this->shop());
    }

    /** @return array<string, mixed> */
    private function shop(): array
    {
        $settings = $this->cardToCard()->settings();

        return [
            'shop' => $settings->shop,
            'logo' => $settings->logo,
            'confirm' => $settings->confirm->value,
            'automatic' => $settings->confirm === ConfirmedBy::Phone && $this->cardToCard()->automatic(),
            'phones' => count($this->phones()->all($settings->phoneTimeout)),
            'cards' => array_map(static fn (Card $card): array => ['id' => $card->id, 'number' => $card->masked(), 'holder' => $card->holder, 'bank' => $card->bank], app(Cards::class)->all()),
            'sms_patterns' => $settings->smsPatterns,
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function answer(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data + ['time' => now()->getTimestamp()], $status);
    }

    // Asked for each time, because the router keeps a controller longer than one request.
    private function cardToCard(): CardToCard
    {
        return app(CardToCard::class);
    }

    private function phones(): Phones
    {
        return app(Phones::class);
    }
}
