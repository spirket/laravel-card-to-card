# Install Laravel Card to Card in PHP, Go, or Rust

Add the gateway, the tables, and the routes to your application, and add your first card with a seeder.

The package works with Laravel 10 to 13 on PHP 8.1 or later, Laravel Go 0.5 or later, and Laravel Rust 0.6 or later. Install it with the package manager of your language:

```shell
go get github.com/spirket/laravel-card-to-card
```

```shell
cargo add laravel-pardakht laravel-card-to-card
```

```shell
composer require spirket/laravel-card-to-card
```

In Go and Rust, register the gateway and the package in your application. In PHP, Laravel discovers the package, and nothing else is needed:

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

The package doesn't add a table, a route, or a page by itself. Add the ones that you need in the next steps.

## Publishing the migrations

Copy the migrations into your application, review them, and run them:

```shell
laravel card-to-card:publish migrations
laravel migrate
```

```shell
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```

The files go to `database/migrations`, and a file that already exists isn't changed. In Go, add the lines that the command prints to `All` in `database/migrations/migrations.go`. To use other table names, a schema, or another connection, [change the settings](../settings/#columns) before you copy the files.

In PHP, `vendor:publish` has three tags:

- `card-to-card-migrations` for the migrations.
- `card-to-card-views` for the [sample pages](../panel/#samples).
- `card-to-card-config` for the [configuration](../settings/index.md).

## Adding the routes

The phone and the customer's page send their requests to these routes. The routes don't use a session or a CSRF token. The app signs its requests, and a payment is identified by its long token:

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

> [!WARNING]
> The phones connect to this address. If you change `card-to-card` later, the connected phones stop working.

The routes of the [admin panel](../panel/#api) are separate from these.

## Adding your card

The cards are stored in your database. Write a seeder for the first one:

```go
// database/seeders/cards.go, with {Name: "cards", Run: cards} in the list of seeders.go
func cards(ctx context.Context) error {
	have, err := cardtocard.Cards(ctx)
	if err != nil || len(have) > 0 {
		return err
	}
	_, err = cardtocard.AddCard(ctx, cardtocard.Card{Number: "XXXXXXXXXXXXXXXX", Holder: "نام صاحب کارت", Bank: "بانک ملی"})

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
            number: "XXXXXXXXXXXXXXXX".into(),
            holder: "نام صاحب کارت".into(),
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
            CardToCard::addCard('XXXXXXXXXXXXXXXX', 'نام صاحب کارت', 'بانک ملی');
        }
    }
}
```

Then run it:

```shell
laravel db:seed cards
```

```shell
php artisan db:seed --class=CardSeeder
```

The seeder does nothing when a card already exists, so it doesn't undo your later changes. If you have several cards, add all of them there. The customer chooses one of the cards whose phone is connected.

The gateway takes payments only after you connect the phone that gets the bank's SMS. For Android, [install the app](../app/index.md) and [connect it](../connect/index.md). For an iPhone, [create an automation](../iphone/index.md).

## Account numbers and Sheba

Some customers prefer to transfer the money to an account. Each card may also have an account number and a Sheba:

```go
cardtocard.Card{Number: "XXXXXXXXXXXXXXXX", Holder: "نام صاحب کارت", Account: "ACCOUNT_NUMBER", Sheba: "IRXXXXXXXXXXXXXXXXXXXXXXXX"}
```

```rust
Card {
    number: "XXXXXXXXXXXXXXXX".into(),
    holder: "نام صاحب کارت".into(),
    account: "ACCOUNT_NUMBER".into(),
    sheba: "IRXXXXXXXXXXXXXXXXXXXXXXXX".into(),
    ..Default::default()
}
```

```php
CardToCard::addCard('XXXXXXXXXXXXXXXX', 'نام صاحب کارت', account: 'ACCOUNT_NUMBER', sheba: 'IRXXXXXXXXXXXXXXXXXXXXXXXX');
```

The JSON of the customer's page has them beside the card. The deposit goes to the same account, so the same SMS confirms it.

> [!NOTE]
> A transfer to a Sheba can take hours. If the deposit arrives more than 15 minutes after the start of the payment, you confirm its order by hand.

