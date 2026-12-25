# WordPress plugin: events, triggers and IDs

What the Trackr BD plugin (1.1.0) pushes to the dataLayer, and how to set up GTM for it. `wordpress-plugin/tests/browser.mjs` checks `view_item_list`, `view_item`, `add_to_cart`, `view_cart`, `begin_checkout` and `generate_lead` in a real browser. `select_item`, `remove_from_cart`, `sign_up` and the browser's `purchase` are not covered there; `tests/smoke.sh` checks the purchase webhook.

## Event names

Use a Custom Event trigger with the name exactly as pushed; names are case-sensitive.

| When | Default (GA4) name | With "Decorate dataLayer event name" | Meta event it usually feeds |
|---|---|---|---|
| Product category page | `view_item_list` | `view_item_list_trackr` | – |
| Add to cart clicked in a product list | `select_item` | `select_item_trackr` | – |
| Product page, and each variation picked | `view_item` | `view_item_trackr` | ViewContent |
| Added to cart | `add_to_cart` | `add_to_cart_trackr` | AddToCart |
| Removed from cart | `remove_from_cart` | `remove_from_cart_trackr` | – |
| Cart page | `view_cart` | `view_cart_trackr` | – |
| Checkout page | `begin_checkout` | `begin_checkout_trackr` | InitiateCheckout |
| Order placed (not with "when the order is confirmed") | `purchase` | `purchase_trackr` | Purchase |
| New customer account | `sign_up` | `sign_up_trackr` | CompleteRegistration |
| Contact Form 7 message sent | `generate_lead` | `generate_lead_trackr` | Lead |

- A name entered under **Event names** replaces the default and is pushed as typed, never with `_trackr`.
- The order webhooks to the server container keep the plain names (`purchase`, `refund`, …) whatever these settings say.
- The plugin pushes no page view. Use GTM's Page View trigger. Picking a variation pushes `view_item` only.

## Item IDs and the catalog

`item_id` is the WooCommerce ID by default: the product's own ID, or the variation's ID once one is chosen. Compared with a Facebook feed from CTX Feed (`id` mapped to Product ID), simple products and variations match.

On first view of a variable product nothing is chosen yet, so `item_id` is the parent's ID. The feed has it as `item_group_id`, not as `id`. For that first event use `content_type: product_group` in the Meta tag, or leave it out of catalog matching.

If the feed uses SKUs or a prefix, set the same under Data Layer → Advanced Data Layer settings → `item_id`.

## Contact Form 7 leads

- The event is pushed on `wpcf7mailsent` only: not for a validation error, spam or a failed email.
- **Forms that count as a lead** limits it to chosen forms; none selected means all.
- Use one listener. Remove GTM tags that listen for `wpcf7mailsent` and Form Submission triggers on the same form. If another script pushes the *same* event name for a submission, the plugin leaves its own out and says so in the console. It can't detect a listener that uses another name, or one that calls the pixel directly.
- `event_id` is made once per submission. For Meta deduplication, use it as the pixel tag's Event ID and as the `event_id` parameter of the GA4 tag that feeds the server container.

## GTM loader

| Server container's web container client | Setting "Tag serving path" | URL requested |
|---|---|---|
| No Tag serving path | empty | `<server URL>/gtm.js?id=GTM-XXXXXXX` |
| Tag serving path `/abc123` | `/abc123` | `<server URL>/abc123/` |

Do not add the serving path to `server_container_url`. Saving the General tab requests the URL once and warns when it doesn't return the container.

## Defaults

| Setting | New install, no WooCommerce | New install on a WooCommerce shop | Update from an older version |
|---|---|---|---|
| Contact Form 7 leads | on | on | unchanged (off until turned on) |
| Ecommerce events | off | on | unchanged |
| User data | off | on | unchanged |
| Purchase and refund webhooks | off | on | unchanged |

If WooCommerce is added after the plugin, turn these on under Data Layer and Webhooks.
