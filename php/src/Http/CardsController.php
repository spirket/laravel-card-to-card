<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Cards;
use Negahi\CardToCard\Phones;
use Negahi\CardToCard\Settings;
use Negahi\CardToCard\WrongCard;

/** The page where the manager adds cards and removes them. The site adds its routes with Cards::routes(). */
final class CardsController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->authorize($request);
        $settings = app(Settings::class);
        $phones = $this->phones();
        $cards = array_map(static fn (Card $card): array => self::shown($card, $phones), app(Cards::class)->all());

        return $request->expectsJson() ? $this->json(['cards' => $cards])
            : response()->view('card-to-card::cards', ['cards' => $cards, 'shop' => $settings->shop, 'logo' => $settings->logo])
                ->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'X-Frame-Options' => 'DENY']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        try {
            $card = app(Cards::class)->add((string) $request->string('number'), ...$this->details($request));
        } catch (WrongCard $wrong) {
            return $this->refused($wrong);
        }

        return $this->json(self::shown($card, $this->phones()), 201);
    }

    public function update(Request $request, string $card): JsonResponse
    {
        $this->authorize($request);
        try {
            return $this->json(['done' => app(Cards::class)->change($card, ...$this->details($request))]);
        } catch (WrongCard $wrong) {
            return $this->refused($wrong);
        }
    }

    public function destroy(Request $request, string $card): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['done' => app(Cards::class)->remove($card)]);
    }

    /** @return array{holder: string, bank: string, account: string, sheba: string} */
    private function details(Request $request): array
    {
        return [
            'holder' => (string) $request->string('holder'),
            'bank' => (string) $request->string('bank'),
            'account' => (string) $request->string('account'),
            'sheba' => (string) $request->string('sheba'),
        ];
    }

    /** @return array<string, bool> the ids of the cards that a phone has, with whether one of them is connected now */
    private function phones(): array
    {
        $since = now()->getTimestamp() - app(Settings::class)->phoneTimeout;
        $cards = [];
        foreach (app(Phones::class)->all() as $phone) {
            foreach ((array) json_decode($phone->cards, true) as $card) {
                $cards[$card] = ($cards[$card] ?? false) || $phone->last_seen_at >= $since;
            }
        }

        return $cards;
    }

    /**
     * @param  array<string, bool>  $phones
     * @return array<string, mixed>
     */
    private static function shown(Card $card, array $phones): array
    {
        return [
            'id' => $card->id,
            'number' => $card->number,
            'holder' => $card->holder,
            'bank' => $card->bank,
            'account' => $card->account,
            'sheba' => $card->sheba,
            'changeable' => Cards::changeable($card),
            'phone' => match ($phones[$card->id] ?? null) {
                null => 'none',
                true => 'online',
                false => 'away',
            },
        ];
    }

    private function refused(WrongCard $wrong): JsonResponse
    {
        return $this->json(['field' => $wrong->field, 'taken' => $wrong->taken], 422);
    }

    /** A second guard, for a site that forgot its own middleware. It can't know which users are managers. */
    private function authorize(Request $request): void
    {
        abort_if($request->user() === null, 403);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
