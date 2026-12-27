<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Negahi\CardToCard\CardToCard;
use stdClass;

/** The page where the customer sees the card and the amount, and waits for the bank's SMS. */
final class PageController
{
    public function show(string $token): Response
    {
        $payment = $this->find($token);
        $card = $this->cardToCard()->settings->cards[$payment->card] ?? abort(404);

        return new Response(view('card-to-card::pay', [
            'card' => $card,
            'shop' => $this->cardToCard()->settings->shop,
            'rials' => (int) $payment->payable,
            'state' => $this->state($payment),
            'back' => $this->back($payment),
            'statusUrl' => route('card-to-card.status', $token),
            'claimUrl' => route('card-to-card.claim', $token),
        ]), 200, [
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
        ]);
    }

    public function status(string $token): JsonResponse
    {
        return new JsonResponse($this->state($this->find($token)), 200, ['Cache-Control' => 'no-store']);
    }

    public function claim(string $token): JsonResponse
    {
        $this->cardToCard()->claim($token);

        return $this->status($token);
    }

    private function find(string $token): stdClass
    {
        return $this->cardToCard()->payment($token) ?? abort(404);
    }

    /** @return array{paid: bool, claimed: bool, seconds_left: int} */
    private function state(stdClass $payment): array
    {
        return [
            'paid' => $payment->status === 'paid',
            'claimed' => $payment->claimed_at !== null,
            'seconds_left' => max(0, (int) $payment->expires_at - now()->getTimestamp()),
        ];
    }

    /** The shop's own address, with the token by which verify() knows the payment. */
    private function back(stdClass $payment): string
    {
        $url = Str::before($payment->callback_url, '#');
        $fragment = Str::after($payment->callback_url, $url);

        return $url.(str_contains($url, '?') ? '&' : '?').'card-to-card='.$payment->token.$fragment;
    }

    // Asked for each time, because the router keeps a controller longer than one request.
    private function cardToCard(): CardToCard
    {
        return app(CardToCard::class);
    }
}
