<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What the controllers of CardToCard::routes() share. */
abstract class ManagerController
{
    /** A second guard, for a site that forgot its own middleware. It can't know which users are managers. */
    protected function authorize(Request $request): void
    {
        abort_if($request->user() === null, 403);
    }

    /** Who decided, to keep with the deposit. */
    protected function by(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    /** @param  array<string, mixed>  $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }

    /** Answers to a decision, which somebody else may have made before. */
    protected function decided(bool $done): Response|JsonResponse
    {
        return $done ? new Response(status: 204) : $this->json(['message' => 'It was already decided, or there is no such one.'], 409);
    }
}
