# Take a card to card payment in Laravel

Start and verify as with any other gateway, and deliver the order once.

Start and verify as with [any other gateway](https://github.com/spirket/laravel-pardakht#take-a-payment), with the gateway `card-to-card`:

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

The page is your own, in your own design. One address gives all that it shows, by the payment's token, which is `Token` of the payment that you started:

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
    { "id": "1", "number": "6037991234567893", "holder": "سارا احمدی", "bank": "بانک ملی", "account": "", "sheba": "" }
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

The amounts are in rials, and the customer must transfer `payable` exactly. The times are Unix seconds. Ask again every few seconds, and follow the `status`:

| `status` | What it means |
| --- | --- |
| `pending` | The customer has time to pay |
| `review` | The money came, and waits for the shop's decision |
| `paid` | It is confirmed. Send the customer to `back_url`, where you verify the payment |
| `expired` | The time is over. A deposit that comes late can still pay it |

`POST /card-to-card/payments/{token}/claim` notes that the customer says they paid, which brings the payment to the top of the shop's list. In your own code, the same is `Payment` and `Claim` in Go, `payment` and `claim` in Rust, and `CardToCard::payment()` and `CardToCard::claim()` in PHP.

An SPA shows this in place, with the token from your own API. For a page with its own address, such as the [sample page](../panel/#samples), set `pay_url` in the [settings](../settings/index.md) to `https://shop.example/pay/{token}`. The payment then redirects there, as with any other gateway.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="The sample payment page, with the amount and two cards" width="280"></p>

## Deliver the order

The customer may close the page before the deposit is confirmed, so deliver the order in this event too:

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

`DepositNeedsReview` tells you that a deposit waits for a person. A listener runs in the request that brought the deposit, so queue what takes long.

