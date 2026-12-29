<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="public/img/logo-putih.svg"><img src="public/img/logo.svg" alt="Orderia" height="72"></picture></p>

<p align="center">Order management for Malaysian online sellers: orders, stock, packing and parcels in one place.</p>

![Orderia dashboard](docs/dashboard.png)

## What works today

- **Dashboard** with what needs doing now, sales by hour against yesterday, sales by channel, best sellers, parcels by courier and low stock.
- **Manual orders** from WhatsApp, Facebook, Instagram, a website or walk-in. Returning customers are recognised by phone number.
- **Order list** with search, filters, tabs for every status, and bulk actions on ticked orders or on every order that matches (2,000 at a time).
- **Needs attention** holds back orders with an incomplete address, not enough stock or an unconfirmed payment, and releases them once the problem is solved.
- **Packing labels** in A6 with a QR code of the order number, COD amount, items and packing note.
- **Courier booking** through EasyParcel. Compare J&T, Pos Laju, Ninja Van, SPX and DHL prices for up to 100 orders at once, book the pickup, and print the couriers' own labels in one PDF. Tracking numbers fill in by themselves, and orders move to shipped and delivered as the courier reports them.
- **Products and stock** with reserved units, low stock warnings, recounts and a history of every change.
- **COD money** still held by each courier, with late payments flagged. Paste the numbers from a courier statement to match hundreds of orders at once, then record one payment and its fee.
- **Reports** for any dates up to a year: sales, profit, products and channels, compared with the period before. Refunds, product cost, courier charges and COD fees are taken off, and every table exports to CSV.
- **Returns** by scanning the parcel or typing the order number. Good units go back to stock, damaged and missing ones do not, and refunds are recorded with a reference.
- **Customers** with past orders and total spent.
- **Staff access** for admins, sales and store, through one-time invite links.
- **English and Malay**, chosen by each user. Malay is the default.
- Works from 320px phones to tablets and desktops.

Marketplace sync (Shopee, TikTok Shop, Lazada) is not built yet. Packing labels do not replace a courier consignment note. Orders booked through EasyParcel print the courier's own label instead.

| Orders | Manual order |
| --- | --- |
| ![Order list](docs/orders.png) | ![Manual order](docs/new-order.png) |

![Comparing courier prices](docs/courier.png)

![COD money owed by each courier](docs/cod.png)

![Sales and profit report](docs/reports.png)

![Returns waiting for their parcels](docs/returns.png)

| Phone: dashboard | Phone: orders | Phone: stock |
| --- | --- | --- |
| ![Dashboard on a phone](docs/phone-dashboard.png) | ![Orders on a phone](docs/phone-orders.png) | ![Stock on a phone](docs/phone-stock.png) |

## How stock is counted

Units are reserved when an order is created and leave the shelf when the parcel is handed to the courier. If there is not enough stock, the order waits. When stock is added, waiting orders are filled from the oldest. Cancelling an order frees its units. Returned units go back on the shelf only after the parcel is checked, and an order that comes back in full no longer counts as a sale.

## Run it locally

You need PHP 8.3 with GD and SQLite, and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000 and log in as `nadia@example.test` (admin), `aisyah@example.test` (sales) or `hakim@example.test` (store) with the password `password`. All demo names, phone numbers and orders are made up. Do not seed a real server.

Run the tests with `php artisan test`.

## Book couriers with EasyParcel

`EASYPARCEL_DEMO=true` in `.env` turns on trial mode: sample prices, labels and tracking, with no account and no money spent. It is ignored in production.

For real bookings:

1. Create an app in the [EasyParcel developer hub](https://developer.easyparcel.com). Set its redirect URL to `APP_URL/settings/courier/callback`.
2. Put the app's client ID and secret in `.env` as `EASYPARCEL_CLIENT_ID` and `EASYPARCEL_CLIENT_SECRET`, and set `EASYPARCEL_DEMO=false`. One app serves every shop.
3. Each shop's admin opens Settings, Courier booking, connects their own EasyParcel account and fills in the pickup address. Bookings are paid from that account's wallet.
4. On a public server, add the webhook `APP_URL/webhooks/easyparcel` in the developer hub for status, AWB and tracking updates. Run `php artisan schedule:run` every minute so that `courier:sync` can catch anything the webhook missed. Without either, use the update buttons on the order and booking pages.

If EasyParcel does not answer during a booking, the same request can be sent again safely for 22 hours: it carries an idempotency key, so it is not charged twice.

The integration follows the [EasyParcel Open API](https://github.com/easyparcel/OpenAPI), version 2026-12. It has been tested against simulated answers, not yet with a live account.

## Built with

Laravel 13, Blade, one CSS file and one JavaScript file with no build step. The typeface is [Figtree](https://github.com/erikdkennedy/figtree) under the SIL Open Font License.
