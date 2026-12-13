<?php
/**
 * Webhook Completed.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook Completed.
 */
class Trackr_BD_Webhook_Completed {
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

		add_action( 'woocommerce_order_status_completed', array( $this, 'woocommerce_order_status_completed' ) );
	}

	/**
	 * Order change status to completed.
	 *
	 * @param  int $order_id Order id.
	 * @return void
	 */
	public function woocommerce_order_status_completed( $order_id ) {
		if ( ! Trackr_BD_Helpers::is_enable_webhook() ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		// "When the order is confirmed": the first of processing / completed sends Purchase (if Purchase is on).
		if ( Trackr_BD_Helpers::is_purchase_on_confirmation() ) {
			if ( TRACKR_BD_FIELD_VALUE_YES === Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) ) {
				Trackr_BD_WC_Helpers::instance()->send_purchase_webhook_once( $order, 'purchase', 'trackr_bd_purchase_webhook_payload' );
			}
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_COMPLETED ) ) {
			return;
		}

		// The Trackr Webhook Client counts order_completed as a purchase, so an order already sent is not sent again.
		Trackr_BD_WC_Helpers::instance()->send_purchase_webhook_once( $order, 'order_completed', 'trackr_bd_completed_webhook_payload' );
	}
}
