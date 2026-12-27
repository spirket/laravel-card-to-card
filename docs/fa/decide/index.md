# تایید واریز در برنامه‌ی خودتان

گوشی فقط واریزها را گزارش می‌کند و تایید در پنل شما، با دسترسی‌های خودتان و ثبت هر تصمیم، انجام می‌شود.

به‌طور پیش‌فرض، واریزی که مبلغ آن دقیقاً برابر یک پرداخت است با گزارش گوشی تایید می‌شود. برای اینکه تصمیم در پنل خودتان و با دسترسی‌های خودتان گرفته شود، در [تنظیمات](../settings/index.md) مقدار `confirm` را `application` بگذارید:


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


در این حالت، برنامه‌ی گوشی فقط واریزها را گزارش می‌کند. دکمه‌ی تایید ندارد و سایت هم تایید گوشی را نمی‌پذیرد. پرداخت فقط بعد از تصمیم برنامه‌ی شما انجام‌شده حساب می‌شود:

1. واریزی با مبلغ یک پرداخت می‌رسد و پکیج ایونت `DepositMatched` را ارسال می‌کند. صفحه‌ی مشتری `review` را نشان می‌دهد.
2. برنامه‌ی شما به کسی که اجازه‌ی تصمیم دارد خبر می‌دهد.
3. آن شخص واریز را تایید یا رد می‌کند. پس از تایید، پکیج `PaymentConfirmed` را ارسال می‌کند.


```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit اطلاعات پیامک را دارد و event.PaymentID شناسه‌ی خود شماست.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// در پنل شما، پشت بررسی دسترسی خودتان:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "در صورت‌حساب بانک نبود"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit اطلاعات پیامک را دارد و event.payment_id شناسه‌ی خود شماست.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// در پنل شما، پشت بررسی دسترسی خودتان:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("در صورت‌حساب بانک نبود".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit اطلاعات پیامک را دارد و $event->paymentId شناسه‌ی خود شماست.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// در پنل شما، پشت بررسی دسترسی خودتان:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: 'در صورت‌حساب بانک نبود');
```


اگر قبلاً درباره‌ی واریز تصمیم گرفته شده باشد، این تابع‌ها `false` برمی‌گردانند. [API](../panel/#api) و صفحه‌ی نمونه‌ی واریزها هم همین کار را انجام می‌دهند و شناسه‌ی کاربر واردشده را ذخیره می‌کنند.

- **واریزی که با هیچ پرداختی مطابقت ندارد** ایونت `DepositNeedsReview` را ارسال می‌کند. آن را با شناسه‌ی پرداختش تایید کنید: `PaymentID` در Go، ‏`payment_id` در Rust و آرگومان دوم در PHP.
- **پرداختی که پیامک ندارد،** مانند انتقال با شبا، با `ConfirmPayment` در Go، ‏`confirm_payment` در Rust یا `CardToCard::confirmPayment()` در PHP تایید می‌شود.

در این حالت، `review_above`، `check_balance` و کلید داخل برنامه‌ی گوشی اثری ندارند، چون برنامه‌ی شما درباره‌ی هر واریز تصمیم می‌گیرد.

## فیلدهای واریز

همه‌ی اطلاعات واریز در هر ایونت وجود دارد. API و تابع‌ها هم همین اطلاعات را برمی‌گردانند. مقداری که در پیامک بانک نباشد `null` است و هیچ‌وقت حذف یا حدس زده نمی‌شود:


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


| فیلد | توضیح |
| --- | --- |
| `amount` | مبلغ دقیق واریز، به ریال |
| `received_at` | زمان پیامک، بر حسب ثانیه‌ی یونیکس |
| `payer_card` | چهار رقم آخر کارت واریزکننده |
| `payer_name` | نام واریزکننده |
| `balance_follows` | موجودی با پیامک قبلی سازگار است یا نه. `false` یعنی پیامک شاید جعلی باشد و `null` یعنی قابل تشخیص نیست |
| `payment` | شناسه‌ی خود شما برای پرداختی که این مبلغ را دارد یا با این واریز پرداخت شده است |
| `status` | `review` منتظر تصمیم است و پرداخت دارد. `unmatched` منتظر تصمیم است و پرداخت ندارد. `matched` پرداخت را تایید کرده است. `rejected` و `dismissed` برای هیچ پرداختی نبوده‌اند. `held` برای کارتی است که [چند فروشگاه](../connect/index.md) دارند |

`payer_card` و `payer_name` به آخرین نسخه‌ی برنامه‌ی گوشی نیاز دارند.

## ثبت تصمیم‌ها

پکیج هر تصمیم را در دیتابیس شما ذخیره می‌کند. واریز فیلدهای `decided_by`، `decided_at` و `reason` را دارد و پرداخت فیلد `decided_by` را. اگر تصمیم در برنامه‌ی گوشی گرفته شده باشد، `decided_by` همان گوشی است، مانند `phone:3`.

اگر گزارش جداگانه‌ای نگه می‌دارید، ایونت `PaymentConfirmed` هم `by`، `byHand` و واریز را دارد. اگر پیامکی وجود نداشته باشد، واریز `null` است.

