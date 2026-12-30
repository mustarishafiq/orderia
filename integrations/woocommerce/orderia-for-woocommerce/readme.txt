=== Orderia for WooCommerce ===
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 1.0.0

Sends WooCommerce orders to Orderia, brings back tracking numbers and keeps stock the same in both places.

== Set up ==

1. In WordPress, open Plugins, Add New, Upload Plugin and choose the zip file.
2. In Orderia, open Settings, API and webhooks, and make a key that can read and make orders.
3. In WordPress, open WooCommerce, Orderia and paste the key.

Every product needs the same SKU in WooCommerce and in Orderia. The Orderia page lists the ones that do not match.

== What it does ==

* Sends an order once it is paid, or placed with cash on delivery or bank transfer. Orders made before you connected are not sent, but each has a button to send it by hand.
* Passes on payments, cancellations and full refunds.
* Brings back the courier and tracking number, and completes the order when it is shipped.
* Sets the WooCommerce stock to the number Orderia can still sell.
* Tries again by itself when Orderia cannot be reached.

Digital orders and orders in other currencies than ringgit are not sent. Partial refunds and changes to an order after it was sent are not passed on.
