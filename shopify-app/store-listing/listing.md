# Shopify App Store listing: Trackr BD

Text for the app submission form in the Dev Dashboard (Distribution, then Manage listing). Each field is under
Shopify's length limit; `node store-listing/check.mjs` counts them again after an edit.

Shopify's rules this text follows: no numbers, statistics or guarantees, no "best" or "only", no prices
outside the pricing section, no reviews, no Shopify logo in images.

## Basics

| Field | Limit | Text |
| - | - | - |
| App name | 30 | Trackr BD: Server-Side GTM |
| App card subtitle | 62 | Keep your ad and analytics tracking complete with server GTM |
| App introduction | 100 | Send store events through your own server-side GTM. Fuller data can improve ad performance. |
| Primary language | | English |

The name in `shopify.app.toml` stays "Trackr BD"; Shopify asks only that the two names share their words.

## App details (500)

Trackr BD connects your store to a server-side Google Tag Manager container hosted on your own subdomain. It adds GA4-format e-commerce events to your storefront and checkout, and also sends purchases and refunds from Shopify's server, with the same event ID so ad platforms can match the two. For cash on delivery stores, a purchase can wait until the order is paid or fulfilled, so cancelled orders are not reported. You need a Trackr BD account and a server container to use the app.

## Features (80 each)

1. Storefront and checkout events in GA4 format, ready for Google Tag Manager
2. Purchases and refunds also sent from Shopify's server to your container
3. Count a cash on delivery purchase only once it is paid or fulfilled
4. Load Google Tag Manager from your own subdomain
5. One event ID on browser and server events, so platforms can match them

## Integrations (up to 6)

1. Google Tag Manager
2. Google Analytics
3. Meta Conversions API
4. TikTok Events API
5. Google Ads

## Pricing

- Primary billing method: **Free to install**
- Description of additional charges (the field for charges billed outside Shopify): A Trackr BD account with a server container is required. Trackr BD has a free plan. Larger plans are billed by Trackr BD, outside Shopify.
- Link for those charges and for pricing details: https://trackr.bd/pricing

## Discovery

- Category: the one for tracking pixels and marketing analytics. Shopify's form lists the exact names; pick the
  closest and tick only the features the app has (pixel and conversion tracking, server-side tracking).
- Search terms (5, one idea each): server side tracking · google tag manager · conversion api · ga4 · meta pixel
- Title tag: Trackr BD: Server-Side GTM for Shopify
- Meta description: Connect your Shopify store to a server-side Google Tag Manager container on your own subdomain. Storefront, checkout, purchase and refund events in GA4 format.

## Install requirements

- Sales channel: **Merchant must have the Online Store channel** (the app works through a theme app embed).
- Geography: no restriction.
- Languages the app's screens are in: English only.

## Links and support

| Field | Value |
| - | - |
| Developer website | https://trackr.bd |
| Privacy policy | https://trackr.bd/privacy |
| Terms of service | https://trackr.bd/terms |
| Tutorial / documentation | https://trackr.bd/docs |
| Support email | support@trackr.bd |

Before submitting, the privacy policy has to say what the app does with Shopify data: it reads orders and
customers to send purchase and refund events to the merchant's own container, and stores no customer personal
data itself.

## Images

| Image | Size | File | Alt text |
| - | - | - | - |
| App icon | 1200 × 1200 | `app-icon-1200.png` | (none) |
| Feature image | 1600 × 900 | `feature-1600x900.png` | Store events flowing from a Shopify store to a server container |
| Screenshot 1 | 1600 × 900 | `screenshot-1-general.png` | The General page: connect a container and choose how Google Tag Manager loads |
| Screenshot 2 | 1600 × 900 | `screenshot-2-data-layer.png` | Choosing which storefront events and customer details are sent |
| Screenshot 3 | 1600 × 900 | `screenshot-3-checkout-pixel.png` | The checkout pixel code with its setup steps |
| Screenshot 4 | 1600 × 900 | `screenshot-4-webhooks.png` | Webhook settings with the choice of when a purchase counts |
| Screenshot 5 | 1600 × 900 | `screenshot-5-theme-embed.png` | The Trackr BD app embed switched on in the theme editor |

The screenshots are the app's real screens from the development store, captured at their own size and placed
on a plain background, with no browser window. They show sample values (`GTM-ABC1234`, `data.example.com`),
not a real container.

## For Shopify's reviewers

### Testing instructions

1. Install the app on a development store. It opens on the General page.
2. Paste the container API key given below under "Test credentials" and press Connect. The page shows the
   connected container and its server URL.
3. Press "Switch it on in the theme editor", then Save in the theme editor. This turns on the Trackr BD app embed.
4. Open Data Layer, press "Copy code", then in Settings > Customer events add a custom pixel named Trackr BD,
   paste the code, save and press Connect.
5. Visit the storefront: open a collection and a product, add to cart, open the cart. Each step pushes an
   event to `window.dataLayer` (`view_item_list`, `view_item`, `add_to_cart`, `view_cart`).
6. Complete a checkout with the test payment gateway. `begin_checkout` and `purchase` are pushed by the
   pixel, and the purchase is also sent from Shopify's server to the container.
7. In the order, refund one item. A `refund` event is sent to the container.
8. Open Webhooks and choose "When the order is confirmed". Place a cash on delivery order: nothing is sent
   until the order is marked as paid or fulfilled.

### Test credentials

A container API key from a Trackr BD test account goes in the form's credentials box. It is not kept in this
file. The key has to stay valid after the app is published.

### Screencast outline (English, about three minutes)

1. Install from the listing and land on General.
2. Connect with the API key.
3. Turn on the app embed through the deep link.
4. Copy the checkout pixel code and add the custom pixel.
5. Show the events in the browser's data layer on a product page and in the cart.
6. Place a test order, then show the purchase arriving in the container's request log in Trackr BD.
7. Refund an item and show the refund arriving.
8. Show the "When the order is confirmed" setting with a cash on delivery order.
