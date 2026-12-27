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

Write your card in `.env`:

```ini
CARD_TO_CARD_CARD=6037991234567893
CARD_TO_CARD_HOLDER="سارا احمدی"
CARD_TO_CARD_BANK="بانک ملی"
CARD_TO_CARD_LOGO=https://shop.example/logo.png
```

The logo is optional. Then [install the app](#the-app) on the phone that gets the bank's SMS, and [connect it](#connect-the-phone). Until then the gateway takes no payment.

### More than one card

`.env` has one card. For more, the manager can add them [in your admin panel](#cards-in-the-panel), as many as the shop has and without a change in the code. Then you need no card in `.env`.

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

### Account number and Sheba

Some customers would rather transfer to an account. Both are optional:

```ini
CARD_TO_CARD_ACCOUNT=0101234567001
CARD_TO_CARD_SHEBA=IR110620000000123456789012
```

In a list, each card can have its own `account` and `sheba` (`Account` and `Sheba` in Go). The payment page shows them under the card, each with a copy button. The deposit comes to the same account, so the same SMS confirms it. A transfer to a Sheba can take hours, though. A deposit that comes after 15 minutes waits in the app, where you confirm its order by hand.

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

The package has a page where a manager connects phones and cuts them off, without the command line. Add it behind your own check, here `ManageShop`:

```go
// routes/web.go
route.Prefix("/admin/phones").Middleware(auth.Authenticate{}, middleware.ManageShop{}).Group(cardtocard.PhonesPage)
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/phones")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::phones_page);
```

```php
// routes/web.php
use Negahi\CardToCard\Phones;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Phones::routes('admin/phones'));
```

> [!CAUTION]
> Whoever opens this page can confirm payments. A login alone isn't enough when your customers have accounts too.

<p><img src="docs/images/connect-page.webp" alt="The page with the QR code, the address, and the code" width="560"></p>

### Cards in the panel

This page is for the manager to add cards, change them, and remove them:

```go
// routes/web.go
route.Prefix("/admin/cards").Middleware(auth.Authenticate{}, middleware.ManageShop{}).Group(cardtocard.CardsPage)
```

```rust
// src/routes/web.rs
route
    .prefix("/admin/cards")
    .middleware(Authenticate)
    .middleware(ManageShop)
    .group(laravel_card_to_card::cards_page);
```

```php
// routes/web.php
use Negahi\CardToCard\Cards;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Cards::routes('admin/cards'));
```

> [!CAUTION]
> Whoever opens this page decides where your customers' money goes. Let only the shop's managers in.

<p><img src="docs/images/cards-page.webp" alt="The page with the list of cards, and the form for a new one" width="560"></p>

A new card shows up in the app by itself, which asks for the bank's SMS of it. Customers see the card after that. A card that is removed gets no new payment, and a deposit that was on its way to it is still confirmed. The cards of `.env` and of the settings are in the list too, but only you can change them, in the code.

For a page of your own, use `Cards`, `AddCard`, `ChangeCard`, and `RemoveCard` in Go, `cards`, `add_card`, `change_card`, and `remove_card` in Rust, and `all`, `add`, `change`, and `remove` of `app(Cards::class)` in PHP.

### A page of your own

Make the link that connects a phone yourself, and show what you want of it:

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
$link = app(Phones::class)->link('Shop phone');

$link->qr();   // the QR code, as SVG
$link->url();  // card-to-card://pair?…, which opens the app on the phone itself
$link->code;   // to type in the app, with $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // all of them, and expires_at
```

It works once, for 10 minutes. `Connected` in Go, `connected` in Rust, and `app(Phones::class)->connected($link->phone)` in PHP tell you when the phone has used it.

### Change the look

Put your own copy of a page in `resources/views/vendor/card-to-card`, and it takes the place of the package's page: `pay` for the customer, and `phones` and `cards` for the manager.

- **Go:** `laravel vendor:publish card-to-card pay` copies `pay.html`.
- **Rust:** copy `pay.html` from the [views of the crate](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views).
- **PHP:** `php artisan vendor:publish --tag=card-to-card-views` copies `pay.blade.php`, `phones.blade.php`, and `cards.blade.php`.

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
| `CARD_TO_CARD_APP_URL` | The guide's page about the app | Where your admin page sends a manager to download the app |
| `CARD_TO_CARD_PATH` | `card-to-card` | Where the payment page is on your site |

The variables of the cards are in [install](#install). Patterns for an unusual SMS are set in code: `SMSPatterns` in Go, and `sms_patterns` in Rust and in PHP's `config/card-to-card.php`. That file comes from `php artisan vendor:publish --tag=card-to-card-config`. In Go and Rust, change the settings like this:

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
- When a phone is lost, cut it off at the site with the command `card-to-card:phones --revoke=1` or in your admin page.

## Good to know

- The tests use messages written after the usual forms of Iranian banks. No real bank SMS has been tried yet.
- The app is for Android. An app for iPhone is planned. So are the customer's receipt picture, a list of payments with filters, and a monthly report.
- The three languages have the same tables and the same payment page, and the app works with each of them.
- The package is open source. The app is free to use, and its source isn't public.
- To work on the package, read [CONTRIBUTING.md](https://github.com/spirket/laravel-card-to-card/blob/main/CONTRIBUTING.md).

## License

[MIT](LICENSE)
