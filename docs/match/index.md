# How a deposit finds its order

The amount says whose deposit it is, and a person decides what the amount can't.

Each payment gets 1 to 999 tomans more than its order, never less. No other payment gets the same amount for 15 minutes, so the amount alone says whose deposit it is.

| What happens | What the package does |
| --- | --- |
| The customer pays the exact amount | The payment is confirmed by itself, or waits for [your application](../decide/index.md) if you chose that |
| The SMS comes after the customer's 10 minutes | It is still confirmed, up to 15 minutes from the start |
| The phone was offline | The time of the SMS decides, not the time it reached the site. The deposit is sent when the phone is back |
| The customer rounds the amount | The deposit waits in the app, where you pick its order |
| The balance in the SMS doesn't follow from the one before | The deposit waits for you, because the SMS may be forged |
| The amount is above your own limit | It always waits for you |

While no phone is connected, or the phone was silent for 60 minutes, the gateway takes no new payment. So no customer pays when nobody would notice.

