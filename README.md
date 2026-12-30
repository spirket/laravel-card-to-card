# Laravel Card to Card — Match bank deposits to orders

The card and account fields in the examples are placeholders. Substitute your own test data.

[Packagist](https://packagist.org/packages/spirket/laravel-card-to-card) · [Documentation](https://spirket.github.io/laravel-card-to-card/) · [Releases](https://github.com/spirket/laravel-card-to-card/releases)

Laravel Card to Card matches bank deposits to pending Laravel orders so shops can confirm card-to-card payments automatically. The shop's own phone gets the bank's deposit SMS and reports the deposit to your site, through an Android app or an automation on an iPhone. The money goes straight to the shop's account, with no other server in between.

The package works with Laravel for PHP, Laravel Go, and Laravel Rust. It is a gateway for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so the code of your payment is the same as for any other gateway.

- [Read the documentation](https://spirket.github.io/laravel-card-to-card/)
- [مستندات فارسی](https://spirket.github.io/laravel-card-to-card/fa/)
- [Download the Android app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)

If the app reads an SMS wrong, please [open an issue](https://github.com/spirket/laravel-card-to-card/issues) with the text of the SMS. Change its numbers first.

## Installation

The package works with Laravel 10 to 13 on PHP 8.1 or later, Laravel Go 0.5 or later, and Laravel Rust 0.6 or later. Install it with the package manager of your language:

```shell go
go get github.com/spirket/laravel-card-to-card
```

```shell rust
cargo add laravel-pardakht laravel-card-to-card
```

```shell php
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

### Publishing the migrations

Copy the migrations into your application, review them, and run them:

```shell go rust
laravel card-to-card:publish migrations
laravel migrate
```

```shell php
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```

The files go to `database/migrations`, and a file that already exists isn't changed. In Go, add the lines that the command prints to `All` in `database/migrations/migrations.go`. To use other table names, a schema, or another connection, [change the settings](#table-names-and-columns) before you copy the files.

In PHP, `vendor:publish` has three tags:

- `card-to-card-migrations` for the migrations.
- `card-to-card-views` for the [sample pages](#sample-pages).
- `card-to-card-config` for the [configuration](#configuration).

### Adding the routes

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

The routes of the [admin panel](#json-api) are separate from these.

### Adding your card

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

```shell go rust
laravel db:seed cards
```

```shell php
php artisan db:seed --class=CardSeeder
```

The seeder does nothing when a card already exists, so it doesn't undo your later changes. If you have several cards, add all of them there. The customer chooses one of the cards whose phone is connected.

The gateway takes payments only after you connect the phone that gets the bank's SMS. For Android, [install the app](#the-android-app) and [connect it](#connecting-an-android-phone). For an iPhone, [create an automation](#connecting-an-iphone).

### Account numbers and Sheba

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

## The Android app

The app reads the bank's deposit SMS on the shop's phone. It needs Android 8 or later, and its screens are in Persian. To install it:

1. On the phone that gets the bank's SMS, download [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk).
2. Open the file. Android asks once whether your browser may install apps. Allow it.
3. Open the app and draw a lock pattern. From then on, the app opens with this pattern, or with the phone's fingerprint or face.

If the phone doesn't let the app read SMS, open the app's page in the Android settings, tap the three dots at the top, and choose **Allow restricted settings**. Newer versions of Android ask for this when an app doesn't come from a store.

To update the app, install the new file over the old one. Your shops stay in the app.

## Connecting an Android phone

Run this command on your site, and scan its QR code with the app within 10 minutes. Your site must use HTTPS:

```shell go rust
laravel card-to-card:pair "Shop phone"
```

```shell php
php artisan card-to-card:pair "Shop phone"
```

The app then asks for the bank's SMS of each card. Choose one deposit SMS, and check the amount that the app reads. The list of messages stays on the phone.

<p><img src="docs/images/app-choose-sms.webp" alt="The app asks which SMS is a deposit to the card" width="240"> <img src="docs/images/app-reading.webp" alt="The app shows the amount that it read in the SMS" width="240"></p>

One phone may serve several shops, even when they share a card. Connect each shop in the same way.

To list the phones, run `card-to-card:phones`. To disconnect a lost phone, add its ID: `card-to-card:phones --revoke=1`.

## Connecting an iPhone

An iPhone doesn't need an app. An automation in Apple's Shortcuts app sends each SMS of the bank to your site, and the site reads it. This is the seller's iPhone, and customers don't install anything.

Create a key for each card whose SMS comes to the iPhone. The command takes the ID of the card:

```shell go rust
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell php
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

You may also create the key in your own panel:

```go
key, err := cardtocard.PairIPhone(r, card.ID, "Shop iPhone") // key.Address and key.Key
```

```rust
let key = pair_iphone(&card.id, "Shop iPhone").await?; // the address and the key, or None without such a card
```

```php
$key = CardToCard::pairIPhone($card->id, 'Shop iPhone'); // $key->address and $key->key, or null without such a card
```

In the [JSON API](#json-api), send `card` and `name` to `POST /iphones`. The sample page of the phones shows the steps below, with a button to copy each value.

<p><img src="docs/images/iphone-page.webp" alt="The sample page with the steps for the iPhone, the address, and the key" width="560"></p>

### Creating the automation

Your site must use HTTPS. Do these steps once for each card:

1. Open Shortcuts, go to **Automation**, tap **+**, and choose **Message**.
2. In **Sender**, choose the sender of the bank's SMS. Then choose **Run Immediately**. On iOS 27, leave **Confirm Before Run** off and turn **Automation** on.
3. Add the action **Get Contents of URL**, and enter the address in it.
4. Open the details of the action. Set **Method** to **POST** and **Request Body** to **JSON**, and add three fields of the type **Text**:

| Field | Value |
| --- | --- |
| `key` | The key |
| `text` | **Shortcut Input**, and in it **Content** |
| `sender` | **Shortcut Input**, and in it **Sender** |

5. Run the automation once with the play button. If the iPhone asks whether it may connect to your site, choose **Always Allow**. This first request connects the iPhone, and it must arrive within 24 hours.

If your site gets nothing while the iPhone is locked, open the details of the automation, and turn on **Allow Running When Locked** under **Privacy**.

### How the site reads an SMS

A deposit from an iPhone is matched in the same way as one from the Android app, with the same events and decisions. The site stores the amount, the time, the sender, and the payer. It never stores the text of the SMS, and it ignores a message with a one-time password.

The `last_sms` field of a phone shows what its last message was:

| `last_sms` | Meaning |
| --- | --- |
| `test` | The automation reached the site without an SMS |
| `deposit`, `withdrawal` | The site read the SMS |
| `another_account` | It was for another account of yours at the same bank |
| `unreadable` | It looks like a deposit, but its amount wasn't read. Add a pattern to [`sms_patterns`](#configuration) |
| `other` | It wasn't about the money in the account |

### Limitations of an iPhone

- **An SMS is sent once.** If the iPhone is offline or your site is down at that moment, the deposit doesn't reach your site. Confirm its payment by hand in your panel, or on the `deposits` page of the [sample pages](#sample-pages).
- **An iPhone always counts as online**, because it only sends a request when an SMS arrives. `phone_timeout` has no effect on it. If you stop using the iPhone, disconnect it.
- **A missed SMS holds the next deposits.** A deposit whose balance doesn't match the previous SMS waits for you, and so do the ones after it, until you confirm one of them.
- **Several accounts at one bank need account numbers.** Add the account number to the card, so that the site ignores the SMS of your other accounts.
- **Each card needs only one phone.** If an Android phone and an iPhone are connected to the same card, each deposit is reported twice, and the second report waits without an order.

> [!WARNING]
> Anyone who has the key can report deposits for its card. They can't confirm a payment, see your orders, or change anything. If a key is exposed, disconnect the phone with `card-to-card:phones --revoke=1` and create a new key.

## Admin panel

The manager of the shop can add cards and connect phones in your own panel. Call the package in your code, or add its [JSON API](#json-api) and write only the page:

```go
card, err := cardtocard.AddCard(r, cardtocard.Card{Number: "XXXXXXXXXXXXXXXX", Holder: "نام صاحب کارت", Bank: "بانک ملت"})

cards, err := cardtocard.Cards(r)
changed, err := cardtocard.ChangeCard(r, cardtocard.Card{ID: card.ID, Holder: "نام صاحب کارت", Bank: "بانک ملت"})
removed, err := cardtocard.RemoveCard(r, card.ID)

phones, err := cardtocard.Phones(r)
link, err := cardtocard.Pair(r, "Shop phone") // the link and its QR code
cut, err := cardtocard.Revoke(r, phones[0].ID)
```

```rust
use laravel_card_to_card::{Card, add_card, cards, change_card, pair, phones, remove_card, revoke};

let card = add_card(Card {
    number: "XXXXXXXXXXXXXXXX".into(),
    holder: "نام صاحب کارت".into(),
    bank: "بانک ملت".into(),
    ..Default::default()
})
.await??;

let list = cards().await?;
let changed = change_card(Card { bank: "ملت".into(), ..card.clone() }).await??;
let removed = remove_card(&card.id).await?;

let connected = phones().await?;
let link = pair("Shop phone").await?; // the link and its QR code
let cut = revoke(connected[0].id).await?;
```

```php
use Negahi\CardToCard\Facades\CardToCard;

$card = CardToCard::addCard('XXXXXXXXXXXXXXXX', 'نام صاحب کارت', 'بانک ملت');

CardToCard::cards();
CardToCard::changeCard($card->id, 'نام صاحب کارت', 'بانک ملت');
CardToCard::removeCard($card->id);

CardToCard::phones();
CardToCard::pair('Shop phone'); // the link and its QR code
CardToCard::revoke(CardToCard::phones()[0]->id);
```

- **Adding a card:** a new card appears in the app, which asks for the bank's SMS of the card. Customers see the card after that.
- **Removing a card:** the card gets no new payments. A deposit that is already on its way is still confirmed.
- **Changing the number:** the number of a card can't be changed. Add a new card instead.
- **Invalid values:** a wrong card number or Sheba is an error that names the field: `*CardError` in Go, `CardError` in Rust, and the exception `WrongCard` in PHP.

The cards are cached for a minute, and each of these functions clears the cache. Don't write to the table directly.

### JSON API

One line adds the API. Put it behind your own access check, which is `ManageShop` in this example:

```go
// routes/web.go
cardtocard.Routes(route.Prefix("/admin/card-to-card").Middleware(auth.Authenticate{}, middleware.ManageShop{}))
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/card-to-card")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::routes::<User>); // your own user, whose id is kept with each decision
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```

> [!CAUTION]
> Anyone who can use this API decides where your customers' money goes, and can confirm payments. If your customers also have accounts on your site, a login isn't enough protection.

| Request | Description |
| --- | --- |
| `GET /cards` | `cards`, a list of the cards below |
| `POST /cards` | Adds a card from `number`, `holder`, `bank`, `account`, and `sheba`, and returns it. Only the first two are required |
| `PUT /cards/1` | Replaces all of these except the number, and returns the card |
| `DELETE /cards/1` | Removes the card, so that it gets no new payments |
| `GET /phones` | `phones`, each with `id`, `name`, `cards`, `last_seen_at`, `online`, `iphone`, and [`last_sms`](#how-the-site-reads-an-sms) |
| `POST /phones` | Creates a link for a phone with this `name`: `phone`, `qr`, `url`, `address`, `code`, and `expires_at` |
| `POST /iphones` | Creates a key for [an iPhone](#connecting-an-iphone) with this `name` that gets the SMS of `card`: `phone`, `address`, `key`, and `expires_at` |
| `GET /phones/1` | `connected`, whether the phone has used its link |
| `DELETE /phones/1` | Disconnects the phone |
| `GET /payments` | `payments` that wait for a deposit, each with `payment` (your own ID), `gateway`, `amount`, `payable`, `cards`, `started_at`, `expires_at`, and `claimed` |
| `POST /payments/A-7/confirm` | Confirms a payment without an SMS, such as a transfer to the Sheba |
| `GET /deposits` | `deposits` that wait for a decision. With `?status=rejected`, or another [status](#deposit-fields), the newest 100 of those |
| `POST /deposits/3/confirm` | Confirms the payment of the deposit. If the deposit has no payment, send its ID in `payment` |
| `POST /deposits/3/reject` | Rejects the deposit. The `reason` is optional |

A change without a response body returns the status 204. A resource that doesn't exist returns 404, and a deposit or payment that was already decided returns 409.

A card looks like this:

```json
{
  "id": "1",
  "number": "XXXXXXXXXXXXXXXX",
  "holder": "نام صاحب کارت",
  "bank": "بانک ملی",
  "account": "",
  "sheba": "",
  "phone": "online"
}
```

The `phone` field has one of these values:

| `phone` | Meaning |
| --- | --- |
| `online` | Customers see the card |
| `away` | The phone hasn't contacted the site for too long |
| `none` | No phone has the bank's SMS of this card yet |

An invalid card returns the status 422 with `message`, `field`, and `taken`. `taken` is `true` when another card has the same number. On web routes, also send the CSRF token in the `X-CSRF-TOKEN` header.

### Sample pages

The package has four Persian pages that use only this API and no JavaScript library: the payment page, and the manager's pages for the cards, the phones, and the deposits. One command copies them into your application, where you may change them:

```shell go rust
laravel card-to-card:publish views
```

```shell php
php artisan vendor:publish --tag=card-to-card-views
```

The pages go to `resources/views/vendor/card-to-card` in PHP and Rust, and to `resources/views/card-to-card` in Go. Their scripts, style, and fonts go to `public/vendor/card-to-card`. Add a route for each page that you need, and put the manager's pages behind the same check as the API:

```go
// routes/web.go
route.View("/pay/{token}", "card-to-card.pay", nil)
route.Middleware(auth.Authenticate{}, middleware.ManageShop{}).View("/admin/deposits", "card-to-card.deposits", nil)
```

```rust
// src/routes/web.rs
route.view("/pay/{token}", "vendor.card-to-card.pay");
route
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(|route| {
        route.view("/admin/deposits", "vendor.card-to-card.deposits");
    });
```

```php
// routes/web.php
Route::view('pay/{token}', 'vendor.card-to-card.pay');
Route::view('admin/deposits', 'vendor.card-to-card.deposits')->middleware(['auth', 'can:manage-shop']);
```

If your routes have other addresses, change `base` in the first lines of `pay.js` and `api.js`.

<p><img src="docs/images/deposits-page.webp" alt="The sample page with the deposits that wait for a decision, and who paid each" width="560"></p>

<p><img src="docs/images/cards-page.webp" alt="The sample page with the list of cards, and the form for a new one" width="560"></p>

<p><img src="docs/images/connect-page.webp" alt="The sample page with the QR code, the address, and the code" width="560"></p>

### The pairing link

To write your own page for connecting a phone, show any part of the pairing link:

```go
link, err := cardtocard.Pair(r, "Shop phone")
if err != nil {
	return web.Fail(err)
}

link.QR()  // the QR code, as SVG
link.URL() // card-to-card://pair?…, which opens the app on the phone itself
link.Code  // to type in the app, with link.Address

return web.JSON(link).WithHeader("Cache-Control", "no-store") // all of them, and expires_at
```

```rust
let link = laravel_card_to_card::pair("Shop phone").await?;

link.qr()?; // the QR code, as SVG
link.url(); // card-to-card://pair?…, which opens the app on the phone itself
link.code;  // to type in the app, with link.address

Ok(Json(link).with_header("cache-control", "no-store").into_response()) // all of them, and expires_at
```

```php
$link = CardToCard::pair('Shop phone');

$link->qr();   // the QR code, as SVG
$link->url();  // card-to-card://pair?…, which opens the app on the phone itself
$link->code;   // to type in the app, with $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // all of them, and expires_at
```

The link works once, for 10 minutes. To check whether the phone has used it, call `Connected` in Go, `connected` in Rust, or `CardToCard::connected($link->phone)` in PHP.

## Taking a payment

Start and verify the payment as with [any other gateway](https://github.com/spirket/laravel-pardakht#taking-a-payment), with `card-to-card` as the gateway:

```go
payment, err := pardakht.Start(r, pardakht.Order{
	ID:          rand.Text(), // a new one for each try
	Amount:      pardakht.Toman(250_000),
	CallbackURL: back,
	Gateway:     "card-to-card",
})
if err != nil {
	return web.Fail(err)
}
if err := model.Update(r, &order, db.Values{"payment": payment}); err != nil {
	return web.Fail(err)
}

return pardakht.Redirect(payment)
```

```rust
let payment = laravel_pardakht::start(laravel_pardakht::Order {
    id: Uuid::now_v7().to_string(), // a new one for each try
    amount: Money::toman(250_000),
    callback_url: route!(callback, order.id)?,
    gateway: "card-to-card".to_owned(),
    ..Default::default()
})
.await?;
update!(order { payment: Some(Json(payment.clone())) }).await?;

Ok(redirect(&payment))
```

```php
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Money;
use Negahi\Pardakht\Order as PaymentOrder;

$payment = Pardakht::start(new PaymentOrder(
    id: (string) Str::ulid(), // a new one for each try
    amount: Money::toman(250_000),
    callbackUrl: route('payments.callback', $order),
    gateway: 'card-to-card',
));
$order->update(['payment' => $payment->toArray()]);

return Pardakht::redirect($payment);
```

### The customer's page

The payment page is yours, in your own design. One request returns everything that it shows. The `{token}` is the `Token` of the payment that you started:

```http
GET /card-to-card/payments/{token}
```

```json
{
  "token": "kY3v…",
  "status": "pending",
  "amount": 2500000,
  "payable": 2501370,
  "cards": [
    { "id": "1", "number": "XXXXXXXXXXXXXXXX", "holder": "نام صاحب کارت", "bank": "بانک ملی", "account": "", "sheba": "" }
  ],
  "started_at": 1798372800,
  "expires_at": 1798373400,
  "seconds_left": 480,
  "claimed": false,
  "back_url": "https://shop.example/callback?card-to-card=kY3v…",
  "shop": "فروشگاه گلدان",
  "logo": ""
}
```

The amounts are in rials, and the customer must transfer exactly `payable`. The times are Unix seconds. Repeat the request every few seconds, and act on `status`:

| `status` | Meaning |
| --- | --- |
| `pending` | The customer has time to pay |
| `review` | The money arrived, and the deposit waits for the shop's decision |
| `paid` | It is confirmed. Send the customer to `back_url`, where you verify the payment |
| `expired` | The time is over. A late deposit can still confirm it |

When the customer says that they have paid, send `POST /card-to-card/payments/{token}/claim`. It moves the payment to the top of the shop's list. In your own code, use `Payment` and `Claim` in Go, `payment` and `claim` in Rust, or `CardToCard::payment()` and `CardToCard::claim()` in PHP.

An SPA can show the payment in place, with the token from your own API. For a page with its own address, such as the [sample page](#sample-pages), set `pay_url` in the [configuration](#configuration) to `https://shop.example/pay/{token}`. The payment then redirects there, as with any other gateway.

<p><img src="docs/images/pay-page.webp" alt="The sample payment page, with the amount and two cards" width="280"></p>

### Delivering the order

The customer may close the page before the deposit is confirmed. To deliver the order in that case too, listen to this event:

```go
// listeners/deliver_order.go
func DeliverOrder(ctx context.Context, event cardtocard.PaymentConfirmed) error {
	// event.PaymentID is the id that you gave to pardakht.Start.
	order, err := model.Query[models.Order]().WhereEq("payment->id", event.PaymentID).First(ctx)
	if err != nil {
		return err
	}
	payment, err := pardakht.Verify(ctx, order.Payment.V, nil)
	if err != nil {
		return err
	}
	// Save the payment, and deliver the order once.
}
```

```rust
// src/listeners/deliver_order.rs
#[listener]
pub async fn deliver_order(event: Event<PaymentConfirmed>) -> laravel::Result<()> {
    // event.payment_id is the id that you gave to laravel_pardakht::start.
    let order = Order::query()
        .filter(Order::payment.path("id").eq(event.payment_id.as_str()))
        .first_or_fail()
        .await?;
    let started = order.payment.as_deref().cloned().unwrap_or_default();
    let payment = verify(&started, None).await?;
    // Save the payment, and deliver the order once.
}
```

```php
use Illuminate\Support\Facades\Event;
use Negahi\CardToCard\Events\PaymentConfirmed;
use Negahi\Pardakht\Facades\Pardakht;
use Negahi\Pardakht\Payment;

Event::listen(function (PaymentConfirmed $event) {
    // $event->paymentId is the id that you gave to Pardakht::start.
    $order = Order::where('payment->id', $event->paymentId)->firstOrFail();
    $payment = Pardakht::verify(Payment::fromArray($order->payment), null);
    // Save the payment, and deliver the order once.
});
```

The package also sends `DepositNeedsReview` when a deposit waits for a person. The listeners run in the request that reported the deposit, so queue any slow work.

If the server stops right after it confirms a payment, the event may never run. In a scheduled task, also verify the orders of the last days that aren't paid yet, with the same code.

## Confirming in your application

By default, a deposit with the exact amount of a payment is confirmed when the phone reports it. To make that decision in your own panel, with your own access control, set `confirm` to `application` in the [configuration](#configuration):

```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Confirm = cardtocard.ByApplication
})
```

```rust
config.section_mut::<CardToCardConfig>().confirm = ConfirmedBy::Application;
```

```php
// config/card-to-card.php
'confirm' => 'application',
```

The Android app then only reports deposits. It has no button to confirm, and the site refuses a confirmation from a phone. A payment is paid only after your application decides:

1. A deposit with the amount of a payment arrives, and the package sends `DepositMatched`. The customer's page shows `review`.
2. Your application notifies the person who may decide.
3. That person confirms or rejects the deposit. When it is confirmed, the package sends `PaymentConfirmed`.

```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit has what the SMS told, and event.PaymentID is your own id.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// In your panel, behind your own check:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "Not in the bank's statement"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit has what the SMS told, and event.payment_id is your own id.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// In your panel, behind your own check:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("Not in the bank's statement".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit has what the SMS told, and $event->paymentId is your own id.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// In your panel, behind your own check:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: "Not in the bank's statement");
```

These functions return `false` when the deposit was already decided. The [JSON API](#json-api) and the sample page of the deposits do the same, and store the ID of the signed-in user.

- **A deposit that matches no payment** sends `DepositNeedsReview`. Confirm it with the ID of its payment: `PaymentID` in Go, `payment_id` in Rust, and the second argument in PHP.
- **A payment without an SMS**, such as a transfer to the Sheba, is confirmed with `ConfirmPayment` in Go, `confirm_payment` in Rust, or `CardToCard::confirmPayment()` in PHP.

In this mode, `review_above`, `check_balance`, and the switch in the app have no effect, because your application decides about every deposit.

### Deposit fields

Each event has the whole deposit, and so do the API and the functions. A value that the bank's SMS doesn't have is `null`. It is never left out or guessed:

```json
{
  "id": 3,
  "status": "review",
  "card": "1",
  "sender": "+985000",
  "amount": 2501370,
  "received_at": 1798372950,
  "payer_card": "4821",
  "payer_name": null,
  "balance_follows": true,
  "payment": "A-7",
  "decided_by": null,
  "decided_at": null,
  "reason": null
}
```

| Field | Description |
| --- | --- |
| `amount` | The exact amount of the deposit, in rials |
| `received_at` | The time of the SMS, in Unix seconds |
| `payer_card` | The last four digits of the card that paid |
| `payer_name` | Who paid |
| `balance_follows` | Whether the balance matches the previous SMS. `false` means that the SMS may be forged, and `null` means that it can't be checked |
| `payment` | Your own ID of the payment that has this amount, or that this deposit paid |
| `status` | `review` waits for a decision and has a payment. `unmatched` waits and has none. `matched` confirmed its payment. `rejected` and `dismissed` were for no payment. `held` is for a card that [several shops](#connecting-an-android-phone) have |

`payer_card` and `payer_name` need the latest version of the app.

### Audit log

The package stores each decision in your database. A deposit has `decided_by`, `decided_at`, and `reason`, and a payment has `decided_by`. For a decision in the app, `decided_by` is the phone, such as `phone:3`.

If you keep a log of your own, the `PaymentConfirmed` event has `by`, `byHand`, and the deposit. The deposit is `null` when there was no SMS.

## How a deposit is matched

The package adds 1 to 999 tomans to the amount of each order, and never subtracts anything. For 15 minutes, no other payment gets the same amount, so the amount alone identifies the payment of a deposit.

An amount that was used in the last three days is used again only when no other is left near the price. Then the one that has been free the longest comes first, and the amounts of customers who said that they paid come last. If your shop has more than about 300 orders a day at one price, raise [`max_extra`](#all-settings), so that a very late transfer can't pay the order of another customer.

| What happens | What the package does |
| --- | --- |
| The customer pays the exact amount | The payment is confirmed automatically, or waits for [your application](#confirming-in-your-application) if you chose that |
| The SMS comes after the customer's 10 minutes | It is still confirmed, up to 15 minutes from the start |
| The phone was offline | The time of the SMS counts, not the time it reached the site. The Android app sends the deposit when the phone is online again |
| The customer rounds the amount | The deposit waits until you choose its order |
| The balance doesn't match the previous SMS | The deposit waits for you, because the SMS may be forged |
| The amount is above your own limit | It always waits for you |

The gateway takes no new payments while no phone is connected, or when an Android phone hasn't contacted the site for 60 minutes. This way, a customer doesn't pay when no one can see the deposit.

## Daily use of the app

The first screen shows what needs your attention, and then the payments that wait for a deposit.

<p><img src="docs/images/app-home.webp" alt="The list of what needs you, and the payments that wait" width="240"> <img src="docs/images/app-deposit.webp" alt="A deposit without an order, and the orders that it may be for" width="240"> <img src="docs/images/app-unread.webp" alt="A tap on the amount teaches the app a new SMS" width="240"></p>

- **Items that need you** are at the top: a deposit without an order, an SMS that the app couldn't read, or a missing permission.
- **Confirm a payment by hand** when you see its money in your account.
- **Teach the app a new SMS** by tapping its amount. The app then reads similar messages by itself.
- **Turn off automatic confirmation** for a shop to confirm each deposit yourself.
- **Check the health of a shop** to see what stops the automatic confirmation, with a button to fix it.

If a shop [confirms in its own panel](#confirming-in-your-application), the app shows no button to confirm for it, and only reports its deposits.

## Configuration

Your application provides the settings, for example from the table that an admin edits. The package reads nothing from `.env`. It calls your function in every operation and doesn't keep the result, so a change applies at once, also in Octane and queue workers:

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

### Fixed settings

A setting that your function doesn't return comes from the fixed settings. In PHP, they are in `config/card-to-card.php`. To create this file, run `php artisan vendor:publish --tag=card-to-card-config`. An empty value counts as not set. In Go and Rust, they are in your code:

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

### All settings

The names in Rust are the same as in PHP, except `pay_for` and `reserve_for`:

| PHP | Go | Default | Description |
| --- | --- | --- | --- |
| `shop` | `Shop` | The name of your application | The shop's name, in the customer's JSON and in the app |
| `logo` | `Logo` | None | The address of a square logo |
| `pay_url` | `PayURL` | None | The page where the customer pays, with `{token}` in it |
| `confirm` | `Confirm` | `phone` | Who confirms a deposit: `phone`, or [`application`](#confirming-in-your-application) |
| `minutes` | `PayFor` | 10 minutes | The customer's time to pay |
| `reserve_minutes` | `ReserveFor` | 15 minutes | How long no other payment gets the same amount |
| `max_extra` | `MaxExtra` | 999 | The most tomans that are added to an order |
| `review_above` | `ReviewAbove` | None | Payments of this amount or more always wait for you. In PHP it is in tomans |
| `check_balance` | `CheckBalance` | `true` | Whether a deposit waits when its balance doesn't match the previous SMS |
| `phone_timeout` | `PhoneTimeout` | 60 minutes | If an Android phone doesn't contact the site for this long, the gateway takes no new payments |
| `sms_patterns` | `SMSPatterns` | None | Regular expressions for an unusual SMS, with the groups `amount`, `balance`, `account`, `unit`, `payerCard`, and `payerName`. Only the first is required |
| `connection` | `Connection` | Your default | The database connection of the tables |
| `tables` | `Tables` | Next section | The names of the tables |

`connection` and `tables` can only be fixed settings, because the migrations need them too. The cards are [in your database](#adding-your-card), not in the settings.

### Table names and columns

Change the names before you copy the migrations. On PostgreSQL, a name may include a schema, which must already exist:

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

In PHP, the migrations read these names when they run. In Go and Rust, the publish command writes them into the files.

The tables of Go and Rust are the same. Those of PHP differ from them: only PHP has `card` in `card_to_card_amounts`. An application in PHP and one in Go or Rust can't share these tables, even though the migrations have the same names. To move a shop to another language, create new tables in it. Amounts are in rials. Times that end in `_at` are Unix seconds, except `created_at` and `updated_at`.

| Table | Columns |
| --- | --- |
| `card_to_card_payments` | `id`, `token`, `payment_id` (your own ID), `gateway`, `card`, `cards`, `amount`, `payable`, `callback_url`, `status`, `started_at`, `expires_at`, `reserved_until`, `claimed_at`, `paid_at`, `decided_by`, `created_at`, `updated_at` |
| `card_to_card_deposits` | `id`, `device_id`, `sms_id`, `card`, `sender`, `amount`, `balance_follows`, `payer_card`, `payer_name`, `status`, `card_to_card_payment_id`, `received_at`, `decided_by`, `decided_at`, `reason`, `created_at`, `updated_at` |
| `card_to_card_cards` | `id`, `number`, `holder`, `bank`, `account`, `sheba`, `removed_at`, `created_at`, `updated_at` |
| `card_to_card_devices` | The phones: `id`, `name`, `code_hash`, `code_expires_at`, `public_key`, `key_hash`, `heard`, `cards`, `last_seen_at`, `revoked_at`, `created_at`, `updated_at` |
| `card_to_card_amounts` | `id`, `payable`, `reserved_until`, and `card` in PHP. Its unique index keeps two payments from one amount |
| `card_to_card_options` | `name`, `value`: what the shop changes in the app |

You may add columns and indexes in your own migrations. Don't remove these columns or the unique indexes, because the package needs them.

### Deleting old rows

The package never deletes payments or deposits. In a large shop, delete the old ones on a schedule. This example keeps one year, and uses the indexes of the tables:

```go
// In laravel.Options of your main.go. It needs "go.laravel.com/schedule" and "go.laravel.com/db".
Schedule: func(_ context.Context, s *schedule.Schedule) {
	s.Call("delete-old-payments", func(ctx context.Context) error {
		old := time.Now().AddDate(-1, 0, 0).Unix()
		if _, err := db.Table("card_to_card_payments").WhereIn("status", []string{"pending", "paid"}).
			Where("started_at", "<", old).Delete(ctx); err != nil {
			return err
		}
		_, err := db.Table("card_to_card_deposits").WhereIn("status", []string{"matched", "unmatched", "review", "held", "dismissed", "rejected"}).
			Where("received_at", "<", old).Delete(ctx)

		return err
	}).Hourly()
},
```

```rust
use laravel::db::{self, col};
use laravel::time::ToSpan;

// In the ApplicationBuilder of your application:
.with_schedule(|schedule, _| {
    schedule.call(|| async {
        let old = (laravel::now() - 1.year()).timestamp().as_second();
        db::table("card_to_card_payments")
            .filter(col("status").is_in(["pending", "paid"]) & col("started_at").lt(old))
            .delete()
            .await?;
        db::table("card_to_card_deposits")
            .filter(col("status").is_in(["matched", "unmatched", "review", "held", "dismissed", "rejected"]) & col("received_at").lt(old))
            .delete()
            .await?;

        laravel::Result::Ok(())
    }).hourly();
})
```

```php
// routes/console.php
Schedule::call(function () {
    $old = now()->subYear()->getTimestamp();
    DB::table('card_to_card_payments')->whereIn('status', ['pending', 'paid'])->where('started_at', '<', $old)->delete();
    DB::table('card_to_card_deposits')->whereIn('status', ['matched', 'unmatched', 'review', 'held', 'dismissed', 'rejected'])
        ->where('received_at', '<', $old)->delete();
})->hourly();
```

If the tables already have millions of old rows, first delete them in parts, such as one month at a time. A deleted payment can't be verified again, so keep the result in your own order. Keep the other tables, which stay small.

## Security

- **Keys:** the key that signs the requests of an Android phone never leaves the phone. The site stores only the public key. For an iPhone, the site stores only the hash of its key.
- **Messages:** from a deposit SMS, the app sends only the amount, the time, the sender, whether the balance matches, and the payer's name and last four card digits if the SMS has them. No other SMS leaves an Android phone. [An iPhone](#connecting-an-iphone) sends the SMS of the bank that you choose, and the site doesn't store their text.
- **App lock:** the app opens with a pattern, or with the phone's fingerprint or face, and locks one minute after you leave it. It protects only the app. The bank's SMS are also in the phone's SMS app, so lock the phone too.
- **Forged messages:** the sender of an SMS can be forged. For this reason, a deposit whose balance doesn't match the previous SMS waits for you. To review large payments every time, set `review_above`, or [confirm in your application](#confirming-in-your-application).
- **Lost phones:** disconnect a lost phone with `card-to-card:phones --revoke=1`, or in your admin panel.

## Upgrading

The [changelog](https://github.com/spirket/laravel-card-to-card/blob/main/CHANGELOG.md) has every change. These versions need a change in your application:

### Upgrading to 0.8

- **Migrations:** [publish the migrations](#publishing-the-migrations) again and run them. The package needs the new migration, which adds two columns to the table of the phones.
- **Sample pages:** if you use the sample page of the phones, copy `phones`, `phones.js`, and `style.css` again to get the steps for the iPhone.

If you upgrade from a version before 0.7.2, the same command also copies the migration that adds two indexes to the table of the payments. While it runs on PostgreSQL, no payment can start or be confirmed, which took 11 seconds with 5 million payments in one measurement. In a large shop, run it at a quiet hour.

### Upgrading to 0.7

1. [Publish the migrations](#publishing-the-migrations) and run them. They keep their old names, so your tables stay, and only the new columns are added.
2. Add [the routes](#adding-the-routes) of the phone and the customer. With the prefix `card-to-card`, or your old `CARD_TO_CARD_PATH`, the connected phones stay connected.
3. Move your `CARD_TO_CARD_…` variables to the [configuration](#configuration), because the package no longer reads them. In PHP, publish the configuration file again if you have a copy.
4. Show the payment on your own page, or publish the [sample pages](#sample-pages), and set `pay_url` to the address of the page.
5. In Rust, use `CardToCardServiceProvider::new()`, and `routes::<User>` with your own user.

### Upgrading to 0.6

1. Move the cards from `.env` or the settings to [a seeder](#adding-your-card). Run the migrations, and then the seeder. The cards that a manager added in 0.5.0 stay.
2. In the app, remove the shop, connect it again, and choose the bank's SMS of each card, because the cards have new IDs. Do this when no payment is open, or confirm that payment by hand.
3. Replace the manager's pages of the package, such as `Phones::routes()` and `Cards::routes()`, with the [JSON API](#json-api).

## Roadmap and contributing

These features are planned for the next versions: a picture of the customer's receipt, a list of payments with filters, and a monthly report.

The package is open source. The Android app is free to use, and its source isn't public. To work on the package, read [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md).

## License

A [Spirket](https://spirket.github.io) package, made by [Morteza Negahi](https://github.com/m-negahi). [MIT](LICENSE).
