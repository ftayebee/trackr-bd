<?php
/**
 * Assets for admin.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Assets for admin.
 */
class Trackr_BD_Frontend_Assets {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_WC_Helpers::instance()->is_enable_ecommerce() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'wp_enqueue_scripts' ) );
	}

	/**
	 * Enqueue scripts
	 *
	 * @return void
	 */
	public function wp_enqueue_scripts() {
		wp_enqueue_script( 'trackr-bd', TRACKR_BD_URL . 'assets/js/javascript.js', array( 'jquery' ), trackr_bd_version(), true );

		$scripts = array(
			'ajax'                         => admin_url( 'admin-ajax.php' ),
			'security'                     => wp_create_nonce( TRACKR_BD_AJAX_SECURITY ),
			'currency'                     => esc_attr( get_woocommerce_currency() ),
			'is_custom_event_name'         => Trackr_BD_Helpers::get_data_layer_custom_event_name(),
			'event_names'                  => (object) Trackr_BD_Helpers::get_event_name_overrides(),
			'DATA_LAYER_CUSTOM_EVENT_NAME' => TRACKR_BD_DATA_LAYER_CUSTOM_EVENT_NAME,
		);

		if ( Trackr_BD_WC_Helpers::instance()->is_enable_user_data() ) {
			$scripts['user_data'] = Trackr_BD_WC_Helpers::instance()->get_data_layer_user_data();
		}

		wp_localize_script( 'trackr-bd', 'varTrackrBd', $scripts );
	}
}
