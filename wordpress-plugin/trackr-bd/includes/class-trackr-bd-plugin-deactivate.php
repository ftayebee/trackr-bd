<?php
/**
 * Fired during plugin deactivation.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin deactivation. Settings are kept, so reactivating restores the same setup; the cached update check is
 * dropped so the next activation asks Trackr again.
 */
class Trackr_BD_Plugin_Deactivate {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		delete_transient( TRACKR_BD_UPDATE_TRANSIENT );
	}
}
