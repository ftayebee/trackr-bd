<?php
/**
 * Assets for admin.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Assets for admin.
 */
class Trackr_BD_Admin_Assets {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
	}

	/**
	 * Enqueue scripts
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts() {
		wp_register_script( 'vendor-jquery-validation', TRACKR_BD_URL . 'assets/vendors/jquery-validation/jquery.validate.min.js', array( 'jquery' ), trackr_bd_version(), true );

		wp_register_style( 'trackr-bd-admin', TRACKR_BD_URL . 'assets/css/admin-style.css', null, trackr_bd_version() );
		wp_register_script( 'trackr-bd-admin', TRACKR_BD_URL . 'assets/js/admin-javascript.js', array( 'vendor-jquery-validation' ), trackr_bd_version(), true );

		wp_localize_script(
			'trackr-bd-admin',
			'varTrackrBd',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'security' => wp_create_nonce( TRACKR_BD_ADMIN_AJAX_SECURITY ),
			)
		);
	}
}
