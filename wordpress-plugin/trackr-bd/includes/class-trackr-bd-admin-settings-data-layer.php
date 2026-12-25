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

		self::lead_field();
		self::phone_country_field();
		self::event_names_field();

		if ( ! Trackr_BD_Helpers::is_plugin_wc_enabled() ) {
			return;
		}

		// Advanced parameters — single combined option.
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_ADV,
			[ 'sanitize_callback' => [ 'Trackr_BD_Advanced_Params', 'sanitize' ] ]
		);

		wp_enqueue_script( 'postbox' );
		add_meta_box(
			'gtm-adv-params',
			__( 'Advanced Data Layer settings', 'trackr-bd' ),
			[ Trackr_BD_Advanced_Params::instance(), 'render_metabox' ],
			'settings_page_' . TRACKR_BD_ADMIN_SLUG,
			'normal',
			'default'
		);
	}

	/**
	 * Setting: Contact Form 7 leads.
	 *
	 * @return void
	 */
	private static function lead_field() {
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_LEAD_FORMS,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_ids',
			)
		);
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_LEADS,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_DATA_LAYER_LEADS,
			__( 'Track Contact Form 7 leads', 'trackr-bd' ),
			function() {
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_LEADS ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_LEADS ) . '"
					' . checked( Trackr_BD_Helpers::is_enable_data_layer_leads(), true, false ) . '
					value="yes">';
				echo '<br>';
				esc_html_e( 'Pushes generate_lead with the form name each time a Contact Form 7 message is sent. Errors and spam are not counted. With user data on, the visitor\'s email and phone are included.', 'trackr-bd' );
				echo '<br>';
				esc_html_e( 'If a GTM tag also listens for wpcf7mailsent, remove it and trigger your lead tag on this event only, or each lead is counted twice.', 'trackr-bd' );
				self::lead_forms();
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);
	}

	/**
	 * The forms that count as a lead.
	 *
	 * @return void
	 */
	private static function lead_forms() {
		$selected = Trackr_BD_Helpers::get_lead_forms();
		$name     = TRACKR_BD_FIELD_DATA_LAYER_LEAD_FORMS . '[]';

		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			// Contact Form 7 is off for now: keep the choice when this tab is saved.
			foreach ( $selected as $id ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id ) . '">';
			}
			return;
		}

		$forms = WPCF7_ContactForm::find( array( 'posts_per_page' => -1 ) );
		if ( empty( $forms ) ) {
			return;
		}

		echo '<fieldset style="margin-top:12px"><legend>' . esc_html__( 'Forms that count as a lead. Select none to count every form, including new ones.', 'trackr-bd' ) . '</legend>';
		foreach ( $forms as $form ) {
			echo '<label style="display:block;margin-top:4px"><input
				type="checkbox"
				name="' . esc_attr( $name ) . '"
				' . checked( in_array( (int) $form->id(), $selected, true ), true, false ) . '
				value="' . esc_attr( $form->id() ) . '"> ' . esc_html( $form->title() ) . '</label>';
		}
		echo '</fieldset>';
	}

	/**
	 * Setting: country of phone numbers without an address.
	 *
	 * @return void
	 */
	private static function phone_country_field() {
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_PHONE_COUNTRY,
			array(
				'sanitize_callback' => 'Trackr_BD_Phone::sanitize_country',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_PHONE_COUNTRY,
			__( 'Phone number country', 'trackr-bd' ),
			function() {
				$saved = (string) Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_PHONE_COUNTRY, '' );
				echo '<select id="' . esc_attr( TRACKR_BD_FIELD_PHONE_COUNTRY ) . '" name="' . esc_attr( TRACKR_BD_FIELD_PHONE_COUNTRY ) . '">';
				echo '<option value="">' . esc_html__( 'Automatic', 'trackr-bd' ) . '</option>';
				foreach ( Trackr_BD_Phone::COUNTRIES as $country => $rule ) {
					echo '<option value="' . esc_attr( $country ) . '" ' . selected( $saved, $country, false ) . '>' . esc_html( $country . ' (+' . $rule[0] . ')' ) . '</option>';
				}
				echo '</select><br>';
				esc_html_e( 'Adds the country code to phone numbers typed without one. Orders use the country of their address; this is for numbers without an address, such as contact forms. Automatic uses your WooCommerce store country, or Bangladesh without WooCommerce.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);
	}

	/**
	 * Setting: event names.
	 *
	 * @return void
	 */
	private static function event_names_field() {
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_event_names',
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES,
			__( 'Event names', 'trackr-bd' ),
			function() {
				$names  = Trackr_BD_Helpers::get_event_name_overrides();
				$suffix = Trackr_BD_Helpers::is_enable_data_layer_custom_event_name() ? TRACKR_BD_DATA_LAYER_CUSTOM_EVENT_NAME : '';
				esc_html_e( 'If your GTM triggers already listen for other names, such as Lead or ViewContent, enter them here. Leave a field empty to keep the name shown. Names are case-sensitive.', 'trackr-bd' );
				foreach ( Trackr_BD_Helpers::EVENT_NAMES as $event ) {
					$id = TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES . '_' . $event;
					echo '<p><label for="' . esc_attr( $id ) . '" style="display:inline-block;min-width:150px"><code>' . esc_html( $event ) . '</code></label>
						<input
							type="text"
							id="' . esc_attr( $id ) . '"
							name="' . esc_attr( TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES . '[' . $event . ']' ) . '"
							placeholder="' . esc_attr( $event . $suffix ) . '"
							value="' . esc_attr( isset( $names[ $event ] ) ? $names[ $event ] : '' ) . '"></p>';
				}
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_DATA_LAYER
		);
	}
}
