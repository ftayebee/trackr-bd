<?php
/**
 * Admin settings, tab: Webhooks.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings, tab: Webhooks.
 */
class Trackr_BD_Admin_Settings_Webhooks {
	const TAB = 'webhooks';

	/**
	 * Tab.
	 *
	 * @return void
	 */
	public static function tab() {
		add_settings_section(
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS,
			__( 'Webhooks', 'trackr-bd' ),
			null,
			TRACKR_BD_ADMIN_SLUG
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_ENABLE,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_ENABLE,
			__( 'Send webhooks to server GTM container', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_ENABLE ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_ENABLE ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_ENABLE ), 'yes', false ) . '
					value="yes">';
				echo '<br>';
				printf( __( 'Sends orders and refunds from your server straight to your server GTM container, so a purchase is tracked even when the browser never fires it. <a href="%s" target="_blank">How to set this up</a>', 'trackr-bd' ), 'https://trackr.bd/docs/point-gtm-to-domain' ); // phpcs:ignore
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting( TRACKR_BD_ADMIN_GROUP, TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL );
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL,
			__( 'Server GTM container URL', 'trackr-bd' ),
			function() {
				echo '<input
					type="text"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL ) . '"
					value="' . esc_attr( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL ) ) . '">';
				echo '<br>';
				esc_html_e( 'Your Trackr BD server URL, the same as on the General tab.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_PURCHASE,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_PURCHASE,
			__( 'Purchase webhook', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PURCHASE ), 'yes', false ) . '
					value="yes">';
					echo '<br>';
					echo __( 'Purchase event will be sent whenever a new order is created.', 'trackr-bd' ); // phpcs:ignore
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_PROCESSING,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_PROCESSING,
			__( 'Order paid webhook - processing', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_PROCESSING ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_PROCESSING ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_PROCESSING ), 'yes', false ) . '
					value="yes">';
					echo '<br>';
					printf( __( 'order_paid event will be sent whenever an order is paid (has "Processing" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).', 'trackr-bd' ), 'https://woocommerce.com/document/managing-orders/order-statuses/' ); // phpcs:ignore
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_COMPLETED,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_COMPLETED,
			__( 'Order paid webhook - completed', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_COMPLETED ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_COMPLETED ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_COMPLETED ), 'yes', false ) . '
					value="yes">';
					echo '<br>';
					printf( __( 'order_completed event will be sent whenever order status becomes completed (has "Completed" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).', 'trackr-bd' ), 'https://woocommerce.com/document/managing-orders/order-statuses/' ); // phpcs:ignore
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_REFUND,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEBHOOKS_REFUND,
			__( 'Refund webhook', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_REFUND ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEBHOOKS_REFUND ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEBHOOKS_REFUND ), 'yes', false ) . '
					value="yes">';
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);
	}
}
