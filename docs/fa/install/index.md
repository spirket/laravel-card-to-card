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

کارت‌های دیگر را با همان نام‌ها و یک شماره در آخر، از `_2` تا `_20`، اضافه کنید:


```ini
CARD_TO_CARD_CARD_2=6104337812345678
CARD_TO_CARD_HOLDER_2="سارا احمدی"
CARD_TO_CARD_BANK_2="بانک ملت"
```


مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند. اگر می‌خواهید کارت‌ها در کد باشند، `Cards` را در Go، `cards` را در Rust، یا `cards` را در `config/card-to-card.php` تنظیم کنید.

## شماره حساب و شبا

بعضی مشتری‌ها ترجیح می‌دهند به حساب واریز کنند. هر دو اختیاری هستند و هر کارت می‌تواند حساب خودش را داشته باشد:


```ini
CARD_TO_CARD_ACCOUNT=0101234567001
CARD_TO_CARD_SHEBA=IR110620000000123456789012
```


صفحه‌ی پرداخت آن‌ها را زیر کارت، با دکمه‌ی کپی نشان می‌دهد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد در برنامه می‌ماند تا سفارشش را دستی تأیید کنید.

