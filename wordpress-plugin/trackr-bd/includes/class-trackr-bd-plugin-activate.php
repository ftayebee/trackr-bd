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
		// add_option() writes only when the option doesn't exist yet, so a value the admin saved survives
		// reactivation. The event-name suffix stays off: Trackr's guide sets up triggers on the plain GA4 names.
		add_option( TRACKR_BD_FIELD_PLACEMENT, TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE );
	}
}
