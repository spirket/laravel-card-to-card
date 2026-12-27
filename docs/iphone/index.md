# Connect an iPhone without an app

An automation in Shortcuts sends the bank's SMS to your site, which reads it.

An iPhone needs no app. An automation in Apple's Shortcuts app sends each SMS of the bank to your site, and the site reads it there. The iPhone is the seller's: customers install nothing.

Make a key for each card whose SMS comes to the iPhone. The command takes the card's ID, and your panel can do the same:

```shell
laravel card-to-card:pair "Shop iPhone" --iphone=1
```

```shell
php artisan card-to-card:pair "Shop iPhone" --iphone=1
```

```go
key, err := cardtocard.PairIPhone(r, card.ID, "Shop iPhone") // key.Address and key.Key
```

```rust
let key = pair_iphone(&card.id, "Shop iPhone").await?; // the address and the key, or None without such a card
```

```php
$key = CardToCard::pairIPhone($card->id, 'Shop iPhone'); // $key->address and $key->key, or null without such a card
```

The JSON API has it as `POST /iphones` with `card` and `name`, which answers with `phone`, `address`, `key`, and `expires_at`. The sample page for the phones shows the steps with a button to copy each value.

<p><img src="https://spirket.github.io/laravel-card-to-card/images/iphone-page.webp" alt="The sample page with the steps for the iPhone, the address, and the key" width="560"></p>

## The automation

The site needs HTTPS. Do this once for each card:

1. Open Shortcuts, go to **Automation**, tap **+**, and choose **Message**.
2. In **Sender**, choose who the bank's SMS comes from. Choose **Run Immediately**, or on iOS 27 leave **Confirm Before Run** off and turn **Automation** on.
3. Add the action **Get Contents of URL**, and write the address in it.
4. Open the action's details. Set **Method** to **POST** and **Request Body** to **JSON**, and add three fields of the type **Text**:

| Field | Value |
| --- | --- |
| `key` | The key |
| `text` | **Shortcut Input**, and in it **Content** |
| `sender` | **Shortcut Input**, and in it **Sender** |

5. Run it once with the play button. If the iPhone asks whether it may connect to your site, choose **Always Allow**. This first request connects the iPhone, and must come within 24 hours.

If nothing comes while the iPhone is locked, open the automation's details, and turn on **Allow Running When Locked** under **Privacy**.

## What the site does with an SMS

A deposit is matched as from the Android app, with the same events and the same decisions. The site keeps the amount, the time, the sender, and who paid. It never keeps the text, and it passes over a message with a one-time password.

`last_sms` of a phone says what its last message was:

| `last_sms` | What it means |
| --- | --- |
| `test` | The automation reached the site without an SMS |
| `deposit`, `withdrawal` | The SMS was read |
| `another_account` | It was for another account of yours at the same bank |
| `unreadable` | It looks like a deposit, but its amount wasn't read. Add a pattern to [`sms_patterns`](../settings/index.md) |
| `other` | It wasn't about money in the account |

## What is different on an iPhone

- **An SMS isn't sent again.** When the iPhone is offline or your site is down at that moment, the deposit doesn't reach the site. Confirm its payment by hand in your panel, or with `card-to-card.deposits` of the [sample pages](../panel/#samples).
- **An iPhone always counts as online**, because it speaks only when an SMS comes. `phone_timeout` isn't about it. When you take the iPhone away, cut it off.
- **The balance keeps forged messages out.** A deposit whose balance doesn't follow from the message before it waits for a person, and so do the next ones until you confirm one of them. After an SMS that never came, one confirmation by hand puts it right.
- **Write the card's account number** when you have several accounts at one bank. Then the SMS of the others are passed over.
- **One phone for each card.** With an Android phone and an iPhone on one card, each deposit is reported twice, and the second one waits without an order.

Whoever has the key can report deposits to its card, but can't confirm a payment, see your orders, or change anything. The site stores only the key's hash, so for a lost key cut the phone off with `card-to-card:phones --revoke=1` and make another.

