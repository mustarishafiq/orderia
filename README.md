<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="public/img/logo-putih.svg"><img src="public/img/logo.svg" alt="Orderia" height="72"></picture></p>

<p align="center">Order management for Malaysian online sellers: orders, stock, packing and parcels in one place.</p>

![Orderia dashboard](docs/dashboard.png)

## What works today

- **Getting started guide** for new shops. Five steps lead from the shop's details to its first parcel, and each one ticks itself off from what is really in the shop. Marketplaces can be skipped, and the guide can be hidden and opened again from Settings.
- **Dashboard** with what needs doing now, sales by hour against yesterday, sales by channel, best sellers, parcels by courier and low stock.
- **Notifications** under a bell on every page: problem orders, low stock, late COD money, disconnected marketplaces, and what came in over the last 24 hours. They are grouped, so a thousand new orders are one line, and they clear themselves once solved. Each person chooses what to see, and can also get urgent alerts, new orders and a morning summary on their phone or by email.
- **Activity log** for the admin: who changed a price, stock, an order, a staff role or a setting, when, and what it was before. Logins and data downloads are listed too. The same work by one person within an hour is one line, so packing a thousand orders never hides a changed price. Automatic work is left out, and passwords, keys, bank accounts and customer details are only noted as changed, never copied. Entries cannot be edited, and are cleared after two years.
- **Two-step login** with a free authenticator app: a 6-digit code after the password, plus 8 backup codes for a lost phone. Each person turns it on in My account, and an admin can require it for all staff. No SMS and no outside service.
- **Automatic backups** every day at 3 am, holding the database and every photo. Each file is opened and compared before it counts as good. Copies can go to S3-compatible storage and be locked with a password, and one command restores them
- **Manual orders** from WhatsApp, Facebook, Instagram, a website or walk-in. Returning customers are recognised by phone number.
- **Import from Excel.** Upload up to 1,000 orders or 2,000 products from an `.xlsx` or `.csv` file. Columns are matched by name in English or Malay, everything is checked before anything is saved, orders that are already in are skipped, and the rows with mistakes can be downloaded, fixed and uploaded again.
- **Move from another system.** Bring your customers and order history with an Excel or CSV export, up to 5,000 rows a file. Old orders show on each customer and can be searched, but stay apart from live orders, so stock, COD money, commission and e-Invoices are never miscounted. A wrong file can be undone.
- **Your data is yours.** An admin can take everything out in one zip: orders, products, customers, purchases and money as Excel files, plus photos. It works even after the plan has ended.
- **Counter sales (POS).** Scan or press a product, take cash, QR, card or bank transfer, and print the receipt. Stock leaves at once. Each shift has its own till, counted against what should be there at the end, and returns are settled on the spot.
- **Online shop.** One link where buyers pick products, use a code and place the order themselves. Stock, prices and shipping come from Orderia, buyers pay online or by bank transfer, bank transfer buyers send their receipt on the same page, and the order lands in the list ready to work on.
- **Online payment.** Buyers pay by online banking, card or e-wallet through your own Billplz or CHIP account, and the order is confirmed by itself. Works in the online shop, and as a payment link for WhatsApp orders.
- **Order list** with search, filters, tabs for every status, and bulk actions on ticked orders or on every order that matches (2,000 at a time).
- **Needs attention** holds back orders with an incomplete address, not enough stock or an unconfirmed payment, and releases them once the problem is solved.
- **Packing labels** in A6 with a QR code of the order number, COD amount, items and packing note.
- **Pick lists** gather the goods for up to 500 orders, grouped by product and sorted by shelf. Tick them on a phone or print the sheet, and note what is short. Cancelled orders drop off by themselves.
- **Scan to pack** with a USB or Bluetooth scanner or the phone's camera. Scan the label, then each product: a wrong or extra item is stopped with a sound, and the order is marked as packed once everything is in. Each order records who packed it and how many units were counted by hand.
- **Courier booking** through EasyParcel. Each order shows its courier and price, with the cheaper one a tap away. Set up to 100 orders to the cheapest courier or to one courier at once, book the pickup, and print the couriers' own labels in one PDF. Tracking numbers fill in by themselves, and orders move to shipped and delivered as the courier reports them.
- **Automation**, all off until you turn it on. Orders that are paid, in stock and complete move to processing without a click. Rules choose the courier by state, weight, total, payment or channel. Bank transfers that never arrive are cancelled so the stock is free again.
- **Commission** for agents and sales staff. Every order can carry a seller, with rates per shop, seller or product. Commission is ready to pay once the parcel arrives and the money is in, returns take their share back, and each payment has a printable slip.
- **Agent login.** Outside agents enter their own orders and follow them to the buyer's door. They see only their own orders and commission, never the shop's other orders, customers, costs or reports.
- **Products and stock** with reserved units, low stock warnings, recounts and a history of every change.
- **Several warehouses.** Each one has its own stock, shelves, pick lists and courier pickup address. Orderia picks the warehouse for each order, and stock can be moved between them with what arrived checked in at the other end. A shop with one warehouse sees none of this.
- **Discount codes, dated promotions and wholesale prices** for manual orders, agents' orders, Excel imports and the counter. The buyer always gets the cheapest price that applies.
- **Bundles** sell several products at one price. A bundle has no stock of its own: Orderia works out how many can be sold from what is inside, and orders, pick lists, labels, returns and purchase suggestions all follow the products themselves.
- **Purchases** from suppliers. Orderia suggests what to buy from recent sales, low stock and each supplier's delivery time. Print the purchase order or open it in WhatsApp, receive goods in one or several deliveries with damaged units kept apart, and record what was paid. Shipping is spread into the cost of each product, averaged with the stock already there.
- **Marketplace sync with Shopee, TikTok Shop and Lazada.** Orders come in by themselves and follow the marketplace's status. Listings are matched to products by SKU, stock is counted once for every channel and can be sent back to each shop, up to 100 orders are arranged for pickup or drop-off at once, and the official labels print in one go. Cancellation requests are answered from the order page, and the marketplace's real fees are taken off profit.
- **Buyer chats from Shopee, TikTok Shop, Lazada and WhatsApp in one inbox.** The buyer who has waited longest comes first, next to their orders. Answer with text, photos, an order card or a saved quick reply, or start a chat from the order page. Each chat has one person looking after it, with notes only staff can see. Chats left waiting over 8 hours raise an alert. With [opening hours](#set-opening-hours) set, closed hours do not count, and buyers who write at night are told when you open.
- **Messages to buyers** by WhatsApp and email when an order is received, paid, sent with its tracking number, ready to collect, delivered or cancelled, and when an e-Invoice is ready or needs a correction. Each shop chooses which ones go out, sees whether they arrived or were read, and can resend the ones that failed. Buyers can reply STOP. Marketplace orders are left out, because the marketplace tells its own buyers.
- **COD money** still held by each courier, with late payments flagged. Paste the numbers from a courier statement to match hundreds of orders at once, then record one payment and its fee.
- **e-Invoices for LHDN MyInvois.** A month of sales goes out as one consolidated e-Invoice, and a buyer who asks gets their own from the order page, with a QR code to check it. Buyers can fill in their own tax details from a QR code on the packing label. Refunds after an e-Invoice get a refund note. Marketplace orders are left out, because the marketplaces issue those.
- **API and webhooks.** Let your own website send orders in and hear when they are paid, packed or shipped. The admin makes the keys, and a guide for the website builder is part of the app at `/docs/api`.
- **Shopify shops.** Orders come in with the full address, so the shop uses its own couriers and labels. Shipping, tracking, payment, cancellation and stock go back to Shopify by themselves, and anything that could not be sent is shown with the reason and a button to send it again.
- **WooCommerce plugin.** Orders, payments, tracking and stock stay the same in WordPress and Orderia after pasting one key.
- **Reports** for any dates up to a year: sales, profit, products and channels, compared with the period before. Refunds, product cost, courier charges and COD fees are taken off, and every table exports to CSV. The chat report shows how fast each person answers buyers and how many chats become orders.
- **Returns** by scanning the parcel or typing the order number. Good units go back to stock, damaged and missing ones do not, and refunds are recorded with a reference.
- **Customers** with past orders and total spent.
- **Staff access** for admins, sales and store, through one-time invite links.
- **Subscriptions**, off until you turn them on. Run Orderia as a service: shops register by themselves, try it for free, pick a plan and pay monthly or yearly into your own account.
- **English and Malay**, chosen by each user. Malay is the default.
- Works from 320px phones to tablets and desktops.

Packing labels do not replace a courier consignment note. Orders booked through EasyParcel print the courier's own label instead.

![Getting started guide of a new shop](docs/guide.png)

![Notifications under the bell](docs/notifications.png)

![Activity log with old and new prices](docs/activity.png)

![Setting up two-step login](docs/two-step.png)

![Morning summary by email](docs/morning-email.png)

| Orders | Manual order |
| --- | --- |
| ![Order list](docs/orders.png) | ![Manual order](docs/new-order.png) |

![Checking an Excel file before the orders are saved](docs/import.png)

![Orders from the old system](docs/old-orders.png)

![Putting products together in a bundle](docs/bundle.png)

![Warehouses and the stock moving between them](docs/warehouses.png)

![Scanning products into a parcel](docs/pack.png)

| Phone: bell | Phone: notifications | Phone: choosing them |
| --- | --- | --- |
| ![Unread count on a phone](docs/phone-bell.png) | ![Notifications on a phone](docs/phone-notifications.png) | ![Choosing notifications on a phone](docs/phone-notification-settings.png) |

| Phone: new shop | Phone: step done | Phone: first order in |
| --- | --- | --- |
| ![Guide on a phone](docs/phone-guide.png) | ![The next step shown after saving](docs/phone-guide-step.png) | ![Guide above the dashboard](docs/phone-guide-order.png) |

| Phone: pick list | Phone: scan to pack | Phone: pack |
| --- | --- | --- |
| ![Pick list on a phone](docs/phone-pick.png) | ![Starting to pack on a phone](docs/phone-pack.png) | ![Counting products on a phone](docs/phone-scan.png) |

![What to buy from each supplier](docs/purchases.png)

![Choosing a courier for each order](docs/courier.png)

![Connected marketplace shops](docs/shops.png)

![Answering buyers from every marketplace](docs/chats.png)

![Arranging marketplace orders](docs/marketplace.png)

![A Shopify order, with what Shopify knows about it](docs/shopify.png)

![Choosing what buyers are told](docs/messages.png)

![COD money owed by each courier](docs/cod.png)

![e-Invoices sent to LHDN](docs/einvoice.png)

Buyers scan the code on the label, confirm the phone number of the order, and fill in their own details.

| Find the order | Fill in the details | Done |
| --- | --- | --- |
| ![Request page on a buyer's phone](docs/phone-ask.png) | ![Tax details form on a buyer's phone](docs/phone-ask-form.png) | ![Request received](docs/phone-ask-done.png) |

![Sales and profit report](docs/reports.png)

![Returns waiting for their parcels](docs/returns.png)

| Phone: dashboard | Phone: orders | Phone: stock |
| --- | --- | --- |
| ![Dashboard on a phone](docs/phone-dashboard.png) | ![Orders on a phone](docs/phone-orders.png) | ![Stock on a phone](docs/phone-stock.png) |

## How stock is counted

Units are reserved when an order is created and leave the shelf when the parcel is handed to the courier. If there is not enough stock, the order waits. When stock is added or a supplier's goods are received, waiting orders are filled from the oldest. Cancelling an order frees its units. Returned units go back on the shelf only after the parcel is checked, and an order that comes back in full no longer counts as a sale.

Goods on the way from a supplier are not counted until they are received. Damaged units stay on the way until the supplier replaces them or the purchase is closed.

## Several warehouses

Add a warehouse in Settings, Warehouses. An order leaves from one warehouse only: the one in the buyer's state if it has every item, otherwise the highest warehouse in the list that does. If no single warehouse has everything, the order waits, and the order page shows where the goods are. Move the stock together and the order is released by itself. The warehouse can also be chosen by hand until the order is on a pick list or booked with a courier.

Stock being moved leaves the first warehouse at once and cannot be sold until it is checked in at the second. Units that do not arrive are taken off the stock.

A marketplace shop can be tied to one warehouse. Its orders are sent from there, and Send stock counts only what is there.

## Automation

Open Settings, then Automation. There are three switches, and each one works alone.

- **Process orders by themselves.** An order moves the moment nothing holds it back: when it is saved, when a payment is confirmed, when stock arrives or when the address is completed. Choose the channels and kinds of payment, and set a total above which a person checks first. Orders that were already waiting stay put until you press Process now.
- **Choose the courier.** Rules are read from the top and the first one that fits is used. They apply to manual orders and Excel imports where the courier is left as "Orderia chooses". A courier picked by a person is never changed. If the state is corrected before the label is printed, the rules are read again. The shipping charge already agreed with the buyer stays the same.
- **Cancel unpaid bank transfers** after 1 to 14 days. Online payments have their own time limit in the payment settings. This runs once an hour and needs the scheduler.

Every automatic step is written in the order's history under the name Orderia. Automation never books a courier, so it never spends money.

![Automation](docs/automation.png)

## Sell at the counter

Open Counter to sell to customers who walk in. Stock leaves the shelf and the order is finished in the same moment.

- **Open a shift.** Count the cash in the till, then start selling. Each warehouse or shop has its own till, and its stock is the stock that is sold.
- **Fill the cart.** Scan a barcode with a USB scanner or the camera, type a name, or press a picture. Press F2 to take payment. A sale can be put on hold while the customer fetches something else. The cart and held sales stay in that browser.
- **Take payment.** Cash, QR, card or bank transfer. Cash is rounded to the nearest 5 sen and the change is worked out. QR, card and transfer are only recorded, so check that the money arrived first. One sale takes one kind of payment.
- **Receipt.** Prints on 58 mm or 80 mm paper through the browser, or goes out by WhatsApp. If e-Invoice requests are on, the receipt has a QR code that opens the form for that sale.
- **Returns.** Open the order and choose Return. Stock and money are settled at once, and cash can come from the open till.
- **Close the shift.** Count the till. Orderia compares it with what should be there and keeps the report.

Selling needs an internet connection.

![Counter](docs/counter.png)

| Phone: products | Phone: payment | Phone: sale done |
| --- | --- | --- |
| ![Counter on a phone](docs/phone-counter.png) | ![Taking payment on a phone](docs/phone-counter-pay.png) | ![Change to give on a phone](docs/phone-counter-done.png) |

## Codes, promotions and wholesale prices

Open Promotions. Only an admin can change them.

- **Codes.** Take a percentage or an amount in RM off the products. Set the dates, the minimum spend, the most it can take off, how many times it can be used, and how many times each buyer can use it. Buyers are told apart by phone number, so a code with a limit per buyer needs one, at the counter too. Cancelling an order gives the use back.
- **By date.** Prices drop on the first day and go back after the last one, for every product or only the ones you choose.
- **Wholesale.** Up to six prices per product, each starting from a number of units in one order. The page shows the profit left at every price.

How they work together:

- A promotion and a wholesale price are never added together. The cheaper one is used.
- A code comes off after that, and never off the shipping. A discount typed in by staff is taken off as well. Agents can use codes but cannot type in a discount.
- Orders keep the price they were sold at, so later changes do not touch them.
- Marketplace orders keep the price from the marketplace.

![Promotions](docs/promotions.png)

![Promotion, wholesale price and code in one sale](docs/counter-code.png)

| Phone: codes | Phone: wholesale prices | Phone: code at the counter |
| --- | --- | --- |
| ![Codes on a phone](docs/phone-promotions.png) | ![Wholesale prices on a phone](docs/phone-wholesale.png) | ![A code in the cart on a phone](docs/phone-counter-code.png) |

## Your own online shop

Open Online shop in the menu. Only an admin can change it.

1. Choose the shop address, for example `/s/rasa-kampung`, and add a short introduction and a cover photo.
2. Choose how buyers get their items (courier, self pickup) and how they pay (online payment, cash on delivery, bank transfer). At least one of each is needed.
3. Under Choose products, hide what you do not want to show, and add a category and a description to the rest.
4. Press Preview to see it first, then Open the shop. Share the link, or print the QR poster.

What happens to an order:

- The buyer needs no account. The price, stock, shipping charge and code are worked out by Orderia when the order is sent, not taken from the buyer's browser. If the total went up in the meantime, the buyer is shown the new total before anything is ordered.
- Shipping follows your courier rules and the charges in Settings, as it does for manual orders.
- A cash on delivery order is ready to process. A bank transfer order waits under Needs attention until you confirm it. The buyer sends a picture of the receipt from the order page, and an order with a receipt is never cancelled by itself.
- Each order has its own private page with the status and tracking number. It shows the name and city only, not the phone number or full address.
- Closing the shop stops new orders. Buyers can still open the orders they have already made.

If you have [set opening hours](#set-opening-hours), buyers see whether you are open and when you open again. They can press it for the week and the closed days ahead, without the reasons you wrote down. They can still order at any time: checkout only tells them that the order is handled when you open. Self pickup shows the hours too. Turn off Show opening hours in Online shop to hide all of this.

| Open | The week | Ordering after hours |
| --- | --- | --- |
| ![Shop page showing it is open](docs/phone-shop-open.png) | ![Opening hours for buyers](docs/phone-shop-hours.png) | ![Checkout while the shop is closed](docs/phone-shop-closed.png) |

### Product reviews

Buyers can give stars, a few words and a photo for what they received, from their own order page. Nothing appears in the shop until you show it.

- **Who can review.** Only buyers whose online shop order has arrived, for 90 days. Couriers do not always say when a parcel arrives, so an order also counts one day after it was shipped. The email that says the order has arrived has a button to review it, and the order page in Orderia has a button to ask on WhatsApp.
- **Checking them.** Open Reviews in the menu (admin and sales). Show, hide or reply to each one, or show the whole page once you have read it. The bell tells you when there is something to check.
- **Changes.** A buyer can change a review. It then leaves the shop until you check it again.
- **What others see.** The first name and one letter, the stars, the words, the photo and your reply. The rating counts only the reviews you show, and the shop page tells buyers that you check them first.

Turn off Product reviews in Online shop to hide all reviews and stop new ones.

![Checking reviews](docs/reviews.png)

| In the shop | On the product page | Writing a review |
| --- | --- | --- |
| ![Ratings in the shop](docs/phone-shop-ratings.png) | ![Reviews of a product](docs/phone-shop-reviews.png) | ![Writing a review](docs/phone-shop-review.png) |

### Unfinished carts

A buyer who types a phone number at checkout and then leaves is listed, so you can remind them on WhatsApp.

- **The list.** Open Unfinished carts in the menu (admin and sales). A cart appears one hour after the buyer stops. The bell tells you too.
- **Reminding.** Remind opens WhatsApp with the message ready, in the language the buyer used, and you press send. Orderia does not send it by itself. The link in it fills the cart, name and phone number again.
- **Results.** An order within 7 days of a reminder is counted under Bought, and the total for the last 30 days is at the top.
- **Privacy.** The checkout page says that the cart is kept, with a tick that the buyer can remove. Removing it deletes the cart. Carts are also deleted when the buyer orders, or after 14 days. Buyers who stopped your WhatsApp messages are never listed.

Turn off Cart reminders in Online shop to stop keeping carts.

![Unfinished carts](docs/carts.png)

### Back in stock requests

Buyers can leave a WhatsApp number on a sold out product. When the stock arrives, you get a list of who to tell.

- **Asking.** The product page shows a short form in place of the cart button. The buyer can cancel from the same page.
- **The list.** Waiting for stock appears in the menu (admin and sales) once someone has asked. In stock lists the buyers to tell, grouped by product, with those who waited longest first. Sold out shows how many buyers wait for each product, so you know what to restock first. The bell tells you when stock arrives for something buyers asked about.
- **Telling.** Tell opens WhatsApp with the message and the product link ready, and you press send. Orderia does not send it by itself, and it does not hold stock for these buyers.
- **Results.** An order for that product within 7 days of the message is listed under Bought.
- **Privacy.** Numbers are deleted when the buyer orders the product, 14 days after the message, or after 90 days at most.

Turn off Back in stock requests in Online shop to hide the form.

| Waiting for stock | On a sold out product |
| --- | --- |
| ![Waiting for stock](docs/waiting.png) | ![Asking to be told](docs/phone-shop-waiting.png) |

### Reward points

Buyers collect points when an order is completed, then exchange them for a discount. It starts switched off, because it gives away money. An admin turns it on in Reward points and sets the rate.

- **Earning.** Points count on the price of the products after discounts, not on shipping. Marketplace orders do not earn points, because those buyers cannot use your codes. Every other order does.
- **Exchanging.** Points become a discount code worth a whole number of ringgit. The code works once, only with that customer's phone number, for 60 days, in the online shop, manual orders and at the counter. An unused code can be turned back into points, and an expired one turns back by itself.
- **For the buyer.** The order page shows how many points the order will give. Once the order is completed, the same page shows the balance and exchanges points for a code. The balance stays hidden until then, so typing someone else's phone number at checkout does not show their points.
- **For your staff.** Type the phone number in a manual order or at the counter, and the customer's points appear with a button to use them. The customer page shows every change, and an admin can add or take away points there. The counter receipt prints the new balance.
- **Returns.** Refunds and returned products take back the points they gave, at the rate used at the time. The balance can go below zero if the points were already spent.
- **Expiry.** Points can expire when a customer has not bought for 6, 12 or 24 months, or never.

`points:tidy` runs every night through the scheduler to expire points and give back unused codes.

| Reward points | On the order page |
| --- | --- |
| ![Reward points](docs/points.png) | ![Points on the order page](docs/phone-shop-points.png) |

Buyers can also pay online. See [Online payment with Billplz or CHIP](#online-payment-with-billplz-or-chip).

![Online shop](docs/shop.png)

![Shop settings](docs/shop-settings.png)

| Phone: shop | Phone: checkout | Phone: ways to pay |
| --- | --- | --- |
| ![Online shop on a phone](docs/phone-shop.png) | ![Checkout on a phone](docs/phone-shop-checkout.png) | ![Ways to pay on a phone](docs/phone-shop-order.png) |

## Online payment with Billplz or CHIP

Every shop connects its own Billplz or CHIP account in Settings > Online payment. Money goes straight to that account, never through Orderia.

`PAYMENTS_DEMO=true` in `.env` adds a trial mode with a sample bank page, so you can try the whole flow without an account. It is ignored in production.

| | Billplz | CHIP |
| --- | --- | --- |
| What to copy | Secret key, X Signature key, collection ID | Secret key, brand ID |
| Test | A separate Billplz Sandbox account | A test key |
| Buyer must give | A Malaysian mobile number or an email | An email |
| Address of Orderia | Public https address, port 443 | Works without one, but payments are then checked every 5 minutes |

How it works:

- **Online shop.** Buyers who choose online payment go straight to the payment page after they place the order, then come back to their order page.
- **Payment link.** Choose Online payment in a manual order, or open any order waiting for a bank transfer, then copy the link or send it by WhatsApp.
- **Confirmed by itself.** An order is only marked as paid when Billplz or CHIP says so, in a signed notice or in an answer to Orderia's own question. The address the buyer returns to is never trusted without a valid signature.
- **Unpaid orders** are cancelled after the time you choose (1 hour to 3 days, or never), and the stock goes back on sale. Orderia asks the gateway first. If the gateway does not answer, the order is left alone.
- **Money that needs a look.** A payment that comes in after the order was cancelled, comes in twice, or has a different amount does not touch the order. It shows up under Online payments > Needs a look. Refund the buyer in your Billplz or CHIP account, then mark it as settled. Orderia does not make refunds.
- **Test mode.** With a test account, only your own staff can pay. Buyers do not see the option, so nobody gets goods for free.

Run `php artisan schedule:run` every minute. `payments:sync` checks open payments every 5 minutes in case a notice was missed, closes old payment pages and cancels unpaid orders. The smallest online payment is RM1.00.

Both connections follow the official documents and are covered by tests with sample answers. They have not been tried with a real account yet, so make one small payment first.

![Online payments](docs/payments.png)

![Payment settings](docs/payment-settings.png)

| Phone: pay | Phone: sample bank | Phone: paid |
| --- | --- | --- |
| ![Payment page on a phone](docs/phone-pay.png) | ![Sample bank on a phone](docs/phone-pay-bank.png) | ![Paid order on a phone](docs/phone-pay-done.png) |

## Subscriptions for the shops you host

For whoever runs the server. Leave it off and every shop is free with no limits.

```bash
php artisan orderia:owner you@example.com
```

This gives an existing shop admin the Subscriptions page and keeps their own shop free. It can only be done from the server. Then:

1. **Plans.** Three sample plans are ready. Change the names, prices and limits to your own. Every plan has every feature; only the number of orders, staff logins and marketplace shops differs.
2. **Settings.** Fill in your business details, then connect your Billplz or CHIP account, or add a bank account for transfers.
3. **Turn on.** The price page opens at `/pricing`, and shops that register from then on start with a free trial. Shops you already have stay free until you change their terms.

How it works:

- **No automatic charges.** Shops get an email 7 days and 1 day before a plan ends, then pay when they are ready. The new period starts after the current one, so paying early loses nothing.
- **Changing plan.** A bigger plan starts at once, and what is left of the old one becomes extra days. A smaller plan starts after the current period.
- **When a plan ends.** Shops that have paid before get 7 more days (you can change this). After that the shop is read only: everything can still be opened and downloaded, but nothing new can be added, the online shop closes and marketplace orders stop coming in. It opens again as soon as they pay.
- **Orders are never blocked for being over the limit.** The shop sees a notice, and has to pick a plan that fits next time. Staff logins and marketplace shops stop at the limit.
- **Bank transfers** are recorded by you on the shop's page. You can also give free time, make a shop free for good, or pause it.
- **Payments with a different amount** add no time. They wait under Payments until you accept or refund them.
- You see each shop's name, admins and usage, not its orders or customers.

Receipts are plain receipts, not e-Invoices. Run `php artisan schedule:run` every minute: `billing:sync` checks open payments every 5 minutes and sends the reminders once a day. The connections are the same as for buyers, and have not been tried with a real account yet either.

![Price page](docs/pricing.png)

![A shop's plan](docs/plan.png)

![Shops on the owner's page](docs/subscriptions.png)

| Phone: choose a plan | Phone: pay | Phone: owner |
| --- | --- | --- |
| ![Plan on a phone](docs/phone-plan.png) | ![Paying for a plan on a phone](docs/phone-plan-pay.png) | ![Shops on the owner's phone](docs/phone-subscriptions.png) |

## Commission

Open Commission to add your agents and sales staff, then choose the seller when you make or import an order. Staff linked to a seller are chosen by default, and they see only their own commission.

- **Rate.** Percent of product sales after discount, without shipping, or a fixed amount per unit. A product's special rate comes first, then the seller's own rate, then the shop's usual rate. An order keeps the rate it was made with.
- **Waiting and ready.** Commission waits until the order is delivered, paid and has no open return.
- **Paying.** Transfer the money from your bank, then record it with an optional bonus or deduction. A payment recorded by mistake can be undone.
- **Returns.** If goods come back after the commission was paid, the difference is taken from the next payment.

Commission is counted as a cost in the profit reports.

![Commission](docs/commission.png)

## Agent login

Open an agent in Commission and choose Give login. Send them the link, and they set their own email and password. The link works once and expires in 7 days.

- Agents see product prices and what they earn on each one, but not costs or exact stock.
- Prices and shipping come from the shop. Agents cannot give a discount or mark an order as paid. The shop confirms bank transfers. With online payment on, agents can send the buyer a payment link.
- An agent can correct or cancel an order until the shop starts on it. After that, only the shop can change it.
- If the buyer's phone number is already in Customers, the shop's record stays as it is and the agent is not told.
- Turn off a login on the same page. The agent is logged out, and their orders and commission stay.

![An agent's home page](docs/agent.png)

| Phone: home | Phone: new order | Phone: products |
| --- | --- | --- |
| ![Agent's home page on a phone](docs/phone-agent.png) | ![New order on an agent's phone](docs/phone-agent-order.png) | ![Products on an agent's phone](docs/phone-agent-products.png) |

## Run it locally

You need PHP 8.3 with GD, Zip and SQLite, and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000 and log in as `nadia@example.test` (admin), `aisyah@example.test` (sales), `hakim@example.test` (store) or `nurain@example.test` (agent) with the password `password`. Nadia also owns the demo server; `salmah@example.test` is a brand-new shop with the getting started guide, `farid@example.test` is a shop on its free trial and `mei@example.test` one that has paid. All demo names, phone numbers and orders are made up. Do not seed a real server.

Run the tests with `php artisan test`.

## Put it on a server

Copy `.env.example` to `.env`, then check these before anyone else can reach the site.

| Setting | Value | Why |
| --- | --- | --- |
| `APP_ENV` | `production` | Turns off every trial mode. Trial connections made earlier are closed by themselves. |
| `APP_DEBUG` | `false` | Otherwise error pages show code and settings to visitors. |
| `APP_URL` | The full `https://` address | Used in emails and webhooks. Requests for any other domain are refused, apart from its subdomains. |
| `TRUSTED_PROXIES` | Address of your proxy, or `*` if the server can only be reached through it | Needed behind Cloudflare, a load balancer or a container proxy. Without it, links start with `http://`, marketplace messages fail their signature check, and all visitors share one login limit. |
| `SESSION_SECURE_COOKIE` | `true` | The login cookie is sent over https only. |
| `LOG_LEVEL` | `warning` | Keeps the log small. |
| `MAIL_*` | Your mail server | Password resets and messages to buyers need it. |

1. Point the web server at the `public` folder, never at the project folder.
2. Run `composer install --no-dev --optimize-autoloader`, `php artisan key:generate`, `php artisan migrate --force` and `php artisan optimize`. Keep a copy of `APP_KEY` somewhere else.
3. Add one cron line: `* * * * * cd /path/to/orderia && php artisan schedule:run >> /dev/null 2>&1`. No queue worker is needed.
4. Set up [backups](#backups), and try restoring one.

With 300,000 orders and 100,000 customers in SQLite, the pages staff use every day open in under half a second on a 4-core machine.

## Two-step login

If someone loses both their phone and backup codes, an admin turns two-step login off for them in Settings, Staff and access. If the only admin is locked out, run this on the server:

```bash
php artisan orderia:two-step-off you@example.com
```

Codes depend on the clock, so keep the server's time synchronised. The secrets are encrypted with `APP_KEY`: changing that key locks these accounts out until the command above is run.

## Backups

Every day at 3 am, `orderia:backup` copies the database and every photo into one zip in `storage/app/backups`. It works while orders keep coming in. The zip is read back and compared with the original before it counts as done, and login sessions are left out. The last 7 days are kept, then one a week for 4 weeks; change that with `BACKUP_DAYS` and `BACKUP_WEEKS`. Only the system owner can see the list, make one now or download one, under Subscriptions, Backups. A failed backup, or no new backup for 36 hours, shows in the owner's notifications.

![Backups](docs/backups.png)

A backup on the same server is lost with that server. To also send each one somewhere else, fill in `BACKUP_S3_BUCKET`, `BACKUP_S3_KEY`, `BACKUP_S3_SECRET`, `BACKUP_S3_ENDPOINT` and `BACKUP_S3_REGION` in `.env`. Any S3-compatible storage works, such as Cloudflare R2, Backblaze B2 or Amazon S3. Set `BACKUP_PASSWORD` as well, and the files are encrypted with AES-256.

Keep `APP_KEY` and `BACKUP_PASSWORD` written down somewhere else. `APP_KEY` is not in the backup, and without it the marketplace, courier, WhatsApp and payment connections and two-step login cannot be read.

To put a backup back, run this on the server:

```bash
php artisan orderia:restore                                # lists what there is
php artisan orderia:restore orderia-20270101-030000.zip    # asks first, then restores
```

The system goes into maintenance mode while it runs, and everyone has to log in again. The database from before is moved aside as `database.sqlite.before-…`, not deleted. Automatic backup works with SQLite, the default. With another database, use its own backup tool.

## Import orders and products from Excel

Choose Import on the order list, or Add, Import from Excel in Products. Your own file works as long as its first row holds the column names. An empty template and an export of your current products can be downloaded there too.

- Rows with the same order reference become one order. A reference that was imported before is skipped.
- Prices come from Products, not from the file. A SKU that is not in Products has to be added first.
- Buyers are not messaged about imported orders unless you turn that on.
- A product whose SKU already exists is updated, and an empty cell changes nothing. Its stock is only corrected when you ask for it.

A file can be up to 5 MB. If the server's PHP setting `upload_max_filesize` is lower, that limit applies. PHP's default is 2 MB.

## Move from another system

Open Settings, Move from another system. It has three steps: products, customers and old orders. Each takes an `.xlsx` or `.csv` export of up to 5,000 rows, and nothing is saved until you have checked it. Only an admin can do this.

- **Customers** are matched by phone number. Customers you already have only get the details they are missing, unless you choose to replace them.
- **Old orders** need a date and a total, or products with prices. Everything else is optional. Rows with the same reference become one order, and a customer is created for each new phone number.
- Column names used by Shopify, WooCommerce, Shopee, TikTok Shop and Lazada exports are recognised. If one is missed, pick the column yourself. These names have not been tried against real export files yet.
- Dates can be day first or month first. The file is checked for which one it uses, and you can change it.
- Orders that are still running, such as unpaid or to ship, are left out. Add those as normal orders so they can be packed.
- Uploading the same file again adds nothing. If a connected marketplace later brings in the same order number, it replaces the old copy.
- Undo this import, on the result page, takes the old orders out again together with new customers who have no other orders and were not edited since. Details that were updated are not put back.

Old orders count towards each customer's total. Reports only mention them in a separate line.

## Export all data

Open Settings, Export all data. An admin makes one zip in the background with an Excel file each for orders, products, customers, old orders, purchases and money, a folder of product photos named by SKU, and payment receipts. Photos can be left out. The products, customers and old orders files use the same columns as the import, so they can go straight back in, up to 5,000 rows a file.

Downloading asks for the current password and is written to the activity log. Only the newest file is kept, in `storage/app/private/exports`, and it is deleted after 3 days. Staff passwords, connection keys, messages sent to buyers, buyer chats and the activity log are not included. A shop whose plan has ended can still make and download its file.

![Export all data](docs/export.png)

## API and webhooks

Open Settings, API and webhooks. Two things can be set up there:

- **API keys** let another system read orders, products and stock. A key can also be allowed to make orders, change stock, mark orders as paid and cancel them. The full key is shown once and only its hash is kept.
- **Webhooks** tell another system about new, paid, changed, packed, shipped, delivered, cancelled and returned orders, and about stock that changed.

```bash
curl -X POST "$APP_URL/api/v1/orders" \
  -H "Authorization: Bearer ord_..." -H "Content-Type: application/json" \
  -d '{"reference":"WEB-1001","name":"Siti Aminah","phone":"012-345 6789","payment":"paid","items":[{"sku":"BB-500","quantity":2}]}'
```

Sending the same `reference` again returns the first order, so a repeated request never makes a second one. The full guide, with every field and sample code to check the webhook signature in PHP and Node.js, is at `/docs/api` and needs no login. Each key can make 120 requests a minute.

Run `php artisan schedule:run` every minute: `webhooks:send` delivers what is waiting. A failed delivery is tried 6 more times over about 20 hours, and a webhook that fails for a whole day is stopped and shown under the bell. Deliveries are kept for 14 days.

Webhooks go only to public `https` addresses on port 443 or 8443. To try one against your own computer, set `ORDERIA_HOOKS_LOCAL=true` in `.env`. Leave it off on a server that hosts other people's shops.

![API and webhooks](docs/api.png)

## WooCommerce

A shop that runs on WordPress and WooCommerce connects with a plugin, without a developer:

1. In Orderia, open Settings, API and webhooks and press Download plugin. The zip already knows the address of your server.
2. In WordPress, open Plugins, Add New, Upload Plugin and choose the zip.
3. In Orderia, make a key that can read and make orders. In WordPress, open WooCommerce, Orderia and paste it.

New orders then go to Orderia once they are paid, or placed with cash on delivery or bank transfer. Payments, cancellations and full refunds follow. Orderia sends back the courier and tracking number, completes the order when it is shipped, and sets the WooCommerce stock to what can still be sold. Orders wait and try again when Orderia cannot be reached.

- Products are matched by SKU. The plugin page lists the ones that do not match.
- Orders with digital products only are left out, and so are orders in other currencies. Partial refunds and changes made to an order after it was sent are not passed on.
- News arrives within a minute or so when the WordPress site has a public `https` address. Otherwise the plugin asks every 15 minutes.
- WordPress 6.5, WooCommerce 8.2 and PHP 7.4 or later. Tried with WordPress 7.2, WooCommerce 11.4 and PHP 8.3, with both ways WooCommerce stores orders.

The source is in `integrations/woocommerce`.

![The Orderia page in WooCommerce](docs/woocommerce.png)

## Scan while packing

Give each product a barcode in Products. The SKU works as a code too, so goods without a factory barcode can carry a printed SKU label. Goods with neither are counted with the plus button.

Browsers open the camera only on `https` addresses and on `localhost`. A USB or Bluetooth scanner that ends each code with Enter works anywhere.

## Book couriers with EasyParcel

`EASYPARCEL_DEMO=true` in `.env` turns on trial mode: sample prices, labels and tracking, with no account and no money spent. It is ignored in production.

For real bookings:

1. Create an app in the [EasyParcel developer hub](https://developer.easyparcel.com). Set its redirect URL to `APP_URL/settings/courier/callback`.
2. Put the app's client ID and secret in `.env` as `EASYPARCEL_CLIENT_ID` and `EASYPARCEL_CLIENT_SECRET`, and set `EASYPARCEL_DEMO=false`. One app serves every shop.
3. Each shop's admin opens Settings, Courier booking, connects their own EasyParcel account and fills in the pickup address. Each extra warehouse has its own address in Warehouses. Bookings are paid from that account's wallet.
4. On a public server, add the webhook `APP_URL/webhooks/easyparcel` in the developer hub for status, AWB and tracking updates. Run `php artisan schedule:run` every minute so that `courier:sync` can catch anything the webhook missed. Without either, use the update buttons on the order and booking pages.

If EasyParcel does not answer during a booking, the same request can be sent again safely for 22 hours: it carries an idempotency key, so it is not charged twice.

The integration follows the [EasyParcel Open API](https://github.com/easyparcel/OpenAPI), version 2026-12. It has been tested against simulated answers, not yet with a live account.

## Connect Shopee

`SHOPEE_DEMO=true` in `.env` turns on trial mode: a sample shop with made-up orders, listings and labels, no account needed. It is ignored in production.

For a real shop:

1. Create an app at the [Shopee Open Platform](https://open.shopee.com) and wait for Shopee to approve it. Set its redirect URL to `APP_URL/market/callback` and its push URL to `APP_URL/webhooks/shopee`.
2. Put the app's partner ID and key in `.env` as `SHOPEE_PARTNER_ID` and `SHOPEE_PARTNER_KEY`, and set `SHOPEE_DEMO=false`. One app serves every shop.
3. Each shop's admin opens Marketplace, chooses Connect Shopee and logs in to Shopee. The first sync brings in orders that still have to be sent.
4. Match the listings whose SKU is not in Orderia. Their orders wait until then.
5. Check the stock counts before turning on Send stock. From then on Orderia's count replaces the one in Shopee.

Run `php artisan schedule:run` every minute. `market:sync` then fetches changes every 5 minutes, even if a push message is missed.

Buyers' names, phones and addresses arrive masked by Shopee. An order split into several parcels has to be arranged in Seller Centre. A shop with several Shopee warehouses should leave Send stock off.

Requests and answers were checked against the API reference on the Shopee Open Platform in December 2026, except the push signature, which that reference does not cover. Everything has been tested against simulated answers, not yet with a live shop.

## Connect TikTok Shop

`TIKTOK_DEMO=true` in `.env` turns on trial mode, the same way as Shopee.

For a real shop:

1. Create an app in the [TikTok Shop Partner Center](https://partner.tiktokshop.com) for sellers in Malaysia, and ask for access to orders, fulfillment, products, returns, finance and shop authorization. Set its redirect URL to `APP_URL/market/callback`.
2. Put the app key, app secret and service ID in `.env` as `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET` and `TIKTOK_SERVICE_ID`, and set `TIKTOK_DEMO=false`. The service ID is the number in the app's authorization link, not the app key.
3. Each shop's admin opens Marketplace, chooses Connect TikTok Shop and logs in. One login can bring in several shops. Only shops in Malaysia are added.
4. Match the listings and check the stock counts, as for Shopee.

Orderia asks TikTok Shop to send news to `APP_URL/webhooks/tiktok` when a shop connects. That needs an https address. `market:sync` catches anything missed.

- For about an hour after payment the buyer can cancel without asking, and TikTok Shop gives no address. The stock is set aside, but the order cannot be processed until that hour is over.
- In Malaysia, TikTok Shop follows the collection method set in its Seller Center, not the one chosen in Orderia.
- Orders split into several parcels, or sent with the seller's own courier, are arranged in Seller Center. Orders packed by TikTok Shop itself are left out.
- A listing kept in more than one TikTok Shop warehouse is not given stock from Orderia.

Requests, answers and signatures follow the Partner Center documentation as of December 2026. Everything has been tested against simulated answers, not yet with a live shop.

## Connect Lazada

`LAZADA_DEMO=true` in `.env` turns on trial mode, the same way as Shopee.

For a real shop:

1. Create an app at the [Lazada Open Platform](https://open.lazada.com) and ask for access to orders, fulfillment, reverse orders, products, finance and seller information. Set its callback URL to `APP_URL/market/callback`.
2. Put the app key and app secret in `.env` as `LAZADA_APP_KEY` and `LAZADA_APP_SECRET`, and set `LAZADA_DEMO=false`.
3. In the app console, set the push address to `APP_URL/webhooks/lazada` and turn on the order and fulfillment messages. Lazada asks for https with an OV or EV certificate. Without push messages, `market:sync` still brings in changes every 5 minutes.
4. Each shop's admin opens Marketplace, chooses Connect Lazada and logs in. Only shops in Malaysia are added.
5. Match the listings and check the stock counts, as for Shopee.

- A Lazada login cannot be extended for ever. Orderia shows a reminder 7 days before it ends, and the admin has to connect the shop again.
- Lazada follows the collection method set in its Seller Center, not the one chosen in Orderia.
- Orders sent with the seller's own fleet, or that need a transit warehouse to be chosen, are arranged in Seller Center. Items fulfilled by Lazada are left out.
- A listing kept in more than one Lazada warehouse is not given stock from Orderia.
- Lazada accepts different cancellation reasons for different orders. If it refuses the one chosen, cancel the order in Seller Center.

Requests, answers and signatures follow the Lazada Open Platform documentation as of December 2026. Everything has been tested against simulated answers, not yet with a live shop.

## Answer buyer chats

Buyer chats use the same marketplace connections as orders. There is nothing to connect twice, but each marketplace gives chat access separately, and a shop connected before that has to connect again.

| Marketplace | What to ask for |
| --- | --- |
| Shopee | The chat (sellerchat) permission for your app. In the push settings, turn on the chat message push. |
| TikTok Shop | The Customer Service permission (`seller.customer_service`). TikTok reviews it before it works. New shops then get chat news by push; shops connected earlier have to connect again. |
| Lazada | The instant messaging (IM) permission for your app. No chat push was found in its documentation, so chats are fetched every minute. |

`chats:sync` runs every minute from the scheduler. The first run brings in chats from the last 14 days. If a marketplace refuses, the reason is shown above the inbox and orders carry on as usual.

- Anyone who can enter orders can read and answer chats. Outside agents and store staff cannot.
- A chat counts as answered once a person replies, or when Done is pressed. The marketplace's automatic replies do not count.
- If a message fails, it stays in the chat with the reason and can be sent again. For marketplaces, Orderia first checks that it did not arrive after all.
- Videos, stickers and vouchers can be seen or are named, but not sent. TikTok Shop decides when a chat may be started: usually an order in the last 60 days or a chat in the last 30.
- Trial shops come with made-up chats, and the buyers answer back.

### Share chats between staff

Each chat can have one person looking after it, so two people do not answer the same buyer. This shows up once a shop has at least two people who can answer chats.

![A chat with a staff note, handled by a colleague](docs/chats-share.png)

- Whoever answers a chat first looks after it. Hand it over with **Handled by**, or press **Take over** on a colleague's chat. Others can still answer; they only see whose chat it is and who has it open.
- **Notes** are for staff. They sit in the conversation, are never sent to the buyer and do not count as an answer. A note can hand the chat over at the same time.
- **Mine** lists your own chats. The person button next to it shows how many buyers wait for each person, and for nobody.
- Admins can tick who gets new chats there. Each new chat goes to the ticked person with the fewest buyers waiting, and a returning buyer stays with the same person.
- A chat given to you shows up under the bell until you open it. When someone is deactivated or moved to the store, their chats are free again.

### See how chats are answered

**Reports**, **Buyer chats** shows how fast buyers get an answer and how many of them order. The tab appears once a chat channel is connected.

![Chat report with answer times and orders by staff](docs/chats-report.png)

- A wait runs from the buyer's first unanswered message to the first answer by a person. Automatic replies, notes and messages that failed do not count, and neither does a chat marked as done without an answer. Nights and days off are included, unless you set [opening hours](#set-opening-hours).
- **Usual wait** is the middle value, so one very late answer does not hide the rest. Answers later than 8 hours are counted on their own.
- The first order a buyer places within 7 days after an answer counts as a **chat order**. It goes to whoever answered last before it. WhatsApp buyers are matched by phone number, marketplace buyers by their account.
- Answers sent from the WhatsApp or marketplace app are listed as **Outside Orderia**, because those do not say who wrote them.
- Admins see everyone and can export the table to CSV. Sales staff see the shop's totals and their own row.

### Set opening hours

**Settings**, **Opening hours** tells Orderia when someone answers buyers.

![Opening hours, closed days and the automatic answer](docs/hours.png)

- **Fair waiting times.** Only the time you are open counts, in the chat list, under the bell and in the chat report. A buyer who writes at 23:00 and is answered at 09:10 waited 10 minutes. Changing the hours also recalculates earlier reports.
- **Hours per day.** Each day has its own times. A closing time earlier than the opening time means the next day, and the same time twice means open for 24 hours.
- **Closed days.** Add public holidays and leave ahead of time.
- **Answer when closed.** Buyers who write while you are closed are told when you open again, in the language you use for buyer messages. It is sent once each time you are closed, and not when staff answered within the last hour. The buyer stays in the waiting list. Turn it on for WhatsApp and marketplaces separately. Marketplace buyers who already got the marketplace's own automatic answer are skipped.
- The answer goes out with the chat sync that runs every minute, so run `php artisan schedule:run` every minute.
- WhatsApp's 24-hour limit keeps running while you are closed.

### WhatsApp replies

Once [WhatsApp is connected](#message-buyers-by-whatsapp-and-email) and its webhook is set up, whatever buyers send to that number appears in the same inbox, next to every order with the same phone number.

![Answering a WhatsApp buyer](docs/chats-whatsapp.png)

- **24 hours.** WhatsApp only allows free answers within 24 hours after the buyer last wrote. After that, Ask buyer to reply sends a template Meta has approved, and the box opens again when they answer. It is not offered for buyers who replied STOP.
- **Hidden numbers.** Buyers with a WhatsApp username may not show their phone number. They can still be answered. Ask for the number sends a button that shares it with one tap, and their orders then show up.
- **What comes in.** Text, photos, voice messages, videos, documents, locations and contacts. Files are copied to `storage/app/private/chats`, because Meta only keeps them for 7 days. Files over 30 MB are not copied. Answers can be text or photos.
- **Automatic order messages** are shown in the conversation, so staff can see what the buyer is replying to. They do not count as an answer.
- **The WhatsApp Business app.** If your number is also used there and Meta sends its messages (`smb_message_echoes`), answers written in the app appear here too.
- **Cost.** Meta gives each number 1,000 free service messages a month, then charges per message. Templates have their own price. See [WhatsApp pricing](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing).
- Meta does not hand over older conversations, so the inbox starts with the first message after the webhook is set up. If the connection drops while an answer is being sent, check the phone before sending it again.

TikTok Shop and Lazada requests follow their documentation as of December 2026. Shopee keeps its chat documentation for approved partners, so that part is based on public third-party sources and has to be checked before you rely on it. Everything has been tested against simulated answers, not yet with a live shop.

## Connect Shopify

`SHOPIFY_DEMO=true` in `.env` turns on trial mode, the same way as Shopee.

For a real shop:

1. Create an app in the [Shopify Dev Dashboard](https://dev.shopify.com). Set its app URL to `APP_URL/market`, turn off embedding in Shopify admin, and set its redirect URL to `APP_URL/market/callback`.
2. Give it these access scopes: `read_products`, `write_inventory`, `read_locations`, `write_orders` and `write_merchant_managed_fulfillment_orders`.
3. Ask for protected customer data access, with name, address, phone and email. Without it Shopify refuses to give any order.
4. Put the client ID and client secret in `.env` as `SHOPIFY_CLIENT_ID` and `SHOPIFY_CLIENT_SECRET`, and set `SHOPIFY_DEMO=false`.
5. In the app configuration, set the three compliance webhooks (`customers/data_request`, `customers/redact` and `shop/redact`) to `APP_URL/webhooks/shopify`. Orderia registers the order webhooks itself. All of them need an https address.
6. Each shop's admin opens Marketplace, chooses Connect Shopify, enters the address that ends with `myshopify.com` and logs in.
7. Match the products and check the stock counts, as for Shopee. If the shop has several Shopify locations, choose which one gets the stock under Manage.

An app made for one organisation can only be installed on that organisation's own shops. To connect other people's shops, the app has to be public and pass Shopify's review.

Run `php artisan schedule:run` every minute. `stores:send` tells Shopify about shipped, paid and cancelled orders, and tries again for about 9 hours when Shopify does not answer. `market:sync` fetches changes every 5 minutes, even if a webhook is missed.

- The first connection brings in orders that are still open. Shopify only gives apps the last 60 days. Orders sold at Shopify POS, already shipped, or with nothing to ship are left out.
- Until work on an order starts, a new address or new items in Shopify change the order here too. After a label is printed or a courier is booked, Orderia only warns, under Needs attention.
- Shopify emails the buyer, unless the admin chooses Orderia under Manage. Either way the buyer hears it once.
- Cancelling here cancels in Shopify, but does not send the money back. Refund the buyer in Shopify.
- When Shopify asks for a buyer's details to be removed, they are removed once the order is finished. Totals stay for the accounts.
- Only shops that sell in ringgit can be connected.

Every request was checked against Shopify's own schema for version 2026-10, in December 2026. The connection has been tested against simulated answers, not yet with a live shop.

## Message buyers by WhatsApp and email

Nothing is sent until an admin turns it on in Settings, Messages to buyers. Messages wait in a queue, so handing over hundreds of parcels does not slow anyone down. Run `php artisan schedule:run` every minute: `messages:send` sends what is waiting and tries again after a temporary failure. A message that may already have arrived is never sent twice by itself.

`WHATSAPP_DEMO=true` in `.env` turns on trial mode: messages are recorded but not sent. It is ignored in production.

**WhatsApp** uses the official Meta Cloud API. Each shop connects its own number, and Meta bills that shop. The number must not be in use in the normal WhatsApp app unless Meta allows it for your account.

1. Create a business app at [Meta for Developers](https://developers.facebook.com), add WhatsApp and register the phone number.
2. In Meta Business Settings, create a System User, give it the app and the WhatsApp account, and make a permanent token with `whatsapp_business_messaging` and `whatsapp_business_management`.
3. In Orderia, choose Connect WhatsApp and paste the phone number ID, the WhatsApp Business account ID, the token and the app secret. The token and secret are stored encrypted.
4. Orderia sends the message templates to Meta for approval, in the chosen language. Only approved messages go out. Approval is checked every hour, or with the Check approval button.
5. Choose Set up replies and delivery news, then paste the callback URL and verify token into the webhook page at Meta and tick `messages`. This needs a public https address. Without it, buyer replies do not reach the inbox, and Orderia cannot see whether a message arrived, or stop when a buyer replies STOP.

**Email** goes out through the server's own SMTP account, set with the `MAIL_` values in `.env`. The shop's name is the sender, and replies go to the address set in Settings. Set up SPF and DKIM for the `MAIL_FROM_ADDRESS` domain so the emails do not land in spam.

The WhatsApp part has been tested against simulated answers, not yet with a live number.

## Notifications on phones and by email

Each person turns these on for themselves: open the bell, then the settings icon.

- **Phone and computer.** Press "Turn on for this device" once on every device. Notifications arrive even when Orderia is closed. No app, account or fee is needed; they use the browser's own push service. The server must be reached over `https`. On an iPhone or iPad, first add Orderia to the Home Screen from Safari's Share menu and turn notifications on from there.
- **Email.** Urgent alerts and the morning summary, sent with the same `MAIL_` values as above.

| What | When |
| --- | --- |
| Urgent alerts: a marketplace, courier, WhatsApp, payment or MyInvois connection is lost, stock runs out, a buyer wants to cancel or has waited over 8 hours for a chat answer, a payment does not fit its order | Within five minutes, at most once every three hours for the same thing |
| New orders and online payments (phone only) | Grouped, at most once every 30 minutes |
| Morning summary: yesterday's orders and sales, and what needs doing | 8 am |

People only hear about what their role can open. Whatever they have already seen under the bell is not sent again, and nothing is sent between 11 pm and 7 am unless they turn quiet hours off. Logging out stops notifications on that device.

The scheduler must be running (`php artisan schedule:run` every minute from cron). The server makes its own push keys the first time they are needed and keeps them encrypted in the database with `APP_KEY`, so if that key changes every device has to be turned on again. Outgoing `https` is needed to `fcm.googleapis.com`, `updates.push.services.mozilla.com`, `web.push.apple.com` and `*.notify.windows.com`; no other address is ever contacted.

## Send e-Invoices to LHDN

`MYINVOIS_DEMO=true` in `.env` turns on trial mode: e-Invoices are made and accepted by themselves, and nothing is sent to LHDN. It is ignored in production.

For real e-Invoices:

1. In the [MyInvois portal](https://myinvois.hasil.gov.my), open the taxpayer profile, choose Register ERP and copy the client ID and secret.
2. In Orderia, open Settings, e-Invoice, fill in the shop's tax details as registered with LHDN, then connect. The secret is stored encrypted. You can connect to the LHDN test system first.
3. Run `php artisan schedule:run` every minute. `einvoice:sync` sends what is waiting and fetches LHDN's answer. When sending by itself is on, the monthly e-Invoice goes out on the 3rd. LHDN's limit is seven days after the month ends.

- A sale over RM10,000 cannot go into the monthly e-Invoice. Orderia lists it so that it gets its own.
- A buyer e-Invoice can be cancelled within 72 hours of being accepted. After that, Orderia makes a refund or credit note.
- **Shops that charge SST should not use this yet.** Amounts are sent without tax.
- Documents use version 1.0 of the LHDN format, which needs no digital certificate.

### Let buyers ask by themselves

Turn on "Open the request page" in Settings, e-Invoice. Each packing label then carries a QR code to that order's form, and the shop gets one link and a printable poster for its counter or WhatsApp replies.

- The buyer confirms with the order number and the full phone number of the order. Both are printed on the label, so the page never shows a MyKad number, TIN or company name that was filled in before.
- The shop checks each request, then sends or declines it with a reason the buyer can read. With "Send without checking first" on, it goes out as soon as the order is paid or delivered.
- An order with a waiting request stays out of the monthly e-Invoice. Once a sale is in the monthly e-Invoice, it can no longer be asked for.
- Turn on "e-Invoice ready" and "e-Invoice needs a correction" in Settings, Messages to buyers, and buyers are told the result by themselves. The first carries the link to the document at LHDN, the second the reason and a link back to the form. An email goes to the address given in the form, or to the one in the order.
- If your WhatsApp number was connected before these two messages existed, press "Send for approval" once so Meta can approve them.
- Set `APP_URL` to the real address of the site before printing labels. The links in messages use it too.

LHDN does not require e-Invoices from most businesses with sales under RM3 million a year, but they may join. The rules are in the [general](https://www.hasil.gov.my/wp-content/uploads/IRBM-e-Invoice-Guideline.pdf) and [specific](https://www.hasil.gov.my/wp-content/uploads/IRBM-e-Invoice-Specific-Guideline.pdf) guidelines, and the format in the [MyInvois SDK](https://sdk.myinvois.hasil.gov.my/). This part has been tested against simulated answers, not yet with a live account.

## Built with

Laravel 13, Blade, one CSS file and one JavaScript file with no build step. The typeface is [Figtree](https://github.com/erikdkennedy/figtree) under the SIL Open Font License. Phones without a barcode reader in the browser, such as iPhones, use [zxing-wasm](https://github.com/Sec-ant/zxing-wasm) (MIT), which contains [ZXing-C++](https://github.com/zxing-cpp/zxing-cpp) (Apache 2.0). It is loaded only when the camera is opened. Excel files are read and written with [OpenSpout](https://github.com/openspout/openspout) (MIT). QR codes are drawn with [BaconQrCode](https://github.com/Bacon/BaconQrCode) (BSD 2-Clause).
