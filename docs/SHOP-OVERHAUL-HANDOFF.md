# SAHO shop overhaul 2027 - handoff

Read `SHOP-OVERHAUL-AUDIT.md` with this. The specification is `docs/design-system/shop/`.

## State

Updated 31 December 2026.

**Done**

- Step 0, the spike: components of `saho` render from another theme when `saho` is installed but not the default.
- PR 1, shared tokens and fonts, lean theme `saho_store` (#788). Draft #789.
- PR 2, chrome: header, footer, Basket wording through the `saho_commerce` module (#790). Open as a draft.
- PR 3, publication and catalogue: book page, catalogue with search and categories, prices written as R500 (#792). Open as a draft.
- PR 4, support chooser: /champion, /donate and the membership pages, (#794). Open as a draft.
- Home page: three ways to give support, the newest books, the compact chooser (#796). Open as a draft.
- Basket: lines, quantity, summary, empty state (#798). Open as a draft. The box for adding a gift came with #806.
- Checkout: delivery method first, only the fields that method needs, review, receipt (#800). Open as a draft. "Deliver to" comes first, which is an agreed change from the mock-up. First and last name stay two fields.

- Recurring billing: memberships repeat through PayFast, 14 days of grace with emails, `/membership` to see and cancel them, the Wall of Champions choice in the checkout (#804). Open as a draft. Real subscription notifications from the PayFast sandbox still have to be tested: first payment, cancelling from the account, and if possible a renewal.

- Gifts as orders: a once-off PayFast gift is an order line without a product, and the basket offers to add one (#806). Open as a draft.

- The switch: `saho_store` is the default theme (#808), with care for the pages without a mock-up: account, orders, Wall of Champions, texts. Open as a draft. It must go live together with #804 and #806.
- Leftovers: slider, blog, wishlist, Font Awesome and US dollar are out of the shop's configuration (#810). Open as a draft.
- Gift amounts: Snapscan opens with the chosen amount, and PayPal is offered in US dollars without an amount (#814). Open as a draft.

**In progress**

- Nothing. Real subscription notifications and cancelling were tested with the PayFast sandbox on 2027-01-01. A renewal by PayFast itself is only tested with our own notifications.
- Before the release: the test on staging, and the passphrase in the live PayFast account and `settings.php`.

**Next**

- One release after the switch, after asking: the old theme, and the Composer packages of Commerce Wishlist and Font Awesome. A module's code must still be there when the deploy uninstalls it.
- After asking: Commerce Recurring, and Views Slideshow, which nothing uses.

**Open questions**

- Content to complete in the shop: some books have no cover, a few covers point to files that are missing, and ISBN, publisher, year and pages are empty almost everywhere.
- The mock-up footer links to a Delivery page. It does not exist yet, so the link is left out.
- The shop's contact form and site address in configuration are the placeholder `admin@example.com`.


- Books without a weight count as 0 g, so the weight limits of the delivery methods never apply to them. The weights need to be filled in on the books.

**Good to know**

- The checkout recognises the delivery methods by the start of their names (`Delivery::KINDS`). A renamed method counts as a courier and asks for the full address.
- Street, city and postal code are no longer required by the address field itself. The checkout requires them when the method needs them.
- The membership texts say that a payment renews and can be cancelled from the account. That is true only with recurring billing, so the switch to the new theme must go live together with it or after it.
- Memberships are `saho_membership` entities; staff see them at `/admin/commerce/memberships`. The daily check runs with cron, once a day. Messages of the level "critical" from `saho_payfast` need a person.
- PayFast takes repeated payments only with a passphrase in the account, and the same one in `settings.php`.
- PayFast refuses to cancel a subscription twice and then reports it as `CANCELLED`. The code counts that as cancelled.
- `/champion` on the main site leads to the shop. `/champion?give=once` leads to `/donate`.
- A gift goes in the normal basket (order item type `donation`), so it is paid together with whatever else is there. An order-wide coupon would also lower a gift.
- The old theme shows a gift without its name, so the switch to the new theme belongs in the same release.
- Remove one release after gifts as orders: `/donate/notify`, `/donate/thank-you`, `/donate/cancelled` and `PayfastCredentials`.
- PayPal takes no rand, and our PayPal button ignores an amount in its address (checked 2027-01-01). The mock-ups say "in your own currency"; the shop says US dollars, because that is the only currency the button shows. It does offer a monthly gift.
- The PayPal and Snapscan addresses are constants in `DonateForm`; `settings.php` can override them.
- Remove with the old theme: in `DonateController::page()`, the form and the pathways block, which the new theme does not use.

- The catalogue searches title and author through the index `products`. A change to its fields empties the index, so `scripts/deploy-shop.sh` fills it again after the import.
- The delivery prices on the book page are written in the template. They must follow the shipping methods.
- The large and quiet buttons follow the design system. The medium button of the main site did not change.
- The new theme becomes the default in the last pull request of the stack (#808), so the earlier ones do not change how the live shop looks.
- To see the new theme locally after a config import: `ddev drush --uri=https://shop.ddev.site config:set system.theme default saho_store -y`, then `cr`.
- When a theme is installed by a config import, Drupal disables its blocks and moves them to the first region in that same run. A second import repairs it. `scripts/deploy-shop.sh` already runs `drush deploy` twice; do not reduce that to one.
- `config:status` on the shop always lists about 12 objects, such as `user.role.shop_manager`. Their files have no `uuid` or another key order. That is not drift.
- `drush theme:install` copies the blocks of the default theme into the new theme. Install through a config import instead, which does not.

## Decided

- The membership checkout says "PayFast, in rand, by card."
- Yearly tiers include a book, so their checkout asks for a postal address. Delivery is not charged.
- After a missed payment a membership runs for 14 more days, with emails when it is missed, before the end and at the end.
- People who paid once before recurring billing keep the Champion role.
- Hotfix #802 against main is separate from this stack. Restack after it is merged.
- Champion memberships become really recurring, monthly and yearly, through PayFast.
- The word is Basket, everywhere: header, buttons, page title, emails.
- Container width is 1200 (`--container-standard`).
- Once-off gifts through PayFast become Commerce orders.
- The mock-ups are approved as they stand.
- Theme: a lean new shop theme that shares `saho` libraries and SDCs. Not a sub-theme.
- The one donate page lives on the shop.
- Tier benefits: only what the mock-ups state.
- Delivery: the five methods in `saho_shop_shipping`.
- Gateway sentences: as in the mock-ups.
- Leftovers to delete, last and after asking: slider, blog, wishlist, demo slides. Keep the `default` product and variation types until the Champion products have moved. USD only if no order uses it.

## What the mock-ups specify

Nine screens, each at 390 and 1280 wide, from one markup. Layout is intrinsic: flex wrap and auto-fit grids, no breakpoints. Build the theme the same way.

- **Chrome.** Lockup "SAHO Shop", a text link "Basket (n)", and a ruled strip with three links: Books, Become a Champion, Give once. No menu button. Footer on ink with four link groups; social links are words.
- **Home.** One sentence as H1, three doors, three new books, the compact chooser.
- **Catalogue.** Search field with category scopes, cards with cover, category, title, author and price. No button on the card.
- **Publication.** RecordHeader, then cover, price, one line on delivery, one line on payment and "Add to basket" inside the first 670 px on a 390 px phone. MetadataBlock for delivery and payment, and for publication details.
- **Support chooser.** One component, three states: monthly, yearly, once. First "How do you want to give?", then the amount, then "How do you want to pay?". Memberships show PayFast only, with one line pointing supporters abroad to a regular PayPal gift. Once shows PayFast, PayPal and Snapscan. The Snapscan QR appears once, and only when Snapscan is chosen.
- **Basket.** Lines, quantity, a compact "Add a gift to SAHO" that adds an order line, totals, Checkout.
- **Checkout, books.** Email, delivery method, then only the fields that method needs, payment statement, order summary. Guest checkout.
- **Checkout, membership or gift.** Email, Wall of Champions choice, payment statement. No delivery.

## New components for the design system

Each one as an SDC in `saho/components/commerce/` and as a card in the design system, so the main site can reuse it.

1. Support chooser (full and compact).
2. Price with add-to-basket.
3. Basket line with quantity control.
4. Checkout steps.
5. Option row: radio, title, one sentence, price. Used by the chooser and by delivery.
6. Amount buttons with a free amount field.
7. Form field: label, 48 px input, help line.

Gaps in existing components: no publication content type for RecordHeader, Badge and ArchiveCard; ArchiveCard has no cover slot at book proportions; Tag, Button at md and the SearchField scopes are below 44 px touch height.

## Order of pull requests

0. Spike. Done.
1. Tokens and fonts as one small `saho/tokens` library, used by both themes. The new theme makes no requests to other hosts.
2. Chrome: header, footer, Basket wording, footer Donate link made relative.
3. Publication and catalogue. Format prices as R500, hide empty detail rows.
4. Support chooser. One component replaces the tier grid, the pathways block and the hard-coded PayPal link and QR path in `page--front`. Prices from products only; remove the four 2 500 fallbacks. Decide how the main-site block gets prices, since it has no Commerce.
5. Checkout: a flow without delivery for memberships and gifts. Switch the shop to the new theme.
6. Payments, each its own pull request:
   - Recurring billing. The `champion` role must end when a subscription ends, and a guest buyer must still become a Champion.
   - Gifts as orders: an order type and flow without delivery, replacing the direct post in `DonateForm`.
7. Remove leftovers last, after moving the Champion products off the default types.

## Traps

- Repository config and live config have drifted before. Export shop config and compare before changing it.
- `commerce_recurring` is enabled but unused. Do not route orders through it again without a gateway that can store a payment method (see PR #350).
- Layout Builder overrides live in the database.
- PurgeCSS strips runtime classes from the main theme's bundle. Verify in a production build. `saho/css/tokens.css` and the component CSS are served as written.
- PurgeCSS also strips typefaces that are named only inside custom properties. Libre Caslon Display never reached production on the main site, so its large titles are set in Libre Caslon Text. The shop follows the mock-ups and loads the Display face itself.
- `saho/src/scss/abstracts/_design-tokens.scss` redefines some token names (font sizes, line heights, transitions) for the main site. A shared component that uses those can differ between the sites; prefer the `--fs-*`, `--lh-*` and `--t-*` names.

## House rules

`SAHO-XX: Clear description` commits, phpcs with the Drupal standard. Never touch payment credentials or `settings.php` secrets, never take PayFast out of live mode on production, and ask before changing products, prices, orders, subscriptions or roles. Verify every pull request on both sites in DDEV, at phone and desktop width, with a production build.
