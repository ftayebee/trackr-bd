<?php
/**
 * Where the web GTM container loads from.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * The loader URL, and a check that the server container answers it.
 *
 * The "Google Tag Manager: Web Container" client in a server container can have a Tag serving path. It then serves
 * its one container at <server URL><path>/ with no gtm.js and no id, and may answer /gtm.js with HTTP 400. Without a
 * serving path it answers /gtm.js?id=GTM-XXXXXXX.
 */
class Trackr_BD_Gtm_Loader {

	/**
	 * The Tag serving path to load from: '' for /gtm.js. Google itself has none, so it needs a server URL.
	 *
	 * @return string Starts with a slash, without one at the end.
	 */
	public static function serving_path() {
		if ( '' === (string) Trackr_BD_Helpers::get_raw_gtm_container_url() ) {
			return '';
		}

		return (string) Trackr_BD_Helpers::get_option( TRACKR_BD_FIELD_GTM_SERVING_PATH, '' );
	}

	/**
	 * The URL up to the part the snippet adds in the browser: the container ID, or nothing with a serving path.
	 *
	 * @return string
	 */
	public static function base_url() {
		$path = self::serving_path();

		return Trackr_BD_Helpers::get_gtm_container_url() . ( '' === $path ? '/gtm.js?id=' : $path . '/' );
	}

	/**
	 * The full URL a visitor's browser requests.
	 *
	 * @return string
	 */
	public static function url() {
		return self::base_url() . ( '' === self::serving_path() ? rawurlencode( Trackr_BD_Helpers::get_gtm_container_id() ) : '' );
	}

	/**
	 * Clean a Tag serving path. A full URL pasted from GTM's install snippet is cut down to its path.
	 *
	 * @param  mixed  $value      What was entered.
	 * @param  string $server_url Server URL, whose own path is not part of the serving path.
	 * @return string|null The path, '' for none, or null when it isn't one.
	 */
	public static function sanitize_path( $value, $server_url = '' ) {
		$value      = is_string( $value ) ? trim( $value ) : '';
		$server_url = rtrim( (string) $server_url, '/' );

		if ( '' !== $server_url && 0 === strpos( $value, $server_url . '/' ) ) {
			$value = substr( $value, strlen( $server_url ) );
		} elseif ( preg_match( '#^https?://[^/]+(.*)$#i', $value, $match ) ) {
			$value = $match[1];
		}

		$value = trim( preg_replace( '/[?#].*$/', '', $value ), '/' );
		if ( '' === $value || 'gtm.js' === $value ) {
			return '';
		}

		if ( ! preg_match( '#^[A-Za-z0-9_~-][A-Za-z0-9._~-]*(/[A-Za-z0-9_~-][A-Za-z0-9._~-]*)*$#', $value ) ) {
			return null;
		}

		return '/' . $value;
	}

	/**
	 * Ask the server container for the loader, as a visitor's browser would.
	 *
	 * @return string What is wrong, or '' when the right container is served.
	 */
	public static function problem() {
		$id = Trackr_BD_Helpers::get_gtm_container_id();
		if ( '' === $id || '' === (string) Trackr_BD_Helpers::get_raw_gtm_container_url() ) {
			return '';
		}

		$url      = self::url();
		$response = wp_remote_get( $url, array( 'timeout' => 8 ) );
		if ( is_wp_error( $response ) ) {
			/* translators: 1: URL, 2: error message. */
			return sprintf( __( 'Could not check whether GTM loads from %1$s: %2$s', 'trackr-bd' ), $url, $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: 1: URL, 2: HTTP status code. */
			return sprintf( __( 'GTM does not load: %1$s answered with HTTP %2$d. In your server container, open the web container client and check that it allows this GTM ID. If it shows a Tag serving path, enter that path here.', 'trackr-bd' ), $url, $code );
		}

		if ( false === strpos( (string) wp_remote_retrieve_body( $response ), $id ) ) {
			/* translators: 1: URL, 2: GTM container ID. */
			return sprintf( __( '%1$s answered, but not with the container %2$s. Check the Tag serving path and the GTM ID.', 'trackr-bd' ), $url, $id );
		}

		return '';
	}
}
