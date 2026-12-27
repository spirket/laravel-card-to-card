# Confirm deposits in your own application

Let the phone only report deposits, and confirm them in your own panel, with your access control and an audit log.

By default, a deposit with the exact amount of a payment is confirmed when the phone reports it. To make that decision in your own panel, with your own access control, set `confirm` to `application` in the [configuration](../settings/index.md):

```go
cards := cardtocard.New(func(config *cardtocard.Config) {
	config.Confirm = cardtocard.ByApplication
})
```

```rust
config.section_mut::<CardToCardConfig>().confirm = ConfirmedBy::Application;
```

```php
// config/card-to-card.php
'confirm' => 'application',
```

The Android app then only reports deposits. It has no button to confirm, and the site refuses a confirmation from a phone. A payment is paid only after your application decides:

1. A deposit with the amount of a payment arrives, and the package sends `DepositMatched`. The customer's page shows `review`.
2. Your application notifies the person who may decide.
3. That person confirms or rejects the deposit. When it is confirmed, the package sends `PaymentConfirmed`.

```go
// listeners/tell_accountant.go
func TellAccountant(ctx context.Context, event cardtocard.DepositMatched) error {
	// event.Deposit has what the SMS told, and event.PaymentID is your own id.
	return notification.Send(ctx, accountant, DepositCame{ID: event.Deposit.ID, Payment: event.PaymentID})
}

// In your panel, behind your own check:
done, err := cardtocard.Confirm(r, id, cardtocard.Decision{By: user.Email})
done, err := cardtocard.Reject(r, id, cardtocard.Decision{By: user.Email, Reason: "Not in the bank's statement"})
```

```rust
// src/listeners/tell_accountant.rs
#[listener]
pub async fn tell_accountant(event: Event<DepositMatched>) -> laravel::Result<()> {
    // event.deposit has what the SMS told, and event.payment_id is your own id.
    accountant().await?.notify(DepositCame::new(&event.deposit, &event.payment_id)).await
}

// In your panel, behind your own check:
let done = confirm(id, Decision { by: Some(user.email.clone()), ..Default::default() }).await?;
let done = reject(id, Decision { by: Some(user.email.clone()), reason: Some("Not in the bank's statement".into()), ..Default::default() }).await?;
```

```php
use Negahi\CardToCard\Events\DepositMatched;
use Negahi\CardToCard\Facades\CardToCard;

Event::listen(function (DepositMatched $event) {
    // $event->deposit has what the SMS told, and $event->paymentId is your own id.
    $accountant->notify(new DepositCame($event->deposit, $event->paymentId));
});

// In your panel, behind your own check:
$done = CardToCard::confirm($id, by: $user->email);
$done = CardToCard::reject($id, by: $user->email, reason: "Not in the bank's statement");
```

These functions return `false` when the deposit was already decided. The [JSON API](../panel/#api) and the sample page of the deposits do the same, and store the ID of the signed-in user.

- **A deposit that matches no payment** sends `DepositNeedsReview`. Confirm it with the ID of its payment: `PaymentID` in Go, `payment_id` in Rust, and the second argument in PHP.
- **A payment without an SMS**, such as a transfer to the Sheba, is confirmed with `ConfirmPayment` in Go, `confirm_payment` in Rust, or `CardToCard::confirmPayment()` in PHP.

In this mode, `review_above`, `check_balance`, and the switch in the app have no effect, because your application decides about every deposit.

## Deposit fields

Each event has the whole deposit, and so do the API and the functions. A value that the bank's SMS doesn't have is `null`. It is never left out or guessed:

```json
{
  "id": 3,
  "status": "review",
  "card": "1",
  "sender": "+985000",
  "amount": 2501370,
  "received_at": 1798372950,
  "payer_card": "4821",
  "payer_name": null,
  "balance_follows": true,
  "payment": "A-7",
  "decided_by": null,
  "decided_at": null,
  "reason": null
}
```

| Field | Description |
| --- | --- |
| `amount` | The exact amount of the deposit, in rials |
| `received_at` | The time of the SMS, in Unix seconds |
| `payer_card` | The last four digits of the card that paid |
| `payer_name` | Who paid |
| `balance_follows` | Whether the balance matches the previous SMS. `false` means that the SMS may be forged, and `null` means that it can't be checked |
| `payment` | Your own ID of the payment that has this amount, or that this deposit paid |
| `status` | `review` waits for a decision and has a payment. `unmatched` waits and has none. `matched` confirmed its payment. `rejected` and `dismissed` were for no payment. `held` is for a card that [several shops](../connect/index.md) have |

`payer_card` and `payer_name` need the latest version of the app.

## Audit log

The package stores each decision in your database. A deposit has `decided_by`, `decided_at`, and `reason`, and a payment has `decided_by`. For a decision in the app, `decided_by` is the phone, such as `phone:3`.

If you keep a log of your own, the `PaymentConfirmed` event has `by`, `byHand`, and the deposit. The deposit is `null` when there was no SMS.

