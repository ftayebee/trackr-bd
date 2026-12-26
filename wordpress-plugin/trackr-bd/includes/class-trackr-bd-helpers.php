<?php
/**
 * Helper class.
 *
 * @since      2.0.0
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Helper class.
 */
class Trackr_BD_Helpers {
	/**
	 * Every event the plugin pushes to the dataLayer.
	 */
	const EVENT_NAMES = array( 'view_item_list', 'select_item', 'view_item', 'add_to_cart', 'remove_from_cart', 'view_cart', 'begin_checkout', 'purchase', 'sign_up', 'generate_lead' );

	/**
	 * Enable or disable data layer ecommerce.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_ecommerce;

	/**
	 * Enable or disable data layer user data.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_user_data;

	/**
	 * Enable or disable data layer custom event name.
	 *
	 * @var bool
	 */
	private static $is_enable_data_layer_custom_event_name;

	/**
	 * Enable or disable webhook request.
	 *
	 * @var bool
	 */
	private static $is_enable_webhook;

	/**
	 * Enable or disable GTM exclude roles.
	 *
	 * @var bool
	 */
	private static $is_enable_gtm_exclude_roles;

	/**
	 * Get attr option.
	 *
	 * @param string $option The option ID.
	 * @param string $default Default value.
	 *
	 * @return mixed
	 */
	public static function get_option( $option, $default = false ) {
		return get_option( $option, $default );
	}

	/**
	 * Return option container placement
	 *
	 * @return string
	 */
	public static function get_option_container_placement() {
		return self::get_option( TRACKR_BD_FIELD_PLACEMENT );
	}

	/**
	 * Return Raw GTM web container ID (Web Google Tag Manager ID).
	 *
	 * @return string
	 */
	public static function get_raw_gtm_container_id() {
		return self::get_option( TRACKR_BD_FIELD_WEB_CONTAINER_ID );
	}

	/**
	 * Return Raw GTM web container url (Server GTM container URL).
	 *
	 * @return string
	 */
	public static function get_raw_gtm_container_url() {
		return self::get_option( TRACKR_BD_FIELD_WEB_CONTAINER_URL );
	}


	/**
	 * Return data layer custom event name.
	 *
	 * @return string
	 */
	public static function get_data_layer_custom_event_name() {
		return self::get_option( TRACKR_BD_FIELD_DATA_LAYER_CUSTOM_EVENT_NAME );
	}

	/**
	 * Return gtm exclude list roles.
	 *
	 * @return array
	 */
	public static function get_gtm_exclude_list_roles() {
		static $cache = null;

		if ( null !== $cache ) {
			return $cache;
		}

		$cache = self::get_option( TRACKR_BD_FIELD_GTM_EXCLUDE_LIST_ROLES, array() );
		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		return $cache;
	}

	/**
	 * Return the GTM web container ID (GTM-XXXXXXX).
	 *
	 * @return string
	 */
	public static function get_gtm_container_id() {
		return (string) self::get_raw_gtm_container_id();
	}

	/**
	 * Return the server URL GTM loads from: the Trackr container URL, else Google.
	 *
	 * @return string Without a trailing slash.
	 */
	public static function get_gtm_container_url() {
		$url = (string) self::get_raw_gtm_container_url();

		if ( '' === $url ) {
			return 'https://www.googletagmanager.com';
		}

		return rtrim( $url, '/' );
	}


	/**
	 * Enable or disable data layer ecommerce.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_ecommerce() {
		if ( null === static::$is_enable_data_layer_ecommerce ) {
			static::$is_enable_data_layer_ecommerce = TRACKR_BD_FIELD_VALUE_YES === self::get_option( TRACKR_BD_FIELD_DATA_LAYER_ECOMMERCE );
		}

		return static::$is_enable_data_layer_ecommerce;
	}

	/**
	 * Enable or disable data layer user data.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_user_data() {
		if ( null === static::$is_enable_data_layer_user_data ) {
			static::$is_enable_data_layer_user_data = TRACKR_BD_FIELD_VALUE_YES === self::get_option( TRACKR_BD_FIELD_DATA_LAYER_USER_DATA );
		}

		return static::$is_enable_data_layer_user_data;
	}

	/**
	 * Enable or disable data layer custom event name.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_custom_event_name() {
		if ( null === static::$is_enable_data_layer_custom_event_name ) {
			static::$is_enable_data_layer_custom_event_name = TRACKR_BD_FIELD_VALUE_YES === self::get_data_layer_custom_event_name();
		}

		return static::$is_enable_data_layer_custom_event_name;
	}

	/**
	 * Whether a sent Contact Form 7 message pushes generate_lead.
	 *
	 * @return bool
	 */
	public static function is_enable_data_layer_leads() {
		return TRACKR_BD_FIELD_VALUE_YES === self::get_option( TRACKR_BD_FIELD_DATA_LAYER_LEADS );
	}

	/**
	 * IDs of the Contact Form 7 forms that count as a lead. Empty means every form does.
	 *
	 * @return int[]
	 */
	public static function get_lead_forms() {
		return self::sanitize_ids( self::get_option( TRACKR_BD_FIELD_DATA_LAYER_LEAD_FORMS, array() ) );
	}

	/**
	 * Sanitize a list of post IDs.
	 *
	 * @param  mixed $input Posted IDs.
	 * @return int[]
	 */
	public static function sanitize_ids( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'intval', array_filter( $input, 'is_scalar' ) ), function ( $id ) {
			return $id > 0;
		} ) ) );
	}

	/**
	 * Event names the admin changed, keyed by the plugin's own name.
	 *
	 * @return array
	 */
	public static function get_event_name_overrides() {
		$names = self::get_option( TRACKR_BD_FIELD_DATA_LAYER_EVENT_NAMES, array() );

		return is_array( $names ) ? $names : array();
	}

	/**
	 * Sanitize the changed event names: known events only, blanks and unchanged names dropped.
	 *
	 * @param  mixed $input Posted names, keyed by the plugin's own name.
	 * @return array
	 */
	public static function sanitize_event_names( $input ) {
		$names = array();
		if ( ! is_array( $input ) ) {
			return $names;
		}

		foreach ( self::EVENT_NAMES as $event ) {
			$name = isset( $input[ $event ] ) && is_string( $input[ $event ] ) ? $input[ $event ] : '';
			$name = trim( preg_replace( '/[^A-Za-z0-9_ .:-]/', '', $name ) );
			if ( '' !== $name && $name !== $event ) {
				$names[ $event ] = $name;
			}
		}

		return $names;
	}

	/**
	 * Enable or disable webhook request.
	 *
	 * @return bool
	 */
	public static function is_enable_webhook() {
		if ( null === static::$is_enable_webhook ) {
			static::$is_enable_webhook = TRACKR_BD_FIELD_VALUE_YES === self::get_option( TRACKR_BD_FIELD_WEBHOOKS_ENABLE );
		}

		return static::$is_enable_webhook;
	}

	/**
	 * Enable or disable GTM exclude roles.
	 *
	 * @return bool
	 */
	public static function is_enable_gtm_exclude_roles() {
		if ( null === static::$is_enable_gtm_exclude_roles ) {
			static::$is_enable_gtm_exclude_roles = TRACKR_BD_FIELD_VALUE_YES === self::get_option( TRACKR_BD_FIELD_GTM_EXCLUDE_ROLES );
		}

		return static::$is_enable_gtm_exclude_roles;
	}

	/**
	 * Whether "Exclude GTM for user roles" lists a role of the logged-in user.
	 *
	 * @return bool
	 */
	public static function is_current_user_gtm_excluded() {
		if ( ! is_user_logged_in() || ! self::is_enable_gtm_exclude_roles() ) {
			return false;
		}

		return (bool) array_intersect( self::get_gtm_exclude_list_roles(), wp_get_current_user()->roles );
	}

	/**
	 * Check container placement is code or not.
	 *
	 * @return bool
	 */
	public static function is_enable_placement_code() {
		return TRACKR_BD_FIELD_PLACEMENT_VALUE_CODE === self::get_option_container_placement();
	}

	/**
	 * Check container placement is GTM Consent or not.
	 *
	 * @return bool
	 */
	public static function is_enable_placement_gtm_consent() {
		return TRACKR_BD_FIELD_PLACEMENT_VALUE_GTM_CONSENT === self::get_option_container_placement();
	}

	/**
	 * Set session.
	 *
	 * @param  mixed $name Name.
	 * @param  mixed $value Value.
	 * @return void
	 */
	public static function set_session( $name, $value ) {
		self::set_cookie(
			array(
				'name'     => $name,
				'value'    => $value,
				'secure'   => false,
				'samesite' => '',
			)
		);
	}

	/**
	 * Return session.
	 *
	 * @param  mixed $name Name.
	 * @param  mixed $default Default.
	 * @return mixed
	 */
	public static function get_session( $name, $default = null ) {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return $default;
		}

		return filter_input( INPUT_COOKIE, $name, FILTER_DEFAULT );
	}

	/**
	 * Check exists session or not.
	 *
	 * @param  string $name Name.
	 * @param  mixed  $value Value.
	 * @return bool
	 */
	public static function exists_session( $name, $value ) {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return false;
		}

		return $_COOKIE[ $name ] === $value;
	}

	/**
	 * Delete session.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function delete_session( $name ) {
		if ( isset( $_COOKIE[ $name ] ) ) {
			self::delete_cookie( $name );
		}
	}

	/**
	 * Set cookie.
	 *
	 * @param  array $args Parameters.
	 * @return void
	 */
	public static function set_cookie( $args ) {
		$args = wp_parse_args(
			$args,
			self::get_default_cookie_options()
		);

		if ( version_compare( PHP_VERSION, '7.3.0', '>=' ) ) {
			$name  = $args['name'];
			$value = $args['value'];

			unset( $args['name'] );
			unset( $args['value'] );

			setcookie(
				$name,
				$value,
				$args,
			);
		} else {
			setcookie(
				$args['name'],
				$args['value'],
				$args['expires'],
				$args['path'],
				$args['domain'],
				$args['secure'],
				$args['httponly']
			);
		}
	}

	/**
	 * Delete cookie.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function delete_cookie( $name ) {
		self::set_cookie(
			array(
				'name'    => $name,
				'value'   => '',
				'expires' => -1,
			)
		);
		unset( $_COOKIE[ $name ] );
	}

	/**
	 * Return default cookie options.
	 *
	 * @return array
	 */
	private static function get_default_cookie_options() {
		return array(
			'name'     => '',
			'value'    => '',
			'expires'  => 0,
			'path'     => '/',
			'domain'   => '.' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'secure'   => true,
			'httponly' => false,
			'samesite' => 'lax',
		);
	}

	/**
	 * Delete cookie using javascript.
	 *
	 * @param  string $name Name.
	 * @return void
	 */
	public static function javascript_delete_cookie( $name ) {
		$options = self::get_default_cookie_options();
		?>
			<script>
				document.cookie = '<?php echo esc_attr( $name ); ?>=; max-age=-1; path=<?php echo esc_attr( $options['path'] ); ?>; domain=<?php echo esc_attr( $options['domain'] ); ?>;';
			</script>
		<?php
	}

	/**
	 * Print a data layer event, after clearing the previous ecommerce object.
	 *
	 * Only a GTM snippet creates dataLayer, and none is printed with placement
	 * "Disable" or for an excluded role, so the push creates it if missing: a
	 * GTM loaded later reads what is already there.
	 *
	 * @param  array $data_layer Event.
	 * @return void
	 */
	public static function print_data_layer_event( $data_layer ) {
		// An ID the browser and server copies share (purchase_{order id}) is printed as is. Any other ID is made in
		// the browser: a cached page would otherwise give every visitor the same one, and Meta drops the repeats.
		$id_prefix = '';
		if ( empty( $data_layer['event_id'] ) && ! empty( $data_layer['event'] ) ) {
			$id_prefix = preg_replace( '/[^A-Za-z0-9_]/', '', self::get_raw_event_name( $data_layer['event'] ) ) . '_';
		}
		?>
		<script type="text/javascript">
			window.dataLayer = window.dataLayer || [];
			(function () {
				var event = <?php echo self::array_to_json( $data_layer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;
				<?php if ( '' !== $id_prefix ) : ?>
				var hex = '', c = window.crypto, i;
				if ( c && c.getRandomValues ) {
					var bytes = c.getRandomValues( new Uint8Array( 8 ) );
					for ( i = 0; i < bytes.length; i++ ) { hex += ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 ); }
				} else {
					while ( hex.length < 16 ) { hex += Math.floor( Math.random() * 16 ).toString( 16 ); }
				}
				event.event_id = <?php echo wp_json_encode( $id_prefix ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> + hex;
				<?php endif; ?>
				window.dataLayer.push( { ecommerce: null } );
				window.dataLayer.push( event );
			})();
		</script>
		<?php
	}

	/**
	 * Sanitize bool.
	 *
	 * @param  string $value Bool.
	 * @return string
	 */
	public static function sanitize_bool( $value ) {
		return 'yes' === $value ? 'yes' : '';
	}

	/**
	 * Check if GTM plugin is enabled.
	 *
	 * @return bool
	 */
	public static function is_plugin_gtm4wp_enabled() {
		self::include_functions_plugin();

		return is_plugin_active( 'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' );
	}

	/**
	 * Check if WooCommerce plugin is enabled.
	 *
	 * @return bool
	 */
	public static function is_plugin_wc_enabled() {
		self::include_functions_plugin();

		return is_plugin_active( 'woocommerce/woocommerce.php' );
	}

	/**
	 * Include functions plugin
	 *
	 * @return void
	 */
	private static function include_functions_plugin() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
	}

	/**
	 * Return maybe in json format or not
	 *
	 * @param  mixed $data Data.
	 * @return mixed
	 */
	public static function array_to_json( $data ) {
		return wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Whether the server container accepted a webhook (a 2xx answer).
	 *
	 * @param  array|false|WP_Error $response What send_webhook_request returned.
	 * @return bool
	 */
	public static function is_webhook_delivered( $response ) {
		if ( ! is_array( $response ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}

	/**
	 * Headers of an order webhook. With "when the order is confirmed" the shopper's browser never sends Purchase, so
	 * Trackr's Purchases chart, which otherwise counts the browser's hits, has only this webhook to count: the extra
	 * header tells it to. The header carries nothing about the order.
	 *
	 * @param  bool $server_only_purchase Whether this is a Purchase that only the server sends.
	 * @return array
	 */
	public static function webhook_headers( $server_only_purchase = false ) {
		$headers = array(
			'cache-control'           => 'no-cache',
			'content-type'            => 'application/json',
			'x-trackr-plugin-version' => trackr_bd_version(),
		);

		if ( $server_only_purchase ) {
			$headers['x-trackr-server-purchase'] = '1';
		}

		return $headers;
	}

	/**
	 * Send request to webhook.
	 *
	 * @param  array $body                 post data.
	 * @param  bool  $server_only_purchase Whether this is a Purchase that only the server sends, see webhook_headers().
	 * @return array|false|WP_Error The response or WP_Error on failure.
	 */
	public static function send_webhook_request( $body, $server_only_purchase = false ) {
		$server_url = self::get_option( TRACKR_BD_FIELD_WEBHOOKS_CONTAINER_URL );
		if ( empty( $server_url ) ) {
			$server_url = self::get_raw_gtm_container_url();
		}

		$url = self::webhook_url( $server_url );
		if ( null === $url ) {
			return false;
		}

		return wp_remote_post(
			$url,
			array(
				'headers' => self::webhook_headers( $server_only_purchase ),
				'body'    => wp_json_encode( $body ),
				// Sent inside the shopper's checkout request: a slow server container must not hold it up for long.
				'timeout' => 3,
			)
		);
	}

	/**
	 * The plugin's own name of a pushed event: without the optional "_trackr" suffix or the admin's new name.
	 *
	 * @param  string $event_name Event name as pushed.
	 * @return string
	 */
	public static function get_raw_event_name( $event_name ) {
		$original = array_search( $event_name, self::get_event_name_overrides(), true );
		if ( false !== $original ) {
			return $original;
		}

		$suffix = TRACKR_BD_DATA_LAYER_CUSTOM_EVENT_NAME;
		if ( substr( $event_name, -strlen( $suffix ) ) === $suffix ) {
			return substr( $event_name, 0, -strlen( $suffix ) );
		}
		return $event_name;
	}

	/**
	 * Return data layer event name: the admin's own name for it as typed, else the plugin's with the optional suffix.
	 *
	 * @param  string $event_name Event name.
	 * @return string
	 */
	public static function get_data_layer_event_name( $event_name ) {
		$names = self::get_event_name_overrides();
		if ( isset( $names[ $event_name ] ) ) {
			return $names[ $event_name ];
		}

		if ( self::is_enable_data_layer_custom_event_name() ) {
			return $event_name . TRACKR_BD_DATA_LAYER_CUSTOM_EVENT_NAME;
		}
		return $event_name;
	}

	/**
	 * Return request cookies.
	 *
	 * @return array
	 */
	public static function get_request_cookies() {
		$request_cookies = array(
			'_fbp'                       => filter_input( INPUT_COOKIE, '_fbp', FILTER_DEFAULT ),
			'_fbc'                       => filter_input( INPUT_COOKIE, '_fbc', FILTER_DEFAULT ),
			'FPGCLAW'                    => filter_input( INPUT_COOKIE, 'FPGCLAW', FILTER_DEFAULT ),
			'_gcl_aw'                    => filter_input( INPUT_COOKIE, '_gcl_aw', FILTER_DEFAULT ),
			'ttclid'                     => filter_input( INPUT_COOKIE, 'ttclid', FILTER_DEFAULT ),
			'_dcid'                      => filter_input( INPUT_COOKIE, '_dcid', FILTER_DEFAULT ),
			'FPID'                       => filter_input( INPUT_COOKIE, 'FPID', FILTER_DEFAULT ),
			'FPLC'                       => filter_input( INPUT_COOKIE, 'FPLC', FILTER_DEFAULT ),
			'_ttp'                       => filter_input( INPUT_COOKIE, '_ttp', FILTER_DEFAULT ),
			'FPGCLGB'                    => filter_input( INPUT_COOKIE, 'FPGCLGB', FILTER_DEFAULT ),
			'li_fat_id'                  => filter_input( INPUT_COOKIE, 'li_fat_id', FILTER_DEFAULT ),
			'taboola_cid'                => filter_input( INPUT_COOKIE, 'taboola_cid', FILTER_DEFAULT ),
			'outbrain_cid'               => filter_input( INPUT_COOKIE, 'outbrain_cid', FILTER_DEFAULT ),
			'impact_cid'                 => filter_input( INPUT_COOKIE, 'impact_cid', FILTER_DEFAULT ),
			'_epik'                      => filter_input( INPUT_COOKIE, '_epik', FILTER_DEFAULT ),
			'_scid'                      => filter_input( INPUT_COOKIE, '_scid', FILTER_DEFAULT ),
			'_scclid'                    => filter_input( INPUT_COOKIE, '_scclid', FILTER_DEFAULT ),
			'_uetmsclkid'                => filter_input( INPUT_COOKIE, '_uetmsclkid', FILTER_DEFAULT ),
			'_ga'                        => filter_input( INPUT_COOKIE, '_ga', FILTER_DEFAULT ),
			'euconsent-v2'               => filter_input( INPUT_COOKIE, 'euconsent-v2', FILTER_DEFAULT ),
			'addtl_consent'              => filter_input( INPUT_COOKIE, 'addtl_consent', FILTER_DEFAULT ),
			'usprivacy'                  => filter_input( INPUT_COOKIE, 'usprivacy', FILTER_DEFAULT ),
			'OptanonConsent'             => filter_input( INPUT_COOKIE, 'OptanonConsent', FILTER_DEFAULT ),
			'CookieConsent'              => filter_input( INPUT_COOKIE, 'CookieConsent', FILTER_DEFAULT ),
			'didomi_token'               => filter_input( INPUT_COOKIE, 'didomi_token', FILTER_DEFAULT ),
			'didomi_dcs'                 => filter_input( INPUT_COOKIE, 'didomi_dcs', FILTER_DEFAULT ),
			'axeptio_cookies'            => filter_input( INPUT_COOKIE, 'axeptio_cookies', FILTER_DEFAULT ),
			'axeptio_authorized_vendors' => filter_input( INPUT_COOKIE, 'axeptio_authorized_vendors', FILTER_DEFAULT ),
			'cookieyes-consent'          => filter_input( INPUT_COOKIE, 'cookieyes-consent', FILTER_DEFAULT ),
			'complianz_consent_status'   => filter_input( INPUT_COOKIE, 'complianz_consent_status', FILTER_DEFAULT ),
			'borlabs-cookie'             => filter_input( INPUT_COOKIE, 'borlabs-cookie', FILTER_DEFAULT ),
			'uc_settings'                => filter_input( INPUT_COOKIE, 'uc_settings', FILTER_DEFAULT ),
		);

		if ( ! empty( $_COOKIE ) ) {
			$filtered_cookies = array_filter(
				$_COOKIE,
				function( $key ) {
					if ( preg_match( '/^_ga_.+/', $key ) ) {
						return true;
					}

					if ( 0 === strpos( $key, '_iub_cs-' ) ) {
						return true;
					}

					if ( 0 === strpos( $key, 'cmplz_' ) ) {
						return true;
					}

					return false;
				},
				ARRAY_FILTER_USE_KEY
			);

			$request_cookies = array_merge( $request_cookies, $filtered_cookies );
		}

		$request_cookies = array_filter( $request_cookies );

		return $request_cookies;
	}

	/**
	 * Return field from cahce.
	 *
	 * @param  string   $key      Cache key.
	 * @param  callable $callback callback.
	 * @return string
	 */
	public static function get_cache_field( $key, $callback ) {
		$key   = $key . '__generated';
		$cache = get_transient( $key );
		if ( false !== $cache ) {
			return $cache;
		}

		$value = call_user_func( $callback );
		set_transient( $key, $value, YEAR_IN_SECONDS );

		return $value;
	}

	/**
	 * Delete field from cahce.
	 *
	 * @param  string $key Cache key.
	 * @return void
	 */
	public static function delete_cache_field( $key ) {
		delete_transient( $key . '__generated' );
	}

	/**
	 * Write a phone number the way Meta and Google match it: digits only, Bangladeshi numbers as 8801XXXXXXXXX.
	 *
	 * @param  string $raw Phone number as the shopper typed it.
	 * @return string Digits, or '' when there are none.
	 */
	public static function normalize_bd_phone( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );

		if ( '' === $digits ) {
			return '';
		}

		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}

		if ( 14 === strlen( $digits ) && 0 === strpos( $digits, '8800' ) ) {
			return '880' . substr( $digits, 4 );
		}

		if ( 11 === strlen( $digits ) && 0 === strpos( $digits, '01' ) ) {
			return '88' . $digits;
		}

		if ( 10 === strlen( $digits ) && 0 === strpos( $digits, '1' ) ) {
			return '880' . $digits;
		}

		return $digits;
	}

	/**
	 * Normalise every phone field in a user data array (keys ending in "phone"), each for the country of its address.
	 *
	 * Call it once, on numbers as typed: the + that marks a foreign number is gone afterwards.
	 *
	 * @param  array $user_data User data.
	 * @return array
	 */
	public static function normalize_user_data_phones( $user_data ) {
		foreach ( $user_data as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/phone$/', (string) $key ) ) {
				$country = '';
				foreach ( array( str_replace( 'phone', 'country', $key ), 'billing_country' ) as $country_key ) {
					if ( '' === $country && ! empty( $user_data[ $country_key ] ) ) {
						$country = $user_data[ $country_key ];
					}
				}
				$user_data[ $key ] = Trackr_BD_Phone::normalize( $value, $country );
			}
		}

		return array_filter(
			$user_data,
			function( $value ) {
				return '' !== $value;
			}
		);
	}

	/**
	 * An event ID shared by the browser and server copies of an event, so Meta counts it once.
	 *
	 * @param  string     $event Event name, e.g. purchase.
	 * @param  string|int $seed  Something both copies know (the order ID); without it the ID is random.
	 * @return string Letters, digits, dots, dashes and underscores only: safe inside a JS string.
	 */
	public static function event_id( $event, $seed = '' ) {
		$event = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $event );
		$seed  = preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $seed );

		if ( '' === $seed ) {
			$seed = bin2hex( random_bytes( 8 ) );
		}

		return $event . '_' . $seed;
	}

	/**
	 * Where order webhooks go: the server URL plus the Trackr Webhook Client's path.
	 *
	 * @param  string $server_url Server URL, e.g. https://data.yoursite.com.
	 * @return string|null Null when no server URL is set.
	 */
	public static function webhook_url( $server_url ) {
		$server_url = rtrim( trim( (string) $server_url ), '/' );

		if ( '' === $server_url ) {
			return null;
		}

		return $server_url . TRACKR_BD_WEBHOOK_PATH;
	}

	/**
	 * The shop's Purchase timing setting: checkout (default) or confirmed.
	 *
	 * @return string
	 */
	public static function purchase_timing() {
		$value = self::get_option( TRACKR_BD_FIELD_PURCHASE_TIMING, TRACKR_BD_PURCHASE_TIMING_CHECKOUT );

		return TRACKR_BD_PURCHASE_TIMING_CONFIRMED === $value ? TRACKR_BD_PURCHASE_TIMING_CONFIRMED : TRACKR_BD_PURCHASE_TIMING_CHECKOUT;
	}

	/**
	 * Whether Purchase waits until the order is confirmed (processing or completed).
	 *
	 * @return bool
	 */
	public static function is_purchase_on_confirmation() {
		return TRACKR_BD_PURCHASE_TIMING_CONFIRMED === self::purchase_timing();
	}

	/**
	 * Whether a move to Processing is WooCommerce's automatic one for a cash-on-delivery order, made during the
	 * shopper's checkout, rather than the shop confirming the order.
	 *
	 * @param  WC_Order $order Order.
	 * @return bool
	 */
	public static function is_automatic_cod_processing( $order ) {
		if ( 'cod' !== $order->get_payment_method() ) {
			return false;
		}

		return did_action( 'woocommerce_checkout_order_processed' ) > 0 || did_action( 'woocommerce_store_api_checkout_order_processed' ) > 0;
	}

	/**
	 * Whether WooCommerce is loaded. Every WooCommerce-dependent class checks this first.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return class_exists( 'WooCommerce' );
	}
}
