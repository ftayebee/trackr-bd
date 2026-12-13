<?php
/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Define the internationalization functionality.
 */
class Trackr_BD_I18n {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		load_plugin_textdomain(
			'trackr-bd',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);
	}
}
