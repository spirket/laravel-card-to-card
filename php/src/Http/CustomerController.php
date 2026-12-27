<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Negahi\CardToCard\Facades\CardToCard;

/** What the customer's page asks, in CardToCard::paymentRoutes(). */
final class CustomerController
{
    public function show(string $token): JsonResponse
    {
        return new JsonResponse(CardToCard::payment($token) ?? abort(404), 200, ['Cache-Control' => 'no-store']);
    }

    public function claim(string $token): JsonResponse
    {
        CardToCard::claim($token);

        return $this->show($token);
    }
}
