<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the controllers of CardToCard::routes() share. */
abstract class ManagerController
{
    /** A second guard, for a site that forgot its own middleware. It can't know which users are managers. */
    protected function authorize(Request $request): void
    {
        abort_if($request->user() === null, 403);
    }

    /** @param  array<string, mixed>  $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store']);
    }
}
