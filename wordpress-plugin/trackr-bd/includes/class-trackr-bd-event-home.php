<?php
/**
 * Data Layer Event: home.
 *
 * @package    Trackr_BD
 * @subpackage Trackr_BD/includes
 * @since      2.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data Layer Event: home.
 */
class Trackr_BD_Event_Home {
	use Trackr_BD_Singleton;

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! Trackr_BD_WC_Helpers::instance()->is_enable_ecommerce() ) {
			return;
		}

		add_action( 'wp_footer', array( $this, 'wp_footer' ) );
	}

	/**
	 * WP footer hook.
	 *
	 * @return void
	 */
	public function wp_footer() {
		if ( '/' !== filter_input( INPUT_SERVER, 'REQUEST_URI', FILTER_DEFAULT ) ) {
			return;
		}

		$data_layer = array(
			'ecomm_pagetype' => 'home',
		);
		Trackr_BD_Helpers::print_data_layer_event( $data_layer );
	}
}
