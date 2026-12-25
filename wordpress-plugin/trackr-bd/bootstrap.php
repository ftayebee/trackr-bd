<?php
/**
 * Bootstrap file.
 *
 * @package    Trackr_BD
 */

defined( 'ABSPATH' ) || exit;

// Definitions.
define( 'TRACKR_BD_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRACKR_BD_URL', plugin_dir_url( __FILE__ ) );

// Nonce action for the storefront's AJAX (printed for every visitor) and a separate one for wp-admin's.
define( 'TRACKR_BD_AJAX_SECURITY', 'trackr-bd-admin__xyz' );
define( 'TRACKR_BD_ADMIN_AJAX_SECURITY', 'trackr-bd-admin-ajax' );

define( 'TRACKR_BD_ADMIN_SLUG', 'trackr-bd-admin-settings' );

// Suffix added to event names when "Add a suffix to event names" is on (off by default).
define( 'TRACKR_BD_DATA_LAYER_CUSTOM_EVENT_NAME', '_trackr' );

define( 'TRACKR_BD_FIELD_VERSION', 'trackr_bd_version' );
define( 'TRACKR_BD_TRANSLATION_DOMAIN', 'trackr-bd' );

// Tab: General.
define( 'TRACKR_BD_FIELD_PLACEMENT', 'trackr_bd_placement' );
define( 'TRACKR_BD_FIELD_WEB_CONTAINER_ID', 'trackr_bd_web_container_id' );
define( 'TRACKR_BD_FIELD_WEB_CONTAINER_URL', 'trackr_bd_web_container_url' );
// Tag serving path of the server container's web container client; '' loads /gtm.js?id=.
define( 'TRACKR_BD_FIELD_GTM_SERVING_PATH', 'trackr_bd_gtm_serving_path' );
// Values for field `TRACKR_BD_FIELD_PLACEMENT`.
define( 'TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE', 'code' );
define( 'TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN', 'plugin' );
define( 'TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE', 'disable' );
define( 'TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT', 'gtm_consent' );

define( 'TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES', 'trackr_bd_gtm_exclude_roles' );
define( 'TRACKR_BD_FIELD_GTM_EXCLUDE_LIST_ROLES', 'trackr_bd_gtm_exclude_list_roles' );

// Tab: Data Layer.
define( 'TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE', 'trackr_bd_data_layer_ecommerce' );
define( 'TRACKR_BD_FIELD_DATA_LAYER_USER_DATA', 'trackr_bd_data_layer_user_data' );
define( 'TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME', 'trackr_bd_data_layer_custom_event_name' );
// generate_lead when a Contact Form 7 message is sent.
define( 'TRACKR_BD_FIELD_DATA_LAYER_LEADS', 'trackr_bd_data_layer_leads' );
// IDs of the forms that count as a lead; empty is every form.
define( 'TRACKR_BD_FIELD_DATA_LAYER_LEAD_FORMS', 'trackr_bd_data_layer_lead_forms' );
// Event names changed to match triggers a site already has: array( 'view_item' => 'ViewContent' ).
define( 'TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES', 'trackr_bd_data_layer_event_names' );
// Country of phone numbers that come without an address; '' is automatic.
define( 'TRACKR_BD_FIELD_PHONE_COUNTRY', 'trackr_bd_phone_country' );

// Tab: Webhooks.
define( 'TRACKR_BD_FIELD_WEBHOOKS_ENABLE', 'trackr_bd_webhooks_enable' );
define( 'TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL', 'trackr_bd_webhooks_container_url' );
define( 'TRACKR_BD_FIELD_WEBHOOKS_PURCHASE', 'trackr_bd_webhooks_purchase' );
define( 'TRACKR_BD_FIELD_WEBHOOKS_PROCESSING', 'trackr_bd_webhooks_processing' );
define( 'TRACKR_BD_FIELD_WEBHOOKS_COMPLETED', 'trackr_bd_webhooks_completed' );
define( 'TRACKR_BD_FIELD_WEBHOOKS_REFUND', 'trackr_bd_webhooks_refund' );
// When the browser and server count a Purchase: at checkout, or once the order is confirmed (processing/completed).
define( 'TRACKR_BD_FIELD_PURCHASE_TIMING', 'trackr_bd_purchase_timing' );
define( 'TRACKR_BD_PURCHASE_TIMING_CHECKOUT', 'checkout' );
define( 'TRACKR_BD_PURCHASE_TIMING_CONFIRMED', 'confirmed' );
// Order meta that marks an order whose purchase webhook has been sent (confirmed timing sends it once).
define( 'TRACKR_BD_ORDER_META_PURCHASE_SENT', '_trackr_bd_purchase_sent' );
// Path on the server container where the Trackr Webhook Client receives orders.
define( 'TRACKR_BD_WEBHOOK_PATH', '/trackr/wp' );
// Trackr BD's API, for "Connect with API key". A site may define it in wp-config.php to test against staging.
if ( ! defined( 'TRACKR_BD_API' ) ) {
	define( 'TRACKR_BD_API', 'https://api.trackr.bd' );
}
// The container API key (never autoloaded) and what the API said about its container.
define( 'TRACKR_BD_FIELD_API_KEY', 'trackr_bd_api_key' );
define( 'TRACKR_BD_FIELD_CONNECTED_CONTAINER', 'trackr_bd_connected_container' );
// Update feed cache left by 1.0.0, which updated from trackr.bd; the deactivate hook clears it.
define( 'TRACKR_BD_UPDATE_TRANSIENT', 'trackr_bd_update_check' );
// Order meta with the shopper's tracking cookies, saved at checkout for webhooks sent later.
define( 'TRACKR_BD_ORDER_META_COOKIES', '_trackr_bd_cookies' );

define( 'TRACKR_BD_FIELD_VALUE_YES', 'yes' );

// Settings.
define( 'TRACKR_BD_ADMIN_GROUP', 'trackr-bd-admin-group' );
define( 'TRACKR_BD_ADMIN_GROUP_GENERAL', 'trackr-bd-admin-group-general' );
define( 'TRACKR_BD_ADMIN_GROUP_DATA_LAYER', 'trackr-bd-admin-group-data-layer' );
define( 'TRACKR_BD_ADMIN_GROUP_WEBHOOKS', 'trackr-bd-admin-group-webhooks' );

// Tab: Data Layer — Advanced parameters.
define( 'TRACKR_BD_FIELD_ADV', 'trackr_bd_adv' );


// Autoload plugin classes.
spl_autoload_register(
	function ( $class ) {
		if ( 0 === strpos( $class, 'Trackr_BD' ) ) {
			$file_name = 'class-' . str_replace( '_', '-', strtolower( $class ) );
			include_once TRACKR_BD_PATH . 'includes' . DIRECTORY_SEPARATOR . $file_name . '.php';
		}
	}
);


// Create custom hooks.
add_action(
	'plugins_loaded',
	function () {
		do_action( 'trackr_bd' );
		if ( is_admin() ) {
			do_action( 'trackr_bd_admin' );
		} else {
			do_action( 'trackr_bd_frontend' );
		}
	},
	-1
);


/**
 * Return the plugin version from the main file header
 *
 * @return string
 */
function trackr_bd_version() {
	static $version;

	if ( null === $version ) {
		$plugin  = get_file_data(
			TRACKR_BD_PATH . 'trackr-bd.php',
			array(
				'version' => 'Version',
			),
			false
		);
		$version = $plugin['version'];
	}

	return $version;
}
