# SAHO shop overhaul - audit

31 December 2026. Repository read at 79c8a4f (merge of PR #787). Live shop viewed at phone width: home, three book pages, catalogue, Champion page, a Champion product, `/donate` and the empty basket. Checkout was read from configuration only, because a basket on the live shop is an order record.

## Where the code differs from the brief

- **Champion memberships are not recurring.** PR #350 took the Champion products off Commerce Recurring, because the PayFast redirect gateway cannot store a payment method. A membership is one PayFast payment that the supporter renews by hand. PR #355 made a Champion a user role, granted when a Champion order is paid and never removed. The live pages still say that the contribution recurs. A guest buyer gets no role, so no listing on the Wall and no discount.
- **Shipping is five flat rates, not three options.** `saho_shop_shipping` (PR #359) installs pickup R0, Paxi R59.95, Pargo R95, Courier Guy R150 and "International - small parcel" R350 up to 2 kg, with free pickup or Paxi over R750. Only parcels above 2 kg go by email quote. `SHOP-DELIVERY-CONFIGURATION.md` describes the older plan.
- **One donate address already exists.** Main-site `/donate` answers with a 302 to shop `/donate` (`DonateController::page`). Only the shop footer goes the wrong way: it links to the main site, which sends the visitor back, in a new tab.
- **"Default" is not a leftover.** The three Champion products are product type `default` with variation type `default`. The `champion_membership` variation type is unused. Move the products before deleting anything.
- **Prices do not all come from products.** The shop reads Champion prices by SKU, but a 2 500 Patron fallback sits in four places: `_champion-tiers.html.twig`, `_saho_shop_get_champion_prices()`, `ChampionTiersBlock.php` and `saho_donate_theme()`. The main site has no Commerce, so its tiers block takes prices from `settings.php`.

## Seen on the live shop

- Home: the first screen is a hero with two giving buttons. Books appear in the fourth section.
- Book page: the first screen is the cover alone. Price reads "ZAR500,00". Nothing about delivery or payment. The details heading shows above an empty table.
- Catalogue: two H1s, no prices on the cards, no visible search or filter.
- One thing, five names: an unlabelled basket icon, "Cart", "Add to cart", "Shopping cart", "Shopping bag".
- Champion benefits are listed four different ways (home, `/champion`, product page, main-site block).
- The empty basket page offers no way onward. The Snapscan QR is rendered twice on home and on `/donate`.
- Checkout (from configuration): guest checkout, one step for contact, delivery and payment, then review, then PayFast.

## What stays, what goes, what is shared

| Stays | Goes | Shared with the main site |
| --- | --- | --- |
| Publication product type and its fields | The Belgrade theme as a whole: 171 templates, 77 SCSS files, 489 KB `main.css` (55 KB gzipped) | Tokens and typefaces |
| Orders, PayFast gateway, shipping methods, the R750 promotion | Inter from Google Fonts; Bootstrap, Popper and Fancybox from jsDelivr | Fonts in `saho/fonts/` |
| `saho_donate` form and PayFast notification check | Page SCSS for front page, champion, catalogue and checkout | SDCs: button, tag, badge, record-header, metadata-block, archive-card, index-table, image-credit |
| `champion_access` and the Wall of Champions | Tier grid and pathways block as two components; hard-coded PayPal link and QR path in `page--front` | The new commerce components |
| Search API catalogue with its category facet | Slider and blog types and views, wishlist, demo slides, the animated counter | `saho_donate` and `saho_payfast` |
| Price lookup by SKU (extend it to every place) | After a decision: Commerce Recurring, both billing schedules, USD | |

Found during the code phase, not in the first audit: the `fontawesome` module loads two scripts from `use.fontawesome.com` on every shop page, and the current theme's scripts stop with "Drupal is not defined" on every page.

## Shared tokens: the answer

Do not make the shop a sub-theme of `saho`. `saho.theme` is 3,900 lines of main-site preprocess that calls services from modules the shop does not enable, and its `main.css` is about 500 KB.

Share libraries instead: a small `saho/tokens` library that `saho/style` depends on, `saho` installed on the shop site without being the default, and a lean shop theme that depends on the same library and includes the SDCs by name. Theme hooks of a theme that is not active do not run.

## Recording PayPal and Snapscan gifts

Not built today, and `/donate` gifts through PayFast are not recorded either: `DonateController::notify` validates the notification and writes a log line. It would take:

- A place to write to: an order type `donation` without shipping, created in code as a completed order.
- PayFast: create that order from the notification that already arrives.
- PayPal: `drupal/commerce_paypal` is in `composer.json` but not enabled. Either add it as a second gateway for once-off gifts, or keep the hosted button and add a listener for PayPal's payment notifications.
- Snapscan: a listener for its payment notifications, with a reference carried in the QR link. Check its current developer documentation first.
- The Wall of Champions reads the `champion` role, so it changes only if donors should be named there too.
