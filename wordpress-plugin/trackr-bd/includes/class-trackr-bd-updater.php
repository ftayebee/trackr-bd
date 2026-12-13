<?php
/**
 * Plugin updates from trackr.bd.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 */

defined( 'ABSPATH' ) || exit;

/**
 * Offers new versions of the plugin in Dashboard > Updates, from Trackr BD's update feed instead of WordPress.org.
 */
class Trackr_BD_Updater {
	use Trackr_BD_Singleton;

	/**
	 * The plugin's slug on the update feed and in plugins_api.
	 *
	 * @var string
	 */
	const SLUG = 'trackr-bd';

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check' ) );
		add_filter( 'plugins_api', array( $this, 'plugins_api' ), 10, 3 );
	}

	/**
	 * The plugin's basename, e.g. trackr-bd/trackr-bd.php.
	 *
	 * @return string
	 */
	private function basename() {
		return plugin_basename( TRACKR_BD_PATH . 'trackr-bd.php' );
	}

	/**
	 * The update feed, cached for 12 hours (1 hour after a failed read).
	 *
	 * @return array|null Null when the feed can't be read or isn't usable.
	 */
	private function feed() {
		$cached = get_transient( TRACKR_BD_UPDATE_TRANSIENT );
		if ( is_array( $cached ) ) {
			return empty( $cached['version'] ) ? null : $cached;
		}

		$response = wp_remote_get(
			Trackr_BD_Connect::api_base() . '/api/v1/plugin/update',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		$feed = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if (
				is_array( $data ) &&
				! empty( $data['version'] ) &&
				! empty( $data['download_url'] ) &&
				0 === strpos( (string) $data['download_url'], 'https://' )
			) {
				$feed = $data;
			}
		}

		set_transient( TRACKR_BD_UPDATE_TRANSIENT, null === $feed ? array() : $feed, ( null === $feed ? 1 : 12 ) * HOUR_IN_SECONDS );

		return $feed;
	}

	/**
	 * Filter: add this plugin to the update list when the feed has a newer version.
	 *
	 * @param  object $transient The update_plugins transient.
	 * @return object
	 */
	public function check( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$feed = $this->feed();
		if ( null === $feed ) {
			return $transient;
		}

		$item = (object) array(
			'id'           => $this->basename(),
			'slug'         => self::SLUG,
			'plugin'       => $this->basename(),
			'new_version'  => (string) $feed['version'],
			'url'          => 'https://trackr.bd/docs',
			'package'      => (string) $feed['download_url'],
			'requires'     => isset( $feed['requires'] ) ? (string) $feed['requires'] : '',
			'tested'       => isset( $feed['tested'] ) ? (string) $feed['tested'] : '',
			'requires_php' => isset( $feed['requires_php'] ) ? (string) $feed['requires_php'] : '',
		);

		if ( version_compare( (string) $feed['version'], trackr_bd_version(), '>' ) ) {
			$transient->response[ $this->basename() ] = $item;
		} else {
			// Listed as up to date, so the "Enable auto-updates" link shows on the Plugins screen.
			$transient->no_update[ $this->basename() ] = $item;
		}

		return $transient;
	}

	/**
	 * Filter: the "View details" popup for this plugin.
	 *
	 * @param  false|object|array $result The result so far.
	 * @param  string             $action The plugins_api action.
	 * @param  object             $args   Arguments, with the slug.
	 * @return false|object|array
	 */
	public function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$feed = $this->feed();
		if ( null === $feed ) {
			return $result;
		}

		return (object) array(
			'name'          => 'Trackr BD – Server-side Tracking',
			'slug'          => self::SLUG,
			'version'       => (string) $feed['version'],
			'author'        => 'Trackr BD',
			'homepage'      => 'https://trackr.bd',
			'download_link' => (string) $feed['download_url'],
			'requires'      => isset( $feed['requires'] ) ? (string) $feed['requires'] : '',
			'tested'        => isset( $feed['tested'] ) ? (string) $feed['tested'] : '',
			'requires_php'  => isset( $feed['requires_php'] ) ? (string) $feed['requires_php'] : '',
			'sections'      => array(
				'changelog' => isset( $feed['changelog'] ) ? esc_html( (string) $feed['changelog'] ) : '',
			),
		);
	}
}
