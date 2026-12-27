# نصب پکیج در لاراول PHP، Go یا Rust

درگاه را به برنامه‌ی لاراول اضافه کنید و کارت خود را بنویسید.

این پکیج یک درگاه به نام `card-to-card` به [laravel-pardakht](https://github.com/spirket/laravel-pardakht) اضافه می‌کند. پس کد شما همان کد زرین‌پال یا درگاه بانک است.


```shell
go get github.com/spirket/laravel-card-to-card
```

```shell
cargo add laravel-pardakht laravel-card-to-card
```

```shell
composer require spirket/laravel-card-to-card
php artisan migrate
```


در Go و Rust، درگاه و پکیج آن را در برنامه‌ی خود بنویسید و بعد `laravel migrate` را اجرا کنید:


```go
// bootstrap/app.go
import (
	cardtocard "github.com/spirket/laravel-card-to-card"
	pardakht "github.com/spirket/laravel-pardakht"
)

cards := cardtocard.New()

laravel.Options{
	Packages: []laravel.Package{pardakht.New(cards), cards},
}
```

```rust
// src/app.rs
use laravel_card_to_card::{CardToCard, CardToCardServiceProvider};
use laravel_pardakht::PardakhtServiceProvider;

Application::configure().with_providers(|providers| {
    providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
    providers.add(CardToCardServiceProvider);
})
```


با Laravel Go نسخه‌ی 0.5 به بالا، Laravel Rust نسخه‌ی 0.6 به بالا، و لاراول ۱۰ تا ۱۳ با PHP 8.1 به بالا کار می‌کند.

کارت خود را در `.env` بنویسید:


```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```


لوگو اختیاری است. بعد [برنامه را نصب کنید](../app/index.md)، روی گوشی‌ای که پیامک بانک به آن می‌آید، و [آن را وصل کنید](../connect/index.md). تا آن موقع این درگاه پرداختی نمی‌گیرد.

## بیش از یک کارت

در `.env` یک کارت جا می‌شود. کارت‌های بیشتر را مدیر فروشگاه می‌تواند [از پنل مدیریت](../panel/#panel-cards) اضافه کند، به هر تعداد و بدون تغییر کد. در این حالت به کارت `.env` هم نیازی نیست.

یا در تنظیمات یک فهرست بنویسید: هر کارت یک سطر، با یک نام کوتاه که هیچ‌وقت عوض نمی‌شود. این فهرست جای کارت `.env` را می‌گیرد:


```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Cards = []cardtocard.Card{
		{ID: "melli", Number: "6037991234567893", Holder: "سارا احمدی", Bank: "بانک ملی"},
		{ID: "mellat", Number: "6104331234567890", Holder: "سارا احمدی", Bank: "بانک ملت"},
	}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().cards = [
        ("melli", "6037991234567893", "بانک ملی"),
        ("mellat", "6104331234567890", "بانک ملت"),
    ]
    .map(|(id, number, bank)| Card {
        id: id.into(),
        number: number.into(),
        holder: "سارا احمدی".into(),
        bank: bank.into(),
        ..Default::default()
    })
    .into();
})
```

```php
// config/card-to-card.php
'cards' => [
    'melli' => ['number' => '6037991234567893', 'holder' => 'سارا احمدی', 'bank' => 'بانک ملی'],
    'mellat' => ['number' => '6104331234567890', 'holder' => 'سارا احمدی', 'bank' => 'بانک ملت'],
],
```


در PHP اول دستور `php artisan vendor:publish --tag=card-to-card-config` این فایل را می‌سازد. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند.

## شماره حساب و شبا

بعضی مشتری‌ها ترجیح می‌دهند به حساب واریز کنند. هر دو اختیاری هستند:


```ini
CARD_TO_CARD_ACCOUNT=0101234567001
CARD_TO_CARD_SHEBA=IR110620000000123456789012
```


در فهرست، هر کارت می‌تواند `account` و `sheba` خودش را داشته باشد (در Go، `Account` و `Sheba`). صفحه‌ی پرداخت آن‌ها را زیر کارت، با دکمه‌ی کپی نشان می‌دهد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد در برنامه می‌ماند تا سفارشش را دستی تأیید کنید.

