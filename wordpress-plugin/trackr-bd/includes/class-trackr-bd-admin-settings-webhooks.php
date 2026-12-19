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
				echo wp_kses_post( sprintf(
					/* translators: %s: link to the setup guide. */
					__( 'Sends orders and refunds from your server straight to your server GTM container, so a purchase is tracked even when the browser never fires it. <a href="%s" target="_blank">How to set this up</a>', 'trackr-bd' ),
					esc_url( 'https://trackr.bd/docs/point-gtm-to-domain' )
				) );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL,
			array(
				'sanitize_callback' => function( $value ) {
					return rtrim( esc_url_raw( trim( (string) $value ), array( 'https' ) ), '/' );
				},
			)
		);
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
				esc_html_e( 'Leave empty to use the server URL from the General tab. Orders are sent to its /trackr/wp path, where the Trackr Webhook Client in your server container receives them.', 'trackr-bd' );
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
					esc_html_e( 'Purchase event will be sent whenever a new order is created.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_WEBHOOKS
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_PURCHASE_TIMING,
			array(
				'sanitize_callback' => function( $value ) {
					return TRACKR_BD_PURCHASE_TIMING_CONFIRMED === $value ? TRACKR_BD_PURCHASE_TIMING_CONFIRMED : TRACKR_BD_PURCHASE_TIMING_CHECKOUT;
				},
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_PURCHASE_TIMING,
			__( 'When should Meta count a Purchase?', 'trackr-bd' ),
			function() {
				$timing  = Trackr_BD_Helpers::purchase_timing();
				$choices = array(
					TRACKR_BD_PURCHASE_TIMING_CHECKOUT  => array(
						__( 'At checkout', 'trackr-bd' ),
						__( 'When the shopper places the order. The browser and the server both send Purchase with the same event ID.', 'trackr-bd' ),
					),
					TRACKR_BD_PURCHASE_TIMING_CONFIRMED => array(
						__( 'When the order is confirmed', 'trackr-bd' ),
						__( 'Only when you mark the order Processing or Completed, sent from the server once per order. Best for cash on delivery orders you confirm by phone: fake and cancelled orders are never counted. WooCommerce marks cash on delivery orders Processing by itself at checkout; that does not count, so for them Purchase is sent when you mark the order Completed (or Processing again after On hold).', 'trackr-bd' ),
					),
				);
				echo '<fieldset>';
				foreach ( $choices as $value => $text ) {
					echo '<label style="display:block;margin-bottom:8px"><input
						type="radio"
						name="' . esc_attr( TRACKR_BD_FIELD_PURCHASE_TIMING ) . '"
						' . checked( $timing, $value, false ) . '
						value="' . esc_attr( $value ) . '"> <strong>' . esc_html( $text[0] ) . '</strong><br><span class="description">' . esc_html( $text[1] ) . '</span></label>';
				}
				echo '<span class="description">' . esc_html__( 'Refunds are always sent when the Refund webhook is on.', 'trackr-bd' ) . '</span>';
				echo '</fieldset>';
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
					echo wp_kses_post( sprintf(
						/* translators: %s: link to WooCommerce's order status documentation. */
						__( 'order_paid event will be sent whenever an order is paid (has "Processing" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).', 'trackr-bd' ),
						esc_url( 'https://woocommerce.com/document/managing-orders/order-statuses/' )
					) );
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
					echo wp_kses_post( sprintf(
						/* translators: %s: link to WooCommerce's order status documentation. */
						__( 'order_completed event will be sent whenever order status becomes completed (has "Completed" status as per <a href="%s" target="_blank">Woocommerce documentation</a>).', 'trackr-bd' ),
						esc_url( 'https://woocommerce.com/document/managing-orders/order-statuses/' )
					) );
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
