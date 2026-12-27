<?php

namespace Negahi\CardToCard;

use Negahi\Pardakht\Callback;
use Negahi\Pardakht\Contracts\ChecksEligibility;
use Negahi\Pardakht\Eligibility;
use Negahi\Pardakht\Gateways\Driver;
use Negahi\Pardakht\Info;
use Negahi\Pardakht\Kind;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order;
use Negahi\Pardakht\Payment;

/** Card to card as a gateway of laravel-pardakht. */
final class Gateway extends Driver implements ChecksEligibility
{
    public const REQUIRED = ['enabled'];

    public function info(): Info
    {
        return new Info($this->name, 'کارت به کارت', Kind::Bank, toman: true);
    }

    /** Leaves the gateway out of a checkout page while no phone is connected. */
    public function eligible(Money $amount): Eligibility
    {
        return new Eligibility($this->cardToCard()->ready());
    }

    public function start(Order $order, Payment $payment): void
    {
        $settings = $this->cardToCard()->settings();
        $row = $this->cardToCard()->reserve($settings, $order->id, $this->name, $order->amount->rials, $order->callbackUrl);
        $payment->token = $row->token;
        $payment->meta = ['payable' => (string) $row->payable, 'expires_at' => (string) $row->expires_at];
        // An application that shows the payment in place has no page for it.
        $payment->redirectUrl = str_replace('{token}', $row->token, $settings->payUrl);
    }

    public function verify(Payment $payment, ?Callback $callback): void
    {
        $token = $callback?->get('card-to-card') ?? '';
        if ($token !== '') {
            self::same($token, $payment->token, 'token');
        }
        $this->cardToCard()->check($payment);
    }

    private function cardToCard(): CardToCard
    {
        return app(CardToCard::class);
    }
}
