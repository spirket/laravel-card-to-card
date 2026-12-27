# گرفتن پرداخت کارت به کارت در لاراول

شروع و بازگشت مثل هر درگاه دیگر است. سفارش را فقط یک بار تحویل دهید.

شروع و بازگشت مثل [هر درگاه دیگر](https://github.com/spirket/laravel-pardakht#take-a-payment) است، با درگاه `card-to-card`:


```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // برای هر تلاش یک id جدید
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
    id: Uuid::now_v7().to_string(), // برای هر تلاش یک id جدید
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
    id: (string) Str::ulid(), // برای هر تلاش یک id جدید
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```


## صفحه‌ی مشتری

صفحه مال خودتان است، با طراحی خودتان. یک آدرس همه‌ی چیزی را که نشان می‌دهید می‌دهد، با توکن پرداخت که همان `Token` پرداختی است که شروع کردید:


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


مبلغ‌ها به ریال هستند و مشتری باید دقیقاً `payable` را واریز کند. زمان‌ها ثانیه‌ی یونیکس هستند. هر چند ثانیه دوباره بپرسید و بر اساس `status` عمل کنید:

| `status` | معنی‌اش |
| --- | --- |
| `pending` | مشتری هنوز وقت دارد |
| `review` | پول آمده و منتظر تصمیم فروشگاه است |
| `paid` | تأیید شده است. مشتری را به `back_url` بفرستید تا آنجا پرداخت را verify کنید |
| `expired` | مهلت تمام شده است. واریزی که دیر برسد باز هم می‌تواند آن را پرداخت کند |

درخواست `POST /card-to-card/payments/{token}/claim` یعنی مشتری می‌گوید واریز کرده است، و پرداخت بالای فهرست فروشگاه می‌آید. در کد خودتان همین‌ها `Payment` و `Claim` در Go، `payment` و `claim` در Rust، و `CardToCard::payment()` و `CardToCard::claim()` در PHP هستند.

در SPA همین را در همان صفحه نشان دهید، با توکنی که از API خودتان می‌آید. برای صفحه‌ای با آدرس جدا، مثل [صفحه‌ی نمونه](../panel/#samples)، در [تنظیمات](../settings/index.md) مقدار `pay_url` را `https://shop.example/pay/{token}` بگذارید. پرداخت مثل هر درگاه دیگر به آنجا می‌رود.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="صفحه‌ی پرداخت نمونه با مبلغ و دو کارت" width="280"></p>

## تحویل سفارش

مشتری ممکن است قبل از تأیید واریز صفحه را ببندد. پس سفارش را در این رویداد هم تحویل دهید:


```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID همان id است که به pardakht.Start دادید.
	order, err := model.Query[models.Order]().WhereEq("payment->id", event.PaymentID).First(ctx)
	if err != nil {
		return err
	}
	payment, err := pardakht.Verify(ctx, order.Payment.V, nil)
	if err != nil {
		return err
	}
	// پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
}
```

```rust
// src/listeners/deliver_order.rs
#[listener]
pub async fn deliver_order(event: Event<PaymentConfirmed>) -> laravel::Result<()> {
    // event.payment_id همان id است که به laravel_pardakht::start دادید.
    let order = Order::query()
        .filter(Order::payment.path("id").eq(event.payment_id.as_str()))
        .first_or_fail()
        .await?;
    let started = order.payment.as_deref().cloned().unwrap_or_default();
    let payment = verify(&started, None).await?;
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
}
```

```php
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Payment;

Event::listen(function (PaymentConfirmed $event) {
    // $event->paymentId همان id است که به Pardakht::start دادید.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
});
```


رویداد `DepositNeedsReview` خبر می‌دهد که واریزی منتظر تصمیم یک نفر است. این رویدادها در همان درخواستی اجرا می‌شوند که واریز را آورده، پس کارهای طولانی را به صف بفرستید.

