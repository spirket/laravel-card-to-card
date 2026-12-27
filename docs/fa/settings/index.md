# تنظیمات Laravel Card to Card

همه‌ی گزینه‌ها، روش خواندن آن‌ها از برنامه‌ی شما و جدول‌های پکیج.

تنظیمات را برنامه‌ی شما می‌دهد، مثلاً از جدولی که مدیر سایت ویرایش می‌کند. پکیج چیزی از `.env` نمی‌خواند. در هر عملیات، پکیج تابع شما را فراخوانی می‌کند و نتیجه‌ی آن را نگه نمی‌دارد. بنابراین هر تغییر بلافاصله اعمال می‌شود، حتی در Octane و workerهای صف:


```go
// bootstrap/app.go
cards := cardtocard.New().SettingsUsing(func(ctx context.Context, config *cardtocard.Config) error {
	shop, err := model.First[models.ShopSettings](ctx)
	if err != nil {
		return err
	}
	config.PayFor = time.Duration(shop.Minutes) * time.Minute
	config.Confirm = cardtocard.ConfirmedBy(shop.Confirm)

	return nil
})
```

```rust
// src/app.rs
providers.add(CardToCardServiceProvider::new().settings_using(|mut config| async move {
    let shop = ShopSettings::query().first_or_fail().await?;
    config.pay_for = Duration::from_secs(60 * shop.minutes).into();
    config.review_above = Some(Money::toman(shop.review_above));

    Ok(config)
}));
```

```php
// app/Providers/AppServiceProvider.php
use Negahi\CardToCard\Facades\CardToCard;

public function boot(): void
{
    CardToCard::settingsUsing(fn () => [
        'minutes' => ShopSettings::current()->minutes,
        'confirm' => ShopSettings::current()->confirm,
    ]);
}
```


## تنظیمات ثابت

هر تنظیمی که تابع شما برنگرداند از تنظیمات ثابت خوانده می‌شود. در PHP، این تنظیمات در `config/card-to-card.php` هستند. برای ساختن این فایل، دستور `php artisan vendor:publish --tag=card-to-card-config` را اجرا کنید. مقدار خالی یعنی آن گزینه تنظیم نشده است. در Go و Rust، این تنظیمات در کد هستند:


```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.PayURL = "https://shop.example/pay/{token}"
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    let cards = config.section_mut::<CardToCardConfig>();
    cards.pay_url = "https://shop.example/pay/{token}".into();
    cards.sms_patterns = vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".into()];
})
```


## همه‌ی گزینه‌ها

نام‌ها در Rust مانند PHP هستند، به جز `pay_for` و `reserve_for`:

| PHP | Go | پیش‌فرض | کاربرد |
| --- | --- | --- | --- |
| `shop` | `Shop` | نام برنامه‌ی لاراول | نام فروشگاه در JSON مشتری و برنامه‌ی گوشی |
| `logo` | `Logo` | ندارد | آدرس یک لوگوی مربع |
| `pay_url` | `PayURL` | ندارد | صفحه‌ای که مشتری در آن پرداخت می‌کند، با `{token}` |
| `confirm` | `Confirm` | `phone` | چه کسی واریز را تایید می‌کند: `phone` یا [`application`](../decide/index.md) |
| `minutes` | `PayFor` | ۱۰ دقیقه | مهلت پرداخت مشتری |
| `reserve_minutes` | `ReserveFor` | ۱۵ دقیقه | مدتی که پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `max_extra` | `MaxExtra` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `review_above` | `ReviewAbove` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند. در PHP به تومان است |
| `check_balance` | `CheckBalance` | `true` | واریزی که موجودی آن با پیامک قبلی سازگار نیست منتظر بماند یا نه |
| `phone_timeout` | `PhoneTimeout` | ۶۰ دقیقه | اگر گوشی اندروید این مدت با سایت تماس نگیرد، درگاه پرداخت جدید نمی‌پذیرد |
| `sms_patterns` | `SMSPatterns` | ندارد | عبارت‌های منظم برای پیامک‌های غیرمعمول، با گروه‌های `amount`، `balance`، `account`، `unit`، `payerCard` و `payerName`. فقط اولی الزامی است |
| `connection` | `Connection` | پیش‌فرض برنامه | اتصال دیتابیس جدول‌ها |
| `tables` | `Tables` | بخش بعد | نام جدول‌ها |

`connection` و `tables` فقط در تنظیمات ثابت قرار می‌گیرند، چون مایگریشن‌ها هم به آن‌ها نیاز دارند. کارت‌ها در تنظیمات نیستند و [در دیتابیس شما](../install/#cards) ذخیره می‌شوند.

## نام و ستون‌های جدول‌ها

نام‌ها را پیش از کپی کردن مایگریشن‌ها تغییر دهید. در PostgreSQL، نام جدول می‌تواند schema هم داشته باشد. این schema باید از قبل وجود داشته باشد:


```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Tables.Payments = "payments.card_payments"
	config.Tables.Deposits = "payments.card_deposits"
})
```

```rust
let cards = config.section_mut::<CardToCardConfig>();
cards.tables.payments = "payments.card_payments".into();
cards.tables.deposits = "payments.card_deposits".into();
```

```php
// config/card-to-card.php
'tables' => [
    'payments' => 'payments.card_payments',
    'deposits' => 'payments.card_deposits',
    'cards' => 'card_to_card_cards',
    'devices' => 'card_to_card_devices',
    'amounts' => 'card_to_card_amounts',
    'options' => 'card_to_card_options',
],
```


در PHP، مایگریشن‌ها این نام‌ها را هنگام اجرا می‌خوانند. در Go و Rust، دستور انتشار آن‌ها را در فایل‌ها می‌نویسد.

جدول‌ها در هر سه زبان یکسان هستند. مبلغ‌ها به ریال هستند. زمان‌هایی که نامشان به `_at` ختم می‌شود بر حسب ثانیه‌ی یونیکس هستند، به جز `created_at` و `updated_at`.

| جدول | ستون‌ها |
| --- | --- |
| `card_to_card_payments` | `id`، `token`، `payment_id` (شناسه‌ی خود شما)، `gateway`، `card`، `cards`، `amount`، `payable`، `callback_url`، `status`، `started_at`، `expires_at`، `reserved_until`، `claimed_at`، `paid_at`، `decided_by`، `created_at`، `updated_at` |
| `card_to_card_deposits` | `id`، `device_id`، `sms_id`، `card`، `sender`، `amount`، `balance_follows`، `payer_card`، `payer_name`، `status`، `card_to_card_payment_id`، `received_at`، `decided_by`، `decided_at`، `reason`، `created_at`، `updated_at` |
| `card_to_card_cards` | `id`، `number`، `holder`، `bank`، `account`، `sheba`، `removed_at`، `created_at`، `updated_at` |
| `card_to_card_devices` | گوشی‌ها: `id`، `name`، `code_hash`، `code_expires_at`، `public_key`، `key_hash`، `heard`، `cards`، `last_seen_at`، `revoked_at`، `created_at`، `updated_at` |
| `card_to_card_amounts` | `id`، `card`، `payable`، `reserved_until`. ایندکس یکتای آن نمی‌گذارد دو پرداخت یک مبلغ داشته باشند |
| `card_to_card_options` | `name`، `value`: چیزی که فروشنده در برنامه‌ی گوشی تغییر می‌دهد |

می‌توانید در مایگریشن‌های خودتان ستون و ایندکس اضافه کنید. این ستون‌ها و ایندکس‌های یکتا را حذف نکنید، چون پکیج به آن‌ها نیاز دارد.

