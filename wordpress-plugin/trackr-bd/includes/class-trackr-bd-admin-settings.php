<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * The admin-specific functionality of the plugin.
 */
class Trackr_BD_Admin_Settings {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_filter( 'plugin_action_links', array( $this, 'plugin_action_links' ), 10, 2 );
	}

	/**
	 * Add settings menu.
	 *
	 * @since 1.0.0
	 */
	public function admin_init() {

		switch ( self::get_settings_tab() ) :
			case 'data-layer':
				Trackr_BD_Admin_Settings_Data_Layer::tab();
				break;
			case Trackr_BD_Admin_Settings_Webhooks::TAB:
				Trackr_BD_Admin_Settings_Webhooks::tab();
				break;
			case 'general':
			default:
				Trackr_BD_Admin_Settings_General::tab();
				break;
		endswitch;
	}

	/**
	 * Add settings menu.
	 *
	 * @since    1.0.0
	 */
	public function admin_menu() {
		add_options_page(
			__( 'Trackr BD – Server-side Tracking', 'trackr-bd' ),
			__( 'Trackr BD', 'trackr-bd' ),
			'manage_options',
			TRACKR_BD_ADMIN_SLUG,
			function() {
				wp_enqueue_style( 'trackr-bd-admin' );
				wp_enqueue_script( 'trackr-bd-admin' );

				load_template( TRACKR_BD_PATH . 'templates/class-trackr-bd-admin.php', false );
			},
			27
		);
	}

	/**
	 * Add plugin links.
	 *
	 * @param array  $links Links.
	 * @param string $file File.
	 *
	 * @return mixed
	 */
	public function plugin_action_links( $links, $file ) {
		if ( strpos( $file, '/trackr-bd.php' ) === false ) {
			return $links;
		}

		$settings_link = '<a href="' . menu_page_url( TRACKR_BD_ADMIN_SLUG, false ) . '">' . esc_html__( 'Settings', 'trackr-bd' ) . '</a>';

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Return settings tab.
	 *
	 * @return string
	 */
	public static function get_settings_tab() {
		$tab = filter_input( INPUT_GET, 'tab', FILTER_DEFAULT );
		if ( ! empty( $tab ) ) {
			return $tab;
		}
		$tab = filter_input( INPUT_POST, 'tab', FILTER_DEFAULT );
		if ( ! empty( $tab ) ) {
			return $tab;
		}
		return 'general';
	}
}
