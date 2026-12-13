<?php
/**
 * Data Layer Event: purchase.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data Layer Event: purchase.
 */
class Trackr_BD_Event_Purchase {
	use Trackr_BD_Singleton;

	/**
	 * Session transaction key.
	 *
	 * @var string
	 */
	const TRANSACTION_KEY = '_trackr_bd_order_id';

	/**
	 * Order sent key.
	 *
	 * @var string
	 */
	const TRANSACTION_SENT_KEY = '_trackr_bd_order_sent';

	/**
	 * Check order created or not.
	 *
	 * @var bool
	 */
	private $is_order_created = false;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_Helpers::has_woocommerce() || ! Trackr_BD_WC_Helpers::instance()->is_enable_ecommerce() ) {
			return;
		}

		// With "when the order is confirmed", only the server sends Purchase, once the shop confirms the order.
		if ( Trackr_BD_Helpers::is_purchase_on_confirmation() ) {
			return;
		}

		add_action( 'woocommerce_new_order', array( $this, 'woocommerce_new_order' ) );
		add_action( 'woocommerce_thankyou', array( $this, 'woocommerce_new_order' ) );
		add_action( 'wp_footer', array( $this, 'wp_footer' ) );
	}

	/**
	 * New order create.
	 *
	 * @param  int $order_id Order id.
	 * @return void
	 */
	public function woocommerce_new_order( $order_id ) {
		if ( $this->is_order_created ) {
			return;
		}
		$this->is_order_created = true;

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set(
				self::TRANSACTION_KEY,
				(int) $order_id
			);
		}
	}

	/**
	 * WP footer hook.
	 *
	 * @return void
	 */
	public function wp_footer() {
		$is_confirmation_page = is_wc_endpoint_url( 'order-received' ) || did_action( 'woocommerce_thankyou' );

		/**
		 * Filters whether the current request is the order confirmation page.
		 *
		 * The order received endpoint covers the classic thank you page and the block
		 * Order Confirmation template. The woocommerce_thankyou check covers custom
		 * thank you pages, such as the ones CartFlows, FunnelKit and Elementor build,
		 * which are not that endpoint but still fire the hook. Use this filter for a
		 * store whose confirmation page does neither.
		 *
		 * @since 2.3.9
		 *
		 * @param bool $is_confirmation_page Whether this is the order confirmation page.
		 */
		if ( ! (bool) apply_filters( 'trackr_bd_is_order_confirmation_page', $is_confirmation_page ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		$order_id = (int) WC()->session->get(
			self::TRANSACTION_KEY
		);

		if ( empty( $order_id ) ) {
			return;
		}

		WC()->session->__unset(
			self::TRANSACTION_KEY
		);

		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		if ( $order->has_status( array( 'failed', 'cancelled' ) ) ) {
			return;
		}

		if ( $order->meta_exists( self::TRANSACTION_SENT_KEY ) ) {
			return;
		}

		$data_layer = array(
			'event'          => Trackr_BD_Helpers::get_data_layer_event_name( 'purchase' ),
			'event_id'       => Trackr_BD_Helpers::event_id( 'purchase', $order->get_id() ),
			'ecomm_pagetype' => 'purchase',
			'ecommerce'      => array(
				'transaction_id'  => esc_attr( Trackr_BD_Advanced_Params::instance()->resolve_transaction_id( $order ) ),
				'affiliation'     => '',
				'value'           => Trackr_BD_WC_Helpers::instance()->formatted_price( $order->get_total() ),
				'tax'             => Trackr_BD_WC_Helpers::instance()->formatted_price( $order->get_total_tax() ),
				'shipping'        => Trackr_BD_WC_Helpers::instance()->formatted_price( $order->get_shipping_total() ),
				'currency'        => esc_attr( $order->get_currency() ),
				'coupon'          => esc_attr( join( ',', $order->get_coupon_codes() ) ),
				'discount_amount' => Trackr_BD_WC_Helpers::instance()->formatted_price( $order->get_discount_total() ),
				'items'           => Trackr_BD_WC_Helpers::instance()->get_order_data_layer_items( $order->get_items() ),
			),
		);

		if ( Trackr_BD_Helpers::is_enable_data_layer_custom_event_name() ) {
			$data_layer['cart_state'] = Trackr_BD_State_Helpers::instance()->get_order_data( $order );
		}

		if ( Trackr_BD_WC_Helpers::instance()->is_enable_user_data() ) {
			$data_layer['user_data']                 = Trackr_BD_WC_Helpers::instance()->get_order_user_data( $order );
			$data_layer['user_data']['new_customer'] = Trackr_BD_WC_Helpers::instance()->is_new_customer_order( $order ) ? 'true' : 'false';
		}
		Trackr_BD_Helpers::print_data_layer_event( $data_layer );

		$order->update_meta_data( self::TRANSACTION_SENT_KEY, wp_date( 'Y-m-d H:i:s' ) );
		$order->save_meta_data();
	}
}
