<?php
/**
 * Webhook Purchase.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook Purchase.
 */
class Trackr_BD_Webhook_Purchase {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		add_action( 'woocommerce_new_order', array( $this, 'woocommerce_new_order' ), 10, 2 );
	}

	/**
	 * New order create.
	 *
	 * @param  int      $order_id Order id.
	 * @param  WC_Order $order Order id.
	 * @return void
	 */
	public function woocommerce_new_order( $order_id, $order ) {
		if ( ! Trackr_BD_Helpers::is_enable_webhook() ) {
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) ) {
			return;
		}

		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$request = array(
			'event'     => 'purchase',
			'cart_hash' => $order->get_cart_hash(),
			'ecommerce' => array(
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
			'user_data' => Trackr_BD_WC_Helpers::instance()->get_order_user_data( $order ),
		);

		$request['user_data']['new_customer'] = Trackr_BD_WC_Helpers::instance()->is_new_customer_order( $order ) ? 'true' : 'false';

		$request_cookies = Trackr_BD_Helpers::get_request_cookies();
		if ( ! empty( $request_cookies ) ) {
			$request['cookies'] = $request_cookies;

			if ( isset( $request_cookies['_dcid'] ) ) {
				$request['client_id'] = $request_cookies['_dcid'];
			}
		}

		/**
		 * Allows modification of purchase webhook payload.
		 *
		 * @param array  $request Webhook payload data.
		 * @param object $order   WC_Order instance.
		 */
		$request = apply_filters( 'trackr_bd_purchase_webhook_payload', $request, $order );

		Trackr_BD_Helpers::send_webhook_request( $request );
	}
}
