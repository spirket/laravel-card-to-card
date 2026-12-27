# Configure Laravel Card to Card

Every setting, how your application provides it, and the tables of the package.

Your application provides the settings, for example from the table that an admin edits. The package reads nothing from `.env`. It calls your function in every operation and doesn't keep the result, so a change applies at once, also in Octane and queue workers:

```go
// bootstrap/app.go
cards := cardtocard.New().SettingsUsing(func(ctx context.Context, config *cardtocard.Config) error {
	shop, err := model.First[models.ShopSettings](ctx)
	if err != nil {
		return err
	}
	config.PayFor = time.Duration(shop.Minutes) * time.Minute
	config.Confirm = cardtocard.ConfirmedBy(shop.Confirm)

	return nil
})
```

```rust
// src/app.rs
providers.add(CardToCardServiceProvider::new().settings_using(|mut config| async move {
    let shop = ShopSettings::query().first_or_fail().await?;
    config.pay_for = Duration::from_secs(60 * shop.minutes).into();
    config.review_above = Some(Money::toman(shop.review_above));

    Ok(config)
}));
```

```php
// app/Providers/AppServiceProvider.php
use Negahi\CardToCard\Facades\CardToCard;

public function boot(): void
{
    CardToCard::settingsUsing(fn () => [
        'minutes' => ShopSettings::current()->minutes,
        'confirm' => ShopSettings::current()->confirm,
    ]);
}
```

## Fixed settings

A setting that your function doesn't return comes from the fixed settings. In PHP, they are in `config/card-to-card.php`. To create this file, run `php artisan vendor:publish --tag=card-to-card-config`. An empty value counts as not set. In Go and Rust, they are in your code:

```go
// bootstrap/app.go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.PayURL = "https://shop.example/pay/{token}"
	config.SMSPatterns = []string{`variz (?<amount>\d+) (?<unit>rial|toman)`}
})
```

```rust
// src/app.rs
.with_config(|config, _env| {
    let cards = config.section_mut::<CardToCardConfig>();
    cards.pay_url = "https://shop.example/pay/{token}".into();
    cards.sms_patterns = vec![r"variz (?<amount>\d+) (?<unit>rial|toman)".into()];
})
```

## All settings

The names in Rust are the same as in PHP, except `pay_for` and `reserve_for`:

| PHP | Go | Default | Description |
| --- | --- | --- | --- |
| `shop` | `Shop` | The name of your application | The shop's name, in the customer's JSON and in the app |
| `logo` | `Logo` | None | The address of a square logo |
| `pay_url` | `PayURL` | None | The page where the customer pays, with `{token}` in it |
| `confirm` | `Confirm` | `phone` | Who confirms a deposit: `phone`, or [`application`](../decide/index.md) |
| `minutes` | `PayFor` | 10 minutes | The customer's time to pay |
| `reserve_minutes` | `ReserveFor` | 15 minutes | How long no other payment gets the same amount |
| `max_extra` | `MaxExtra` | 999 | The most tomans that are added to an order |
| `review_above` | `ReviewAbove` | None | Payments of this amount or more always wait for you. In PHP it is in tomans |
| `check_balance` | `CheckBalance` | `true` | Whether a deposit waits when its balance doesn't match the previous SMS |
| `phone_timeout` | `PhoneTimeout` | 60 minutes | If an Android phone doesn't contact the site for this long, the gateway takes no new payments |
| `sms_patterns` | `SMSPatterns` | None | Regular expressions for an unusual SMS, with the groups `amount`, `balance`, `account`, `unit`, `payerCard`, and `payerName`. Only the first is required |
| `connection` | `Connection` | Your default | The database connection of the tables |
| `tables` | `Tables` | Next section | The names of the tables |

`connection` and `tables` can only be fixed settings, because the migrations need them too. The cards are [in your database](../install/#cards), not in the settings.

## Table names and columns

Change the names before you copy the migrations. On PostgreSQL, a name may include a schema, which must already exist:

```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Tables.Payments = "payments.card_payments"
	config.Tables.Deposits = "payments.card_deposits"
})
```

```rust
let cards = config.section_mut::<CardToCardConfig>();
cards.tables.payments = "payments.card_payments".into();
cards.tables.deposits = "payments.card_deposits".into();
```

```php
// config/card-to-card.php
'tables' => [
    'payments' => 'payments.card_payments',
    'deposits' => 'payments.card_deposits',
    'cards' => 'card_to_card_cards',
    'devices' => 'card_to_card_devices',
    'amounts' => 'card_to_card_amounts',
    'options' => 'card_to_card_options',
],
```

In PHP, the migrations read these names when they run. In Go and Rust, the publish command writes them into the files.

The tables are the same in the three languages. Amounts are in rials. Times that end in `_at` are Unix seconds, except `created_at` and `updated_at`.

| Table | Columns |
| --- | --- |
| `card_to_card_payments` | `id`, `token`, `payment_id` (your own ID), `gateway`, `card`, `cards`, `amount`, `payable`, `callback_url`, `status`, `started_at`, `expires_at`, `reserved_until`, `claimed_at`, `paid_at`, `decided_by`, `created_at`, `updated_at` |
| `card_to_card_deposits` | `id`, `device_id`, `sms_id`, `card`, `sender`, `amount`, `balance_follows`, `payer_card`, `payer_name`, `status`, `card_to_card_payment_id`, `received_at`, `decided_by`, `decided_at`, `reason`, `created_at`, `updated_at` |
| `card_to_card_cards` | `id`, `number`, `holder`, `bank`, `account`, `sheba`, `removed_at`, `created_at`, `updated_at` |
| `card_to_card_devices` | The phones: `id`, `name`, `code_hash`, `code_expires_at`, `public_key`, `key_hash`, `heard`, `cards`, `last_seen_at`, `revoked_at`, `created_at`, `updated_at` |
| `card_to_card_amounts` | `id`, `card`, `payable`, `reserved_until`. Its unique index keeps two payments from one amount |
| `card_to_card_options` | `name`, `value`: what the shop changes in the app |

You may add columns and indexes in your own migrations. Don't remove these columns or the unique indexes, because the package needs them.

