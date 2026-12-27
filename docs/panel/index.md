# Connect phones from your admin panel

A ready page for the manager, or a link and a QR code for a page of your own.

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

> Whoever opens this page can confirm payments. A login alone isn't enough when your customers have accounts too.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="The page with the QR code, the address, and the code" width="560"></p>

## A page of your own

Make the link yourself, and show what you want of it:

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

## Change the look

Put your own copy of a page in `resources/views/vendor/card-to-card`, and it takes the place of the package's page: `pay` for the customer, and `phones` for the manager.

- **Go:** `laravel vendor:publish card-to-card pay` copies `pay.html`.
- **Rust:** copy `pay.html` from the [views of the crate](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views).
- **PHP:** `php artisan vendor:publish --tag=card-to-card-views` copies `pay.blade.php` and `phones.blade.php`.

