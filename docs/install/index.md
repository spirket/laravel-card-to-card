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

`.env` has one card. For more, the manager can add them [in your admin panel](../panel/#panel-cards), as many as the shop has and without a change in the code. Then you need no card in `.env`.

Or write a list in the settings, with a line for each card and a short name that never changes. The list takes the place of the card in `.env`:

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

In PHP, `php artisan vendor:publish --tag=card-to-card-config` makes the file first. The customer chooses among the cards whose phone is connected.

## Account number and Sheba

Some customers would rather transfer to an account. Both are optional:

```ini
CARD_TO_CARD_ACCOUNT=0101234567001
CARD_TO_CARD_SHEBA=IR110620000000123456789012
```

In a list, each card can have its own `account` and `sheba` (`Account` and `Sheba` in Go). The payment page shows them under the card, each with a copy button. The deposit comes to the same account, so the same SMS confirms it. A transfer to a Sheba can take hours, though. A deposit that comes after 15 minutes waits in the app, where you confirm its order by hand.

