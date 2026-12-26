---
paths:
  - 'resources/js/components/maison/home/**'
---

# Home

## Home sessions match Phase 1 PDF briefing
HomeSessions sits immediately after HomeStory on Warm Ivory (`bg-cream`). Use `HomeSessionCard`, not the community `SessionCard`. Props: `upcomingSessions` from `SessionFeed::joinable()` (limit 3, not full) and `openSessionsThisWeek`. Guest cards redact player names (initials only). Copy follows the PDF NL/EN/FR table (`Na de koffie, de baan.`, `Doe mee`, `Je speelt mee ✓`), except the intro, which says “at a club near you” (client, 19 Nov 2026: there are no partner clubs yet). Storefront/home Dutch copy is informal "je/jouw" (client decision, Nov 2026; French stays "vous") — except `/corner`, which uses formal "u/uw" per the Club Corner PDF. Guest Join still uses pendingSessionJoinId + openAuth login.

## Homepage verhaalteksten (revision_2 PDF)
Home intro/story/antwerp/manifesto/unboxing founder-letter/content-grid founder card follow the Homepage verhaalteksten NL/EN/FR PDF, with these 19 Nov 2026 exceptions: the manifesto content-grid card has no description (do not restore the sports-brand sentence); Founding Circle priority support is `Personal reply from the founder.`; the pre-order eyebrow follows the storefront state (client, Dec 2026): `Pre-order now open` while purchases are on and the product is purchasable, `Sold out` when sold out, else `Pre-order opening soon`. No personal name (Yusuf) on the home page. Manifesto closing line stays English in all locales: `Every legacy begins with a first chapter.` Do not edit StoryPage CMS for homepage copy.

## Homepage Phase 1 CMS is HomeContent
Below-fold static sections take copy from `homeContent` props (`HomeContentPresenter`), not `t()` / lang JSON. Admin: Website → Home content (`admin.home-content`). Hero stays on HomeHero. Sessions and Preorder stay live-data sections. The Heritage product spotlight (`HomeProduct`) copy is only from Home Content per locale (eyebrow, headline, intro, features, CTA, edition-box labels). Founding product still supplies cover image, live status, and edition total for that band, plus Includes titles for `HomePreorder`. Hidden `*_visible` sections are omitted from the page. Story center panel and Antwerp cityscape accept optional uploads (`story_panel_image_path`, `antwerp_image_path`); empty path keeps the logo design / default cityscape. Admin accordion uses meaningful section names with separate image groups.

## Home sessions empty state is a dashed right panel
When upcomingSessions is empty, keep the Warm Ivory two-column shell: left still shows Community · Sessies / Na de koffie, de baan. / intro (no Plan/Browse/week counter). Right replaces cards with a dashed #DDD0C2 / #FBF8F4 panel containing the empty label, Plan de eerste… title, body, and Plan CTA only. Do not center-stack empty copy in place of the split.
