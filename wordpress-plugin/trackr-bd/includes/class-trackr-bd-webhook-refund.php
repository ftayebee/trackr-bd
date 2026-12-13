<?php
/**
 * Webhook Refund.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook Refund.
 */
class Trackr_BD_Webhook_Refund {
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

		add_action( 'woocommerce_order_refunded', array( $this, 'woocommerce_order_refunded' ), 10, 2 );
	}

	/**
	 * Create refund
	 *
	 * @param  int $order_id Order id.
	 * @param  int $refund_id Refunded id.
	 * @return void
	 */
	public function woocommerce_order_refunded( $order_id, $refund_id ) {
		if ( ! Trackr_BD_Helpers::is_enable_webhook() ) {
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_REFUND ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$request = array(
			'event'     => 'refund',
			'cart_hash' => $order->get_cart_hash(),
			'ecommerce' => array(
				'transaction_id' => esc_attr( Trackr_BD_Advanced_Params::instance()->resolve_transaction_id( $order ) ),
				'value'          => Trackr_BD_WC_Helpers::instance()->formatted_price( $order->get_total() ),
				'currency'       => esc_attr( $order->get_currency() ),
				'items'          => Trackr_BD_WC_Helpers::instance()->get_order_data_layer_items( $order->get_items() ),
			),
			'user_data' => Trackr_BD_WC_Helpers::instance()->get_order_user_data( $order ),
		);

		/**
		 * Allows modification of refund webhook payload.
		 *
		 * @param array  $request Webhook payload data.
		 * @param object $order   WC_Order instance.
		 */
		$request = apply_filters( 'trackr_bd_refund_webhook_payload', $request, $order );

		Trackr_BD_Helpers::send_webhook_request( $request );
	}
}
