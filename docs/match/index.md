# How a deposit is matched to its order

What identifies the payment of a deposit, and which deposits wait for a person.

The package adds 1 to 999 tomans to the amount of each order, and never subtracts anything. For 15 minutes, no other payment gets the same amount, so the amount alone identifies the payment of a deposit.

An amount that was used in the last three days is used again only when no other is left near the price. Then the one that has been free the longest comes first, and the amounts of customers who said that they paid come last. If your shop has more than about 300 orders a day at one price, raise [`max_extra`](../settings/#list), so that a very late transfer can't pay the order of another customer.

| What happens | What the package does |
| --- | --- |
| The customer pays the exact amount | The payment is confirmed automatically, or waits for [your application](../decide/index.md) if you chose that |
| The SMS comes after the customer's 10 minutes | It is still confirmed, up to 15 minutes from the start |
| The phone was offline | The time of the SMS counts, not the time it reached the site. The Android app sends the deposit when the phone is online again |
| The customer rounds the amount | The deposit waits until you choose its order |
| The balance doesn't match the previous SMS | The deposit waits for you, because the SMS may be forged |
| The amount is above your own limit | It always waits for you |

The gateway takes no new payments while no phone is connected, or when an Android phone hasn't contacted the site for 60 minutes. This way, a customer doesn't pay when no one can see the deposit.

