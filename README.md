# Unique Mirror

## Current release

Complete PHP storefront and admin source, including 60 seeded nameplate concepts, four premium metal designs, editable text layouts, font uploads, bright entrance backgrounds, browser-local drafts/recent views, shareable designs, and the Find with AI catalogue finder with Clear Chat. Order production requires artwork approval; dispatch includes a quality checklist. Homepage sections, branding, products and stock alerts are configurable in admin.

The sections below include implementation history; later release notes supersede earlier descriptions of the initially empty catalogue. No production database, customer uploads, account credentials or runtime secrets are included in this repository.

A PHP 8.2+ storefront and admin studio. SQLite is used for conventional PHP hosting. The private test deployment runs the same PHP application through php-cloud-wasm 0.2.0 with managed D1 records and R2 image uploads.

## Conventional PHP hosting

Point the web root at `public/`, enable PDO SQLite and PHP sessions, and give the PHP process write permission to `storage/`. Keep `app/` and `storage/` outside the public web root. Apache uses the included `.htaccess`; Nginx should route application requests to `index.php` and execute only `index.php` and `api.php` through PHP-FPM. Set `SETUP_KEY` as a private server environment variable. Open `/#/setup` once to create the first administrator. Setup refuses subsequent attempts after an admin exists.

For local development: `SETUP_KEY=<your-private-key> bash dev.sh`. `PORT` defaults to 3000. A development-only runtime fallback is provided for this workspace; ordinary hosting uses the installed `php` command.

## Features

- An empty admin-only catalogue; every product has its own product page. No supplied/demo photos are published.
- Server-validated variants, stock, nameplate text, languages, fonts, mounting and special instructions.
- Product-page illustrative editor and wall-photo preview with dragging, resizing, download and optional order attachment. No camera or AR.
- Four themes and administrator control over visitor theme selection.
- Account-required checkout, coupons, delivery charges, tax, test payments and optional COD.
- Custom enquiry saved before the customer opens WhatsApp, including reference image and private tracking link.
- Private order tracking, final-artwork approval/revision, production guard, courier tracking and verified customer reviews with moderation.
- Accounts, password reset, wishlist and saved designs with account synchronization.
- Admin product management/archive/restore, variants, stock, branding/logo, content, categories, FAQs, policies, themes, shipping, tax and offers.
- Staff order permissions, audit log, notification outbox and database export.

## Test boundaries

Test checkout does not charge money. Real gateway capture/refunds, email/SMS/WhatsApp delivery and courier APIs require provider accounts and integration before launch. Notifications are saved to the admin outbox. Password-reset links appear there until email delivery is connected. The wall preview is illustrative and approximately scaled. Site sections use an editable fixed layout; adding new functionality requires code.

Native PHP backups contain SQLite records and image BLOBs. Hosted test backups export structured records as JSON; hosted images are stored separately in R2 and need separate export for a full recovery. The test link is public once the owner-authorized access change is applied. The admin studio and private originals require administrator authentication.

## Validation

`python tests/integration.py` runs the PHP API regression checks in an isolated database and local PHP process. Set `PHP_BIN` for a standard installed runtime.

`npm ci --ignore-scripts && python hosting/build.py` builds the hosted PHP adapter. The runtime package is pinned in `package-lock.json`. `node --experimental-loader ./tests/wasm-loader.mjs tests/cloud-integration.mjs` runs the actual PHP WebAssembly app against in-memory SQLite-backed D1 and object storage test doubles. Visual browser QA has not run because the managed browser relay is unavailable.

## Before business launch

Replace example/default copy and policies with approved business information. Configure the real WhatsApp number, tax, delivery charges, materials, variants and stock in admin. Enable appropriate production payment methods, connect transactional messages, configure HTTPS, set backup retention and test on the actual PHP host.

## Store upgrades

Checkout requires email/password sign-in and preserves the bag. Custom WhatsApp enquiries remain available without registration. Verification links, password reset and stock alerts use the notification outbox until a mail provider is connected. Authenticator-based two-step login can be enabled from the account page.

The admin studio has grouped settings, mobile navigation, mobile table cards, production assignments/dates, support and cancellation/damage requests, reports/CSV, bulk product editing, private-original uploads, gallery photos, template positioning, and featured carousel/add-on settings. Artwork approval records the exact version and requires explicit spelling confirmation; duplicate checkout attempts are idempotent. Inventory has a database nonnegative constraint.

The old seeded catalogue (UM-001 through UM-020), associated stock rows and subscriptions are removed once using the `admin-only-catalogue-v1` marker. Existing orders and accounts are preserved, and products with admin-generated IDs remain intact. There is no automatic product seeding. Supplied photos and public sample derivatives are removed from the current source and deployment.

Admin uploads a blank, transparent PNG/WebP, positions the editable name/number layers on the actual image and sets fonts, colours and sizes. Public defaults are always **Unique Mirror** and **00**. A single renderer creates the admin preview, watermarked catalogue poster, customer editor and wall overlay. Published products require a blank template; original uploads remain behind admin authentication.

The product page switches between **Edit Nameplate** and **Preview on Wall** next to the product controls. The uploaded wall photo determines the canvas aspect ratio, with no stretching, cropping, letterboxing or synthetic wall substitute. The exact same product and edited text/style are rendered over it. The plate can be moved, resized and rotated. Photo-based placement is approximate; it does not provide calibrated real-world measurements.

`node tests/plate-engine.mjs` uses a native canvas implementation to assert actual pixel changes for typography, colours, border, tint, rotation and dimensions, plus portrait/square/panorama frame preservation. `node tests/frontend.mjs` checks the blank admin workflow, fresh catalogue, control wiring and wall mode. These are not real-browser layout checks.


`node tests/frontend.mjs` checks the actual JavaScript against a DOM implementation: login gate, carousel controls, product editor, account controls, checkout extras and admin routes. This does not verify visual layout at device sizes; a real browser/device pass remains required.

## Requested design drafts

The eight user-supplied inline references are recorded once as unpublished drafts, IDs `UM-REQUEST-01` through `UM-REQUEST-08`. No reference image bytes were available as workspace files. Their price/stock are unset (zero), dimensions/materials/finishes are unconfigured, and image fields remain empty. They cannot appear in the public collection until admin supplies blank product files and completes publishing requirements. No replacement artwork or unlicensed watermark removal is performed.

## Original twenty-design collection

The owner-authorized original collection is imported once as `UM-ORIGINAL-01` through `UM-ORIGINAL-20`. These are original editable photorealistic design mockups, not photographs of manufactured stock. `scripts/create-photoreal-designs.mjs` processes their private optimized blank artwork, alpha-preserving watermarked public templates and matching branded catalogue posters using the same nameplate renderer. Every initial poster reads “Unique Mirror” and “00”.

The collection shows ten designs per page. On 18 November 2026 the owner authorized temporary INR selling prices (₹2,799–₹5,999) and test-order capacity of 25 per generated design; these are editable in admin and are not verified market quotations or manufactured inventory. The one-time `catalogue-prices-v2` migration updates only original mockups still at zero with price enquiries enabled, preserving custom admin prices, existing orders and archived visibility. The eight earlier reference drafts remain unpublished.

## Personalisation and delivery updates

`public/assets/upgrades.js` connects optional, browser-local onboarding to catalogue/carousel canvas previews, product defaults, material filters and a compact horizontal editor. Family/flat details are never baked into shared public product images. Clear or change them through the collection bar. The shared renderer draws the same selected blank variant image in product and wall previews.

Admin can add up to twenty image variants per product, with labels, swatches, blank protected uploads and additional prices. Variants share product stock, size options and text layout; variant identity and pricing are validated server-side and retained in order snapshots. Product deletion archives the listing and preserves historical orders.

Admin Settings includes shipping estimates for 28 states and 8 union territories. Known PIN codes resolve through the attributed postal snapshot documented in [docs/postal-data.md](docs/postal-data.md); unknown codes are rejected rather than guessed. State ranges are calendar days after dispatch; production time is additional. Rules are shown on product and checkout pages and snapshotted with orders.

The protected admin entry is `/admin` (or `/#/admin`); public footer/mobile-menu admin links are removed. Email/password authentication remains mandatory before checkout. Admin manages order history, courier name, AWB and validated HTTPS tracking link. Customer accounts show order progress and the courier link. Live courier scans and online payments still require provider integration; checkout remains explicitly in test-payment mode.

Approved requirements are recorded in [docs/updates-2026-11-18.md](docs/updates-2026-11-18.md).

## Optional chat product finder

The catalogue assistant is ON by default for this release. Admin → Settings → **Chat product finder** → uncheck **Enable chat product finder**, then save, to switch it OFF. The server rejects finder requests when disabled; the storefront launcher disappears on the next page load/render. Nothing is deleted. Switch it back ON with the same checkbox.

`finder-language.js` parses common English, Hindi and Hinglish material/style/colour synonyms, explicit INR budget ranges, exclusions, price sorting, cheaper follow-ups, pagination and reset requests. It is a finite rule-based parser, not a general AI model. No external AI API/key or AI usage fees are involved. Search conversation stays in browser memory; the backend receives structured filters rather than the chat transcript.

`app/finder.php` ranks published, available catalogue products against current prices and metadata. Exact matches appear first; when none exist, close matches are labelled with differing attributes, while budgets, requested materials and explicit exclusions stay enforced. Actual matching image variants carry their own image/extra price and product link. Unpublished products and private artwork IDs are excluded. Product previews reuse the customer's browser-local name and flat number and the existing shared renderer.

Admin → Products → Edit includes **Chat product finder tags** for styles, actual product colours and keywords. Material tags use the existing discovery controls. The original twenty mockups receive editable fallback tags from `app/finder-seeds.json`; explicit admin tags override these. Additional designs should be tagged by admin. Recommended canonical styles: Royal, Modern, Classic, Minimal, Botanical, Rustic. Common synonyms work in chat; unfamiliar requests prompt the customer for clearer filters rather than inventing designs.

The storefront button is labelled **Find with AI** at the owner’s request. The underlying search implementation remains the local parser and PHP matcher described above; no model/API integration was added. Product cards now render on `/#/finder-results`, ten per page, with filter chips, refine/clear actions, variant-aware links and personalised artwork. Search dialogs contain no product cards. No-match/closest-match states offer a custom-design enquiry with the search request prefilled; the existing WhatsApp flow handles submission.

## Permitted laser-cut reference collection

The 32 permitted reference designs, including the first geometric design, are imported once by `permitted-reference-collection-v1` from `app/reference-collection.json`. Existing products, accounts and orders remain intact. Direct collection URL: `/#/catalogue?category=Laser%20Cutting`; the earlier `/#/sample/geometric` URL redirects to product `UM-REFERENCE-01`.

`app/reference-collection/provenance.json` records source URLs, the user's permission statement, visual-reconstruction limitations and temporary test capacity. Initial prices mirror the permitted source catalogue and remain admin-editable. The test store uses capacity 25 per design, not verified manufactured stock. Private optimized blanks live under `app/reference-collection/` and are excluded from the hosted asset bundle. Public protected WebP derivatives are used for browsing, editing and wall previews. The earlier public blank PNG and technical template-download section were removed.

`scripts/build-reference-collection.mjs` processes prepared blanks plus the locally downloaded source manifest in ignored `outputs/reference-sources/`. Every design has individually configured text bounds/positions; 86 live text fields span the collection. Optional extra lines start blank, while the main name and room number use visitor defaults. The shared renderer supports multiple text layers, two-line fitting, independent extra-line size/font/colour, and vertical room numbers. Extra lines persist in saved designs, previews and validated order options. Admin product editing allows adding/removing optional text fields and setting their labels, defaults, positions and sizes.

The complete collection is visual artwork reconstructed from photographs, not manufacturing-ready cutting/CAD files. Customer pages retain the normal product experience; provenance and implementation detail remain in repository/admin records.

## Visual text layout manager and font library

Admin → **Font library** accepts licensed TTF, OTF and WOFF files up to 2 MB. OpenType.js (MIT license in `public/assets/opentype-LICENSE.txt`) validates the file and checks uploaded-font character coverage. Preview English, Hindi, Marathi or custom text. System-font coverage can vary by device and is labelled accordingly. Custom fonts are registered through FontFace and served from the same origin. Native PHP stores font bytes in SQLite; hosted PHP uses R2 plus D1 metadata. Only admins can upload/archive fonts. Removing a used font requires a replacement and updates affected product references; font files are retained for historical artwork.

Admin → Products → Edit → **Text layout & safe areas** provides a drag/resize canvas and per-field properties: role, label, default, required/optional, characters, lines, readable min/max sizes, alignment, spacing, colours and customer permissions. Font selection can be one/multiple/all active fonts for the product, with narrower per-field choices. Layouts can be copied between products and tested at mobile/desktop preview widths with long names. Admin and customer editors both include undo/redo; customer reset restores the configured layout and visitor defaults. Up to 100 fields are supported per design as a resource bound.

Version-2 drawing uses shared `layout-rules.js`: text is fitted above the configured minimum size and clipped to each rectangle, including when customer positioning is enabled. Overflow/required/unsupported uploaded-font glyph errors block purchase and ask for correction. Optional rows stay fixed by default; admin can opt into compaction of extra rows in the same column. Existing layouts receive safe defaults when read, preserving stored catalogue records until edited. Admin saves persist explicit version-2 settings.

PHP validates field counts, bounds, roles, fonts, required values, character/line limits and permitted styling. Order snapshots are sanitised against the product layout; private original-image IDs are excluded. Both add-to-bag review and final checkout show entered text for spelling confirmation. Additional lines persist independently of the preview image. Multi-text checkout idempotency keys are kept separate from field keys.

Checks include actual-pixel clipping, uploaded-font glyph coverage, layout permissions, admin/customer DOM flows, native PHP APIs and hosted PHP/R2 font storage. A real-browser visual session is unavailable in this environment; responsive canvas previews are not a substitute for physical-device QA.

## Reels, music and simpler admin

`/#/reels` displays every published product by default, including out-of-stock designs. Drafts, archived products and explicitly hidden reels are excluded. Each reel shows the product name, price and **View Details**, plus wishlist/share. Reels are preview-only: editable text uses the visitor’s saved name/flat details, and the product page remains the editor. Uploaded MP4/WebM videos take precedence; slow/failed videos fall back to the actual personalised canvas. Reduced-motion preferences disable canvas motion.

Admin → **Reel Manager** controls visibility, ordering, optional video/cover and soundtrack. Admin → **Music Library** accepts MP3/WAV/OGG/M4A uploads up to 8 MB with usage-rights confirmation. Product editing includes all active music selections and No music. Five original, sample-free starter loops are generated by `scripts/generate-starter-music.py`; see `public/assets/starter-music-LICENSE.txt`. Sound defaults ON, with a tap prompt when browser autoplay policy blocks sound. Only the active reel plays video/audio. Native PHP stores media in SQLite; hosting uses R2 with D1 metadata and supports byte-range playback. Videos are capped at 12 MB.

The admin start screen groups tasks into Add Product, Manage Orders, Change Website and Today’s Work. Detailed reports and every original tool remain available under the full workspace. Product setup offers four steps, material presets, copy-to-draft, and browser-local field/layout autosave. Unsaved file uploads must be reselected after reopening. A successful product save clears that draft. Orders include next-step guidance without bypassing artwork approval or quality checks.

**Work with AI** uses local English/Hindi/Hinglish command rules and bundled Fuse.js typo-tolerant catalogue matching, without an external model/API. It opens relevant tools and prepares price, stock, visibility and background changes for explicit review/Apply. Ambiguous product matches require selection. Changes are authorized on the server, actor-scoped and audited; previews expire after 15 minutes, undo is available for 24 hours while records remain unchanged, and stale product/stock/preferences reject the whole transaction. Other tasks open the full editor instead of pretending to perform unsupported work. This finite command interface does not provide general conversational model understanding.

Font uploads now support browser-validated WOFF2 (glyph coverage cannot be verified by the OpenType parser). **Use on products** assigns a selected font to product-level and per-text-field choices while retaining current fonts. Newly selected product fonts are propagated to field choices, fixing uploads that existed in the library but were unavailable in the customer font selector.

## Signature cutout steel reference

`UM-METAL-KHURANA` is an independently reconstructed editable preview based on the user-linked [Khurana reference](https://housenama.com/products/khurana-cutout-steel-name-plate). No source photograph or source branding is republished. `scripts/build-khurana-reference.mjs` builds blank transparent vector rails with separately rendered, bounded family-name and right-aligned flat-number fields. Black is ₹3,099 and Gold is ₹3,599, both admin-editable temporary prices. Initial stock is a test capacity, not verified inventory. Font appearance and final fabrication require artwork approval. The one-time seed preserves subsequent admin edits. The published product automatically appears in Reels.

## Decorative brass collection

The user-linked [Regal monogram](https://housenama.com/products/regal-golden-monogram-nameplate), [French numerals](https://housenama.com/products/french-decorative-brass-door-numbers) and [Komoda letters/numbers](https://housenama.com/products/komoda-modern-brass-door-numbers-letters) are independently reconstructed editable previews in `app/brass-collection.json`. No source photos, branding or reviews are republished. Fonts are openly licensed; their OFL notices are beside the bundled TTF assets. Artwork, lettering shapes and manufacturing dimensions are illustrative and require approval.

Regal includes 26 prepared A–Z monogram silhouettes and a separate editable name ribbon, starting at ₹999. French offers 50 mm/70 mm options with 1–5 digits, priced at ₹399/₹499 per selected character. Komoda offers 1–10 alphanumeric characters at ₹299 per character. Prices and test capacity are admin-editable. Character-count selections have their own prices, retained in order snapshots; frontend and server reject text that does not match the purchased count. Layout validation supports explicit number-only products, without inserting a visible family-name field. Regular nameplate validation stays unchanged. Image-variant capacity is raised to 52 to retain A–Z designs in the full admin editor. One-time seeds preserve later admin changes, including font removals. All three published products appear automatically in Reels.

## Reel performance and swipe handling

The public hosted reel manifest uses two bulk D1 queries directly in the Worker, outside the PHP/session busy gate; the native PHP endpoint also uses a bulk join instead of one config query per product. Product IDs/configs are returned without private artwork or full product JSON. Default music assignments, admin visibility/order and archived-track fallback stay consistent.

Reels show an immediate loading/retry state. Each frame retains a poster until its personalised canvas is ready. Only the active and adjacent canvases allocate preview buffers (capped at 640 × 1280); distant buffers/video sources are released, and the shared decoded-image promise cache is bounded to 12 entries. Nearby posters/previews warm in advance. Failed or slow personalisation leaves the poster visible with a retry control. Navigation away cancels scheduling, pauses media and invalidates pending paints.

Touch dragging and wheel momentum are handled as discrete gestures, each advancing at most one product; keyboard navigation and CSS snap-stop remain supported. Swipe gestures suppress accidental sound-toggle taps, while ordinary preview taps still toggle sound. Tests cover 64 products, bounded memory buffers/cache, poster fallback/retry, delayed manifests, long swipes, momentum wheel events and concurrent API isolation. Physical-device timing and gesture QA remains separate from the simulated frontend tests.
