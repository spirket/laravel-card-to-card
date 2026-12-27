# Take a card to card payment in Laravel

Start and verify as with any other gateway, and deliver the order once.

Start and verify as with [any other gateway](https://github.com/spirket/laravel-pardakht#take-a-payment), with `gateway: 'card-to-card'`:

```php
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order as PaymentOrder;

$payment = Pardakht::start(new PaymentOrder(
    id: (string) Str::ulid(), // a new one for each try
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```

The customer sees the exact amount and the cards, each with a copy button, and the time that is left:

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="The payment page, with the amount and two cards" width="280"></p>

## Deliver the order

The customer may close the page before the deposit is confirmed, so deliver the order in this event too:

```php
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Payment;

Event::listen(function (PaymentConfirmed $event) {
    // $event->paymentId is the id that you gave to Pardakht::start.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // Save the payment, and deliver the order once.
});
```

`DepositNeedsReview` tells you that a deposit waits in the app for a person.

