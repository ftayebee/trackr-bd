<?php
/**
 * Data Layer Event: begin_checkout.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data Layer Event: begin_checkout.
 */
class Trackr_BD_Event_BeginCheckout {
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

		add_action( 'wp_footer', array( $this, 'wp_footer' ) );
	}

	/**
	 * WP footer hook.
	 *
	 * @return void
	 */
	public function wp_footer() {
		if ( ! is_checkout() ) {
			return;
		}

		$cart = WC()->cart->get_cart();
		if ( empty( $cart ) ) {
			return;
		}

		$data_layer = array(
			'event'          => Trackr_BD_Helpers::get_data_layer_event_name( 'begin_checkout' ),
			'ecomm_pagetype' => 'basket',
			'ecommerce'      => array(
				'currency' => esc_attr( get_woocommerce_currency() ),
				'value'    => Trackr_BD_WC_Helpers::instance()->formatted_price(
					Trackr_BD_WC_Helpers::instance()->get_cart_total()
				),
				'items'    => Trackr_BD_WC_Helpers::instance()->get_cart_data_layer_items( $cart ),
			),
		);

		if ( Trackr_BD_Helpers::is_enable_data_layer_custom_event_name() ) {
			$data_layer['cart_state'] = Trackr_BD_State_Helpers::instance()->get_cart_data( WC()->cart );
		}

		if ( Trackr_BD_WC_Helpers::instance()->is_enable_user_data() ) {
			$data_layer['user_data'] = Trackr_BD_WC_Helpers::instance()->get_data_layer_user_data();
		}
		Trackr_BD_Helpers::print_data_layer_event( $data_layer );
	}
}
