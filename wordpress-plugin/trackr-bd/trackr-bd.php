<?php
/**
 * Main plugin file.
 *
 * Based on Stape Conversion Tracking by Stape, GPL-2.0+ (version 2.3.12).
 *
 * @link              https://trackr.bd
 * @package           Trackr_BD
 *
 * @wordpress-plugin
 * Plugin Name:       Trackr BD – Server-side Tracking
 * Plugin URI:        https://trackr.bd/docs
 * Description:       Server-side Google Tag Manager for WooCommerce, run by Trackr BD: loads GTM from your own tracking subdomain, pushes ecommerce events with an event ID for deduplication, and sends orders and refunds to your server container.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Trackr BD
 * Author URI:        https://trackr.bd
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       trackr-bd
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap.
 */
require plugin_dir_path( __FILE__ ) . 'bootstrap.php';

register_activation_hook( __FILE__, array( Trackr_BD_Plugin_Activate::class, 'instance' ) );
register_deactivation_hook( __FILE__, array( Trackr_BD_Plugin_Deactivate::class, 'instance' ) );

add_action( 'init', array( Trackr_BD_Plugin_Upgrade::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_I18n::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_WC_Order::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_Webhook_Purchase::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_Webhook_Processing::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_Webhook_Completed::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_Webhook_Refund::class, 'instance' ) );
add_action( 'trackr_bd', array( Trackr_BD_Frontend_Ajax::class, 'instance' ) );
// Update checks also run from WP-Cron, outside wp-admin.
add_action( 'trackr_bd_admin', array( Trackr_BD_Admin_Settings::class, 'instance' ) );
add_action( 'trackr_bd_admin', array( Trackr_BD_Admin_Ajax::class, 'instance' ) );
add_action( 'trackr_bd_admin', array( Trackr_BD_Connect::class, 'instance' ) );
add_action( 'trackr_bd_admin', array( Trackr_BD_Admin_Assets::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Frontend_Assets::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Tracking_Code::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Tracking_Gtm4wp::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_Home::class, 'instance' ) );
// phpcs:ignore: Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.InlineComment.InvalidEndChar
// add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_Login::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_Register::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_ViewItem::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_ViewItemList::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_ViewCart::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_BeginCheckout::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_Purchase::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_AddToCart::class, 'instance' ) );
add_action( 'trackr_bd_frontend', array( Trackr_BD_Event_Lead::class, 'instance' ) );
