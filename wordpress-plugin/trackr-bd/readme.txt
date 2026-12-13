=== Trackr BD – Server-side Tracking ===
Contributors: trackrbd
Tags: google tag manager, server-side tracking, woocommerce, conversions api, datalayer
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Server-side Google Tag Manager for WordPress and WooCommerce, run by Trackr BD.

== Description ==

Trackr BD hosts your server-side Google Tag Manager container on your own tracking subdomain. This plugin connects
your WordPress or WooCommerce shop to it:

* Loads GTM from your tracking subdomain (https://data.yoursite.com/gtm.js), so it is first-party and survives
  most ad blockers. Without a server URL it loads from Google as usual.
* Pushes the WooCommerce ecommerce events to the dataLayer: view_item_list, view_item, add_to_cart, view_cart,
  begin_checkout, purchase, login and sign_up, with user data if you turn it on.
* Gives every ecommerce event an event_id, so the browser and server copies of an event are counted once by Meta.
* Writes Bangladeshi phone numbers in the 880 format Meta and Google expect.
* Sends orders and refunds from your server to your server container (received by the Trackr Webhook Client), so
  a purchase is tracked even when the browser never fires it. Cash-on-delivery shops can send Purchase only once
  the order is confirmed.
* Connects to Trackr BD with your container API key and fills in your server URL.
* Works alongside the GTM4WP plugin.

Setup guide: https://trackr.bd/docs

== Installation ==

1. In WordPress, go to Plugins, Add New, Upload Plugin, and upload trackr-bd.zip. Activate it.
2. Open Settings, Trackr BD. Paste your container API key and click Connect.
3. Enter your GTM web container ID (GTM-XXXXXXX) and save.

== Frequently Asked Questions ==

= Do I need a Trackr BD account? =

To load GTM from your own subdomain and receive webhooks, yes: Trackr BD runs the server container. The dataLayer
events work with any Google Tag Manager setup.

= Where do I find the API key? =

On your container page in Trackr BD. It is shown once when the container is created; you can make a new one there.

== Changelog ==

= 1.0.0 =
* First release for Trackr BD: GTM from your own subdomain, event IDs for deduplication, Bangladeshi phone numbers as 880, Purchase at checkout or when the order is confirmed, order webhooks to your server container, connect with your container API key.

== Credits ==

Based on Stape Conversion Tracking by Stape, GPL-2.0+ (version 2.3.12, https://wordpress.org/plugins/gtm-server-side/).
Trackr BD changed the name, removed the parts that depend on the original vendor's hosted services, and added the features above. This
plugin is distributed under the same licence, GPL-2.0 or later; see LICENSE.txt.
