# Add cards and phones in your admin panel

Functions and a JSON API for the cards and the phones, with sample pages.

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

## The JSON API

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
| `GET /phones` | `phones`, each with `id`, `name`, `cards`, `last_seen_at`, `online`, `iphone`, and [`last_sms`](../iphone/#iphone-sms) |
| `POST /phones` | Makes a link for a phone with this `name`: `phone`, `qr`, `url`, `address`, `code`, and `expires_at` |
| `POST /iphones` | Makes a key for [an iPhone](../iphone/index.md) with this `name` that gets the SMS of `card`: `phone`, `address`, `key`, and `expires_at` |
| `GET /phones/1` | `connected`, whether the phone has used its link |
| `DELETE /phones/1` | Cuts the phone off |
| `GET /payments` | `payments` that wait for their money, each with `payment` (your own id), `gateway`, `amount`, `payable`, `cards`, `started_at`, `expires_at`, and `claimed` |
| `POST /payments/A-7/confirm` | Confirms a payment without an SMS, such as a transfer to the Sheba |
| `GET /deposits` | `deposits` that wait for a decision. With `?status=rejected`, or another [status](../decide/#facts), the newest 100 of those |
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

## Sample pages

Four Persian pages that only use this API come with the package, without any library: the payment page, and the manager's pages for the cards, the phones, and the deposits. One command copies them, and then they are yours to change:

```shell
laravel card-to-card:publish views
```

```shell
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

<p><img src="https://spirket.github.io/laravel-card-to-card/images/deposits-page.webp" alt="The sample page with the deposits that wait for a decision, and who paid each" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/cards-page.webp" alt="The sample page with the list of cards, and the form for a new one" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="The sample page with the QR code, the address, and the code" width="560"></p>

## The link for a phone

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

