**Shop components**. The code is in `webroot/themes/custom/saho/components/commerce/`; both sites can use it.

- **Book card** (`saho:saho-book-card`): a book in a list. The whole card is the link, so it has no button. Props: `href`, `title`, `category`, `subtitle`, `author`, `price`. Slot: `cover`. Without a cover it shows an empty plate.
- **Buy box** (`saho:saho-buy-box`): cover, price, one line on delivery, one line on payment, and the form. Everything up to the button must fit the first 670 px of a 390 px phone. Props: `label`, `price`, `notes`. Slots: `cover`, `form`, `more`.

Also new for the shop: `scope_links` on the search field for scopes that are pages, the `quiet` variant of the button, and the type `publication` on the record header.

Prices arrive formatted: R500, R59.95, R1,000.
