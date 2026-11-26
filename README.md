# Adult-based pricing for Ova BRW bookings

A small WordPress plugin I wrote for a client's booking site. The site is a riad (guesthouse) that takes room bookings through WooCommerce and the Ova BRW booking plugin, and the client needed two nightly rates for the same room: one for up to 4 adults, a higher one above that.

Ova BRW has no setting for this, so the plugin adds it.

![Room page with the pricing note under the price](docs/product-page.jpg)

The booking form on the live site, changing the number of guests:

![Booking flow](docs/booking.gif)

## What it does

- Adds two price fields to the room product page in the admin: rate for 1 to 4 adults, and rate for more than 4.
- When a booking is in the cart, applies the rate that matches the number of adults entered in the booking form.
- Always shows the base rate on the product page and in listings, with a note under the price about the higher rate.
- Keeps a single booking of the same room in the cart. Booking it again replaces the previous one.
- Only touches Ova BRW rental products (type `ovabrw_car_rental`, the type the booking plugin uses for every rental, rooms included). Other products are left alone.

If a product has no rates saved, it falls back to 485 and 550, the client's values. They are constants at the top of the file, along with the adult limit.

## Install

1. Copy `ovabrw-adult-pricing.php` into `wp-content/plugins/ovabrw-adult-pricing/`.
2. Activate it from the Plugins screen. WooCommerce and Ova BRW must be active.
3. Open a room product, go to the General tab, and fill in the two rates.

The interface text is in French, like the client's site.

## How the price is applied, and its limit

The plugin swaps the product's stored price for the matching rate just before the cart totals are calculated, and restores the original price when the cart is emptied, when the product page is viewed, and after checkout.

It works for a site with few simultaneous bookings, which was the case here. The weak point is that the price is written to the product itself, not to the visitor's cart: if two visitors book the same room at the same moment with different numbers of adults, one of them can see the other's rate until the next recalculation.

The better design is to set the rate on the cart line only (`$cart_item['data']->set_price()`), or to filter the price at runtime, so nothing is written to the database. I have not made that change here because it has to be tested against the booking plugin's own total calculation on a staging copy of the site.

## Changes in 3.1

- Restoring prices now only loads the products whose price was replaced, not the whole catalogue.
- The note under the price reads the rate from the product instead of a fixed number.
- The currency symbol in the admin labels comes from the store settings.
- Saved rates are cleaned with `wc_format_decimal`.
