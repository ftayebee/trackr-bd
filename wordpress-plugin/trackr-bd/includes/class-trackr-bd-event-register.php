<?php
/**
 * Data Layer Event: register.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data Layer Event: register.
 */
class Trackr_BD_Event_Register {
	use Trackr_BD_Singleton;

	/**
	 * Cookie name.
	 *
	 * @var string
	 */
	const CHECK_NAME = 'trackr_bd_register';

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_WC_Helpers::instance()->is_enable_ecommerce() ) {
			return;
		}

		add_action( 'user_register', array( $this, 'user_register' ) );
		add_action( 'wp_footer', array( $this, 'wp_footer' ) );
	}

	/**
	 * WP login hook.
	 *
	 * @return void
	 */
	public function user_register() {
		Trackr_BD_Helpers::set_session( self::CHECK_NAME, TRACKR_BD_FIELD_VALUE_YES );
	}

	/**
	 * WP footer hook.
	 *
	 * Not on login_footer: wp-login.php prints no GTM snippet, so the flag
	 * waits for the first storefront page. user_register also fires when staff
	 * create a user in wp-admin, which puts the flag in their browser: an
	 * excluded role drops it without pushing, so it can't fire once they log out.
	 *
	 * @return void
	 */
	public function wp_footer() {
		if ( ! Trackr_BD_Helpers::exists_session( self::CHECK_NAME, TRACKR_BD_FIELD_VALUE_YES ) ) {
			return;
		}

		if ( Trackr_BD_Helpers::is_current_user_gtm_excluded() ) {
			Trackr_BD_Helpers::javascript_delete_cookie( self::CHECK_NAME );
			return;
		}

		$data_layer = array(
			'event' => Trackr_BD_Helpers::get_data_layer_event_name( 'sign_up' ),
		);

		if ( Trackr_BD_WC_Helpers::instance()->is_enable_user_data() ) {
			$data_layer['user_data'] = Trackr_BD_WC_Helpers::instance()->get_data_layer_user_data();
		}
		Trackr_BD_Helpers::print_data_layer_event( $data_layer );
		Trackr_BD_Helpers::javascript_delete_cookie( self::CHECK_NAME );
	}
}
