# اتصال گوشی از پنل مدیریت

یک صفحه‌ی آماده برای مدیر، یا لینک و کد QR برای صفحه‌ی خودتان.

پکیج یک صفحه‌ی آماده دارد که مدیر در آن بدون دستور، گوشی وصل یا قطع می‌کند. آن را پشت دسترسی مدیر بگذارید که اینجا `ManageShop` است:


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


**هر کس این صفحه را باز کند می‌تواند پرداخت‌ها را تأیید کند.** اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="صفحه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

## صفحه‌ی خودتان

لینک را خودتان بسازید و هر بخشش را که خواستید نشان دهید:


```go
link, err := cardtocard.Pair(r, "گوشی فروشگاه")
if err != nil {
	return web.Fail(err)
}

link.QR()  // کد QR به شکل SVG
link.URL() // لینکی که برنامه را روی همان گوشی باز می‌کند
link.Code  // برای نوشتن در برنامه، همراه link.Address

return web.JSON(link).WithHeader("Cache-Control", "no-store") // همه‌ی این‌ها و expires_at
```

```rust
let link = laravel_card_to_card::pair("گوشی فروشگاه").await?;

link.qr()?; // کد QR به شکل SVG
link.url(); // لینکی که برنامه را روی همان گوشی باز می‌کند
link.code;  // برای نوشتن در برنامه، همراه link.address

Ok(Json(link).with_header("cache-control", "no-store").into_response()) // همه‌ی این‌ها و expires_at
```

```php
$link = app(Phones::class)->link('گوشی فروشگاه');

$link->qr();   // کد QR به شکل SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```


لینک یک بار و تا ۱۰ دقیقه کار می‌کند. تابع `Connected` در Go، `connected` در Rust و `app(Phones::class)->connected($link->phone)` در PHP می‌گویند که گوشی وصل شده است یا نه.

## تغییر ظاهر

نسخه‌ی خودتان از هر صفحه را در `resources/views/vendor/card-to-card` بگذارید تا به جای صفحه‌ی پکیج بیاید: `pay` برای مشتری و `phones` برای مدیر.

- **Go:** دستور `laravel vendor:publish card-to-card pay` فایل `pay.html` را کپی می‌کند.
- **Rust:** فایل `pay.html` را از [صفحه‌های کریت](https://github.com/spirket/laravel-card-to-card/tree/main/rust/views) کپی کنید.
- **PHP:** دستور `php artisan vendor:publish --tag=card-to-card-views` فایل‌های `pay.blade.php` و `phones.blade.php` را کپی می‌کند.

