<?php
/**
 * Loads the plugin's helper classes with just enough of WordPress stubbed to call their pure functions.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['trackr_bd_test_options'] = array();

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['trackr_bd_test_options'] ) ? $GLOBALS['trackr_bd_test_options'][ $name ] : $default;
}

function update_option( $name, $value ) {
	$GLOBALS['trackr_bd_test_options'][ $name ] = $value;
	return true;
}

function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://shop.example.com/wp-content/plugins/trackr-bd/';
}

function add_action() {}

function wp_json_encode( $data, $options = 0 ) {
	return json_encode( $data, $options );
}

require __DIR__ . '/../trackr-bd/bootstrap.php';
require __DIR__ . '/../trackr-bd/includes/class-trackr-bd-helpers.php';
