# تنظیمات Laravel Card to Card

همه‌ی متغیرهای پکیج و مقدار پیش‌فرض هر کدام.

هر کدام یک متغیر در `.env` دارد:

| متغیر | مقدار پیش‌فرض | کارش |
| --- | --- | --- |
| `CARD_TO_CARD_SHOP` | اسم برنامه‌ی لاراول | اسم فروشگاه در صفحه‌ی پرداخت و برنامه |
| `CARD_TO_CARD_LOGO` | ندارد | آدرس یک لوگوی مربع |
| `CARD_TO_CARD_MINUTES` | 10 | مهلت پرداخت مشتری، به دقیقه |
| `CARD_TO_CARD_RESERVE_MINUTES` | 15 | تا چند دقیقه پرداخت دیگری همان مبلغ را نمی‌گیرد |
| `CARD_TO_CARD_MAX_EXTRA` | 999 | بیشترین مبلغی که به سفارش اضافه می‌شود، به تومان |
| `CARD_TO_CARD_REVIEW_ABOVE` | ندارد | پرداخت از این مبلغ به بالا همیشه منتظر شما می‌ماند، به تومان |
| `CARD_TO_CARD_CHECK_BALANCE` | `true` | واریزی که موجودی‌اش با پیامک قبلی نمی‌خواند منتظر بماند یا نه |
| `CARD_TO_CARD_PHONE_TIMEOUT` | 60 | بعد از چند دقیقه بی‌خبری از گوشی، درگاه پرداخت تازه نمی‌گیرد |
| `CARD_TO_CARD_APP_URL` | صفحه‌ی برنامه در همین راهنما | لینک دانلود برنامه در صفحه‌ی مدیر |
| `CARD_TO_CARD_PATH` | `card-to-card` | آدرس صفحه‌ی پرداخت در سایت شما |

متغیرهای کارت‌ها در صفحه‌ی [نصب](../install/index.md) هستند. الگوی پیامک‌های غیرمعمول در کد تنظیم می‌شود: `SMSPatterns` در Go، و `sms_patterns` در Rust و در `config/card-to-card.php`. این فایل را در PHP دستور `php artisan vendor:publish --tag=card-to-card-config` می‌سازد. در Go و Rust تنظیمات را این‌طور تغییر دهید:


```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().sms_patterns =
        vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".to_owned()];
})
```


