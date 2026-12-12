---
paths:
  - 'app/Services/Edition/**'
---

# Edition

## Edition hold starts on picker select
A logged-in customer clicking a limited-edition number holds that piece for config maison.checkout.hold_minutes (15). Browsing the picker holds one number at a time: clicking another number releases the previous browsing hold (`holdForUser`), but never a number in the member's bag or on an order. Putting a number in the bag (`holdForUser(..., keepOthers: true)`) keeps every other number: a member may bag as many numbers of one edition as they want, each on its own line, limited only by the hold time and the cart throttles. If they never pay, editions:release-expired-holds (every minute) returns it to available and expires any Stripe Checkout session. Listing or holding editions, and starting checkout, also sweep expired holds so a number unlocks without waiting for cron. Pay attaches that existing hold to the new order; do not fulfill a canceled expired-hold order onto a different number.

## Repair stuck Sold editions after canceled payment
After deploy, if a Canceled order still holds an Allocated piece (picker Sold / register Private member), do not mass-rewrite paid orders. Prefer Ops “remove circle member” when the place was Ops-assigned. For a canceled commerce order, run the same unwind once in tinker: registrar->releaseForOrder($order) then allocator->releaseOnCancel($order) for that order only (match by order number or edition_piece_id). Re-check piece status Available and register row gone.
