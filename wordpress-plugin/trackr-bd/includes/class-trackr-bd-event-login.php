<?php
/**
 * Data Layer Event: login.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data Layer Event: login.
 */
class Trackr_BD_Event_Login {
	use Trackr_BD_Singleton;

	/**
	 * Cookie name.
	 *
	 * @var string
	 */
	const CHECK_NAME = 'trackr_bd_login';

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_WC_Helpers::instance()->is_enable_ecommerce() ) {
			return;
		}

		add_action( 'wp_login', array( $this, 'wp_login' ) );
		add_action( 'wp_footer', array( $this, 'wp_footer' ) );
	}

	/**
	 * WP login hook.
	 *
	 * @return void
	 */
	public function wp_login() {
		Trackr_BD_Helpers::set_session( self::CHECK_NAME, TRACKR_BD_FIELD_VALUE_YES );
	}

	/**
	 * WP footer hook.
	 *
	 * @return void
	 */
	public function wp_footer() {
		if ( ! Trackr_BD_Helpers::exists_session( self::CHECK_NAME, TRACKR_BD_FIELD_VALUE_YES ) ) {
			return;
		}

		$data_layer = array(
			'event' => Trackr_BD_Helpers::get_data_layer_event_name( 'login' ),
		);

		if ( Trackr_BD_WC_Helpers::instance()->is_enable_user_data() ) {
			$data_layer['user_data'] = Trackr_BD_WC_Helpers::instance()->get_data_layer_user_data();
		}
		Trackr_BD_Helpers::print_data_layer_event( $data_layer );
		Trackr_BD_Helpers::javascript_delete_cookie( self::CHECK_NAME );
	}
}
