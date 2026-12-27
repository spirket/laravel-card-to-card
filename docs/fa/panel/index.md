# مدیریت کارت‌ها و گوشی‌ها در پنل مدیریت

کارت‌ها، گوشی‌ها و واریزها را با چند تابع یا یک API مدیریت کنید، همراه با صفحه‌های نمونه.

مدیر فروشگاه می‌تواند در پنل خودتان کارت اضافه کند و گوشی متصل کند. پکیج را در کد خود فراخوانی کنید، یا [API آن](../panel/#api) را اضافه کنید و فقط صفحه را بنویسید:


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


- **اضافه کردن کارت:** کارت جدید در برنامه‌ی گوشی ظاهر می‌شود و برنامه پیامک بانک آن را می‌پرسد. مشتری‌ها کارت را پس از آن می‌بینند.
- **حذف کارت:** کارت دیگر پرداخت جدیدی نمی‌گیرد. واریزی که در راه بوده است همچنان تایید می‌شود.
- **تغییر شماره:** شماره‌ی کارت تغییر نمی‌کند. به جای آن، کارت جدید اضافه کنید.
- **مقدار نامعتبر:** شماره کارت یا شبای اشتباه خطایی می‌دهد که نام فیلد را دارد: `*CardError` در Go، ‏`CardError` در Rust و استثنای `WrongCard` در PHP.

کارت‌ها یک دقیقه در کش می‌مانند و هر کدام از این تابع‌ها کش را پاک می‌کند. مستقیم در جدول چیزی ننویسید.

## API پنل

این API با یک خط اضافه می‌شود. آن را پشت دسترسی مدیر قرار دهید که در این نمونه `ManageShop` است:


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
    .group(laravel_card_to_card::routes::<User>); // کاربر برنامه‌ی شما، که شناسه‌ی او با هر تصمیم ذخیره می‌شود
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('admin/card-to-card')->middleware(['auth', 'can:manage-shop'])->group(fn () => CardToCard::routes());
```


> [!CAUTION]
> هر کس به این API دسترسی داشته باشد تعیین می‌کند پول مشتری‌ها به کدام کارت برود و می‌تواند پرداخت‌ها را تایید کند. اگر مشتری‌ها هم در سایت حساب دارند، ورود به حساب به‌تنهایی کافی نیست.

| درخواست | کاربرد |
| --- | --- |
| `GET /cards` | فهرست `cards`، به شکلی که در ادامه آمده است |
| `POST /cards` | کارتی با `number`، `holder`، `bank`، `account` و `sheba` اضافه می‌کند و همان را برمی‌گرداند. فقط دو فیلد اول الزامی هستند |
| `PUT /cards/1` | همه‌ی این مقدارها را به جز شماره جایگزین می‌کند و کارت را برمی‌گرداند |
| `DELETE /cards/1` | کارت را حذف می‌کند تا پرداخت جدیدی نگیرد |
| `GET /phones` | فهرست `phones`، هر کدام با `id`، `name`، `cards`، `last_seen_at`، `online`، `iphone` و [`last_sms`](../iphone/#iphone-sms) |
| `POST /phones` | برای گوشی‌ای با این `name` لینک می‌سازد: `phone`، `qr`، `url`، `address`، `code` و `expires_at` |
| `POST /iphones` | برای [آیفونی](../iphone/index.md) با این `name` که پیامک `card` به آن می‌آید کلید می‌سازد: `phone`، `address`، `key` و `expires_at` |
| `GET /phones/1` | با `connected` نشان می‌دهد گوشی متصل شده است یا نه |
| `DELETE /phones/1` | گوشی را قطع می‌کند |
| `GET /payments` | فهرست `payments` که منتظر واریز هستند، هر کدام با `payment` (شناسه‌ی خود شما)، `gateway`، `amount`، `payable`، `cards`، `started_at`، `expires_at` و `claimed` |
| `POST /payments/A-7/confirm` | پرداختی را بدون پیامک تایید می‌کند، مثلاً انتقال با شبا |
| `GET /deposits` | فهرست `deposits` که منتظر تصمیم هستند. با `?status=rejected` یا [وضعیت](../decide/#facts) دیگر، ۱۰۰ واریز آخر همان وضعیت |
| `POST /deposits/3/confirm` | پرداخت این واریز را تایید می‌کند. اگر واریز پرداختی ندارد، پرداختی را که در `payment` آمده است تایید می‌کند |
| `POST /deposits/3/reject` | واریز را رد می‌کند. مقدار `reason` اختیاری است |

تغییری که پاسخی ندارد وضعیت 204 برمی‌گرداند. اگر چیزی وجود نداشته باشد، پاسخ 404 است. برای واریز یا پرداختی که قبلاً درباره‌ی آن تصمیم گرفته شده است، پاسخ 409 است.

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


فیلد `phone` یکی از این مقدارها را دارد:

| `phone` | معنی |
| --- | --- |
| `online` | مشتری‌ها کارت را می‌بینند |
| `away` | گوشی مدتی است با سایت تماس نگرفته است |
| `none` | هنوز پیامک بانک این کارت در هیچ گوشی‌ای تنظیم نشده است |

برای کارت نامعتبر، پاسخ 422 با `message`، `field` و `taken` برمی‌گردد. اگر کارت دیگری همین شماره را داشته باشد، `taken` برابر `true` است. در مسیرهای وب، توکن CSRF را هم در هدر `X-CSRF-TOKEN` بفرستید.

## صفحه‌های نمونه

پکیج چهار صفحه‌ی فارسی دارد که فقط از همین API استفاده می‌کنند و به کتابخانه‌ی JavaScript نیاز ندارند: صفحه‌ی پرداخت، و صفحه‌های مدیر برای کارت‌ها، گوشی‌ها و واریزها. یک دستور آن‌ها را در برنامه‌ی شما کپی می‌کند تا هر طور می‌خواهید تغییرشان دهید:


```shell
laravel card-to-card:publish views
```

```shell
php artisan vendor:publish --tag=card-to-card-views
```


صفحه‌ها در PHP و Rust در `resources/views/vendor/card-to-card` و در Go در `resources/views/card-to-card` قرار می‌گیرند. اسکریپت، استایل و فونت‌ها در `public/vendor/card-to-card` هستند. برای هر صفحه‌ای که لازم دارید یک مسیر بنویسید و صفحه‌های مدیر را پشت همان دسترسی API قرار دهید:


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


اگر مسیرهای شما آدرس دیگری دارند، مقدار `base` را در خط‌های اول `pay.js` و `api.js` تغییر دهید.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/deposits-page.webp" alt="صفحه‌ی نمونه‌ی واریزهای منتظر تصمیم، با نام واریزکننده" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/cards-page.webp" alt="صفحه‌ی نمونه‌ی کارت‌ها، با فهرست و فرم کارت جدید" width="560"></p>

<p><img src="https://spirket.github.io/laravel-card-to-card/images/connect-page.webp" alt="صفحه‌ی نمونه‌ی اتصال با کد QR، آدرس و کد" width="560"></p>

## لینک اتصال گوشی

اگر صفحه‌ی اتصال گوشی را خودتان می‌نویسید، هر بخش از لینک اتصال را که لازم دارید نشان دهید:


```go
link, err := cardtocard.Pair(r, "گوشی فروشگاه")
if err != nil {
	return web.Fail(err)
}

link.QR()  // کد QR با فرمت SVG
link.URL() // لینکی که برنامه را روی همان گوشی باز می‌کند
link.Code  // برای نوشتن در برنامه، همراه link.Address

return web.JSON(link).WithHeader("Cache-Control", "no-store") // همه‌ی این‌ها و expires_at
```

```rust
let link = laravel_card_to_card::pair("گوشی فروشگاه").await?;

link.qr()?; // کد QR با فرمت SVG
link.url(); // لینکی که برنامه را روی همان گوشی باز می‌کند
link.code;  // برای نوشتن در برنامه، همراه link.address

Ok(Json(link).with_header("cache-control", "no-store").into_response()) // همه‌ی این‌ها و expires_at
```

```php
$link = CardToCard::pair('گوشی فروشگاه');

$link->qr();   // کد QR با فرمت SVG
$link->url();  // لینکی که برنامه را روی همان گوشی باز می‌کند
$link->code;   // برای نوشتن در برنامه، همراه $link->address

return response()->json($link)->header('Cache-Control', 'no-store'); // همه‌ی این‌ها و expires_at
```


این لینک یک بار و تا ۱۰ دقیقه کار می‌کند. برای بررسی اینکه گوشی از آن استفاده کرده است یا نه، `Connected` را در Go، ‏`connected` را در Rust یا `CardToCard::connected($link->phone)` را در PHP فراخوانی کنید.

