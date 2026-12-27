# تأیید واریز در برنامه‌ی خودتان

گوشی فقط خبر می‌دهد و پنل شما تصمیم می‌گیرد، با دسترسی‌های خودتان و ثبت هر تصمیم.

به‌طور پیش‌فرض، واریزی که دقیقاً مبلغ یک پرداخت را دارد با خبر گوشی تأیید می‌شود. اگر تصمیم باید در پنل خودتان و با دسترسی‌های خودتان گرفته شود، در [تنظیمات](../settings/index.md) مقدار `confirm` را `application` بگذارید:


```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Confirm = cardtocard.ByApplication
})
```

```rust
config.section_mut::<CardToCardConfig>().confirm = ConfirmedBy::Application;
```

```php
// config/card-to-card.php
'confirm' => 'application',
```


از آن به بعد برنامه‌ی گوشی فقط خبر می‌دهد. دکمه‌ی تأیید ندارد و سایت تأیید گوشی را نمی‌پذیرد. تا برنامه‌ی شما تصمیم نگیرد چیزی پرداخت‌شده نیست:

1. واریزی می‌آید که مبلغ یک پرداخت را دارد و پکیج رویداد `DepositMatched` را می‌فرستد. صفحه‌ی مشتری `review` را نشان می‌دهد.
2. برنامه‌ی شما به کسی که اجازه‌ی تصمیم دارد خبر می‌دهد.
3. او تأیید یا رد می‌کند. وقتی تأیید شود، پکیج `PaymentConfirmed` را می‌فرستد.


```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit حرف پیامک است و event.PaymentID همان id شماست.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// در پنل شما، پشت دسترسی خودتان:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "در صورت‌حساب بانک نبود"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit حرف پیامک است و event.payment_id همان id شماست.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// در پنل شما، پشت دسترسی خودتان:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("در صورت‌حساب بانک نبود".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit حرف پیامک است و $event->paymentId همان id شماست.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// در پنل شما، پشت دسترسی خودتان:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: 'در صورت‌حساب بانک نبود');
```


اگر قبلاً کسی تصمیم گرفته باشد، جواب false است. [API](../panel/#api) و صفحه‌ی نمونه‌ی واریزها هم همین کار را می‌کنند، با id کاربری که وارد شده است.

واریزی که مبلغش با هیچ پرداختی نمی‌خواند `DepositNeedsReview` را می‌فرستد. آن را با id پرداختش تأیید کنید: `PaymentID` در Go، `payment_id` در Rust و ورودی دوم در PHP. پرداختی که هیچ پیامکی ندارد، مثل انتقال با شبا، با `ConfirmPayment`، `confirm_payment` یا `CardToCard::confirmPayment()` تأیید می‌شود.

در این حالت `review_above`، `check_balance` و کلید داخل برنامه‌ی گوشی اثری ندارند، چون برنامه‌ی شما درباره‌ی هر واریز تصمیم می‌گیرد.

## اطلاعات هر واریز

هر رویداد همه‌ی اطلاعات واریز را دارد، و API و تابع‌ها هم همین‌طور. چیزی که پیامک بانک نمی‌گوید `null` است، و هیچ‌وقت حذف یا حدس زده نمی‌شود:


```json
{
  "id": 3,
  "status": "review",
  "card": "1",
  "sender": "+985000",
  "amount": 2501370,
  "received_at": 1798372950,
  "payer_card": "4821",
  "payer_name": null,
  "balance_follows": true,
  "payment": "A-7",
  "decided_by": null,
  "decided_at": null,
  "reason": null
}
```


| فیلد | چیست |
| --- | --- |
| `amount` | مبلغ دقیقی که آمده، به ریال |
| `received_at` | زمان پیامک، به ثانیه‌ی یونیکس |
| `payer_card` | چهار رقم آخر کارت واریزکننده |
| `payer_name` | اسم واریزکننده |
| `balance_follows` | موجودی با پیامک قبلی می‌خواند یا نه. `false` شاید پیامک جعلی باشد و `null` یعنی نمی‌شود فهمید |
| `payment` | همان id شما برای پرداختی که این مبلغ را دارد، یا با این واریز پرداخت شده |
| `status` | وقتی منتظر است `review` یا `unmatched`، با پرداخت یا بدون آن. `matched` پرداخت را کامل کرده، و `rejected` و `dismissed` برای هیچ پرداختی نبوده‌اند. `held` برای کارتی است که [چند فروشگاه](../connect/index.md) دارند |

`payer_card` و `payer_name` به آخرین نسخه‌ی برنامه‌ی گوشی نیاز دارند.

## ثبت تصمیم‌ها

هر تصمیم در دیتابیس شما می‌ماند: `decided_by`، `decided_at` و `reason` در واریز، و `decided_by` در پرداخت. تصمیمی که در برنامه‌ی گوشی گرفته شود گوشی را دارد، مثل `phone:3`. اگر گزارش خودتان را دارید، `PaymentConfirmed` هم `by`، `byHand` و واریز را دارد، که اگر پیامکی در کار نبوده `null` است.

