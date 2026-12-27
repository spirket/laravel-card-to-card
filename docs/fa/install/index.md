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

کارت‌های دیگر را در کد اضافه کنید. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند. در PHP اول `php artisan vendor:publish --tag=card-to-card-config` فایل تنظیمات را می‌سازد.


```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Cards = append(config.Cards, cardtocard.Card{
		ID: "mellat", Number: "6104337812345678", Holder: "سارا احمدی", Bank: "بانک ملت",
	})
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().cards.push(Card {
        id: "mellat".to_owned(),
        number: "6104337812345678".to_owned(),
        holder: "سارا احمدی".to_owned(),
        bank: "بانک ملت".to_owned(),
    });
})
```

```php
// config/card-to-card.php
'cards' => [
    // کارت اول را نگه دارید.
    [
        'id' => 'mellat',
        'number' => '6104337812345678',
        'holder' => 'سارا احمدی',
        'bank' => 'بانک ملت',
    ],
],
```


