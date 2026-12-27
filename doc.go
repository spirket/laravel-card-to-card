// Package cardtocard takes card to card payments in Laravel Go, for shops
// without a payment gateway. The customer transfers an amount that no other
// payment has, and an app on the shop's own phone reads the bank's deposit SMS
// and confirms the payment.
//
// It is a gateway of [github.com/spirket/laravel-pardakht], so list it in
// both places:
//
//	cards := cardtocard.New()
//	laravel.Options{
//		Packages: []laravel.Package{pardakht.New(cards), cards},
//	}
//
// The package adds no route, page, or table by itself. [PhoneRoutes],
// [PaymentRoutes], and [Routes] are the JSON API for the app, the customer, and
// the shop's manager, and the command card-to-card:publish copies the
// migrations and sample pages into the application. The settings come from
// [New], and from [CardToCard.SettingsUsing] in each operation.
//
// A payment starts and is verified as with every other gateway. Listen for
// [PaymentConfirmed] to deliver the order of a customer who closed the page.
// [AddCard] adds a card, and [Pair] connects a phone. With [ByApplication] the
// phone only reports, and the application calls [Confirm] or [Reject].
package cardtocard
