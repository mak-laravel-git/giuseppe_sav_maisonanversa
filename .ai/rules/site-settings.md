---
paths:
  - 'resources/js/pages/admin/site-settings/**'
  - 'resources/js/components/maison/shell/**'
  - resources/js/lib/maison-navigation.ts
  - 'app/Support/Seo/**'
  - app/Models/SiteSetting.php
  - resources/js/lib/session-format.ts
---

# Site Settings

## Site settings are contact, return address, and return window
Site settings store contact channels, Instagram, an optional `return_address`, and optional `withdrawal_days`. Resolve customer-facing return copy via `App\Support\ReturnAddress::resolve()` (SiteSetting first, then `config('maison.returns.return_address')`). Resolve the return window via `App\Support\ReturnWindow::withdrawalDays()` (SiteSetting first, else config `maison.returns.withdrawal_days`). Empty withdrawal_days uses the config default. For now there is no atelier, no shop, and no phone contact (client decision, Nov 2026): the public contact page offers email and the contact form only. Do not store map coordinates or an OpenStreetMap link, and do not offer WhatsApp or a private video consultation. The phone number is optional and unset by default. Do not use "boutique" in UI copy. Do not add a CMS announcement or TranslatesWithDeepL on SiteSetting; the topbar uses the English i18n key `First Edition — Limited to 100 Pieces`. The admin form uses AdminResourceShell at full width like legal and SEO edit pages.

## Storefront reads SiteSetting, not placeholders
Footer Instagram and Pers resolve from `site.instagramUrl` and `site.emailPressHref` via channel markers. Organization JSON-LD uses telephone, hello email, and Instagram `sameAs` from `SiteSetting::current()`. Do not hardcode `press@` or Instagram URLs as the live hrefs.

## Mobile auth is the first item in the opened drawer
On viewports below `ma-lg`, the SiteNav header puts the logo and hamburger on one line, then NL/EN/FR on the next line, aligned right. AuthMenu (Log in, or the signed-in initial and name) is the first child of `#maison-nav-links`, in the gap before the links. The dropdown opens downward. The language switcher in that drawer is desktop-only (`ma-lg`). Hide that AuthMenu at `ma-lg`. Desktop auth stays in SiteTopbar. Mobile wordmark size is `--nav-logo-size` / `--nav-logo-tracking` / `--nav-logo-icon` in `resources/css/app.css` (defaults 14px / 0.16em / 28px); desktop stays `text-[20px]`. Mobile `--nav-h` is 118px so the second row fits; from 1100px it returns to 90px.

## Shared props read by the shell use Inertia::always
Any shared prop the shell reads on every render (SiteNav reads `foundingRegister`) must be `Inertia::always()` in HandleInertiaRequests. Realtime bells call `router.reload({ only: ['notifications'] })`, and a plain lazy shared prop is then missing from the response and from `sharedProps`, so the nav crashes with "Cannot read properties of undefined".

## The branded 404 shares the full shell props
A missing route-model binding (e.g. a deleted session id) throws before HandleInertiaRequests runs. The 404 renderer in bootstrap/app.php must call `Inertia::share(app(HandleInertiaRequests::class)->share($request))` before rendering `errors/404`, otherwise FrontendLayout renders without `foundingRegister`, `auth`, or `site` and SiteNav crashes.

## Close auth modal after login on public pages
AuthMenu swaps Log in for the gold profile initial when auth.user is set. FrontendLayout must clear userModal auth (and not auto-open auth) once authenticated, because login can return to a public Maison URL while the layout stays mounted.

## The header's bag reads `cartCount`, never `cart`
`CartLink` (SiteTopbar and the mobile row of SiteNav) reads the shared `cartCount`: lines in the bag of the member or of the visitor's guest bag (0 for a visitor with none), `null` for staff, who get no bag. It is not called `cart` because the cart page's own `cart` prop replaces a shared prop of that name, which blanked the bag on the very page it links to. Like `foundingRegister`, it is `Inertia::always()`.

## The bag panel reads the shared `bag` prop
The header bag opens a slide-in panel (BagPanel, mounted by FrontendLayout, opened through ShellActions.openBag). It reads the shared `bag` prop (CartPresenter::for, Inertia::always, built once per request and also the source of `cartCount`), so it is right on every page. `bag` is an empty bag for a visitor who has none yet (`CartPresenter::empty()`, no database row is made) and null for staff. CartLink and AddToCartButton render nothing while `checkout.enabled` is false. The /cart page is now the checkout step (delivery details and payment); gift choice and card message (max 250) live in the panel and are stored in cart_gifts, never taken from the checkout form.

## VAT is one site-wide rate that prices already include
`SiteSetting.vat_rate` (percent, default 21, edited on the admin Site settings page, validated 0–50 with at most two decimals) is the only VAT rate. Shop prices include VAT, so the VAT inside a line is `gross × rate / (100 + rate)`, worked out in cents and rounded half up through `App\Support\Vat`. Never add VAT on top of a price and never read the rate from config or per product. `OrderItem` snapshots `vat_rate` and `vat_amount` when the line is saved and keeps `vat_amount` in step with price and quantity, so a later change of the site rate never rewrites a placed order. Orders placed before the column existed keep null and show no VAT; do not back-fill them with today's rate. The Stripe amount is unchanged: VAT is shown, not charged separately.

## Bag wording is BagContent, per language, never DeepL
The bag's editable wording (title, empty message and link, gift label/helper/placeholder, ritual heading, shipping line, payment line, continue and checkout labels) lives on `BagContent`, one row per locale (nl, en, fr), edited on admin Bag texts (`admin.bag-texts.*`, heritage permission) with the three languages entered separately. It is not translated by DeepL. An empty column falls back to `__(source, [], locale)` for the English source listed in `BagContent::FIELDS`, so the defaults stay in lang/*.json. `HandleInertiaRequests` shares it lazily as `bagTexts` (visitor's locale); BagPanel, BagGift, BagRitual and the cart page read it. Messages with a name, number or countdown (hold countdown, line problems, errors) stay in the language files; adding a field means a column, a `FIELDS` entry, the request rules and the `BagTexts` type.

## The packing slip never shows a price
Admin order show links to `admin.orders.packing-slip` (ORDERS_MANAGE), a plain Blade page (`resources/views/admin/packing-slip.blade.php`, print stylesheet, nonce-ed print button) listing reference, ship-to address, product, edition number and quantity, plus the gift message when `gift_wrap` is set. It carries no amount, VAT or total anywhere, so the same slip serves gift orders; do not add prices to it. A Set line lists its frozen `bundle_snapshot` children under the product (total units = per-set qty × line qty) so warehouse packs the contents; read composition from `OrderItem::bundleComposition()`, never live `bundleItems`.

## The return address is built from its own fields
`return_name`, `return_street`, `return_house_number`, `return_postal_code`, `return_city` and `return_country` make the address once all are filled in; until then `return_address` (old free text), then config. Always read it through `ReturnAddress::resolve()`.
