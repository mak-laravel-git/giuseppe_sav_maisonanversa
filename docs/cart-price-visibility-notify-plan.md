# Plan: Price Visibility, Notify Me, Cart

অবস্থা: পরিকল্পনা। এখনো কোনো application code বদলানো হয়নি।

## ১. কী হবে, কী হবে না

**হবে**
- প্রতি product-এ price কে দেখবে তা admin ঠিক করবে।
- Coming soon product-এ email দিয়ে "Notify Me"; কোন product-এর জন্য, সেটা সংরক্ষিত থাকবে।
- Add to cart, এক payment-এ একাধিক product, item ধরে return।

**আপাতত হবে না**
- Guest cart বা guest checkout।
- এক order-এ আলাদা আলাদা shipment।
- Coupon, shipping fee, sold-out product-এ Notify Me।
- Dressing Room item বিক্রি (এগুলোর price বা checkout নেই)।

## ২. ধরে নেওয়া সিদ্ধান্ত

| বিষয় | সিদ্ধান্ত | কার সম্মতি দরকার |
|---|---|---|
| Price visibility | `public`, `members`, `founding_circle`, `hidden` | |
| Price দেখে না | কিনতে বা cart-এ নিতে পারবে না | |
| Cart | database-এ, login লাগবে | |
| Limited edition | প্রতি order-এ product প্রতি একটা number | |
| Delivery | পুরো order একসাথে যাবে, cart-এ লেখা থাকবে | client (ধাপ ৪-এর আগে) |
| Return-এর "full refund" | শুধু ফেরত আসা item-এর পুরো টাকা; সেই item-এর stock বা number ছেড়ে দেওয়া হবে | client (ধাপ ৫-এর আগে) |
| Return-এর "partial refund" | আগের মতোই ক্ষতিপূরণ; number থেকে যাবে | |

## ৩. ঝুঁকি, এবং কোন ধাপে সমাধান

| # | ঝুঁকি | কোথায় | ধাপ |
|---|---|---|---|
| ১ | Coming soon বা archived product কেনা যায় | `CheckoutRequest`, `ProductEditionController::hold` | ০ |
| ২ | যেকোনো product শেষ হলে সব subscriber "Heritage Nº 001 is sold out" mail পায় | `OrderFulfillment::markPaidFromSession` | ০ |
| ৩ | Number-এর hold শেষ হলে order cancel হয়, অন্য item-এর stock ফেরত যাবে না | `EditionAllocator::releaseHeldPiece`, `detachPreviousIncompleteOrder` | ৩ |
| ৪ | Stripe থেকে back করে আবার checkout করলে সাধারণ product-এর stock দুবার আটকায় | `CheckoutController::store` | ৩ |
| ৫ | শুধু অন্য item আছে এমন product delete করা যাবে (guard শুধু `orders()` দেখে) | `Admin\ProductController::destroy` | ৩ |
| ৬ | শুধু accessory ফেরত দিলেও racket "returning" হয় | `OrderReturn::includesFoundingRacket` | ৫ |
| ৭ | Return-এর full refund পুরো order-এর টাকা ফেরত দেয় | `ReturnService::refundFull` | ৫ |
| ৮ | পরে পুরো refund হলে আগে ফেরত আসা item আবার stock-এ যোগ হয় | `OrderFulfillment::markRefunded` | ৩, ৫ |

৩ থেকে ৮ এখন সমস্যা করে না বা খুব কম করে; cart এলে করবে।

## ৪. ধাপ ০: এখনকার ফাঁক বন্ধ

**কাজ**
- `Product`-এ একটাই নিয়ম `isPurchasableBy(?User)`: published, `isVisibleTo`, status `active` (null মানে active)। পরের ধাপে price visibility এখানেই যোগ হবে।
- `CheckoutRequest` আর edition hold এই নিয়ম মানবে।
- Checkout share-এ `purchasable` flag; homepage-এর reserve button আর order modal সেটা দেখবে। `enabled` (purchases paused) আলাদা থাকবে।
- Sold-out mail: কেবল যখন paid order-টা founding racket-এর এবং সেই edition শেষ।

**Test**
- Coming soon ও archived: checkout আর hold আটকায়; active আগের মতো চলে।
- অন্য product শেষ হলে mail যায় না; founding শেষ হলে যায়।

**Deploy-এর আগে:** live database-এ racket-এর status `active` কিনা দেখতে হবে। `active` না হলে এই fix বিক্রি বন্ধ করে দেবে।

## ৫. ধাপ ১: Price visibility

**Backend**
- Migration: `products.price_visibility`, default `public`।
- Enum `PriceVisibility`; `Product::isPriceVisibleTo(?User)`। Staff সব দেখবে। Founding Circle যাচাই early access-এর মতো একই role দিয়ে।
- Price না দেখলে `amount` আর `displayAmount` খালি যাবে, সাথে কারণ (`login`, `founding_circle`, `on_request`)। জায়গা: `toPageShare`, `toCardShare`, `checkoutShare`, `HandleInertiaRequests`, `OpeningRegisterPresenter`।
- Opening-এর cache-এ শুধু number tile থাকে। User-ভেদে price সেই cache-এর ভেতরে ঢোকানো যাবে না।
- `MaisonSeo`: price সবার জন্য না হলে JSON-LD থেকে পুরো `offers` বাদ।
- `isPurchasableBy`-তে price visibility যোগ।

**Admin:** product form-এ select (Precognition request সহ)।

**Frontend:** product detail, catalog card, home pre-order, order modal। Price না থাকলে button-এর লেখায়ও price থাকবে না; "Log in to see price" বা "Price on request"।

**Test:** প্রতিটা level × guest, member, circle; hidden product-এর checkout আটকায়; page props আর JSON-LD-তে price নেই।

**খেয়াল:** admin-এর লেখা CMS text-এ (hero, story, FAQ, product copy) price হাতে লেখা থাকলে সেটা লুকাবে না।

## ৬. ধাপ ২: Notify Me

**Table `product_notify_requests`**
`product_id` (cascade), `user_id` (nullable), `email`, `locale`, `consent_at`, `consent_ip`, `notified_at`, timestamps। `unique(product_id, email)`।

**Signup**
- `POST /{locale}/products/{product:slug}/notify`, guest-ও পারবে, `throttle:5,1`।
- শুধু coming soon এবং visible product-এ।
- Email ছোট হাতের অক্ষরে রাখা হবে। দ্বিতীয়বার signup-এ নতুন row বা নতুন mail নয়।
- Confirmation mail (Maison layout, queued), তাতে signed unsubscribe link। Unsubscribe করলে row মুছে যাবে।
- Newsletter checkbox আলাদা, default বন্ধ। লেখা হবে কেবল `HeritageLetterSubscription` দিয়ে (project rule)। নতুন `SubscriberSource` যোগ হবে, যাতে দ্বিতীয় waitlist mail না যায়; admin ও member letter page-এ তার label লাগবে।

**Admin** (product show page, `HERITAGE_VIEW` permission)
- অপেক্ষমাণ সংখ্যা, paginated list, Excel/CSV export (`NewsletterSubscribersExport`-এর ধাঁচে)।
- "Notify" button: product published, `active` এবং সবার জন্য খোলা হলেই চালু; পাঠানোর আগে সংখ্যা দেখিয়ে confirm।
- Queued job `notified_at` আগে claim করে, তাই দুবার চাপলেও একজন একবারই mail পাবে। Mail-এ price থাকবে না।

**অন্যান্য:** activity-data clear command-এ নতুন table।

**Test:** signup, duplicate, active product-এ আটকানো, rate limit, unsubscribe, send একবারই, permission।

## ৭. ধাপ ৩: `order_items` (user-এর কাছে অপরিবর্তিত)

**Table `order_items`**
`order_id` (cascade), `product_id`, `edition_piece_id` (nullable, unique), `edition_number`, `quantity`, `unit_amount`, `released_quantity` (কতটা stock-এ ফেরত গেছে), timestamps।

**Data**
- Backfill: প্রতিটা পুরনো order থেকে একটা item। Canceled, failed, refunded হলে `released_quantity = 1`।
- `return_items`-এ `order_item_id` যোগ ও backfill।
- `orders.amount` মোট টাকা থাকবে।
- `orders.product_id`, `edition_piece_id`, `edition_number` আপাতত থাকবে: founding racket থাকলে সেটা, নাহলে প্রথম limited edition, নাহলে প্রথম item। Passport ও register তাই ভাঙবে না।

**Logic**
- Stock বা number ফেরত দেওয়ার **একটাই** function, order lock করে, `released_quantity` দেখে। Cancel, payment fail, session expiry, hold expiry, number বদল, refund সবাই সেটা ডাকবে (ঝুঁকি ৩, ৮)।
- `EditionAllocator`-এর hold ও allocate item ধরে।
- Register থেকে number ছাড়লে (`FoundingCircleRegistrar::releaseEntry`) item-ও হালনাগাদ।
- নতুন checkout-এর আগে একই user-এর পুরনো incomplete order cancel ও Stripe session expire (ঝুঁকি ৪)। Expire নিশ্চিত না হলে তার stock ছাড়া হবে না।
- Product delete guard order item-ও দেখবে (ঝুঁকি ৫)।

**Test:** আগের সব test **অপরিবর্তিত** পাস করতে হবে। নতুন: backfill, hold expiry-তে সব item ফেরত, একই release দুবার চালালে stock একবারই বাড়ে।

## ৮. ধাপ ৪: Cart

**Table `cart_items`**
`user_id`, `product_id`, `edition_piece_id` (nullable), `quantity`, timestamps। `unique(user_id, product_id)`।

**Backend**
- `Maison\CartController`: index, store, update, destroy; `auth` + `customer`।
- যোগ করার সময় `isPurchasableBy`। Limited edition-এ number hold (আজকের ১৫ মিনিট); সরালে hold ছেড়ে দেওয়া।
- সাধারণ product-এ cart-এ stock আটকাবে না; checkout-এ আটকাবে।
- Direct "Reserve Your Number" আর cart একই checkout service ব্যবহার করবে।
- Checkout-এ প্রতিটা line আবার যাচাই (status, price, stock, number)। একটা ব্যর্থ হলে কিছুই reserve হবে না, কোন line সমস্যা সেটা দেখাবে।
- Stripe-এ একাধিক line item; session `expires_at` প্রায় ৩১ মিনিট (Stripe-এর সর্বনিম্ন ৩০)।
- Cart খালি হবে **payment সফল হলে**, তার আগে নয়।
- Purchases paused থাকলে checkout বন্ধ।

**Frontend**
- Header-এ cart icon ও সংখ্যা, `pages/maison/cart.tsx`, আগের order modal-ই shipping নেবে।
- Guest "Add to cart" চাপলে login, তারপর একই জায়গায় ফেরত।
- Hold শেষ হলে line-এ "আবার number বেছে নিন"। SKU দেখানো যাবে না।
- Cart page search engine-এ index হবে না।

**Test:** mixed cart, number অন্যের হাতে গেছে, stock কম, price বদলেছে, payment ছেড়ে দিলে সব ফেরত, অন্যের cart item ছোঁয়া যায় না।

## ৯. ধাপ ৫: কেনার পরের অংশ

**একাধিক item দেখানো ও সামলানো**
- `OrderPresenter`, member order ও dashboard, checkout success page।
- Admin orders (search সহ) ও returns।
- Email: order confirmation, admin new order, status updated, shipping, follow-up, return।
- Brevo: প্রতিটা product-এর list।
- Passport, verification, community feed, match card item থেকে পড়বে।
- `AccountResetPlanner`-এর stock হিসাব ও test-data purge।

**Return**
- Member ও guest return page-এ item ও quantity বাছাই।
- Founding racket বাছা হলেই কেবল register-এ "returning" (ঝুঁকি ৬)।
- Full refund = বাছা item-এর টাকা, বাছা item-ই release (ঝুঁকি ৭)। সব item ফেরত হলে তবেই order `Refunded`।
- Shipping-এর আগে cancel আগের মতো পুরো order।
- Stripe-এর পুরো refund webhook শুধু বাকি item release করবে (ঝুঁকি ৮)।

**শেষে:** return ও register-এর নতুন আচরণ `.ai/rules`-এ লিখে রাখা।

**Test:** শুধু accessory ফেরত, শুধু racket ফেরত, দুটোই ফেরত, আংশিক ক্ষতিপূরণ, webhook দুবার।

## ১০. সব ধাপে যা মানবো

- UI ও mail-এর লেখা English key দিয়ে, `lang/nl.json` ও `lang/fr.json`-এ অনুবাদ (`TranslationCoverageTest`)।
- Route বদলালে `php artisan wayfinder:generate --with-form`।
- PHP বদলালে `vendor/bin/pint --dirty`।
- ধাপ ০-এর আগে পুরো test suite একবার চালিয়ে শুরুর অবস্থা লিখে রাখা।
- প্রতি ধাপ আলাদাভাবে শেষ ও যাচাই, তারপর পরেরটা।

## ১১. Release

- ধাপ ০, ১, ২ cart ছাড়াই live করা যায়।
- ধাপ ৩ আলাদা release; আগে database backup।
- ধাপ ৪ আর ৫ **একসাথে** live হবে। শুধু ৪ গেলে multi-item order-এর email, admin আর return ভুল দেখাবে।
