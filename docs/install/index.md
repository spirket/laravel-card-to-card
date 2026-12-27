# Install the package in Laravel for PHP, Go, or Rust

Add the gateway to your application, and write your card.

It is a gateway named `card-to-card` for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so your code is the same as for Zarinpal or a bank.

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

In Go and Rust, list the gateway and its package in your application, and then run `laravel migrate`:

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

It works with Laravel Go 0.5 or later, Laravel Rust 0.6 or later, and Laravel 10 to 13 with PHP 8.1 or later.

Write your card in `.env`:

```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```

The logo is optional. Then [install the app](../app/index.md) on the phone that gets the bank's SMS, and [connect it](../connect/index.md). Until then the gateway takes no payment.

## More than one card

Add the others in code. The customer chooses among the cards whose phone is connected. In PHP, `php artisan vendor:publish --tag=card-to-card-config` makes the file first.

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
    // Keep the first one.
    [
        'id' => 'mellat',
        'number' => '6104337812345678',
        'holder' => 'سارا احمدی',
        'bank' => 'بانک ملت',
    ],
],
```

