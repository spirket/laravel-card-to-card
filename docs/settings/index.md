# Settings of Laravel Card to Card

Every variable of the package, and what it is unless you set it.

Each one has a variable in `.env`:

| Variable | Unless you set it | What it is |
| --- | --- | --- |
| `CARD_TO_CARD_SHOP` | The name of your application | The shop's name, on the page and in the app |
| `CARD_TO_CARD_LOGO` | None | The address of a square logo |
| `CARD_TO_CARD_MINUTES` | 10 | The customer's time to pay |
| `CARD_TO_CARD_RESERVE_MINUTES` | 15 | For how long no other payment gets the same amount |
| `CARD_TO_CARD_MAX_EXTRA` | 999 | The most tomans that are added to an order |
| `CARD_TO_CARD_REVIEW_ABOVE` | None | Payments of this many tomans or more always wait for you |
| `CARD_TO_CARD_CHECK_BALANCE` | `true` | Whether a deposit waits when its balance doesn't follow from the SMS before |
| `CARD_TO_CARD_PHONE_TIMEOUT` | 60 | After how many silent minutes of the phone the gateway stops |
| `CARD_TO_CARD_APP_URL` | The guide's page about the app | Where your admin page sends a manager to download the app |
| `CARD_TO_CARD_PATH` | `card-to-card` | Where the payment page is on your site |

The variables of the cards are in [install](../install/index.md). Patterns for an unusual SMS are set in code: `SMSPatterns` in Go, and `sms_patterns` in Rust and in PHP's `config/card-to-card.php`. That file comes from `php artisan vendor:publish --tag=card-to-card-config`. In Go and Rust, change the settings like this:

```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    config.section_mut::<CardToCardConfig>().sms_patterns =
        vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".to_owned()];
})
```

