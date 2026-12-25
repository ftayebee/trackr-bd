<?php
/**
 * Admin settings, tab: General.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin settings, tab: General.
 */
class Trackr_BD_Admin_Settings_General {
	/**
	 * Tab.
	 *
	 * @return void
	 */
	public static function tab() {

		$placement = Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_PLACEMENT );
		add_settings_section(
			TRACKR_BD_ADMIN_GROUP_GENERAL,
			__( 'General', 'trackr-bd' ),
			function() use ( $placement ) {
				if ( TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN === $placement ) {
					echo '<input
						type="hidden"
						id="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN ) . '"
						name="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
						value="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN ) . '">';
				}
			},
			TRACKR_BD_ADMIN_SLUG
		);

		// Not a saved setting: the button sends the key over AJAX, and the key field has no name, so Save Changes
		// never posts it.
		add_settings_field(
			'trackr_bd_connect',
			__( 'Connect with Trackr BD', 'trackr-bd' ),
			function() {
				$masked    = Trackr_BD_Connect::masked_key();
				$container = get_option( TRACKR_BD_FIELD_CONNECTED_CONTAINER );
				echo '<input
					type="password"
					autocomplete="off"
					class="regular-text"
					id="trackr_bd_api_key"
					placeholder="' . esc_attr( '' === $masked ? __( 'Container API key', 'trackr-bd' ) : $masked ) . '"> ';
				echo '<button type="button" class="button js-trackr-bd-connect">' . esc_html__( 'Connect', 'trackr-bd' ) . '</button>';
				echo '<p class="js-trackr-bd-connect-message" data-message-loading="' . esc_attr__( 'Connecting…', 'trackr-bd' ) . '">';
				if ( is_array( $container ) && ! empty( $container['name'] ) ) {
					echo esc_html(
						sprintf(
							/* translators: 1: container name, 2: key ending, e.g. ••••1a2b. */
							__( 'Connected to %1$s with the key %2$s.', 'trackr-bd' ),
							$container['name'],
							$masked
						)
					);
				}
				echo '</p>';
				echo '<p class="description">' . esc_html__( 'Paste the API key from your container page in Trackr BD and press Connect: the server URL below is filled in for you, your tracking subdomain once it is active, otherwise the built-in URL.', 'trackr-bd' ) . '</p>';
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_PLACEMENT,
			array(
				'sanitize_callback' => function( $value ) {
					$allows = array(
						TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE,
						TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN,
						TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE,
						TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
					);
					return in_array( $value, $allows, true ) ? $value : TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE;
				},
			)
		);

		$field_placement    = TRACKR_BD_FIELD_PLACEMENT . '-tmp';
		$allowed_placements = array(
			TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE,
			TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE,
			TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
		);
		if ( in_array( $placement, $allowed_placements, true ) ) {
			$field_placement = TRACKR_BD_FIELD_PLACEMENT;
		}

		add_settings_field(
			TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE,
			__( 'Add web GTM script onto every page of your website', 'trackr-bd' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE ) . '"
					class="js-' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE, false ) . '
					value="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE ) . '">';
				esc_html_e( 'Select this option if you want to embed the web GTM snippet code onto every page of your website.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);
		/* phpcs:ignore Squiz.Commenting.BlockComment.NoCapital *
		add_settings_field(
			TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN,
			__( 'Update existing web GTM script', 'trackr-bd' ),
			function() use ( $placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN ) . '"
					class="js-' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
					' . checked( $placement, TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN, false ) . '
					' . ( Trackr_BD_Helpers::is_plugin_gtm4wp_enabled() ? '' : 'disabled' ) . '
					value="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN ) . '">';
				esc_html_e( 'Use this option if you require or have already inserted the web GTM container code manually or through another plugin. In this case the Trackr BD plugin will not add web GTM code onto your website, it will only modify the existing GTM code. This selection becomes available only if the web GTM script has been successfully found on your website.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);
		/**/
		add_settings_field(
			TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
			__( 'Load GTM with consent', 'trackr-bd' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT ) . '"
					class="js-' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT, false ) . '
					value="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT ) . '">';
					esc_html_e( 'Select this option if you want GTM not to execute until the visitor consent management platform (CMP) grants ad_storage or analytics_storage consent.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES,
			array(
				'sanitize_callback' => 'Trackr_BD_Helpers::sanitize_bool',
			)
		);
		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_GTM_EXCLUDE_LIST_ROLES,
			array(
				'sanitize_callback' => function( $value ) {
					if ( ! is_array( $value ) ) {
						return array();
					}
					return array_map( 'sanitize_key', $value );
				},
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES,
			__( 'Exclude GTM for user roles', 'trackr-bd' ),
			function() {
				echo '<div class="trackr-bd-gtm-exclude-roles">';
				echo '<input
					type="checkbox"
					id="' . esc_attr( TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES ) . '"
					class="js-' . esc_attr( TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES ) . '"
					' . checked( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES ), TRACKR_BD_FIELD_VALUE_YES, false ) . '
					value="yes">';
					esc_html_e( 'Select this option to prevent GTM from loading for specific logged-in user roles.', 'trackr-bd' );

				if ( function_exists( 'wp_roles' ) ) {
					$roles         = wp_roles()->roles;
					$exclude_roles = Trackr_BD_Helpers::get_gtm_exclude_list_roles();

					echo '<div class="js-trackr-bd-gtm-exclude-roles-block">';
					foreach ( $roles as $role_key => $role ) {
						echo '<br><label><input
							type="checkbox"
							class="js-' . esc_attr( TRACKR_BD_FIELD_GTM_EXCLUDE_LIST_ROLES ) . '"
							name="' . esc_attr( TRACKR_BD_FIELD_GTM_EXCLUDE_LIST_ROLES ) . '[]"
							' . checked( in_array( $role_key, $exclude_roles, true ), true, false ) . '
							value="' . esc_attr( $role_key ) . '"
						> ' . esc_html( $role['name'] ) . '</label>';
					}
					echo '</div>';
				}
				echo '<span class="js-trackr-bd-gtm-exclude-roles-message"></span>';
				echo '</div>';
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		add_settings_field(
			TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE,
			__( 'Disable', 'trackr-bd' ),
			function() use ( $placement, $field_placement ) {
				echo '<input
					type="radio"
					id="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT . '-' . TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE ) . '"
					class="js-' . esc_attr( TRACKR_BD_FIELD_PLACEMENT ) . '"
					name="' . esc_attr( $field_placement ) . '"
					' . checked( $placement, TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE, false ) . '
					value="' . esc_attr( TRACKR_BD_FIELD_PLACEMENT_VALUE_DISABLE ) . '">';
					esc_html_e( 'Use this option if you do not want to insert web GTM snippet code onto your website.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEB_CONTAINER_ID,
			array(
				'sanitize_callback' => function( $value ) {
					$placements_with_gtm = array(
						TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE,
						TRACKR_BD_FIELD_PLACEMENT_VALUE_PLUGIN,
						TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT,
					);
					// options.php saves in registration order, so this is the placement submitted with the ID.
					$placement = Trackr_BD_Helpers::get_option_container_placement();
					if ( '' === trim( (string) $value ) && in_array( $placement, $placements_with_gtm, true ) ) {
						add_settings_error(
							TRACKR_BD_FIELD_WEB_CONTAINER_ID,
							'trackr_bd_web_container_id_required',
							__( 'Web Google Tag Manager ID: This field is required.', 'trackr-bd' )
						);
						return Trackr_BD_Helpers::get_raw_gtm_container_id();
					}
					return $value;
				},
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEB_CONTAINER_ID,
			__( 'Web Google Tag Manager ID', 'trackr-bd' ),
			function() {
				echo '<input
					type="text"
					id="' . esc_attr( TRACKR_BD_FIELD_WEB_CONTAINER_ID ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEB_CONTAINER_ID ) . '"
					pattern="GTM-.*"
					value="' . esc_attr( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEB_CONTAINER_ID ) ) . '">';
				echo '<br>';
				esc_html_e( 'Enter the WEB Google Tag Manager ID, should be formatted as "GTM-XXXXXX".', 'trackr-bd' ); //phpcs:ignore WordPress.Security.EscapeOutput.UnsafePrintingFunction
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);


		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_WEB_CONTAINER_URL,
			array(
				'sanitize_callback' => function( $value ) {
					$value = esc_url_raw( trim( (string) $value ), array( 'https' ) );
					return rtrim( $value, '/' );
				},
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_WEB_CONTAINER_URL,
			__( 'Server URL', 'trackr-bd' ),
			function() {
				echo '<input
					type="text"
					pattern="https://.*"
					class="regular-text"
					placeholder="https://data.yoursite.com"
					id="' . esc_attr( TRACKR_BD_FIELD_WEB_CONTAINER_URL ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_WEB_CONTAINER_URL ) . '"
					value="' . esc_attr( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_WEB_CONTAINER_URL ) ) . '">';
				echo '<br>';
				esc_html_e( 'Your Trackr BD server URL: your tracking subdomain once it is active, otherwise the built-in URL. Both are on your container page in Trackr BD. GTM loads from here; leave it empty to load GTM from Google.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		register_setting(
			TRACKR_BD_ADMIN_GROUP,
			TRACKR_BD_FIELD_GTM_SERVING_PATH,
			array(
				'sanitize_callback' => function( $value ) {
					// Saved in registration order, so the server URL is the one submitted with the path.
					$path = Trackr_BD_Gtm_Loader::sanitize_path( $value, Trackr_BD_Helpers::get_raw_gtm_container_url() );
					if ( null === $path ) {
						add_settings_error(
							TRACKR_BD_FIELD_GTM_SERVING_PATH,
							'trackr_bd_gtm_serving_path_invalid',
							__( 'Tag serving path: use only the path shown in GTM, such as /abc123.', 'trackr-bd' )
						);
						return (string) Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_GTM_SERVING_PATH, '' );
					}
					return $path;
				},
			)
		);
		add_settings_field(
			TRACKR_BD_FIELD_GTM_SERVING_PATH,
			__( 'Tag serving path', 'trackr-bd' ),
			function() {
				echo '<input
					type="text"
					class="regular-text"
					id="' . esc_attr( TRACKR_BD_FIELD_GTM_SERVING_PATH ) . '"
					name="' . esc_attr( TRACKR_BD_FIELD_GTM_SERVING_PATH ) . '"
					value="' . esc_attr( Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_GTM_SERVING_PATH, '' ) ) . '">';
				echo '<br>';
				esc_html_e( 'In your server container, open Clients and the Google Tag Manager: Web Container client. If it shows a Tag serving path, copy it here. Leave it empty if there is none: GTM then loads from /gtm.js.', 'trackr-bd' );
			},
			TRACKR_BD_ADMIN_SLUG,
			TRACKR_BD_ADMIN_GROUP_GENERAL
		);

		self::notices( $placement );
	}

	/**
	 * After a save, say so if the server container doesn't serve GTM at the URL the site now requests. Always warn
	 * when GTM4WP loads a container too.
	 *
	 * @param  string $placement Placement.
	 * @return void
	 */
	private static function notices( $placement ) {
		$loads_gtm = in_array( $placement, array( TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE, TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT ), true );
		if ( ! $loads_gtm || TRACKR_BD_ADMIN_SLUG !== filter_input( INPUT_GET, 'page', FILTER_DEFAULT ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( filter_input( INPUT_GET, 'settings-updated', FILTER_DEFAULT ) ) {
			$problem = Trackr_BD_Gtm_Loader::problem();
			if ( '' !== $problem ) {
				add_settings_error( TRACKR_BD_FIELD_GTM_SERVING_PATH, 'trackr_bd_gtm_loader', esc_html( $problem ) );
			}
		}

		if ( Trackr_BD_Helpers::is_plugin_gtm4wp_enabled() ) {
			add_settings_error(
				TRACKR_BD_FIELD_PLACEMENT,
				'trackr_bd_gtm4wp',
				esc_html__( 'GTM4WP is active too. If it also loads your GTM container, Trackr BD leaves the loading to it, so GTM may come from Google and not wait for consent. Set the container code to Off in GTM4WP to load it from your server URL.', 'trackr-bd' ),
				'warning'
			);
		}
	}
}
