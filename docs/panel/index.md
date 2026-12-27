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
    .group(laravel_card_to_card::routes);
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```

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

## Sample pages

Two pages that use this API are in [examples/admin](https://github.com/spirket/laravel-card-to-card/tree/main/examples/admin), in Persian, without any library. Open them in a browser to see how they work, and copy them or only the idea.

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

## Change the look

Put your own copy of the payment page in `resources/views/vendor/card-to-card`, and it takes the place of the package's page.

- **Go:** `laravel vendor:publish card-to-card pay` copies `pay.html`.
- **Rust:** copy `pay.html` from the [views of the crate](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views).
- **PHP:** `php artisan vendor:publish --tag=card-to-card-views` copies `pay.blade.php`.

