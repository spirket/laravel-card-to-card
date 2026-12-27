# Card to card payments for Laravel

Card to card (کارت به کارت) payments that confirm themselves, for shops without a payment gateway. For Laravel Go, Laravel Rust, and Laravel for PHP. An app on the shop's Android phone reads the bank's deposit SMS and tells the site. The money goes straight to the shop's account, and no other server is involved.

- [Download the app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk)
- [Read the guide](https://spirket.github.io/laravel-card-to-card/)
- [راهنمای فارسی](https://spirket.github.io/laravel-card-to-card/fa/)

> [!WARNING]
> This is a first version for trying out. It hasn't been used yet with a real bank SMS on a real phone. Try it with small payments to your own card first, and please [send us](https://github.com/spirket/laravel-card-to-card/issues) an SMS that it reads wrong, with your numbers changed.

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

The payment page shows them under the card, each with a copy button. The deposit comes to the same account, so the same SMS confirms it. A transfer to a Sheba can take hours, though. A deposit that comes after 15 minutes waits in the app, where you confirm its order by hand.

## The app

The app is ready to install. It needs Android 8 or later, and its screens are in Persian.

1. On the phone that gets the bank's SMS, download [card-to-card.apk](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk).
2. Open the file. Android asks once whether your browser may install apps. Allow it.
3. Open the app and draw a lock pattern. The app then opens with the pattern, or with the phone's fingerprint or face.

If the phone doesn't let the app read SMS, open the app's settings in Android, tap the three dots at the top, and choose "Allow restricted settings". Newer versions of Android ask for this when an app doesn't come from a store.

To update, install the new file over the old one. Your shops stay in the app. If you tried a test version before, uninstall that one first and connect the phone again.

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
    .group(laravel_card_to_card::routes);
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
| `PUT /cards/1` | Writes all of these again except the number, and answers with `done` |
| `DELETE /cards/1` | Takes the card away from new payments, and answers with `done` |
| `GET /phones` | `phones`, each with `id`, `name`, `cards`, `last_seen_at`, and `online` |
| `POST /phones` | Makes a link for a phone with this `name`: `phone`, `qr`, `url`, `address`, `code`, and `expires_at` |
| `GET /phones/1` | `connected`, whether the phone has used its link |
| `DELETE /phones/1` | Cuts the phone off, and answers with `done` |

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

Two pages that use this API are in [examples/admin](https://github.com/spirket/laravel-card-to-card/tree/main/examples/admin), in Persian, without any library. Open them in a browser to see how they work, and copy them or only the idea.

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

### Change the look

Put your own copy of the payment page in `resources/views/vendor/card-to-card`, and it takes the place of the package's page.

- **Go:** `laravel vendor:publish card-to-card pay` copies `pay.html`.
- **Rust:** copy `pay.html` from the [views of the crate](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views).
- **PHP:** `php artisan vendor:publish --tag=card-to-card-views` copies `pay.blade.php`.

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

The customer sees the exact amount and the cards, each with a copy button, and the time that is left:

<p><img src="docs/images/pay-page.webp" alt="The payment page, with the amount and two cards" width="280"></p>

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

`DepositNeedsReview` tells you that a deposit waits in the app for a person.

## How a deposit is matched

Each payment gets 1 to 999 tomans more than its order, never less. No other payment gets the same amount for 15 minutes, so the amount alone says whose deposit it is.

| What happens | What the package does |
| --- | --- |
| The customer pays the exact amount | The payment is confirmed by itself |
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
- **Health** of each shop shows what stops the automatic confirmation, and a button to put it right.

## Settings

Each one has a variable in `.env`:

| Variable | Unless you set it | What it is |
| --- | --- | --- |
| `CARD_TO_CARD_SHOP` | The name of your application | The shop's name, on the page and in the app |
| `CARD_TO_CARD_LOGO` | None | The address of a square logo |
| `CARD_TO_CARD_MINUTES` | 10 | The customer's time to pay |
| `CARD_TO_CARD_RESERVE_MINUTES` | 15 | For how long no other payment gets the same amount |
| `CARD_TO_CARD_MAX_EXTRA` | 999 | The most tomans that are added to an order |
| `CARD_TO_CARD_REVIEW_ABOVE` | None | Payments of this many tomans or more always wait for you |
| `CARD_TO_CARD_CHECK_BALANCE` | `true` | Whether a deposit waits when its balance doesn't follow from the SMS before |
| `CARD_TO_CARD_PHONE_TIMEOUT` | 60 | After how many silent minutes of the phone the gateway stops |
| `CARD_TO_CARD_PATH` | `card-to-card` | Where the payment page is on your site |

The cards aren't here, because they are [in your database](#your-card). Patterns for an unusual SMS are set in code: `SMSPatterns` in Go, and `sms_patterns` in Rust and in PHP's `config/card-to-card.php`. That file comes from `php artisan vendor:publish --tag=card-to-card-config`. In Go and Rust, change the settings like this:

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

## Safety

- The key that signs a phone's requests never leaves the phone. The site has only its public half.
- Only the amount, time, and sender of a deposit SMS go to your site, with whether its balance is right. No other SMS leaves the phone.
- The app opens with a pattern, or with the fingerprint or face of the phone, and locks after a minute away. It guards only the app: whoever unlocks the phone can read the bank's SMS in the SMS app, so lock the phone too.
- The sender of an SMS can be forged. So a deposit whose balance doesn't follow from the SMS before it waits for a person. Set `CARD_TO_CARD_REVIEW_ABOVE` to have large payments always wait.
- When a phone is lost, cut it off at the site with the command `card-to-card:phones --revoke=1` or in your admin panel.

## Good to know

- The tests use messages written after the usual forms of Iranian banks. No real bank SMS has been tried yet.
- The app is for Android. An app for iPhone is planned. So are the customer's receipt picture, a list of payments with filters, and a monthly report.
- The three languages have the same tables and the same payment page, and the app works with each of them.
- The package is open source. The app is free to use, and its source isn't public.
- To work on the package, read [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md).

## License

[MIT](LICENSE)
