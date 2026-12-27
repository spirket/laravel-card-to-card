<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Negahi\CardToCard\Facades\CardToCard;

/** The phones in the API of CardToCard::routes(). */
final class PhonesController extends ManagerController
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['phones' => CardToCard::phones()]);
    }

    /** Only the answer to a POST has the code, so that no browser or proxy keeps it. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        $name = mb_substr(trim((string) $request->string('name')), 0, 50);

        return $this->json(CardToCard::pair($name === '' ? 'Phone' : $name)->toArray(), 201);
    }

    /** Answers with the key, as store() does with the code. */
    public function storeIPhone(Request $request): JsonResponse
    {
        $this->authorize($request);
        $name = mb_substr(trim((string) $request->string('name')), 0, 50);
        $key = CardToCard::pairIPhone((string) $request->string('card'), $name === '' ? 'iPhone' : $name);

        return $key === null ? $this->json(['message' => 'no card has this id', 'field' => 'card'], 422) : $this->json($key->toArray(), 201);
    }

    public function show(Request $request, int $phone): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['connected' => CardToCard::connected($phone)]);
    }

    public function destroy(Request $request, int $phone): Response
    {
        $this->authorize($request);

        abort_unless(CardToCard::revoke($phone), 404);

        return new Response(status: 204);
    }
}
