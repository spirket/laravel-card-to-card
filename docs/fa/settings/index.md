# تنظیمات Laravel Card to Card

همه‌ی تنظیمات، روش دادن آن‌ها از برنامه‌ی شما، و جدول‌ها.

تنظیمات را برنامه‌ی شما می‌دهد، مثلاً از جدولی که مدیر ویرایش می‌کند. هیچ چیزی از `.env` خوانده نمی‌شود. پکیج در هر عملیات تابع شما را صدا می‌زند و چیزی از آن را نگه نمی‌دارد، پس هر تغییری همان لحظه اثر دارد، در Octane و queue workerها هم:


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


هر چه این تابع ندهد از تنظیمات ثابت می‌آید. در PHP این‌ها در `config/card-to-card.php` هستند که دستور `php artisan vendor:publish --tag=card-to-card-config` می‌سازد، و مقدار خالی یعنی داده نشده است. در Go و Rust در کد هستند:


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


اسم‌ها در Rust همان اسم‌های PHP هستند، جز `pay_for` و `reserve_for`.

| PHP | Go | مقدار پیش‌فرض | کارش |
| --- | --- | --- | --- |
| `shop` | `Shop` | اسم برنامه‌ی لاراول | اسم فروشگاه در JSON مشتری و برنامه‌ی گوشی |
| `logo` | `Logo` | ندارد | آدرس یک لوگوی مربع |
| `pay_url` | `PayURL` | ندارد | صفحه‌ای که مشتری در آن پرداخت می‌کند، با `{token}` |
| `confirm` | `Confirm` | `phone` | چه کسی واریز را تأیید می‌کند: `phone` یا [`application`](../decide/index.md) |
| `minutes` | `PayFor` | ۱۰ دقیقه | مهلت پرداخت مشتری |
| `reserve_minutes` | `ReserveFor` | ۱۵ دقیقه | تا کی پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `max_extra` | `MaxExtra` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `review_above` | `ReviewAbove` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند. در PHP به تومان است |
| `check_balance` | `CheckBalance` | `true` | واریزی که موجودی‌اش با پیامک قبلی نمی‌خواند منتظر بماند یا نه |
| `phone_timeout` | `PhoneTimeout` | ۶۰ دقیقه | بعد از چه مدت بی‌خبری از گوشی، درگاه پرداخت تازه نمی‌گیرد |
| `sms_patterns` | `SMSPatterns` | ندارد | عبارت‌های منظم برای پیامک‌های غیرمعمول، با گروه‌های `amount`، `balance`، `account`، `unit`، `payerCard` و `payerName`. فقط اولی لازم است |
| `connection` | `Connection` | پیش‌فرض برنامه | اتصال دیتابیس جدول‌ها |
| `tables` | `Tables` | پایین | اسم جدول‌ها |

دو تای آخر فقط در تنظیمات ثابت هستند، چون migrationها هم به آن‌ها نیاز دارند. کارت‌ها اینجا نیستند، چون [در دیتابیس شما](../install/#cards) هستند.

## اسم و ساختار جدول‌ها

اسم‌ها را قبل از کپی کردن migrationها عوض کنید. در PostgreSQL اسم می‌تواند schema هم داشته باشد، که باید از قبل ساخته شده باشد:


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


در PHP، migrationها همین اسم‌ها را موقع اجرا می‌خوانند. در Go و Rust، دستور کپی آن‌ها را در فایل‌ها می‌نویسد.

جدول‌ها در هر سه زبان یکی هستند. مبلغ‌ها به ریال هستند و زمان‌هایی که به `_at` ختم می‌شوند ثانیه‌ی یونیکس، جز `created_at` و `updated_at`.

| جدول | ستون‌ها |
| --- | --- |
| `card_to_card_payments` | `id`، `token`، `payment_id` (همان id شما)، `gateway`، `card`، `cards`، `amount`، `payable`، `callback_url`، `status`، `started_at`، `expires_at`، `reserved_until`، `claimed_at`، `paid_at`، `decided_by`، `created_at`، `updated_at` |
| `card_to_card_deposits` | `id`، `device_id`، `sms_id`، `card`، `sender`، `amount`، `balance_follows`، `payer_card`، `payer_name`، `status`، `card_to_card_payment_id`، `received_at`، `decided_by`، `decided_at`، `reason`، `created_at`، `updated_at` |
| `card_to_card_cards` | `id`، `number`، `holder`، `bank`، `account`، `sheba`، `removed_at`، `created_at`، `updated_at` |
| `card_to_card_devices` | گوشی‌ها: `id`، `name`، `code_hash`، `code_expires_at`، `public_key`، `key_hash`، `heard`، `cards`، `last_seen_at`، `revoked_at`، `created_at`، `updated_at` |
| `card_to_card_amounts` | `id`، `card`، `payable`، `reserved_until`. اندیس یکتای آن نمی‌گذارد دو پرداخت یک مبلغ داشته باشند |
| `card_to_card_options` | `name`، `value`: چیزی که فروشنده در برنامه‌ی گوشی عوض می‌کند |

می‌توانید در migrationهای خودتان ستون و اندیس اضافه کنید. این ستون‌ها و اندیس‌های یکتا را نگه دارید، چون پکیج به آن‌ها نیاز دارد.

