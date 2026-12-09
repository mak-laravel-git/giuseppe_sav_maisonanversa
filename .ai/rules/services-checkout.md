---
paths:
  - 'app/Services/Checkout/**'
---

# Services Checkout

## Founding checkout does not create a claim
OrderFulfillment inscribes Heritage Nº 001 buyers through FoundingCircleRegistrar after the edition piece is allocated. Other products never grant founding-circle, even when grants_founding_circle is true. markRefunded releases the register row before inventory so the edition number still matches.

## Paid orders upsert Brevo list 2
On first successful payment only, OrderFulfillment dispatches SyncOrderToBrevo. That upserts the logged-in `users.email` (not `orders.email`), name, phone, and an order note onto BREVO_LIST_ORDERS (default 2). Do not write newsletter_subscribers or put buyers on the Heritage Letter list.

## Checkout success confirms with Stripe
Payment is confirmed by the Stripe webhook (`checkout.session.completed` / `async_payment_succeeded`). If that event has not arrived, CheckoutController::success calls CheckoutSessionReconciler, which retrieves the Checkout Session with the secret key and calls markPaidFromSession only when payment_status is paid and metadata order_id and payment_id match the local order. Do not mark paid from the redirect by itself.

## Stripe webhook URL has no locale
Payment webhooks hit POST /stripe/webhook with no /en|/nl|/fr prefix. Do not point Stripe Dashboard or stripe listen at /{locale}/stripe/webhook. CSRF exempts stripe/*. Local listen must use --all-snapshot, not --all-thin. Webhook fulfillment still comes from WebhookReceived; the success page only reconciles after a server-side Stripe retrieve.

## Clear missing Stripe customer before checkout
Logged-in checkout uses Cashier Checkout::customer($user). If users.stripe_id points at a deleted or other-account customer, Stripe throws No such customer. Call StripeCustomerGuard::forgetIfMissing($user) before creating the session so Cashier can create a fresh customer.

## Incomplete cancel frees Allocated pieces and register
markCanceledBySessionId, markFailedFromSession, and cancelIncomplete must call registrar->releaseForOrder, then OrderInventory::release (not EditionAllocator::release, which leaves Allocated alone). Paid orders still unwind only via markRefunded.

## Stock and numbers go back only through OrderInventory
Every way of closing an order (cancel, failed payment, expired session or hold, number taken over by a newer order, refund) gives stock back through OrderInventory::release. It walks order_items and records released_quantity, so nothing is returned twice. Never call SimpleStock::release for an order anywhere else.

## order_items mirrors the order's own product columns
Creating an Order creates its first order_items row, and changes to orders.edition_piece_id or edition_number are copied to that row by the model. Write those columns through Eloquent models, never a query builder update.

## A cart holds nothing; CartCheckout takes everything or nothing
Putting a product in cart_items reserves no stock and no edition number. CartCheckout re-checks every line (CartAvailability, the same rules the cart page shows), then takes stock and the chosen number for all lines inside one transaction, so one failing line leaves nothing held. The cart is emptied only when the order is paid (OrderFulfillment::emptyBoughtFromCart), never when the checkout starts or is abandoned. A new cart checkout first closes the buyer's unpaid orders that share a product (cancelAbandonedCheckoutsFor).

## An order can hold a number from each limited edition
edition_pieces.order_id is a plain index: several pieces (one per limited edition) can point at one order. The order's own product and edition columns describe its primary item only. CartCheckout makes the founding racket the primary when it is in the cart, else the first limited edition, and holds the primary through EditionAllocator::hold() and every other limited edition through holdItem(), which stores the piece on the order_items row. Payment makes them final with allocate() plus allocateOtherItems(). OrderInventory::release() and an expiring hold give back every item. Never read a single number off the order for a group order; go through order_items.
