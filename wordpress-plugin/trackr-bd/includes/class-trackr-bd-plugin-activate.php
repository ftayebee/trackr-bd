<?php
/**
 * Fired during plugin activation.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin activation.
 */
class Trackr_BD_Plugin_Activate {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		// An older version ran here before: its settings, on or off, are the admin's. Add nothing to them.
		if ( false !== get_option( TRACKR_BD_FIELD_VERSION ) ) {
			return;
		}

		// add_option() writes only when the option doesn't exist yet, so a value the admin saved survives
		// reactivation. The event-name suffix stays off: Trackr's guide sets up triggers on the plain GA4 names.
		add_option( TRACKR_BD_FIELD_PLACEMENT, TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE );

		// Contact Form 7 leads: the event, form name and event ID, no personal data.
		add_option( TRACKR_BD_FIELD_DATA_LAYER_LEADS, TRACKR_BD_FIELD_VALUE_YES );

		// A site without a shop has no orders to send, and collecting its visitors' details is for the owner to choose.
		if ( ! Trackr_BD_Helpers::has_woocommerce() ) {
			return;
		}

		// What the setup guide promises shops out of the box: ecommerce events with the shopper's data for matching, and
		// purchases and refunds sent from the server. Webhooks send nothing until a server URL is set.
		add_option( TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE, TRACKR_BD_FIELD_VALUE_YES );
		add_option( TRACKR_BD_FIELD_DATA_LAYER_USER_DATA, TRACKR_BD_FIELD_VALUE_YES );
		add_option( TRACKR_BD_FIELD_WEBHOOKS_ENABLE, TRACKR_BD_FIELD_VALUE_YES );
		add_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE, TRACKR_BD_FIELD_VALUE_YES );
		add_option( TRACKR_BD_FIELD_WEBHOOKS_REFUND, TRACKR_BD_FIELD_VALUE_YES );
	}
}
