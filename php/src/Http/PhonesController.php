<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Negahi\CardToCard\CardToCard;
use Negahi\CardToCard\Phones;
use stdClass;

/** The page where the manager connects a phone or cuts one off. The site adds its routes with Phones::routes(). */
final class PhonesController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->authorize($request);
        $settings = app(CardToCard::class)->settings;
        $since = now()->getTimestamp() - $settings->phoneTimeout;
        $phones = app(Phones::class)->all()->map(static fn (stdClass $phone): array => [
            'id' => (int) $phone->id,
            'name' => $phone->name,
            'last_seen_at' => (int) $phone->last_seen_at,
            'online' => $phone->last_seen_at >= $since,
        ])->values()->all();

        return $request->expectsJson() ? $this->json(['phones' => $phones])
            : response()->view('card-to-card::phones', ['phones' => $phones, 'shop' => $settings->shop, 'logo' => $settings->logo, 'appUrl' => $settings->appUrl])
                ->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'X-Frame-Options' => 'DENY']);
    }

    /** Only the answer to a POST has the code, so that no browser or proxy keeps it. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize($request);
        $name = mb_substr(trim((string) $request->string('name')), 0, 50);

        return $this->json(app(Phones::class)->link($name === '' ? 'Phone' : $name)->toArray(), 201);
    }

    public function show(Request $request, int $phone): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['connected' => app(Phones::class)->connected($phone)]);
    }

    public function destroy(Request $request, int $phone): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['done' => app(Phones::class)->revoke($phone)]);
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
