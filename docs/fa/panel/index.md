# اتصال گوشی از پنل مدیریت

یک صفحه‌ی آماده برای مدیر، یا لینک و کد QR برای صفحه‌ی خودتان.

پکیج یک صفحه‌ی آماده دارد که مدیر در آن بدون دستور، گوشی وصل یا قطع می‌کند. آن را پشت دسترسی مدیر بگذارید:


```php
use Negahi\CardToCard\Phones;

Route::middleware(['auth', 'can:manage-shop'])->group(fn () => Phones::routes('admin/phones'));
```


**هر کس این صفحه را باز کند می‌تواند پرداخت‌ها را تأیید کند.** اگر مشتری‌ها هم در سایت حساب دارند، `auth` به‌تنهایی کافی نیست.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="صفحه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

## صفحه‌ی خودتان

لینک را خودتان بسازید و هر بخشش را که خواستید نشان دهید:


```php
$link = app(Phones::class)->link('گوشی فروشگاه');

$link->qr();   // کد QR به شکل SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```


لینک یک بار و تا ۱۰ دقیقه کار می‌کند. با `app(Phones::class)->connected($link->phone)` می‌فهمید که گوشی وصل شده است.

## تغییر ظاهر

دستور `php artisan vendor:publish --tag=card-to-card-views` هر دو صفحه را در `resources/views/vendor/card-to-card` می‌گذارد تا تغییرشان دهید یا از آن‌ها ایده بگیرید: `pay.blade.php` برای مشتری و `phones.blade.php` برای مدیر. رنگ‌ها بالای هر فایل هستند.

