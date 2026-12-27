<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Facades\CardToCard;
use Negahi\CardToCard\WrongCard;

/** The cards in the API of CardToCard::routes(). */
final class CardsController extends ManagerController
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['cards' => $this->shown(CardToCard::cards())]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        try {
            $card = CardToCard::addCard((string) $request->string('number'), ...$this->details($request));
        } catch (WrongCard $wrong) {
            return $this->refused($wrong);
        }

        return $this->json($this->shown([$card])[0], 201);
    }

    public function update(Request $request, string $card): JsonResponse
    {
        $this->authorize($request);
        try {
            abort_unless(CardToCard::changeCard($card, ...$this->details($request)), 404);
        } catch (WrongCard $wrong) {
            return $this->refused($wrong);
        }
        $changed = array_values(array_filter(CardToCard::cards(), static fn (Card $one): bool => $one->id === $card));

        return $this->json($this->shown($changed)[0] ?? abort(404));
    }

    public function destroy(Request $request, string $card): Response
    {
        $this->authorize($request);

        abort_unless(CardToCard::removeCard($card), 404);

        return new Response(status: 204);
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

    /**
     * The cards, each with whether a phone has its SMS: online, away, or none.
     *
     * @param  list<Card>  $cards
     * @return list<array<string, string>>
     */
    private function shown(array $cards): array
    {
        $online = [];
        foreach (CardToCard::phones() as $phone) {
            foreach ($phone->cards as $card) {
                $online[$card] = ($online[$card] ?? false) || $phone->online;
            }
        }

        return array_map(static fn (Card $card): array => $card->toArray() + ['phone' => match ($online[$card->id] ?? null) {
            null => 'none',
            true => 'online',
            false => 'away',
        }], $cards);
    }

    private function refused(WrongCard $wrong): JsonResponse
    {
        return $this->json(['message' => $wrong->getMessage(), 'field' => $wrong->field, 'taken' => $wrong->taken], 422);
    }
}
