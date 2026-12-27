# Connect an iPhone without an app

Use an automation in Shortcuts to send the bank's SMS to your site.

An iPhone doesn't need an app. An automation in Apple's Shortcuts app sends each SMS of the bank to your site, and the site reads it. This is the seller's iPhone, and customers don't install anything.

Create a key for each card whose SMS comes to the iPhone. The command takes the ID of the card:

```shell
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

You may also create the key in your own panel:

```go
key, err := cardtocard.PairIPhone(r, card.ID, "Shop iPhone") // key.Address and key.Key
```

```rust
let key = pair_iphone(&card.id, "Shop iPhone").await?; // the address and the key, or None without such a card
```

```php
$key = CardToCard::pairIPhone($card->id, 'Shop iPhone'); // $key->address and $key->key, or null without such a card
```

In the [JSON API](../panel/#api), send `card` and `name` to `POST /iphones`. The sample page of the phones shows the steps below, with a button to copy each value.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/iphone-page.webp" alt="The sample page with the steps for the iPhone, the address, and the key" width="560"></p>

## Creating the automation

Your site must use HTTPS. Do these steps once for each card:

1. Open Shortcuts, go to **Automation**, tap **+**, and choose **Message**.
2. In **Sender**, choose the sender of the bank's SMS. Then choose **Run Immediately**. On iOS 27, leave **Confirm Before Run** off and turn **Automation** on.
3. Add the action **Get Contents of URL**, and enter the address in it.
4. Open the details of the action. Set **Method** to **POST** and **Request Body** to **JSON**, and add three fields of the type **Text**:

| Field | Value |
| --- | --- |
| `key` | The key |
| `text` | **Shortcut Input**, and in it **Content** |
| `sender` | **Shortcut Input**, and in it **Sender** |

5. Run the automation once with the play button. If the iPhone asks whether it may connect to your site, choose **Always Allow**. This first request connects the iPhone, and it must arrive within 24 hours.

If your site gets nothing while the iPhone is locked, open the details of the automation, and turn on **Allow Running When Locked** under **Privacy**.

## How the site reads an SMS

A deposit from an iPhone is matched in the same way as one from the Android app, with the same events and decisions. The site stores the amount, the time, the sender, and the payer. It never stores the text of the SMS, and it ignores a message with a one-time password.

The `last_sms` field of a phone shows what its last message was:

| `last_sms` | Meaning |
| --- | --- |
| `test` | The automation reached the site without an SMS |
| `deposit`, `withdrawal` | The site read the SMS |
| `another_account` | It was for another account of yours at the same bank |
| `unreadable` | It looks like a deposit, but its amount wasn't read. Add a pattern to [`sms_patterns`](../settings/index.md) |
| `other` | It wasn't about the money in the account |

## Limitations of an iPhone

- **An SMS is sent once.** If the iPhone is offline or your site is down at that moment, the deposit doesn't reach your site. Confirm its payment by hand in your panel, or on the `deposits` page of the [sample pages](../panel/#samples).
- **An iPhone always counts as online**, because it only sends a request when an SMS arrives. `phone_timeout` has no effect on it. If you stop using the iPhone, disconnect it.
- **A missed SMS holds the next deposits.** A deposit whose balance doesn't match the previous SMS waits for you, and so do the ones after it, until you confirm one of them.
- **Several accounts at one bank need account numbers.** Add the account number to the card, so that the site ignores the SMS of your other accounts.
- **Each card needs only one phone.** If an Android phone and an iPhone are connected to the same card, each deposit is reported twice, and the second report waits without an order.

> [!WARNING]
> Anyone who has the key can report deposits for its card. They can't confirm a payment, see your orders, or change anything. If a key is exposed, disconnect the phone with `card-to-card:phones --revoke=1` and create a new key.

