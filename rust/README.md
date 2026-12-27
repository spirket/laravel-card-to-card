# laravel-card-to-card

Card to card (کارت به کارت) payments for [Laravel Rust](https://github.com/laravel/rust-framework) that confirm themselves, for shops without a payment gateway. An app on the shop's Android phone reads the bank's deposit SMS and tells the site. It is a gateway of [laravel-pardakht](https://crates.io/crates/laravel-pardakht).

```rust,ignore
providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
providers.add(CardToCardServiceProvider::new());
```

The crate adds no table, route, or page by itself. Copy its migrations into your application with `laravel card-to-card:publish migrations`, compile and run them with your own, and add the routes that you want:

```rust,ignore
routing.routes(|route| {
    route.prefix("/card-to-card").group(laravel_card_to_card::phone_routes);
    route.prefix("/card-to-card").group(laravel_card_to_card::payment_routes);
});
```

Add your card in a seeder:

```rust,ignore
laravel_card_to_card::add_card(Card {
    number: "6037991234567893".into(),
    holder: "سارا احمدی".into(),
    bank: "بانک ملی".into(),
    ..Default::default()
})
.await??;
```

The manager can add cards in your admin panel too, with the JSON API of `routes::<User>`. There they can also confirm deposits, when `confirm` is `ConfirmedBy::Application` and the phone only reports. `settings_using` gives the settings from your own database, and `laravel card-to-card:publish views` copies sample pages.

Then install the [app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk) on the phone that gets the bank's SMS, and connect it with `laravel card-to-card:pair "Shop phone"`. An iPhone needs no app: `pair_iphone` makes a key, and a Shortcut sends the bank's SMS to the site.

The [guide](https://spirket.github.io/laravel-card-to-card/install/?code=rust) has the payments, the API for your admin panel, and the settings, in Persian too.

A [Spirket](https://spirket.github.io) package, made by [Morteza Negahi](https://github.com/m-negahi). [MIT](https://github.com/spirket/laravel-card-to-card/blob/main/LICENSE).
