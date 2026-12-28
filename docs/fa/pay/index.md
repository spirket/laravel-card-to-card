# دریافت پرداخت کارت به کارت در لاراول

پرداخت را مانند هر درگاه دیگر شروع و تایید کنید، در صفحه‌ی خودتان نشان دهید و سفارش را یک بار تحویل دهید.

پرداخت را مانند [هر درگاه دیگر](https://github.com/spirket/laravel-pardakht/blob/main/README.fa.md#pay-fa) شروع و تایید کنید، با درگاه `card-to-card`:


```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // برای هر تلاش یک شناسه‌ی جدید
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
    id: Uuid::now_v7().to_string(), // برای هر تلاش یک شناسه‌ی جدید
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
    id: (string) Str::ulid(), // برای هر تلاش یک شناسه‌ی جدید
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```


## صفحه‌ی مشتری

صفحه‌ی پرداخت با طراحی خود شماست. یک درخواست هر چیزی را که صفحه نشان می‌دهد برمی‌گرداند. مقدار `{token}` همان `Token` پرداختی است که شروع کرده‌اید:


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


مبلغ‌ها به ریال هستند و مشتری باید دقیقاً `payable` را واریز کند. زمان‌ها بر حسب ثانیه‌ی یونیکس هستند. درخواست را هر چند ثانیه تکرار کنید و بر اساس `status` عمل کنید:

| `status` | معنی |
| --- | --- |
| `pending` | مشتری هنوز مهلت پرداخت دارد |
| `review` | پول واریز شده و منتظر تصمیم فروشگاه است |
| `paid` | تایید شده است. مشتری را به `back_url` بفرستید تا پرداخت را در آن‌جا تایید کنید |
| `expired` | مهلت تمام شده است. واریزی که دیر برسد همچنان می‌تواند آن را تایید کند |

وقتی مشتری می‌گوید واریز کرده است، درخواست `POST /card-to-card/payments/{token}/claim` را بفرستید. این کار پرداخت را به بالای فهرست فروشگاه می‌برد. در کد خودتان از `Payment` و `Claim` در Go، ‏`payment` و `claim` در Rust یا `CardToCard::payment()` و `CardToCard::claim()` در PHP استفاده کنید.

در SPA می‌توانید پرداخت را در همان صفحه نشان دهید، با توکنی که از API خودتان می‌آید. برای صفحه‌ای با آدرس جدا، مانند [صفحه‌ی نمونه](../panel/#samples)، مقدار `pay_url` را در [تنظیمات](../settings/index.md) برابر `https://shop.example/pay/{token}` قرار دهید. در این حالت، مشتری مانند هر درگاه دیگر به آن آدرس منتقل می‌شود.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/pay-page.webp" alt="صفحه‌ی پرداخت نمونه با مبلغ و دو کارت" width="280"></p>

## تحویل سفارش

مشتری ممکن است پیش از تایید واریز صفحه را ببندد. برای اینکه سفارش در این حالت هم تحویل داده شود، به این ایونت گوش دهید:


```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID همان شناسه است که به pardakht.Start دادید.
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
    // event.payment_id همان شناسه است که به laravel_pardakht::start دادید.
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
    // $event->paymentId همان شناسه است که به Pardakht::start دادید.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // پرداخت را ذخیره کنید و سفارش را یک بار تحویل دهید.
});
```


وقتی واریزی منتظر تصمیم یک نفر باشد، پکیج ایونت `DepositNeedsReview` را هم ارسال می‌کند. این ایونت‌ها در همان درخواستی اجرا می‌شوند که واریز را گزارش کرده است، بنابراین کارهای طولانی را به صف بفرستید.

اگر سرور درست پس از تایید پرداخت از کار بیفتد، این ایونت شاید هیچ‌وقت اجرا نشود. در یک کار زمان‌بندی‌شده، سفارش‌های پرداخت‌نشده‌ی چند روز اخیر را هم با همین کد verify کنید.

