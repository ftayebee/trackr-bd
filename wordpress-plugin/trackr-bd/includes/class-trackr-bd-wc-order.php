<?php
/**
 * WooCommerce order class.
 *
 * @since      2.0.0
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce order class.
 */
class Trackr_BD_WC_Order {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_Helpers::has_woocommerce() || ! Trackr_BD_Helpers::is_enable_data_layer_custom_event_name() ) {
			return;
		}

		add_action( 'woocommerce_checkout_create_order', array( $this, 'woocommerce_checkout_create_order' ) );
	}

	/**
	 * Hook: woocommerce_checkout_create_order.
	 *
	 * @param  WC_Order $order Order.
	 * @return void
	 */
	public function woocommerce_checkout_create_order( $order ) {
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		if ( WC()->session ) {

			$token = WC()->session->get( Trackr_BD_State_Helpers::CART_TOKEN_COOKIE );
			if ( ! empty( $token ) ) {

				$order->update_meta_data( Trackr_BD_State_Helpers::CART_TOKEN_COOKIE, $token );
				WC()->session->set( Trackr_BD_State_Helpers::CART_TOKEN_COOKIE, null );
			}
		}
	}
}
