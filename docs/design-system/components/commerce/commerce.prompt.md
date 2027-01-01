**Shop components**. The code is in `webroot/themes/custom/saho/components/commerce/`; both sites can use it.

- **Book card** (`saho:saho-book-card`): a book in a list. The whole card is the link, so it has no button. Props: `href`, `title`, `category`, `subtitle`, `author`, `price`, `heading` (`h2` or `h3`). Slot: `cover`. Without a cover it shows an empty plate.
- **Buy box** (`saho:saho-buy-box`): cover, price, one line on delivery, one line on payment, and the form. Everything up to the button must fit the first 670 px of a 390 px phone. Props: `label`, `price`, `notes`. Slots: `cover`, `form`, `more`.
- **Option row** (`saho:saho-option-row`): one choice in a list, with a radio button, a title, one sentence and a price. The whole row can be clicked, and rows stand in a fieldset. Props: `title`, `note`, `price`. Slot: `input`.
- **Support chooser** (`saho:saho-support-chooser`): how to give, how much, how to pay, in one panel. Parts that do not fit the choice are hidden with CSS. Prices always come from the products. Props: `monthly_price`, `paypal_url`, `snapscan_url`, `snapscan_qr`. The form `SupportForm` in `saho_commerce` fills the slots. With `compact`, only the first question and a button that leads to the full chooser; the home page uses it.
- **Basket line** (`saho:saho-basket-line`): one line of the basket. The script adds buttons for one fewer and one more and sends the form after a change; without it, the number field and an update button remain. Props: `title`, `href`, `note`, `price`. Slots: `cover`, `quantity`, `remove`. A line that is not a book has no cover.

Also new for the shop: `scope_links` on the search field for scopes that are pages, the `quiet` variant of the button, and the type `publication` on the record header.

Prices arrive formatted: R500, R59.95, R1,000.
