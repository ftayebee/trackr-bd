<?php
/**
 * Upgrade routines between plugin versions.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs once per version change. Nothing to migrate yet: add a step here when an option changes shape, and
 * record the version so the step runs once.
 */
class Trackr_BD_Plugin_Upgrade {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		$current = trackr_bd_version();

		if ( get_option( TRACKR_BD_FIELD_VERSION ) === $current ) {
			return;
		}

		update_option( TRACKR_BD_FIELD_VERSION, $current, false );
	}
}
