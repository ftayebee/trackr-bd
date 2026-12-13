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
		if ( ! Trackr_BD_Helpers::has_woocommerce() ) {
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

		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		// "When the order is confirmed": the first of processing / completed sends Purchase (if Purchase is on).
		// WooCommerce's own move of a COD order to Processing at checkout is not a confirmation.
		if ( Trackr_BD_Helpers::is_purchase_on_confirmation() ) {
			if ( Trackr_BD_Helpers::is_automatic_cod_processing( $order ) ) {
				return;
			}
			if ( TRACKR_BD_FIELD_VALUE_YES === Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) ) {
				Trackr_BD_WC_Helpers::instance()->send_purchase_webhook_once( $order, 'purchase', 'trackr_bd_purchase_webhook_payload' );
			}
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PROCESSING ) ) {
			return;
		}

		// The Trackr Webhook Client counts order_paid as a purchase, so an order already sent is not sent again.
		Trackr_BD_WC_Helpers::instance()->send_purchase_webhook_once( $order, 'order_paid', 'trackr_bd_processing_webhook_payload' );
	}
}
