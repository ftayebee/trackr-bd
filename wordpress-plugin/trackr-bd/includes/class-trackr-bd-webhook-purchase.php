<?php
/**
 * Webhook Purchase.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the shopper places an order (classic or block checkout). Saves the shopper's tracking cookies on the
 * order for webhooks sent later, then sends the purchase webhook unless Purchase waits for confirmation.
 */
class Trackr_BD_Webhook_Purchase {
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

		// Both fire once, when an order is placed: draft orders the block checkout creates on page load do not.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'order_placed' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'order_placed' ), 10, 1 );
	}

	/**
	 * An order was placed.
	 *
	 * @param  int|WC_Order $order_or_id Order or order ID (the classic hook passes the ID first).
	 * @param  mixed        $posted_data Unused.
	 * @param  WC_Order     $order       Order, from the classic hook.
	 * @return void
	 */
	public function order_placed( $order_or_id, $posted_data = null, $order = null ) {
		if ( ! ( $order instanceof WC_Order ) ) {
			$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( $order_or_id );
		}

		if ( ! ( $order instanceof WC_Order ) ) {
			return;
		}

		$this->save_shopper_cookies( $order );

		if ( ! Trackr_BD_Helpers::is_enable_webhook() ) {
			return;
		}

		if ( TRACKR_BD_FIELD_VALUE_YES !== Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) ) {
			return;
		}

		// With "when the order is confirmed", the processing or completed webhook sends Purchase instead.
		if ( Trackr_BD_Helpers::is_purchase_on_confirmation() ) {
			return;
		}

		Trackr_BD_WC_Helpers::instance()->send_purchase_webhook_once( $order, 'purchase', 'trackr_bd_purchase_webhook_payload' );
	}

	/**
	 * Keep the shopper's tracking cookies on the order: a webhook sent later, when the shop confirms the order from
	 * wp-admin, would otherwise carry the admin's cookies or none.
	 *
	 * @param  WC_Order $order Order.
	 * @return void
	 */
	private function save_shopper_cookies( $order ) {
		$cookies = Trackr_BD_Helpers::get_request_cookies();
		if ( empty( $cookies ) || $order->meta_exists( TRACKR_BD_ORDER_META_COOKIES ) ) {
			return;
		}

		$order->update_meta_data( TRACKR_BD_ORDER_META_COOKIES, $cookies );
		$order->save_meta_data();
	}
}
