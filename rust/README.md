# laravel-card-to-card

Card to card (کارت به کارت) payments for [Laravel Rust](https://github.com/laravel/rust-framework) that confirm themselves, for shops without a payment gateway. An app on the shop's Android phone reads the bank's deposit SMS and tells the site. It is a gateway of [laravel-pardakht](https://crates.io/crates/laravel-pardakht).

```rust,ignore
providers.add(PardakhtServiceProvider::new().gateway(CardToCard));
providers.add(CardToCardServiceProvider);
```

Run `laravel migrate`, and add your card in a seeder:

```rust,ignore
laravel_card_to_card::add_card(Card {
    number: "6037991234567893".into(),
    holder: "سارا احمدی".into(),
    bank: "بانک ملی".into(),
    ..Default::default()
})
.await??;
```

The manager can add cards in your admin panel too, with the JSON API of `routes`.

Then install the [app](https://github.com/spirket/laravel-card-to-card/releases/download/app/card-to-card.apk) on the phone that gets the bank's SMS, and connect it with `laravel card-to-card:pair "Shop phone"`.

This is a first version for trying out. It hasn't been used yet with a real bank SMS on a real phone, so begin with small payments to your own card.

The [guide](https://spirket.github.io/laravel-card-to-card/install/?code=rust) has the payments, the API for your admin panel, and the settings, in Persian too.

A [Spirket](https://spirket.github.io) package, made by [Morteza Negahi](https://github.com/m-negahi). [MIT](https://github.com/spirket/laravel-card-to-card/blob/main/LICENSE).
