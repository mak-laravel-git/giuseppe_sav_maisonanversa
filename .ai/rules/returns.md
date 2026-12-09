---
paths:
  - 'app/Services/Returns/**'
---

# Returns

## Customer returns are a separate RMA domain
Use OrderReturn / order_returns (Return is reserved). Do not add return_requested to OrderStatus — order stays paid|processing|shipped|delivered until pre-ship cancel or completed full refund → refunded. RMA statuses live on ReturnStatus. Refund via OrderFulfillment::refund(?amountCents) when return is in_transit (tracking proof) or received; partial needs admin written reason. Founding Circle: request → markReturning (keep register, public shows Reserved/Gereserveerd); decline/cancel → restoreAllocated; partial refund → restoreAllocated (keeps number, PaymentStatus::PartiallyRefunded); only full refund → releaseForOrder → Available. Mail R1–R4/A1 are Maison HTML mailables (default Brevo SMTP), not Brevo Transactional API.

## Store English source keys for return event notes
System OrderReturn event notes must store English source strings (e.g. 'Return request submitted.') without __() at write time. Translate on display with t(note) / __() so NL/EN/FR switches stay correct. Free-text admin/customer notes stay as written.

## Partial refund keeps Founding number
Partial return refund must call restoreAllocatedForOrder and set PaymentStatus::PartiallyRefunded. Never releaseForOrder on partial. Only full refund (markRefunded) frees the Heritage number. Stripe charge.refunded with refunded=false must be ignored.

## Returns go by order item
A return lists the order items and units it covers (return_items.order_item_id, quantity, unit_amount). No items chosen means everything still open, which is how the guest and legacy flows behave. ReturnEligibility::returnableQuantities() is the only count of what can still be returned: bought minus what a requested, in-transit, received, refunded or partially refunded return claims; declined and cancelled returns claim nothing. One return may be open at a time. The expected refund is the order amount only when every unit of every line is returned, otherwise the sum of the chosen lines.

## Refunding a return puts back only its items
ReturnService::refundFull() sends a return that covers the whole order through OrderFulfillment::refund(null) as before. Any other return goes through OrderFulfillment::refundReturnedItems(): a Stripe refund of that return's cents, OrderInventory::releaseUnits() for each item (stock goes back by the units, a numbered piece goes back to Available), the register place freed only when the racket is among them, payment PartiallyRefunded, and the order Refunded only once every unit of every line has been released. OrderReturn::includesFoundingRacket() looks at the returned items only; an accessory return must never mark the racket Returning. FoundingCircleRegistrar::releaseForOrder() acts only on an order whose own product is the founding racket.

## Order pages show each line with its return history
OrderPresenter::detail() returns every order line with unit and line price, the edition number and each return made for it (number, status, units, amount, back_in_stock). Member, admin and guest pages render it through OrderItemHistory; the return pages list the items through ReturnLinesList.
