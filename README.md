# Card to card payments for Laravel

Card to card (کارت به کارت) payments that confirm themselves, for shops without a payment gateway. For Laravel Go, Laravel Rust, and Laravel for PHP. An app on the shop's Android phone reads the bank's deposit SMS and tells the site. The money goes straight to the shop's account, and no other server is involved.

- [Download the app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [Read the guide](https://spirket.github.io/laravel-card-to-card/)
- [راهنمای فارسی](https://spirket.github.io/laravel-card-to-card/fa/)

If the app reads an SMS wrong, please [send it to us](https://github.com/spirket/laravel-card-to-card/issues) with your numbers changed.

## Install

It is a gateway named `card-to-card` for [laravel-pardakht](https://github.com/spirket/laravel-pardakht), so your code is the same as for Zarinpal or a bank.

```shell go
go get github.com/spirket/laravel-card-to-card
```

```shell rust
cargo add laravel-pardakht laravel-card-to-card
```

```shell php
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

### The tables

Copy the migrations into your application, look at them, and run them with your own:

```shell go rust
laravel card-to-card:publish migrations
laravel migrate
```

```shell php
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```

They go to `database/migrations`, and a file that is there stays as it is. In Go, the command shows the lines to add to `All` in `database/migrations/migrations.go`. For other names, a schema, or another connection, [change the settings](#names-and-schema-of-the-tables) before you copy them.

PHP has three tags for `vendor:publish`: `card-to-card-migrations`, `card-to-card-views` for the [sample pages](#sample-pages), and `card-to-card-config` for the [settings](#settings).

### The routes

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

The phones are connected to this address, so don't change `card-to-card` later. The routes of the [admin panel](#the-json-api) are apart from these.

### Your card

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

```shell go rust
laravel db:seed cards
```

```shell php
php artisan db:seed --class=CardSeeder
```

It does nothing when there are cards already, so it never undoes what you change later. For more than one card, add each of them there. The customer chooses among the cards whose phone is connected.

Then [install the app](#the-app) on the phone that gets the bank's SMS, and [connect it](#connect-the-phone). Until then the gateway takes no payment.

### Account number and Sheba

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

## The app

The app is ready to install. It needs Android 8 or later, and its screens are in Persian.

1. On the phone that gets the bank's SMS, download [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk).
2. Open the file. Android asks once whether your browser may install apps. Allow it.
3. Open the app and draw a lock pattern. The app then opens with the pattern, or with the phone's fingerprint or face.

If the phone doesn't let the app read SMS, open the app's settings in Android, tap the three dots at the top, and choose "Allow restricted settings". Newer versions of Android ask for this when an app doesn't come from a store.

To update, install the new file over the old one. Your shops stay in the app.

## Connect the phone

Run this on your site, and scan its QR code with the app within 10 minutes. The site needs HTTPS.

```shell go rust
laravel card-to-card:pair "Shop phone"
```

```shell php
php artisan card-to-card:pair "Shop phone"
```

Then show the app the bank's SMS of each card. The list of messages stays on the phone.

<p><img src="docs/images/app-choose-sms.webp" alt="The app asks which SMS is a deposit to the card" width="240"> <img src="docs/images/app-reading.webp" alt="The app shows the amount that it read in the SMS" width="240"></p>

One phone can serve several shops, also when they share a card. Connect each shop in the same way.

The command `card-to-card:phones` lists the phones, and `--revoke=1` cuts off a lost one.

## Connect an iPhone

An iPhone needs no app. An automation in Apple's Shortcuts app sends each SMS of the bank to your site, and the site reads it there. The iPhone is the seller's: customers install nothing.

Make a key for each card whose SMS comes to the iPhone. The command takes the card's ID, and your panel can do the same:

```shell go rust
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell php
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

```go
key, err := cardtocard.PairIPhone(r, card.ID, "Shop iPhone") // key.Address and key.Key
```

```rust
let key = pair_iphone(&card.id, "Shop iPhone").await?; // the address and the key, or None without such a card
```

```php
$key = CardToCard::pairIPhone($card->id, 'Shop iPhone'); // $key->address and $key->key, or null without such a card
```

The JSON API has it as `POST /iphones` with `card` and `name`, which answers with `phone`, `address`, `key`, and `expires_at`. The sample page for the phones shows the steps with a button to copy each value.

<p><img src="docs/images/iphone-page.webp" alt="The sample page with the steps for the iPhone, the address, and the key" width="560"></p>

### The automation

The site needs HTTPS. Do this once for each card:

1. Open Shortcuts, go to **Automation**, tap **+**, and choose **Message**.
2. In **Sender**, choose who the bank's SMS comes from. Choose **Run Immediately**, or on iOS 27 leave **Confirm Before Run** off and turn **Automation** on.
3. Add the action **Get Contents of URL**, and write the address in it.
4. Open the action's details. Set **Method** to **POST** and **Request Body** to **JSON**, and add three fields of the type **Text**:

| Field | Value |
| --- | --- |
| `key` | The key |
| `text` | **Shortcut Input**, and in it **Content** |
| `sender` | **Shortcut Input**, and in it **Sender** |

5. Run it once with the play button. If the iPhone asks whether it may connect to your site, choose **Always Allow**. This first request connects the iPhone, and must come within 24 hours.

If nothing comes while the iPhone is locked, open the automation's details, and turn on **Allow Running When Locked** under **Privacy**.

### What the site does with an SMS

A deposit is matched as from the Android app, with the same events and the same decisions. The site keeps the amount, the time, the sender, and who paid. It never keeps the text, and it passes over a message with a one-time password.

`last_sms` of a phone says what its last message was:

| `last_sms` | What it means |
| --- | --- |
| `test` | The automation reached the site without an SMS |
| `deposit`, `withdrawal` | The SMS was read |
| `another_account` | It was for another account of yours at the same bank |
| `unreadable` | It looks like a deposit, but its amount wasn't read. Add a pattern to [`sms_patterns`](#settings) |
| `other` | It wasn't about money in the account |

### What is different on an iPhone

- **An SMS isn't sent again.** When the iPhone is offline or your site is down at that moment, the deposit doesn't reach the site. Confirm its payment by hand in your panel, or with `card-to-card.deposits` of the [sample pages](#sample-pages).
- **An iPhone always counts as online**, because it speaks only when an SMS comes. `phone_timeout` isn't about it. When you take the iPhone away, cut it off.
- **The balance keeps forged messages out.** A deposit whose balance doesn't follow from the message before it waits for a person, and so do the next ones until you confirm one of them. After an SMS that never came, one confirmation by hand puts it right.
- **Write the card's account number** when you have several accounts at one bank. Then the SMS of the others are passed over.
- **One phone for each card.** With an Android phone and an iPhone on one card, each deposit is reported twice, and the second one waits without an order.

Whoever has the key can report deposits to its card, but can't confirm a payment, see your orders, or change anything. The site stores only the key's hash, so for a lost key cut the phone off with `card-to-card:phones --revoke=1` and make another.

## Your admin panel

The shop's manager can add cards and connect phones in your own panel. Call the package in your code, or add its JSON API and write only the page.

```go
card, err := cardtocard.AddCard(r, cardtocard.Card{Number: "6104331234567890", Holder: "سارا احمدی", Bank: "بانک ملت"})

cards, err := cardtocard.Cards(r)
changed, err := cardtocard.ChangeCard(r, cardtocard.Card{ID: card.ID, Holder: "سارا احمدی", Bank: "بانک ملت"})
removed, err := cardtocard.RemoveCard(r, card.ID)

phones, err := cardtocard.Phones(r)
link, err := cardtocard.Pair(r, "Shop phone") // a link and a QR code
cut, err := cardtocard.Revoke(r, phones[0].ID)
```

```rust
use laravel_card_to_card::{Card, add_card, cards, change_card, pair, phones, remove_card, revoke};

let card = add_card(Card {
    number: "6104331234567890".into(),
    holder: "سارا احمدی".into(),
    bank: "بانک ملت".into(),
    ..Default::default()
})
.await??;

let list = cards().await?;
let changed = change_card(Card { bank: "ملت".into(), ..card.clone() }).await??;
let removed = remove_card(&card.id).await?;

let connected = phones().await?;
let link = pair("Shop phone").await?; // a link and a QR code
let cut = revoke(connected[0].id).await?;
```

```php
use Negahi\CardToCard\Facades\CardToCard;

$card = CardToCard::addCard('6104331234567890', 'سارا احمدی', 'بانک ملت');

CardToCard::cards();
CardToCard::changeCard($card->id, 'سارا احمدی', 'بانک ملت');
CardToCard::removeCard($card->id);

CardToCard::phones();
CardToCard::pair('Shop phone'); // a link and a QR code
CardToCard::revoke(CardToCard::phones()[0]->id);
```

A new card shows up in the app by itself, which asks for the bank's SMS of it. Customers see the card after that. A card that is removed gets no new payment, and a deposit that was on its way to it is still confirmed. The number of a card can't be changed, so for another number add another card.

The cards are cached for a minute, and each of these functions clears the cache. So don't write in the table yourself.

A wrong card number or Sheba is refused, with the field that is wrong: `*CardError` in Go, `CardError` in Rust, and the exception `WrongCard` in PHP.

### The JSON API

One line adds the API, behind your own check, here `ManageShop`:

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
> Whoever can use this API decides where your customers' money goes, and can confirm payments. A login alone isn't enough when your customers have accounts too.

| Request | What it does |
| --- | --- |
| `GET /cards` | `cards`, a list of what is below |
| `POST /cards` | Adds a card from `number`, `holder`, `bank`, `account`, and `sheba`, and answers with it. Only the first two are required |
| `PUT /cards/1` | Writes all of these again except the number, and answers with the card |
| `DELETE /cards/1` | Takes the card away from new payments |
| `GET /phones` | `phones`, each with `id`, `name`, `cards`, `last_seen_at`, `online`, `iphone`, and [`last_sms`](#what-the-site-does-with-an-sms) |
| `POST /phones` | Makes a link for a phone with this `name`: `phone`, `qr`, `url`, `address`, `code`, and `expires_at` |
| `POST /iphones` | Makes a key for [an iPhone](#connect-an-iphone) with this `name` that gets the SMS of `card`: `phone`, `address`, `key`, and `expires_at` |
| `GET /phones/1` | `connected`, whether the phone has used its link |
| `DELETE /phones/1` | Cuts the phone off |
| `GET /payments` | `payments` that wait for their money, each with `payment` (your own id), `gateway`, `amount`, `payable`, `cards`, `started_at`, `expires_at`, and `claimed` |
| `POST /payments/A-7/confirm` | Confirms a payment without an SMS, such as a transfer to the Sheba |
| `GET /deposits` | `deposits` that wait for a decision. With `?status=rejected`, or another [status](#what-a-deposit-tells), the newest 100 of those |
| `POST /deposits/3/confirm` | Confirms the payment of the deposit, or the one in `payment` when the deposit has none |
| `POST /deposits/3/reject` | Rejects the deposit, with a `reason` if you like |

A change without an answer has the status 204. What isn't there is 404, and a deposit or payment that somebody decided before is 409.

A card is like this:

```json
{
  "id": "1",
  "number": "6037991234567893",
  "holder": "سارا احمدی",
  "bank": "بانک ملی",
  "account": "",
  "sheba": "",
  "phone": "online"
}
```

Its `phone` is `online` when customers see the card, `away` when its phone was silent for too long, and `none` until the bank's SMS of it is chosen in the app. A wrong card gets the status 422 with `message`, `field`, and `taken`, which is true when another card has the number. In web routes, send your CSRF token too, in the header `X-CSRF-TOKEN`.

### Sample pages

Four Persian pages that only use this API come with the package, without any library: the payment page, and the manager's pages for the cards, the phones, and the deposits. One command copies them, and then they are yours to change:

```shell go rust
laravel card-to-card:publish views
```

```shell php
php artisan vendor:publish --tag=card-to-card-views
```

The pages go to `resources/views/vendor/card-to-card`, as Blade in PHP, and to `resources/views/card-to-card` in Go, and their scripts, style, and fonts to `public/vendor/card-to-card`. The package itself uses none of them, so add a route for each one that you want, and put the manager's pages behind the same check as the API:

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

If you gave the routes other addresses, change `base` in the first lines of `pay.js` and `api.js`.

<p><img src="docs/images/deposits-page.webp" alt="The sample page with the deposits that wait for a decision, and who paid each" width="560"></p>

<p><img src="docs/images/cards-page.webp" alt="The sample page with the list of cards, and the form for a new one" width="560"></p>

<p><img src="docs/images/connect-page.webp" alt="The sample page with the QR code, the address, and the code" width="560"></p>

### The link for a phone

Show what you want of the link that connects a phone:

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

It works once, for 10 minutes. `Connected` in Go, `connected` in Rust, and `CardToCard::connected($link->phone)` in PHP tell you when the phone has used it.

## Take a payment

Start and verify as with [any other gateway](https://github.com/spirket/laravel-pardakht#take-a-payment), with the gateway `card-to-card`:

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

The page is your own, in your own design. One address gives all that it shows, by the payment's token, which is `Token` of the payment that you started:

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
    { "id": "1", "number": "6037991234567893", "holder": "سارا احمدی", "bank": "بانک ملی", "account": "", "sheba": "" }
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

The amounts are in rials, and the customer must transfer `payable` exactly. The times are Unix seconds. Ask again every few seconds, and follow the `status`:

| `status` | What it means |
| --- | --- |
| `pending` | The customer has time to pay |
| `review` | The money came, and waits for the shop's decision |
| `paid` | It is confirmed. Send the customer to `back_url`, where you verify the payment |
| `expired` | The time is over. A deposit that comes late can still pay it |

`POST /card-to-card/payments/{token}/claim` notes that the customer says they paid, which brings the payment to the top of the shop's list. In your own code, the same is `Payment` and `Claim` in Go, `payment` and `claim` in Rust, and `CardToCard::payment()` and `CardToCard::claim()` in PHP.

An SPA shows this in place, with the token from your own API. For a page with its own address, such as the [sample page](#sample-pages), set `pay_url` in the [settings](#settings) to `https://shop.example/pay/{token}`. The payment then redirects there, as with any other gateway.

<p><img src="docs/images/pay-page.webp" alt="The sample payment page, with the amount and two cards" width="280"></p>

### Deliver the order

The customer may close the page before the deposit is confirmed, so deliver the order in this event too:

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

`DepositNeedsReview` tells you that a deposit waits for a person. A listener runs in the request that brought the deposit, so queue what takes long.

## Confirm in your application

By default the phone confirms a deposit that has the exact amount of a payment. When the decision belongs in your panel, with your own access control, set `confirm` to `application` in the [settings](#settings):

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

The app then only reports. It has no button to confirm, and the site refuses a phone that tries. Nothing is paid until your application decides:

1. A deposit comes that has the amount of a payment, and the package sends `DepositMatched`. The customer's page shows `review`.
2. Your application tells the person who may decide.
3. That person confirms or rejects it, and the package sends `PaymentConfirmed` when it is confirmed.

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

They return false when somebody decided before. The [JSON API](#the-json-api) and the sample page of the deposits do the same, with the id of the signed-in user.

A deposit whose amount fits no payment sends `DepositNeedsReview`. Confirm it with the id of its payment: `PaymentID` in Go, `payment_id` in Rust, and the second argument in PHP. A payment without any SMS, such as a transfer to the Sheba, is confirmed with `ConfirmPayment`, `confirm_payment`, or `CardToCard::confirmPayment()`.

In this mode `review_above`, `check_balance`, and the switch in the app have no effect, because your application decides about every deposit.

### What a deposit tells

Each event has the whole deposit, and so do the API and the functions. What the bank's SMS doesn't say is `null`, never left out or guessed:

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

| Field | What it is |
| --- | --- |
| `amount` | The exact amount that came, in rials |
| `received_at` | The time of the SMS, in Unix seconds |
| `payer_card` | The last four digits of the card that paid |
| `payer_name` | Who paid |
| `balance_follows` | Whether the balance follows from the SMS before. `false` may be a forged SMS, and `null` means that nobody can tell |
| `payment` | Your own id of the payment with this amount, or that it paid |
| `status` | `review` or `unmatched` when it waits, with or without a payment. `matched` paid it, and `rejected` and `dismissed` were for none. `held` is a card that [several shops](#connect-the-phone) have |

`payer_card` and `payer_name` need the newest version of the app.

### The audit log

Each decision stays in your database: `decided_by`, `decided_at`, and `reason` of a deposit, and `decided_by` of a payment. A decision in the app has the phone, such as `phone:3`. For a log of your own, `PaymentConfirmed` has `by`, `byHand`, and the deposit, which is `null` when there was no SMS.

## How a deposit is matched

Each payment gets 1 to 999 tomans more than its order, never less. No other payment gets the same amount for 15 minutes, so the amount alone says whose deposit it is.

| What happens | What the package does |
| --- | --- |
| The customer pays the exact amount | The payment is confirmed by itself, or waits for [your application](#confirm-in-your-application) if you chose that |
| The SMS comes after the customer's 10 minutes | It is still confirmed, up to 15 minutes from the start |
| The phone was offline | The time of the SMS decides, not the time it reached the site. The deposit is sent when the phone is back |
| The customer rounds the amount | The deposit waits in the app, where you pick its order |
| The balance in the SMS doesn't follow from the one before | The deposit waits for you, because the SMS may be forged |
| The amount is above your own limit | It always waits for you |

While no phone is connected, or the phone was silent for 60 minutes, the gateway takes no new payment. So no customer pays when nobody would notice.

## Every day in the app

<p><img src="docs/images/app-home.webp" alt="The list of what needs you, and the payments that wait" width="240"> <img src="docs/images/app-deposit.webp" alt="A deposit without an order, and the orders that it may be for" width="240"> <img src="docs/images/app-unread.webp" alt="A tap on the amount teaches the app a new SMS" width="240"></p>

- **What needs you** is at the top: a deposit without an order, an SMS that wasn't read, or a permission that is missing.
- **Confirm by hand** any payment that waits, when you see its money in your account.
- **Teach a new SMS** with a tap on its amount. The next ones like it are read by themselves.
- **Turn the automatic confirmation off** for a shop to confirm each deposit yourself.
- **A shop that confirms in its own panel** has no button to confirm here. The phone only reports its deposits.
- **Health** of each shop shows what stops the automatic confirmation, and a button to put it right.

## Settings

Your application gives the settings, for example from the table that an admin edits. Nothing is read from `.env`. The package calls your function in every operation and keeps nothing of it, so a change works at once, also in Octane and queue workers:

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

What it doesn't give comes from the fixed settings. In PHP they are in `config/card-to-card.php`, which `php artisan vendor:publish --tag=card-to-card-config` makes, and an empty value counts as not given. In Go and Rust they are in code:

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

Rust has the names of PHP, except `pay_for` and `reserve_for`.

| PHP | Go | Unless you set it | What it is |
| --- | --- | --- | --- |
| `shop` | `Shop` | The name of your application | The shop's name, in the customer's JSON and in the app |
| `logo` | `Logo` | None | The address of a square logo |
| `pay_url` | `PayURL` | None | The page where the customer pays, with `{token}` in it |
| `confirm` | `Confirm` | `phone` | Who confirms a deposit: `phone`, or [`application`](#confirm-in-your-application) |
| `minutes` | `PayFor` | 10 minutes | The customer's time to pay |
| `reserve_minutes` | `ReserveFor` | 15 minutes | For how long no other payment gets the same amount |
| `max_extra` | `MaxExtra` | 999 | The most tomans that are added to an order |
| `review_above` | `ReviewAbove` | None | Payments of this amount or more always wait for you. In PHP it is in tomans |
| `check_balance` | `CheckBalance` | `true` | Whether a deposit waits when its balance doesn't follow from the SMS before |
| `phone_timeout` | `PhoneTimeout` | 60 minutes | After how long without a word from the phone the gateway stops |
| `sms_patterns` | `SMSPatterns` | None | Regular expressions for an unusual SMS, with the groups `amount`, `balance`, `account`, `unit`, `payerCard`, and `payerName`. Only the first is required |
| `connection` | `Connection` | Your default | The database connection of the tables |
| `tables` | `Tables` | Below | The names of the tables |

The last two are only fixed settings, because the migrations need them too. The cards aren't here, because they are [in your database](#your-card).

### Names and schema of the tables

Change the names before you copy the migrations. On PostgreSQL a name can have a schema, which must exist:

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

In PHP the migrations read these names when they run. In Go and Rust the command writes them in the files that it copies.

The three languages have the same tables. Amounts are rials, and times that end in `_at` are Unix seconds, except `created_at` and `updated_at`.

| Table | Columns |
| --- | --- |
| `card_to_card_payments` | `id`, `token`, `payment_id` (your own id), `gateway`, `card`, `cards`, `amount`, `payable`, `callback_url`, `status`, `started_at`, `expires_at`, `reserved_until`, `claimed_at`, `paid_at`, `decided_by`, `created_at`, `updated_at` |
| `card_to_card_deposits` | `id`, `device_id`, `sms_id`, `card`, `sender`, `amount`, `balance_follows`, `payer_card`, `payer_name`, `status`, `card_to_card_payment_id`, `received_at`, `decided_by`, `decided_at`, `reason`, `created_at`, `updated_at` |
| `card_to_card_cards` | `id`, `number`, `holder`, `bank`, `account`, `sheba`, `removed_at`, `created_at`, `updated_at` |
| `card_to_card_devices` | The phones: `id`, `name`, `code_hash`, `code_expires_at`, `public_key`, `key_hash`, `heard`, `cards`, `last_seen_at`, `revoked_at`, `created_at`, `updated_at` |
| `card_to_card_amounts` | `id`, `card`, `payable`, `reserved_until`. Its unique index keeps two payments from one amount |
| `card_to_card_options` | `name`, `value`: what the shop changes in the app |

You can add columns and indexes of your own in your migrations. Keep these columns and the unique indexes, which the package needs.

## Safety

- The key that signs a phone's requests never leaves the phone. The site has only its public half.
- Of a deposit SMS, only the amount, time, and sender go to your site, with whether its balance is right, and the last four digits of the payer's card and their name if the SMS has them. No other SMS leaves an Android phone. [An iPhone](#connect-an-iphone) sends the SMS of the bank that you choose, and the site doesn't keep their text.
- The app opens with a pattern, or with the fingerprint or face of the phone, and locks after a minute away. It guards only the app: whoever unlocks the phone can read the bank's SMS in the SMS app, so lock the phone too.
- The sender of an SMS can be forged. So a deposit whose balance doesn't follow from the SMS before it waits for a person. Set `review_above` to have large payments always wait, or [confirm in your application](#confirm-in-your-application).
- When a phone is lost, cut it off at the site with the command `card-to-card:phones --revoke=1` or in your admin panel.

## Good to know

- The app is for Android, and [an iPhone](#connect-an-iphone) works without one. What comes next is the customer's receipt picture, a list of payments with filters, and a monthly report.
- The three languages have the same tables, the same API, and the same sample pages, and the app works with each of them.
- The package is open source. The app is free to use, and its source isn't public.
- To work on the package, read [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md).

## License

[MIT](LICENSE)
