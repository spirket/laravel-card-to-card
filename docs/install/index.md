# Install the package in Laravel for PHP, Go, or Rust

Add the gateway, the tables, and the routes to your application, and your card with a seeder.

It is a gateway named `card-to-card` for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so your code is the same as for Zarinpal or a bank.

```shell
go get github.com/spirket/laravel-card-to-card
```

```shell
cargo add laravel-pardakht laravel-card-to-card
```

```shell
composer require spirket/laravel-card-to-card
```

In Go and Rust, list the gateway and its package in your application:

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
    providers.add(CardToCardServiceProvider::new());
})
```

The package adds nothing to your application by itself: no table, no route, and no page. You choose what you want in the next two steps.

It works with Laravel Go 0.5 or later, Laravel Rust 0.6 or later, and Laravel 10 to 13 with PHP 8.1 or later.

## The tables

Copy the migrations into your application, look at them, and run them with your own:

```shell
laravel card-to-card:publish migrations
laravel migrate
```

```shell
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```

They go to `database/migrations`, and a file that is there stays as it is. In Go, the command shows the lines to add to `All` in `database/migrations/migrations.go`. For other names, a schema, or another connection, [change the settings](../settings/#columns) before you copy them.

PHP has three tags for `vendor:publish`: `card-to-card-migrations`, `card-to-card-views` for the [sample pages](../panel/#samples), and `card-to-card-config` for the [settings](../settings/index.md).

## The routes

Add the routes that the app on the phone and the customer's page ask. They have no session and no CSRF token: the app signs its requests, and a payment is known by its long token.

```go
// bootstrap/app.go
laravel.Options{
	Routes: laravel.Routes{
		Bare: func(route *routing.Router, _ *config.Config) {
			cardtocard.PhoneRoutes(route.Prefix("/card-to-card"))
			cardtocard.PaymentRoutes(route.Prefix("/card-to-card"))
		},
		Web: routes.Web,
	},
}
```

```rust
// src/app.rs
.with_routing(|routing, _| {
    routing.routes(|route| {
        route.prefix("/card-to-card").group(laravel_card_to_card::phone_routes);
        route.prefix("/card-to-card").group(laravel_card_to_card::payment_routes);
    });
    routing.web(routes::web);
})
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('card-to-card')->group(function () {
    CardToCard::phoneRoutes();
    CardToCard::paymentRoutes();
});
```

The phones are connected to this address, so don't change `card-to-card` later. The routes of the [admin panel](../panel/#api) are apart from these.

## Your card

The cards are in your database. Write a seeder for the first one:

```go
// database/seeders/cards.go, with {Name: "cards", Run: cards} in the list of seeders.go
func cards(ctx context.Context) error {
	have, err := cardtocard.Cards(ctx)
	if err != nil || len(have) > 0 {
		return err
	}
	_, err = cardtocard.AddCard(ctx, cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Bank: "بانک ملی"})

	return err
}
```

```rust
// database/seeders/cards.rs, with "mod cards;" in mod.rs
use laravel::db::seeder;
use laravel_card_to_card::Card;

#[seeder]
pub async fn cards() -> laravel::Result<()> {
    if laravel_card_to_card::cards().await?.is_empty() {
        laravel_card_to_card::add_card(Card {
            number: "6037991234567893".into(),
            holder: "سارا احمدی".into(),
            bank: "بانک ملی".into(),
            ..Default::default()
        })
        .await??;
    }

    Ok(())
}
```

```php
// database/seeders/CardSeeder.php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Negahi\CardToCard\Facades\CardToCard;

class CardSeeder extends Seeder
{
    public function run(): void
    {
        if (CardToCard::cards() === []) {
            CardToCard::addCard('6037991234567893', 'سارا احمدی', 'بانک ملی');
        }
    }
}
```

```shell
laravel db:seed cards
```

```shell
php artisan db:seed --class=CardSeeder
```

It does nothing when there are cards already, so it never undoes what you change later. For more than one card, add each of them there. The customer chooses among the cards whose phone is connected.

Then [install the app](../app/index.md) on the phone that gets the bank's SMS, and [connect it](../connect/index.md). Until then the gateway takes no payment.

## Account number and Sheba

Some customers would rather transfer to an account. A card can have both, or neither:

```go
cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Account: "0101234567001", Sheba: "IR110620000000123456789012"}
```

```rust
Card {
    number: "6037991234567893".into(),
    holder: "سارا احمدی".into(),
    account: "0101234567001".into(),
    sheba: "IR110620000000123456789012".into(),
    ..Default::default()
}
```

```php
CardToCard::addCard('6037991234567893', 'سارا احمدی', account: '0101234567001', sheba: 'IR110620000000123456789012');
```

The customer's JSON has them with the card. The deposit comes to the same account, so the same SMS confirms it. A transfer to a Sheba can take hours, though. A deposit that comes after 15 minutes waits for you to confirm its order by hand.

