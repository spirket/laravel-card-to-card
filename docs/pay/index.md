# Take a card to card payment in Laravel

Start and verify a payment as with any other gateway, show it on your own page, and deliver the order once.

Start and verify the payment as with [any other gateway](https://github.com/spirket/laravel-pardakht#taking-a-payment), with `card-to-card` as the gateway:

```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // a new one for each try
	Amount:      pardakht.Toman(250_000),
	CallbackURL: back,
	Gateway:     "card-to-card",
})
if err != nil {
	return web.Fail(err)
}
if err := model.Update(r, &order, db.Values{"payment": payment}); err != nil {
	return web.Fail(err)
}

return pardakht.Redirect(payment)
```

```rust
let payment = laravel_pardakht::start(laravel_pardakht::Order {
    id: Uuid::now_v7().to_string(), // a new one for each try
    amount: Money::toman(250_000),
    callback_url: route!(callback, order.id)?,
    gateway: "card-to-card".to_owned(),
    ..Default::default()
})
.await?;
update!(order { payment: Some(Json(payment.clone())) }).await?;

Ok(redirect(&payment))
```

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

## The customer's page

The payment page is yours, in your own design. One request returns everything that it shows. The `{token}` is the `Token` of the payment that you started:

```http
GET /card-to-card/payments/{token}
```

```json
{
  "token": "kY3v…",
  "status": "pending",
  "amount": 2500000,
  "payable": 2501370,
  "cards": [
    { "id": "1", "number": "XXXXXXXXXXXXXXXX", "holder": "نام صاحب کارت", "bank": "بانک ملی", "account": "", "sheba": "" }
  ],
  "started_at": 1798372800,
  "expires_at": 1798373400,
  "seconds_left": 480,
  "claimed": false,
  "back_url": "https://shop.example/callback?card-to-card=kY3v…",
  "shop": "فروشگاه گلدان",
  "logo": ""
}
```

The amounts are in rials, and the customer must transfer exactly `payable`. The times are Unix seconds. Repeat the request every few seconds, and act on `status`:

| `status` | Meaning |
| --- | --- |
| `pending` | The customer has time to pay |
| `review` | The money arrived, and the deposit waits for the shop's decision |
| `paid` | It is confirmed. Send the customer to `back_url`, where you verify the payment |
| `expired` | The time is over. A late deposit can still confirm it |

When the customer says that they have paid, send `POST /card-to-card/payments/{token}/claim`. It moves the payment to the top of the shop's list. In your own code, use `Payment` and `Claim` in Go, `payment` and `claim` in Rust, or `CardToCard::payment()` and `CardToCard::claim()` in PHP.

An SPA can show the payment in place, with the token from your own API. For a page with its own address, such as the [sample page](../panel/#samples), set `pay_url` in the [configuration](../settings/index.md) to `https://shop.example/pay/{token}`. The payment then redirects there, as with any other gateway.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="The sample payment page, with the amount and two cards" width="280"></p>

## Delivering the order

The customer may close the page before the deposit is confirmed. To deliver the order in that case too, listen to this event:

```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID is the id that you gave to pardakht.Start.
	order, err := model.Query[models.Order]().WhereEq("payment->id", event.PaymentID).First(ctx)
	if err != nil {
		return err
	}
	payment, err := pardakht.Verify(ctx, order.Payment.V, nil)
	if err != nil {
		return err
	}
	// Save the payment, and deliver the order once.
}
```

```rust
// src/listeners/deliver_order.rs
#[listener]
pub async fn deliver_order(event: Event<PaymentConfirmed>) -> laravel::Result<()> {
    // event.payment_id is the id that you gave to laravel_pardakht::start.
    let order = Order::query()
        .filter(Order::payment.path("id").eq(event.payment_id.as_str()))
        .first_or_fail()
        .await?;
    let started = order.payment.as_deref().cloned().unwrap_or_default();
    let payment = verify(&started, None).await?;
    // Save the payment, and deliver the order once.
}
```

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

The package also sends `DepositNeedsReview` when a deposit waits for a person. The listeners run in the request that reported the deposit, so queue any slow work.

If the server stops right after it confirms a payment, the event may never run. In a scheduled task, also verify the orders of the last days that aren't paid yet, with the same code.

