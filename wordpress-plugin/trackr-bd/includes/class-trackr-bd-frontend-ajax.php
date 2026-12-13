<?php
/**
 * Ajax for frontend.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ajax for frontend.
 */
class Trackr_BD_Frontend_Ajax {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( Trackr_BD_Helpers::has_woocommerce() && Trackr_BD_Helpers::is_enable_data_layer_custom_event_name() ) {
			add_action( 'wp_ajax_trackr_bd_state_cart_data', array( $this, 'state_cart_data' ) );
			add_action( 'wp_ajax_nopriv_trackr_bd_state_cart_data', array( $this, 'state_cart_data' ) );
		}
	}

	/**
	 * Ajax for cart data.
	 *
	 * @return void
	 */
	public function state_cart_data() {
		check_ajax_referer( TRACKR_BD_AJAX_SECURITY, 'security' );

		if ( function_exists( 'WC' ) && ! WC()->cart ) {
			wp_send_json_error();
		}
		$cart = WC()->cart;
		$data = Trackr_BD_State_Helpers::instance()->get_cart_data( $cart );

		wp_send_json_success( $data );
	}
}
