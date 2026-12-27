<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Negahi\CardToCard\Card;
use Negahi\CardToCard\Cards;
use Negahi\CardToCard\CardToCard;
use Negahi\CardToCard\Settings;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The page where the customer sees the card and the amount, and waits for the bank's SMS. */
final class PageController
{
    public function show(string $token): Response
    {
        $payment = $this->find($token);
        $settings = $this->cardToCard()->settings;
        // A card that was removed after the payment started isn't shown.
        $cards = array_values(array_filter(app(Cards::class)->all(), static fn (Card $card): bool => in_array($card->id, CardToCard::cardsOf($payment), true)));
        if ($cards === []) {
            abort(404);
        }

        return new Response(view('card-to-card::pay', [
            'cards' => $cards,
            'shop' => $settings->shop,
            'logo' => $settings->logo,
            'rials' => (int) $payment->payable,
            'same' => self::same((int) $payment->amount, (int) $payment->payable),
            'state' => $this->state($payment),
            'total' => (int) $payment->expires_at - (int) $payment->started_at,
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

    /** The page's own fonts, with only the letters that it needs. */
    public function font(string $font): BinaryFileResponse
    {
        return new BinaryFileResponse(Settings::RESOURCES."/fonts/$font.woff2", 200, [
            'Content-Type' => 'font/woff2',
            'Cache-Control' => 'public, max-age=31536000, immutable',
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

    /** The start of the written amount that is the same as the order's. The digits after it make the payment known. */
    private static function same(int $amount, int $payable): string
    {
        $ordered = number_format($amount);
        $written = number_format($payable);
        if (strlen($ordered) !== strlen($written)) {
            return '';
        }

        return substr($written, 0, strspn($ordered ^ $written, "\0"));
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
