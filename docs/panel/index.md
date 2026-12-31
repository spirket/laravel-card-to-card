# Manage cards and phones in your admin panel

Manage the cards, the phones, and the deposits with functions or a JSON API, with sample pages.

The manager of the shop can add cards and connect phones in your own panel. Call the package in your code, or add its [JSON API](../panel/#api) and write only the page:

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

## JSON API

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
| `GET /phones` | `phones`, each with `id`, `name`, `cards`, `last_seen_at`, `online`, `iphone`, and [`last_sms`](../iphone/#iphone-sms) |
| `POST /phones` | Creates a link for a phone with this `name`: `phone`, `qr`, `url`, `address`, `code`, and `expires_at` |
| `POST /iphones` | Creates a key for [an iPhone](../iphone/index.md) with this `name` that gets the SMS of `card`: `phone`, `address`, `key`, and `expires_at` |
| `GET /phones/1` | `connected`, whether the phone has used its link |
| `DELETE /phones/1` | Disconnects the phone |
| `GET /payments` | `payments` that wait for a deposit, each with `payment` (your own ID), `gateway`, `amount`, `payable`, `cards`, `started_at`, `expires_at`, and `claimed` |
| `POST /payments/A-7/confirm` | Confirms a payment without an SMS, such as a transfer to the Sheba |
| `GET /deposits` | `deposits` that wait for a decision. With `?status=rejected`, or another [status](../decide/#facts), the newest 100 of those |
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

## Sample pages

The package has four Persian pages that use only this API and no JavaScript library: the payment page, and the manager's pages for the cards, the phones, and the deposits. One command copies them into your application, where you may change them:

```shell
laravel card-to-card:publish views
```

```shell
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

<p><img src="https://spirket.github.io/laravel-card-to-card/images/deposits-page.webp" alt="The sample page with the deposits that wait for a decision, and who paid each" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/cards-page.webp" alt="The sample page with the list of cards, and the form for a new one" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="The sample page with the QR code, the address, and the code" width="560"></p>

## The pairing link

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

