<?php
/**
 * Connect with API key: fills the server URL from the shop's Trackr BD container.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Asks Trackr BD for the container that owns an API key and saves its server URL: the active custom domain if there is
 * one, otherwise the built-in URL.
 */
class Trackr_BD_Connect {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wp_ajax_trackr_bd_connect', array( $this, 'ajax_connect' ) );
	}

	/**
	 * The API base URL, without a trailing slash.
	 *
	 * @return string
	 */
	public static function api_base() {
		/**
		 * Filters the Trackr BD API base URL.
		 *
		 * @param string $base Base URL, https://api.trackr.bd unless TRACKR_BD_API says otherwise.
		 */
		return rtrim( (string) apply_filters( 'trackr_bd_api_base', TRACKR_BD_API ), '/' );
	}

	/**
	 * Look up the container for an API key; on success save the key and the server URL.
	 *
	 * @param  string $key Container API key from the container page in Trackr BD.
	 * @return array|WP_Error The container: public_id, name, status, region, plan, builtin_url, server_url, custom_domains.
	 */
	public static function fetch( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return new WP_Error( 'trackr_bd_no_key', __( 'Paste your container API key first.', 'trackr-bd' ) );
		}

		$response = wp_remote_get(
			self::api_base() . '/api/v1/plugin/container',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'trackr_bd_unreachable',
				/* translators: %s: the connection error. */
				sprintf( __( "Couldn't reach Trackr BD: %s", 'trackr-bd' ), $response->get_error_message() )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			return new WP_Error( 'trackr_bd_bad_key', __( "That API key wasn't accepted. Copy it again from your container page in Trackr BD.", 'trackr-bd' ) );
		}

		$container = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$server    = is_array( $container ) && isset( $container['server_url'] ) ? (string) $container['server_url'] : '';
		if ( 200 !== $code || 0 !== strpos( $server, 'https://' ) ) {
			return new WP_Error(
				'trackr_bd_bad_response',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'Trackr BD answered with an error (%d). Try again in a minute.', 'trackr-bd' ), $code )
			);
		}

		$container['server_url'] = rtrim( $server, '/' );

		update_option( TRACKR_BD_FIELD_API_KEY, $key, false );
		update_option( TRACKR_BD_FIELD_WEB_CONTAINER_URL, $container['server_url'] );
		update_option(
			TRACKR_BD_FIELD_CONNECTED_CONTAINER,
			array_intersect_key( $container, array_flip( array( 'public_id', 'name', 'status', 'region', 'server_url' ) ) ),
			false
		);

		return $container;
	}

	/**
	 * The saved key as ••••last4, or '' when none is saved. The full key is never printed back.
	 *
	 * @return string
	 */
	public static function masked_key() {
		$key = (string) get_option( TRACKR_BD_FIELD_API_KEY, '' );

		return '' === $key ? '' : '••••' . substr( $key, -4 );
	}

	/**
	 * Admin AJAX: connect with the posted key.
	 *
	 * @return void
	 */
	public function ajax_connect() {
		check_ajax_referer( TRACKR_BD_ADMIN_AJAX_SECURITY, 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Only administrators can connect the plugin.', 'trackr-bd' ) ), 403 );
		}

		$key       = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		$container = self::fetch( $key );

		if ( is_wp_error( $container ) ) {
			wp_send_json_error( array( 'message' => $container->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'server_url' => $container['server_url'],
				'masked_key' => self::masked_key(),
				'message'    => sprintf(
					/* translators: 1: container name, 2: status, 3: region, 4: server URL. */
					__( 'Connected to %1$s (%2$s, %3$s). Server URL set to %4$s.', 'trackr-bd' ),
					isset( $container['name'] ) ? $container['name'] : '',
					isset( $container['status'] ) ? $container['status'] : '',
					isset( $container['region'] ) ? $container['region'] : '',
					$container['server_url']
				),
			)
		);
	}
}
