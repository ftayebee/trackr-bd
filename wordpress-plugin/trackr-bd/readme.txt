=== Trackr BD – Server-side Tracking ===
Contributors: hivelabsbd
Tags: google tag manager, server-side tracking, woocommerce, conversions api, datalayer
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Server-side Google Tag Manager for WordPress and WooCommerce, run by Trackr BD.

== Description ==

Trackr BD hosts your server-side Google Tag Manager container on your own tracking subdomain. This plugin connects
your WordPress or WooCommerce shop to it:

* Loads GTM from your tracking subdomain (https://data.yoursite.com/gtm.js), so it is first-party and survives
  most ad blockers. If your server container has a Tag serving path, GTM loads from that path instead. Without a
  server URL it loads from Google as usual.
* Pushes the WooCommerce ecommerce events to the dataLayer: view_item_list, select_item, view_item,
  add_to_cart, remove_from_cart, view_cart, begin_checkout, purchase and sign_up, with user data if you turn it on.
* Gives every ecommerce event an event_id, so the browser and server copies of an event are counted once by Meta.
* Pushes generate_lead when a Contact Form 7 message is sent, with the form's name. Errors and spam are not counted,
  and you choose which forms count.
* Lets you rename the events to match the triggers your GTM container already has.
* Writes phone numbers with their country code, as Meta and Google expect: Bangladesh, the US, Canada, the UK, India
  and more, by the country of the customer's address.
* Sends orders and refunds from your server to your server container (received by the Trackr Webhook Client), so
  a purchase is tracked even when the browser never fires it. Cash-on-delivery shops can send Purchase only once
  the order is confirmed.
* Connects to Trackr BD with your container API key and fills in your server URL.
* Works alongside the GTM4WP plugin.

Setup guide: https://trackr.bd/docs

== Installation ==

1. Download trackr-bd.zip from https://trackr.bd. In WordPress, go to Plugins, Add New, Upload Plugin, choose the zip, install it and activate it.
2. Open Settings, Trackr BD. Paste your container API key and click Connect.
3. Enter your GTM web container ID (GTM-XXXXXXX) and save.

== Frequently Asked Questions ==

= Do I need a Trackr BD account? =

To load GTM from your own subdomain and receive webhooks, yes: Trackr BD runs the server container. The dataLayer
events work with any Google Tag Manager setup.

= Where do I find the API key? =

On your container page in Trackr BD. It is shown once when the container is created; you can make a new one there.

= Does it work with Contact Form 7? =

Yes, with or without WooCommerce. Turn on "Track Contact Form 7 leads" under Settings, Trackr BD, Data Layer (new
installs have it on). In GTM, trigger your lead tag on the custom event generate_lead, or enter your own name, such as
Lead, under Event names. form_name tells your forms apart. To count only some forms, select them there.

= My GTM container already tracks Contact Form 7 =

Use one of the two, or each lead is counted twice. Remove the GTM tag that listens for wpcf7mailsent, and any Form
Submission trigger on the same form (it also fires when the message fails), and trigger your lead tag on the plugin's
event. If another script pushes an event with the same name, the plugin leaves its own out. It can't see a listener
that uses another name or calls the Meta pixel directly.

For Meta to count the browser and server copies once, set Event ID to the data layer variable event_id in the Meta
pixel tag, and send event_id as an event parameter of the GA4 tag that feeds your server container.

= Which event names do I use in GTM? =

Create a Custom Event trigger with the name exactly as it is pushed. By default that is the GA4 name:

* view_item_list: a product category page
* select_item: a click on Add to cart in a product list
* view_item: a product page, and again for each variation the shopper picks
* add_to_cart, remove_from_cart, view_cart, begin_checkout, purchase
* sign_up: a new customer account
* generate_lead: a sent Contact Form 7 message

"Decorate dataLayer event name" adds _trackr to each: view_item_trackr. A name you enter under Event names is pushed
exactly as typed, without _trackr. The plugin sends no page_view: use GTM's Page View trigger. Picking a variation
sends view_item, never a page view.

= GTM does not load, or gtm.js returns HTTP 400 =

Your server container's Google Tag Manager: Web Container client probably has a Tag serving path. Copy it into
"Tag serving path" under Settings, Trackr BD, General. The plugin checks the URL when you save. If the client has no
path, check that your GTM ID is one of its allowed container IDs.

= Does the plugin collect customer data by default? =

On a site without WooCommerce, no: only the lead event, without the visitor's email or phone. When you first activate it
on a WooCommerce shop, user data and the purchase and refund webhooks are on. You can turn each off under Data Layer and
Webhooks. If you add WooCommerce later, turn them on there. Updating never changes your settings.

= My product IDs don't match my catalog =

Under Settings, Trackr BD, Data Layer, open "Advanced Data Layer settings" and build item_id the way your product feed
does: product ID or SKU, with a prefix if the feed adds one. Until the shopper picks a variation, a variable product
is sent with its own ID, which feeds list as item_group_id.

== External services ==

This plugin connects to the following services. It sends nothing until you configure it.

= Trackr BD API (api.trackr.bd) =

Used to connect the plugin to your Trackr BD container. When you paste your container API key and click Connect, the
plugin sends the key to https://api.trackr.bd and receives your container's name, status and server URL, which fill
in the settings. Nothing else is sent, and only when you click Connect.

Trackr BD is run by HiveLabs BD. Terms of service: https://trackr.bd/terms. Privacy policy: https://trackr.bd/privacy.

= Your server-side Google Tag Manager container =

If you turn on webhooks, the plugin sends order data (order ID, items, totals, currency, the customer's email, phone,
name and address, and the shop's tracking cookies) from your server to the server container URL you enter, when an
order is placed, confirmed, completed or refunded. That container is yours: usually hosted by Trackr BD on your own
tracking subdomain (see the Trackr BD terms and privacy policy above), or on any server-side GTM host you choose.

= Google Tag Manager =

The plugin adds the Google Tag Manager snippet for the container ID you enter, to every page of your site. The script
loads from your server container URL if you set one, otherwise from https://www.googletagmanager.com. What it then
collects depends on the tags you set up in Google Tag Manager. Google's terms: https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/.
Google's privacy policy: https://policies.google.com/privacy.

== Screenshots ==

1. General: connect with your container API key, then your GTM web container ID and the server URL GTM loads from.
2. Data Layer: WooCommerce ecommerce events and user data.
3. Webhooks: send orders and refunds from your server, and choose when Meta counts a Purchase.

== Changelog ==

= 1.1.1 =
* With Purchase set to "When the order is confirmed", confirmed orders now show in the Purchases chart of your Trackr dashboard.

= 1.1.0 =
* Contact Form 7: pushes generate_lead when a message is sent, with the form name and an event ID. Turn it on under Data Layer when updating.
* GTM loads from your server container's Tag serving path when it has one, and saving the settings checks that it answers. A container another snippet already loads is not loaded twice.
* Choose which Contact Form 7 forms count as a lead. A lead another script already pushed is not pushed again.
* New installs without WooCommerce no longer turn on customer data and order webhooks. Settings of existing installs don't change.
* Phone numbers get the country code of the customer's address (US, Canada, UK, India and others), not only Bangladesh. Invalid numbers are left out.
* Event names can be changed to match the triggers your GTM container already has.
* A product without the SKU or value chosen for item_id now uses its product ID instead of the prefix alone.

= 1.0.1 =
* Ready for WordPress.org: updates now come from WordPress.org, tested up to WordPress 7.2.
* The settings page escapes its help text and links.

= 1.0.0 =
* First release for Trackr BD: GTM from your own subdomain, event IDs for deduplication, Bangladeshi phone numbers as 880, Purchase at checkout or when the order is confirmed, order webhooks to your server container, connect with your container API key.

== Credits ==

Based on Stape Conversion Tracking by Stape, GPL-2.0+ (version 2.3.12, https://wordpress.org/plugins/gtm-server-side/).
Trackr BD changed the name, removed the parts that depend on the original vendor's hosted services, and added the features above. This
plugin is distributed under the same licence, GPL-2.0 or later; see LICENSE.txt.
