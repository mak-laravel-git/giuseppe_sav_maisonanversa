---
paths:
  - 'app/Models/*.php'
  - app/Models/Inquiry.php
  - app/Models/HomeHero.php
  - app/Models/HomeContent.php
  - app/Models/StoryPage.php
  - app/Models/SiteSetting.php
---

# Models

## Club DeepL is corner copy only
Club uses TranslatesWithDeepL with an explicit `$translatable` whitelist of `corner_title`, `corner_body`, and `corner_location` only. Venue proper nouns (name, street, city, country, postal_code) must never be translated. PartnerClub and CommunityCourt were merged into Club — do not recreate those models.

## CommunitySession translates notes only
CommunitySession uses TranslatesWithDeepL with `$translatable = ['notes']`, auto-detect, and all maison locales (nl, en, fr), matching CommunityPost and FAQ. Display notes via `translated()` in SessionFeed and admin show. Do not auto-discover other columns, and never add venue columns to Club's DeepL whitelist.

## Session "past" reads the stored ends_at column
CommunitySession stores `ends_at` (indexed) and the model's `booted()` hook keeps it derived from `starts_at + duration_minutes` on every save. Scopes `upcoming()` and `past()`, `SessionFeed`, and the admin lifecycle filter all compare that column so the query stays an indexed comparison. Never re-derive an end time from `starts_at` in a query, and never write `ends_at` by hand.

## Only LegalPage translates HTML bodies
LegalPage is the only model that returns translationUsesHtml() true so DeepL uses tag_handling=html. Other translatable models stay plain text.

## Product SEO is never auto-filled
meta_title, meta_description, meta_keywords, and og_image are optional. Never copy name, description, or gallery into those columns on save. MaisonSeo applies fallbacks at render time only: title from name, description from catalog copy, OG image from the first gallery image then the house default, and omitted keywords.

## Product SEO is never auto-filled
Product SEO columns stay empty when unset. Do not copy name, description, or gallery into them. MaisonSeo applies fallbacks at render time only.

## Product types: limited edition, simple, and set
`ProductType` is `limited_edition`, `simple`, or `bundle`. Sets use `bundleItems()` / `ProductBundleItem`; optional storefront extras use `addonLinks()` / `ProductAddonLink`. Only Simple products may be set children or add-ons. Changing type away from Bundle deletes that product's bundle items; away from Simple deletes variants and also removes this product from every other set (`bundleMemberships`) and add-on link (`addonMemberships`); Limited Edition clears this product's own addon links. `BundleStock` treats a non-Simple or option-less-needed child as unsellable (available 0 / reserve fails) so a stale composition cannot no-op through `SimpleStock`. An empty set is not `isPurchasableBy`. Sold set lines keep `order_items.bundle_snapshot`; UI and packing use `OrderItem::bundleComposition()`, not live membership. Optional catalog `sku` on Simple/Set products and on `ProductVariant` is unique across both tables when set (`CatalogSku`); Limited Edition lines keep computed edition SKUs on `order_items.sku`.

## Inquiries are not DeepL-translated
Contact booking, consult, and feedback share the Inquiry model. Do not add TranslatesWithDeepL. Store a stable Dutch subject from InquiryType, not the translated heading. Cap is 2 submissions per type per 24 hours, matching IP or device cookie or user_id.

## Unified Club filters replace PartnerClub and CommunityCourt
PartnerClub and CommunityCourt are retired. Use Club with is_session_venue, is_partner, show_on_corner_page + corner_pipeline_status, and has_corner + corner_published. Session search uses sessionVenues(); /corner uses cornerPage(); community map uses publishedCorners(). DeepL whitelist is corner_* only.

## Club merge is hard delete
ClubMerger merges into the survivor id: apply field sources + feature flags + sports from the admin payload, remapping community_sessions and corner_* translations, then permanently delete the duplicate. Never write ClubStatus::Merged for new merges; Merged remains only as a historical enum case.

## Homepage hero is not a site setting
Editable homepage hero copy, photograph, and button actions live on the HomeHero singleton, not SiteSetting. Localized copy (eyebrow, counter lines, button labels) is written by hand for NL / EN / FR on the admin edit page — no DeepL. NL lives on the model columns; EN/FR live in `translations` rows. The brand tagline, wordmark title, and title_accent stay shared (same spelling in every language). Actions, targets, and image_path stay untranslated. The stock number stays EditionInventory; only the caption and show_counter are editable. Button hrefs are resolved in HomeHeroPresenter. Storefront tagline always uses the source column as-is (`$hero->tagline`), never a locale translation.

## Homepage below-fold copy is HomeContent
Editable homepage sections below the hero (marquee, intro, story, antwerp, register, unboxing, circle, content grid, manifesto, newsletter) live on the HomeContent singleton — not SiteSetting, not i18next keys, and not StoryPage. Manual NL / EN / FR like HomeHero (no DeepL). NL on model columns; EN/FR in `translations` with `is_manual`. Brand literals and the manifesto line stay UNTRANSLATED (same spelling every locale). Each `*_visible` flag hides that band on the storefront. Optional photographs: `story_panel_image_path` and `antwerp_image_path` (empty keeps logo design / default cityscape). Product spotlight copy lives only on HomeContent (`product_*`, per locale). Founding product still supplies cover image, status, edition total, and Includes titles for the preorder band. Sessions / Preorder chrome stay out of HomeContent for now. Seed via HomeContentSeeder so storefront copy does not regress.

## Story page is a CMS singleton
Editable /story copy lives on the StoryPage singleton, not SiteSetting and not i18next keys. Dutch columns are the DeepL source. name_title, name_pronunciation, make_title, founder_name, and founder_signature stay untranslated. MANUALLY_CURATED_COLUMNS (court / "de baan" copy) stay editable via Admin Story translations but are excluded from DeepL — it mistranslates "de baan". Each *_visible flag hides that band on the storefront; toggling it does not requeue DeepL. Hero, city, name, the three product cards, and founder accept an uploaded photograph; an empty path keeps the current brand image. Ritual step count, card layout, and the Heritage product button href stay fixed. Image paths are not translated. The hero box stays 4:5 and can show a video instead (`hero_media_type`): separate desktop and mobile videos and thumbnails, but one photograph for both. Mobile means below the md breakpoint, not portrait orientation. File handling is shared with the homepage through App\Support\Media\HeroMedia.

## Site settings include editable return address and window
Site settings store contact, Instagram, an optional return_address, and optional withdrawal_days. Resolve customer-facing return address via App\Support\ReturnAddress::resolve() (SiteSetting first, then config('maison.returns.return_address')). Resolve the return window via App\Support\ReturnWindow::withdrawalDays(). There is no public atelier, shop, map, or phone contact for now. Do not store boutique coordinates. Do not add TranslatesWithDeepL or CMS announcements on SiteSetting.
