# کارت و گوشی در پنل مدیریت

تابع‌ها و API برای کارت‌ها و گوشی‌ها، با صفحه‌های نمونه.

مدیر فروشگاه می‌تواند در پنل خودتان کارت اضافه کند و گوشی وصل کند. یا پکیج را در کد خود صدا بزنید، یا API آن را اضافه کنید و فقط صفحه را بنویسید.


```go
card, err := cardtocard.AddCard(r, cardtocard.Card{Number: "6104331234567890", Holder: "سارا احمدی", Bank: "بانک ملت"})

cards, err := cardtocard.Cards(r)
changed, err := cardtocard.ChangeCard(r, cardtocard.Card{ID: card.ID, Holder: "سارا احمدی", Bank: "بانک ملت"})
removed, err := cardtocard.RemoveCard(r, card.ID)

phones, err := cardtocard.Phones(r)
link, err := cardtocard.Pair(r, "گوشی فروشگاه") // لینک و کد QR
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
let link = pair("گوشی فروشگاه").await?; // لینک و کد QR
let cut = revoke(connected[0].id).await?;
```

```php
use Negahi\CardToCard\Facades\CardToCard;

$card = CardToCard::addCard('6104331234567890', 'سارا احمدی', 'بانک ملت');

CardToCard::cards();
CardToCard::changeCard($card->id, 'سارا احمدی', 'بانک ملت');
CardToCard::removeCard($card->id);

CardToCard::phones();
CardToCard::pair('گوشی فروشگاه'); // لینک و کد QR
CardToCard::revoke(CardToCard::phones()[0]->id);
```


کارت تازه خودش در برنامه‌ی گوشی پیدا می‌شود و برنامه پیامک بانکش را می‌خواهد. مشتری‌ها کارت را بعد از آن می‌بینند. کارتی که برداشته شود پرداخت تازه‌ای نمی‌گیرد، ولی واریزی که در راه بوده باز هم تأیید می‌شود. شماره‌ی کارت عوض نمی‌شود. برای شماره‌ی دیگر، کارت تازه اضافه کنید.

کارت‌ها یک دقیقه کش می‌شوند و هر کدام از این تابع‌ها کش را پاک می‌کند. پس خودتان مستقیم در جدول چیزی ننویسید.

شماره کارت یا شبای اشتباه پذیرفته نمی‌شود و خطا می‌گوید کدام فیلد اشتباه است: `*CardError` در Go، `CardError` در Rust و استثنای `WrongCard` در PHP.

## API

یک خط این API را اضافه می‌کند. آن را پشت دسترسی مدیر بگذارید که اینجا `ManageShop` است:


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
    .group(laravel_card_to_card::routes::<User>); // کاربر برنامه‌ی شما، که id او با هر تصمیم می‌ماند
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```


**هر کس به این API دسترسی داشته باشد تعیین می‌کند پول مشتری‌ها کجا برود و می‌تواند پرداخت‌ها را تأیید کند.** اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

| درخواست | کارش |
| --- | --- |
| `GET /cards` | فهرست `cards`، به شکلی که پایین آمده |
| `POST /cards` | کارتی با `number`، `holder`، `bank`، `account` و `sheba` اضافه می‌کند و همان را برمی‌گرداند. فقط دو تای اول لازم هستند |
| `PUT /cards/1` | همه‌ی این‌ها جز شماره را از نو می‌نویسد و کارت را برمی‌گرداند |
| `DELETE /cards/1` | کارت را از پرداخت‌های تازه برمی‌دارد |
| `GET /phones` | فهرست `phones`، هر کدام با `id`، `name`، `cards`، `last_seen_at`، `online`، `iphone` و [`last_sms`](../iphone/#iphone-sms) |
| `POST /phones` | برای گوشی‌ای با این `name` لینک می‌سازد: `phone`، `qr`، `url`، `address`، `code` و `expires_at` |
| `POST /iphones` | برای [آیفونی](../iphone/index.md) با این `name` که پیامک `card` به آن می‌آید کلید می‌سازد: `phone`، `address`، `key` و `expires_at` |
| `GET /phones/1` | با `connected` می‌گوید گوشی وصل شده است یا نه |
| `DELETE /phones/1` | گوشی را قطع می‌کند |
| `GET /payments` | فهرست `payments` که منتظر پول هستند، هر کدام با `payment` (همان id شما)، `gateway`، `amount`، `payable`، `cards`، `started_at`، `expires_at` و `claimed` |
| `POST /payments/A-7/confirm` | پرداختی را بدون پیامک تأیید می‌کند، مثلاً انتقال با شبا |
| `GET /deposits` | فهرست `deposits` که منتظر تصمیم هستند. با `?status=rejected` یا [وضعیت](../decide/#facts) دیگر، ۱۰۰ واریز آخر همان وضعیت |
| `POST /deposits/3/confirm` | پرداخت این واریز را تأیید می‌کند، یا پرداختی را که در `payment` آمده وقتی واریز سفارشی ندارد |
| `POST /deposits/3/reject` | واریز را رد می‌کند، و اگر بخواهید با `reason` |

تغییری که جوابی ندارد وضعیت 204 می‌دهد. چیزی که وجود ندارد 404 است، و واریز یا پرداختی که قبلاً درباره‌اش تصمیم گرفته شده 409.

هر کارت به این شکل است:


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


مقدار `phone` وقتی مشتری‌ها کارت را می‌بینند `online` است، وقتی گوشی‌اش مدتی خبری نداده `away`، و تا وقتی پیامک بانکش در برنامه انتخاب نشده `none`. برای کارت اشتباه، جواب 422 است با `message`، `field` و `taken`. اگر کارت دیگری همین شماره را داشته باشد `taken` برابر true است. در مسیرهای وب، توکن CSRF را هم در هدر `X-CSRF-TOKEN` بفرستید.

## صفحه‌های نمونه

چهار صفحه‌ی فارسی که فقط با همین API کار می‌کنند همراه پکیج هستند، بدون هیچ کتابخانه‌ای: صفحه‌ی پرداخت، و صفحه‌های مدیر برای کارت‌ها، گوشی‌ها و واریزها. یک دستور کپی‌شان می‌کند و بعد مال شما هستند:


```shell
laravel card-to-card:publish views
```

```shell
php artisan vendor:publish --tag=card-to-card-views
```


صفحه‌ها به `resources/views/vendor/card-to-card` می‌روند، در PHP به شکل Blade، و در Go به `resources/views/card-to-card`. همچنین اسکریپت، استایل و فونت‌ها به `public/vendor/card-to-card` می‌روند. خود پکیج از هیچ‌کدام استفاده نمی‌کند. پس برای هر کدام که می‌خواهید یک مسیر بنویسید و صفحه‌های مدیر را پشت همان دسترسی API بگذارید:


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


اگر به مسیرها آدرس دیگری داده‌اید، `base` را در خط‌های اول `pay.js` و `api.js` عوض کنید.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/deposits-page.webp" alt="صفحه‌ی نمونه‌ی واریزهای منتظر تصمیم، با اسم واریزکننده" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/cards-page.webp" alt="صفحه‌ی نمونه‌ی کارت‌ها، با فهرست و فرم کارت تازه" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="صفحه‌ی نمونه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

## لینک اتصال گوشی

هر بخش از لینک اتصال را که خواستید نشان دهید:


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
$link = CardToCard::pair('گوشی فروشگاه');

$link->qr();   // کد QR به شکل SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```


لینک یک بار و تا ۱۰ دقیقه کار می‌کند. تابع `Connected` در Go، `connected` در Rust و `CardToCard::connected($link->phone)` در PHP می‌گویند که گوشی وصل شده است یا نه.

