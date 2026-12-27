<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\CardToCard;
use Negahi\CardToCard\Phones;

/** What the app asks. Every answer has the server's time, by which the app corrects its own. */
final class PhoneController
{
    public function pair(Request $request): JsonResponse
    {
        $id = $this->phones()->pair((string) $request->string('code'), (string) $request->string('public_key'));

        return $id === null ? $this->answer(['error' => 'code'], 422) : $this->answer(['device' => $id] + $this->shop());
    }

    public function handle(Request $request, string $action): JsonResponse
    {
        $phone = $this->phones()->authenticate($request, $action);
        if (is_string($phone)) {
            return $this->answer(['error' => $phone], $phone === 'clock' ? 409 : 401);
        }
        $id = (int) $phone->id;
        $input = $request->json()->all();
        $validator = Validator::make($input, $this->rules($action));
        if ($validator->fails()) {
            return $this->answer(['error' => 'invalid', 'fields' => $validator->errors()->keys()], 422);
        }
        // Only a sync counts as a word from the phone, because the app sends all earlier deposits before it.
        if ($action === 'sync') {
            $this->phones()->seen($id, array_values($input['cards']));
        }

        return match ($action) {
            'sync' => $this->answer($this->shop()),
            'deposits' => $this->answer(['deposits' => $this->deposits($id, $input['deposits'])]),
            'inbox' => $this->answer($this->cardToCard()->inbox()),
            'confirm' => $this->answer(['done' => $this->cardToCard()->confirm($input['payment'], $input['deposit'] ?? null)]),
            default => $this->answer(['done' => $this->cardToCard()->dismiss($input['deposit'])]),
        };
    }

    /** @return array<string, mixed> */
    private function rules(string $action): array
    {
        $card = ['required', 'string', Rule::in(array_keys($this->cardToCard()->settings->cards))];

        return match ($action) {
            'sync' => ['cards' => ['present', 'array', 'max:50'], 'cards.*' => $card],
            'deposits' => [
                'deposits' => ['required', 'array', 'max:100'],
                'deposits.*.sms_id' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/'],
                'deposits.*.card' => $card,
                'deposits.*.sender' => ['required', 'string', 'max:50'],
                'deposits.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000000000'],
                'deposits.*.balance_follows' => ['present', 'nullable', 'boolean'],
                'deposits.*.received_at' => ['required', 'integer', 'min:1', 'max:'.(now()->getTimestamp() + 300)],
            ],
            'confirm' => ['payment' => ['required', 'integer'], 'deposit' => ['nullable', 'integer']],
            'dismiss' => ['deposit' => ['required', 'integer']],
            default => [],
        };
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $deposits
     * @return list<array{sms_id: string, status: string}>
     */
    private function deposits(int $phone, array $deposits): array
    {
        return array_map(fn (array $deposit): array => [
            'sms_id' => $deposit['sms_id'],
            'status' => $this->cardToCard()->deposit($phone, [
                'sms_id' => $deposit['sms_id'],
                'card' => $deposit['card'],
                'sender' => $deposit['sender'],
                'amount' => (int) $deposit['amount'],
                'balance_follows' => $deposit['balance_follows'] === null ? null : (bool) $deposit['balance_follows'],
                'received_at' => (int) $deposit['received_at'],
            ])->value,
        ], array_values($deposits));
    }

    /** @return array<string, mixed> */
    private function shop(): array
    {
        $settings = $this->cardToCard()->settings;

        return [
            'shop' => $settings->shop,
            'cards' => array_values(array_map(static fn (Card $card): array => ['id' => $card->id, 'number' => $card->masked(), 'holder' => $card->holder, 'bank' => $card->bank], $settings->cards)),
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
