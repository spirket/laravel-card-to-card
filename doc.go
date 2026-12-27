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
// A payment starts and is verified as with every other gateway. Listen for
// [PaymentConfirmed] to deliver the order of a customer who closed the page.
// [PhonesPage] adds the page that connects a phone.
package cardtocard
