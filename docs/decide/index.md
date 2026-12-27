# Confirm deposits in your own application

The phone only reports, and your panel decides, with your access control and an audit log.

By default the phone confirms a deposit that has the exact amount of a payment. When the decision belongs in your panel, with your own access control, set `confirm` to `application` in the [settings](../settings/index.md):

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

The app then only reports. It has no button to confirm, and the site refuses a phone that tries. Nothing is paid until your application decides:

1. A deposit comes that has the amount of a payment, and the package sends `DepositMatched`. The customer's page shows `review`.
2. Your application tells the person who may decide.
3. That person confirms or rejects it, and the package sends `PaymentConfirmed` when it is confirmed.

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

They return false when somebody decided before. The [JSON API](../panel/#api) and the sample page of the deposits do the same, with the id of the signed-in user.

A deposit whose amount fits no payment sends `DepositNeedsReview`. Confirm it with the id of its payment: `PaymentID` in Go, `payment_id` in Rust, and the second argument in PHP. A payment without any SMS, such as a transfer to the Sheba, is confirmed with `ConfirmPayment`, `confirm_payment`, or `CardToCard::confirmPayment()`.

In this mode `review_above`, `check_balance`, and the switch in the app have no effect, because your application decides about every deposit.

## What a deposit tells

Each event has the whole deposit, and so do the API and the functions. What the bank's SMS doesn't say is `null`, never left out or guessed:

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

| Field | What it is |
| --- | --- |
| `amount` | The exact amount that came, in rials |
| `received_at` | The time of the SMS, in Unix seconds |
| `payer_card` | The last four digits of the card that paid |
| `payer_name` | Who paid |
| `balance_follows` | Whether the balance follows from the SMS before. `false` may be a forged SMS, and `null` means that nobody can tell |
| `payment` | Your own id of the payment with this amount, or that it paid |
| `status` | `review` or `unmatched` when it waits, with or without a payment. `matched` paid it, and `rejected` and `dismissed` were for none. `held` is a card that [several shops](../connect/index.md) have |

`payer_card` and `payer_name` need the newest version of the app.

## The audit log

Each decision stays in your database: `decided_by`, `decided_at`, and `reason` of a deposit, and `decided_by` of a payment. A decision in the app has the phone, such as `phone:3`. For a log of your own, `PaymentConfirmed` has `by`, `byHand`, and the deposit, which is `null` when there was no SMS.

