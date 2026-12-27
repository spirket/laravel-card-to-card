# نصب پکیج در لاراول PHP، Go یا Rust

درگاه، جدول‌ها و مسیرها را به برنامه‌ی خود اضافه کنید و کارت خود را بنویسید.

این پکیج یک درگاه به نام `card-to-card` به [laravel-pardakht](https://github.com/spirket/laravel-pardakht) اضافه می‌کند. پس کد شما همان کد زرین‌پال یا درگاه بانک است.


```shell
go get github.com/spirket/laravel-card-to-card
```

```shell
cargo add laravel-pardakht laravel-card-to-card
```

```shell
composer require spirket/laravel-card-to-card
```


در Go و Rust، درگاه و پکیج آن را در برنامه‌ی خود بنویسید:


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
    providers.add(CardToCardServiceProvider::new());
})
```


پکیج به‌خودی‌خود چیزی به برنامه‌ی شما اضافه نمی‌کند: نه جدولی، نه مسیری و نه صفحه‌ای. در دو قدم بعدی خودتان انتخاب می‌کنید چه می‌خواهید.

با Laravel Go نسخه‌ی 0.5 به بالا، Laravel Rust نسخه‌ی 0.6 به بالا، و لاراول ۱۰ تا ۱۳ با PHP 8.1 به بالا کار می‌کند.

## جدول‌ها

migrationها را در برنامه‌ی خود کپی کنید، نگاهشان کنید و همراه migrationهای خودتان اجرا کنید:


```shell
laravel card-to-card:publish migrations
laravel migrate
```

```shell
php artisan vendor:publish --tag=card-to-card-migrations
php artisan migrate
```


فایل‌ها به `database/migrations` می‌روند و فایلی که از قبل باشد عوض نمی‌شود. در Go، همین دستور خط‌هایی را نشان می‌دهد که باید به `All` در `database/migrations/migrations.go` اضافه کنید. برای اسم، schema یا اتصال دیگر، قبل از کپی کردن [تنظیماتش را عوض کنید](../settings/#columns).

در PHP سه برچسب برای `vendor:publish` هست: `card-to-card-migrations`، `card-to-card-views` برای [صفحه‌های نمونه](../panel/#samples) و `card-to-card-config` برای [تنظیمات](../settings/index.md).

## مسیرها

مسیرهایی را اضافه کنید که برنامه‌ی گوشی و صفحه‌ی مشتری از آن‌ها می‌پرسند. این مسیرها session و توکن CSRF ندارند: برنامه درخواست‌هایش را امضا می‌کند و هر پرداخت با توکن بلندش شناخته می‌شود.


```go
// bootstrap/app.go
laravel.Options{
	Routes: laravel.Routes{
		Bare: func(route *routing.Router, _ *config.Config) {
			cardtocard.PhoneRoutes(route.Prefix("/card-to-card"))
			cardtocard.PaymentRoutes(route.Prefix("/card-to-card"))
		},
		Web: routes.Web,
	},
}
```

```rust
// src/app.rs
.with_routing(|routing, _| {
    routing.routes(|route| {
        route.prefix("/card-to-card").group(laravel_card_to_card::phone_routes);
        route.prefix("/card-to-card").group(laravel_card_to_card::payment_routes);
    });
    routing.web(routes::web);
})
```

```php
// routes/web.php
use Negahi\CardToCard\Facades\CardToCard;

Route::prefix('card-to-card')->group(function () {
    CardToCard::phoneRoutes();
    CardToCard::paymentRoutes();
});
```


گوشی‌ها به همین آدرس وصل می‌شوند، پس بعداً `card-to-card` را عوض نکنید. مسیرهای [پنل مدیریت](../panel/#api) از این‌ها جدا هستند.

## کارت شما

کارت‌ها در دیتابیس شما هستند. برای کارت اول یک seeder بنویسید:


```go
// database/seeders/cards.go، و {Name: "cards", Run: cards} در فهرست seeders.go
func cards(ctx context.Context) error {
	have, err := cardtocard.Cards(ctx)
	if err != nil || len(have) > 0 {
		return err
	}
	_, err = cardtocard.AddCard(ctx, cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Bank: "بانک ملی"})

	return err
}
```

```rust
// database/seeders/cards.rs، و "mod cards;" در mod.rs
use laravel::db::seeder;
use laravel_card_to_card::Card;

#[seeder]
pub async fn cards() -> laravel::Result<()> {
    if laravel_card_to_card::cards().await?.is_empty() {
        laravel_card_to_card::add_card(Card {
            number: "6037991234567893".into(),
            holder: "سارا احمدی".into(),
            bank: "بانک ملی".into(),
            ..Default::default()
        })
        .await??;
    }

    Ok(())
}
```

```php
// database/seeders/CardSeeder.php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Negahi\CardToCard\Facades\CardToCard;

class CardSeeder extends Seeder
{
    public function run(): void
    {
        if (CardToCard::cards() === []) {
            CardToCard::addCard('6037991234567893', 'سارا احمدی', 'بانک ملی');
        }
    }
}
```

```shell
laravel db:seed cards
```

```shell
php artisan db:seed --class=CardSeeder
```


اگر کارتی از قبل باشد این seeder کاری نمی‌کند، پس تغییرهای بعدی شما را برنمی‌گرداند. اگر چند کارت دارید، همه را همان‌جا اضافه کنید. مشتری از بین کارت‌هایی که گوشی‌شان وصل است یکی را انتخاب می‌کند.

بعد [برنامه را نصب کنید](../app/index.md)، روی گوشی‌ای که پیامک بانک به آن می‌آید، و [آن را وصل کنید](../connect/index.md). تا آن موقع این درگاه پرداختی نمی‌گیرد.

## شماره حساب و شبا

بعضی مشتری‌ها ترجیح می‌دهند به حساب واریز کنند. هر کارت می‌تواند این دو را هم داشته باشد:


```go
cardtocard.Card{Number: "6037991234567893", Holder: "سارا احمدی", Account: "0101234567001", Sheba: "IR110620000000123456789012"}
```

```rust
Card {
    number: "6037991234567893".into(),
    holder: "سارا احمدی".into(),
    account: "0101234567001".into(),
    sheba: "IR110620000000123456789012".into(),
    ..Default::default()
}
```

```php
CardToCard::addCard('6037991234567893', 'سارا احمدی', account: '0101234567001', sheba: 'IR110620000000123456789012');
```


JSON مشتری آن‌ها را همراه کارت دارد. پول به همان حساب می‌آید، پس همان پیامک تأییدش می‌کند. ولی انتقال با شبا گاهی چند ساعت طول می‌کشد. واریزی که بعد از ۱۵ دقیقه برسد منتظر می‌ماند تا سفارشش را دستی تأیید کنید.

