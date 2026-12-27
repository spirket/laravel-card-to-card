<?php

namespace Negahi\CardToCard\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Negahi\CardToCard\DepositStatus;
use Negahi\CardToCard\Facades\CardToCard;

/** The deposits and the payments in the API of CardToCard::routes(). Each decision is kept with the user's id. */
final class DecisionsController extends ManagerController
{
    public function payments(Request $request): JsonResponse
    {
        $this->authorize($request);

        return $this->json(['payments' => CardToCard::waiting()]);
    }

    public function deposits(Request $request): JsonResponse
    {
        $this->authorize($request);
        $status = (string) $request->string('status');
        if ($status !== '' && DepositStatus::tryFrom($status) === null) {
            return $this->json(['message' => 'no deposit has this status', 'field' => 'status'], 422);
        }

        return $this->json(['deposits' => CardToCard::deposits(DepositStatus::tryFrom($status))]);
    }

    public function confirm(Request $request, int $deposit): Response|JsonResponse
    {
        $this->authorize($request);
        $payment = (string) $request->string('payment');

        return $this->decided(CardToCard::confirm($deposit, $payment === '' ? null : $payment, $this->by($request)));
    }

    public function reject(Request $request, int $deposit): Response|JsonResponse
    {
        $this->authorize($request);
        $reason = mb_substr(trim((string) $request->string('reason')), 0, 500);

        return $this->decided(CardToCard::reject($deposit, $this->by($request), $reason === '' ? null : $reason));
    }

    public function confirmPayment(Request $request, string $payment): Response|JsonResponse
    {
        $this->authorize($request);

        return $this->decided(CardToCard::confirmPayment($payment, $this->by($request)));
    }
}
