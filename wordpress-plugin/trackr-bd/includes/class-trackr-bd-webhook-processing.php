<?php
/**
 * Webhook Processing.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook Processing.
 */
class Trackr_BD_Webhook_Processing {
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

		add_action( 'woocommerce_order_status_processing', array( $this, 'woocommerce_order_status_processing' ) );
	}

	/**
	 * Order change status to processing.
	 *
	 * @param  int $order_id Order id.
	 * @return void
	 */
	public function woocommerce_order_status_processing( $order_id ) {
		if ( ! Trackr_BD_Helpers::is_enable_webhook() ) {
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PROCESSING ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$request = array(
			'event'     => 'order_paid',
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

		$request_cookies = Trackr_BD_Helpers::get_request_cookies();

		if ( ! empty( $request_cookies ) ) {
			$request['cookies'] = $request_cookies;

			if ( isset( $request_cookies['_dcid'] ) ) {
				$request['client_id'] = $request_cookies['_dcid'];
			}
		}

		/**
		 * Allows modification of processing order webhook payload.
		 *
		 * @param array  $request Webhook payload data.
		 * @param object $order   WC_Order instance.
		 */
		$request = apply_filters( 'trackr_bd_processing_webhook_payload', $request, $order );

		Trackr_BD_Helpers::send_webhook_request( $request );
	}
}
