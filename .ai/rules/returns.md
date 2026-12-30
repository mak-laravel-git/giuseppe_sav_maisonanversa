---
paths:
  - 'app/Services/Returns/**'
---

# Returns

## Customer returns are a separate RMA domain
Use OrderReturn / order_returns (Return is reserved). Do not add return_requested to OrderStatus — order stays paid|processing|shipped|delivered until pre-ship cancel or completed full refund → refunded. RMA statuses live on ReturnStatus: requested → approved (admin) → in_transit (tracking) → received → refunded|partially_refunded (also declined|cancelled). Tracking is only allowed from approved or in_transit. Withdrawal days come from ReturnWindow::withdrawalDays() (SiteSetting.withdrawal_days, else config). Refund via OrderFulfillment::refund(?amountCents) when return is in_transit (tracking proof) or received; goodwill partial (no restock) needs admin written reason. Set (bundle) returns pick children into return_items.bundle_child_*; admin sets expected_refund_amount on approve when needed; refundFull restocks those children via OrderInventory::releaseBundleChildren. Founding Circle: request → markReturning (keep register, public shows Reserved/Gereserveerd); decline/cancel → restoreAllocated; goodwill partial refund → restoreAllocated (keeps number, PaymentStatus::PartiallyRefunded); only full refund → releaseForOrder → Available. Mail R1–R4/A1 plus approved (R5) are Maison HTML mailables (default Brevo SMTP), not Brevo Transactional API. Complete refund (refundFull) restocks and may override the amount; goodwill partial refund does not restock.

## Customer cancellation before shipping is not a return
ReturnService::cancelOrderBeforeShipping() refunds in Stripe at once and makes no OrderReturn. It claims `orders.customer_cancelled_at` first (one set of emails per order, undone when Stripe fails) and keeps the freed numbers in `customer_cancelled_editions`, because the order lines lose theirs. Customer mail in the order language, team mail to the Returns recipients. Admin sees it on the order and above the list on the Returns page; use Order::wasCancelledByCustomer().

## Nobody is left without a mail
A cancelled return mails the customer (R6), and the team (A2) when the customer did it. A tracking number the customer adds mails the team (A2).

## Store English source keys for return event notes
System OrderReturn event notes must store English source strings (e.g. 'Return request submitted.') without __() at write time. Translate on display with t(note) / __() so NL/EN/FR switches stay correct. Free-text admin/customer notes stay as written.

## Partial refund keeps Founding number
Partial return refund must call restoreAllocatedForOrder and set PaymentStatus::PartiallyRefunded. Never releaseForOrder on partial. Only full refund (markRefunded) frees the Heritage number. Stripe charge.refunded with refunded=false must be ignored.

## Returns go by order item (sets by child)
A return lists the order items and units it covers (return_items.order_item_id, quantity, unit_amount). Set lines use return_items.bundle_child_product_id / variant / name instead of consuming the parent line qty. No items chosen means everything still open (non-set lines + remaining set children), which is how the guest and legacy flows behave. ReturnEligibility::returnableQuantities() counts non-set lines; returnableBundleChildren() counts set children. Declined and cancelled returns claim nothing. One return may be open at a time. The expected refund is the order amount only when every unit of every line (and every set child) is returned, otherwise the sum of the chosen lines — or null until admin approve for partial set children.

## Refunding a return puts back only its items
ReturnService::refundFull() sends a return that covers the whole order through OrderFulfillment::refund(null) as before. Any other return goes through OrderFulfillment::refundReturnedItems(): a Stripe refund of that return's cents, OrderInventory::releaseUnits() for each item (stock goes back by the units, a numbered piece goes back to Available), the register place freed only when the racket is among them, payment PartiallyRefunded, and the order Refunded only once every unit of every line has been released. OrderReturn::includesFoundingRacket() looks at the returned items only; an accessory return must never mark the racket Returning. FoundingCircleRegistrar::releaseForOrder() acts only on an order whose own product is the founding racket.

## Order pages show each line with its return history
OrderPresenter::detail() returns every order line with unit and line price, the edition number and each return made for it (number, status, units, amount, back_in_stock). Member, admin and guest pages render it through OrderItemHistory; the return pages list the items through ReturnLinesList.

## A lower refund needs a reason and shows its sum
`ReturnService::refundFull()` and `approve()` refuse an amount under the paid one without a `deduction_reason` (the customer reads it). `App\Support\RefundSummary` is the only place that works out paid, deduction and refunded, and the label "Partially refunded – X of Y"; lists, logs, detail pages and the refund mail all read it. A goodwill refund (`refundPartial`) is never called a deduction. Every Stripe refund adds to `payments.refunded_amount`; rows from before that column fall back to the returns. The order status stays Refunded. No refund may exceed `RefundSummary::refundableCents()`. A new attempt after a failure first looks for a refund Stripe already made for this return (metadata `order_return_id`).

## A reason is required, "Prefer not to say" stays
Member and guest return forms require a reason; the comment is optional. Keep `ReturnReason::PreferNotToSay`: a customer may withdraw within 14 days without explaining.
