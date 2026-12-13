<?php
/**
 * Admin settings, tab: Data Layer.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings, tab: Data Layer.
 */
class Trackr_BD_Admin_Settings_Data_Layer {
	/**
	 * Tab.
	 *
	 * @return void
	 */
	public static function tab() {
		add_settings_section(
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER,
			__( 'Data Layer', 'trackr-bd' ),
			null,
			TRACKR_BD_ADMIN_SLUG
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE,
			__( 'Add ecommerce Data Layer events', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE ), 'yes', false ) . '
					value="yes">';
				echo '<br>';
				esc_html_e( 'This option only works with Woocommerce shops. Adds basic events and their data: Login, SignUp, ViewItem, AddToCart, BeginCheckout, Purchase.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_USER_DATA,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_DATA_LAYER_USER_DATA,
			__( 'Add user data to Data Layer events', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_USER_DATA ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_USER_DATA ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_DATA_LAYER_USER_DATA ), 'yes', false ) . '
					value="yes">';
				echo '<br>';
				esc_html_e( 'All events for authorised users will have their personal details (name, surname, email, etc.) available. Their billing details will be available on the purchase event.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME,
			__( 'Decorate dataLayer event name', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME ), TRACKR_BD_FIELD_VALUE_YES, false ) . '
					value="yes">';
					echo '<br>';
					esc_html_e( 'We will append \'_trackr\' to event names in your dataLayer to avoid potential conflicts and/or tag misfire with your existing events.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);

		// Advanced parameters — single combined option.
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_ADV,
			[ 'sanitize_callback' => [ 'Trackr_BD_Advanced_Params', 'sanitize' ] ]
		);

		wp_enqueue_script( 'postbox' );
		add_meta_box(
			'gtm-adv-params',
			__( 'Advanced Data Layer settings', TRACKR_BD_TRANSLATION_DOMAIN ),
			[ Trackr_BD_Advanced_Params::instance(), 'render_metabox' ],
			'settings_page_' . TRACKR_BD_ADMIN_SLUG,
			'normal',
			'default'
		);
	}
}
