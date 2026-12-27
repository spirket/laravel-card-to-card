# Connect phones from your admin panel

A ready page for the manager, or a link and a QR code for a page of your own.

The package has a page where a manager connects phones and cuts them off, without the command line. Add it behind your own check:

```php
use Negahi\CardToCard\Phones;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Phones::routes('admin/phones'));
```

> Whoever opens this page can confirm payments. `auth` alone isn't enough when your customers have accounts too.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="The page with the QR code, the address, and the code" width="560"></p>

## A page of your own

Make the link yourself, and show what you want of it:

```php
$link = app(Phones::class)->link('Shop phone');

$link->qr();   // the QR code, as SVG
$link->url();  // card-to-card://pair?…, which opens the app on the phone itself
$link->code;   // to type in the app, with $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // all of them, and expires_at
```

It works once, for 10 minutes. `app(Phones::class)->connected($link->phone)` tells you when the phone has used it.

## Change the look

`php artisan vendor:publish --tag=card-to-card-views` copies both pages to `resources/views/vendor/card-to-card`, to change or to take ideas from: `pay.blade.php` for the customer, and `phones.blade.php` for the manager. Their colours are at the top of each file.

