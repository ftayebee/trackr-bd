<?php
/**
 * Loads the plugin's helper classes with just enough of WordPress stubbed to call their pure functions.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['trackr_bd_test_options'] = array();

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['trackr_bd_test_options'] ) ? $GLOBALS['trackr_bd_test_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['trackr_bd_test_options'][ $name ] = $value;
	$GLOBALS['trackr_bd_test_autoload'][ $name ] = $autoload;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['trackr_bd_test_options'][ $name ] );
	return true;
}

define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['trackr_bd_test_transients'] = array();

function get_transient( $name ) {
	return array_key_exists( $name, $GLOBALS['trackr_bd_test_transients'] ) ? $GLOBALS['trackr_bd_test_transients'][ $name ] : false;
}

function set_transient( $name, $value, $ttl = 0 ) {
	$GLOBALS['trackr_bd_test_transients'][ $name ] = $value;
	return true;
}

function delete_transient( $name ) {
	unset( $GLOBALS['trackr_bd_test_transients'][ $name ] );
	return true;
}

// PHPUnit is borrowed from api/vendor, whose autoloader already defines Laravel's __(), which asks the container
// for a translator. Give it one that returns the text unchanged, like WordPress with no translation loaded.
if ( class_exists( 'Illuminate\\Container\\Container' ) && function_exists( '__' ) ) {
	Illuminate\Container\Container::getInstance()->instance(
		'translator',
		new class() {
			public function get( $key ) {
				return $key;
			}
		}
	);
} else {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function apply_filters( $hook, $value ) {
	return $value;
}

function add_filter() {}

function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function get_file_data( $file, $headers ) {
	return array( 'version' => '1.0.0' );
}

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/** Each test sets $GLOBALS['trackr_bd_test_http'] to a function( $url, $args ) returning a response array. */
$GLOBALS['trackr_bd_test_http']     = null;
$GLOBALS['trackr_bd_test_requests'] = array();

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['trackr_bd_test_requests'][] = array( $url, $args );
	return call_user_func( $GLOBALS['trackr_bd_test_http'], $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['trackr_bd_test_requests'][] = array( $url, $args );
	return call_user_func( $GLOBALS['trackr_bd_test_http'], $url, $args );
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? $response['response']['code'] : '';
}

function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? $response['body'] : '';
}

function plugin_dir_path( $file ) {
	return dirname( $file ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://shop.example.com/wp-content/plugins/trackr-bd/';
}

function add_action() {}

function esc_js( $text ) {
	return str_replace( "'", "\\'", (string) $text );
}

function is_plugin_active( $plugin ) {
	return false;
}

function get_plugins() {
	return array();
}

function add_option( $name, $value = '' ) {
	if ( ! array_key_exists( $name, $GLOBALS['trackr_bd_test_options'] ) ) {
		$GLOBALS['trackr_bd_test_options'][ $name ] = $value;
	}
	return true;
}

/** AJAX: the nonce action checked, the current user's capability, and responses thrown so a test can catch them. */
$GLOBALS['trackr_bd_test_nonce_action'] = null;
$GLOBALS['trackr_bd_test_can']          = true;

class Trackr_BD_Test_Json_Response extends Exception {
	public $success;
	public $data;
	public $status;

	public function __construct( $success, $data, $status ) {
		parent::__construct( 'json response' );
		$this->success = $success;
		$this->data    = $data;
		$this->status  = $status;
	}
}

function check_ajax_referer( $action, $query_arg = false ) {
	$GLOBALS['trackr_bd_test_nonce_action'] = $action;
	return 1;
}

function current_user_can( $capability ) {
	return $GLOBALS['trackr_bd_test_can'];
}

function wp_send_json_error( $data = null, $status = null ) {
	throw new Trackr_BD_Test_Json_Response( false, $data, $status );
}

function wp_send_json_success( $data = null, $status = null ) {
	throw new Trackr_BD_Test_Json_Response( true, $data, $status );
}

function remove_action() {}

function sanitize_text_field( $text ) {
	return trim( (string) $text );
}

function wp_unslash( $value ) {
	return $value;
}

/** Each test sets $GLOBALS['trackr_bd_test_did'] to the actions that have run in this "request". */
$GLOBALS['trackr_bd_test_did'] = array();

function did_action( $hook ) {
	return isset( $GLOBALS['trackr_bd_test_did'][ $hook ] ) ? $GLOBALS['trackr_bd_test_did'][ $hook ] : 0;
}

function wp_json_encode( $data, $options = 0 ) {
	return json_encode( $data, $options );
}

require __DIR__ . '/../trackr-bd/bootstrap.php';
require __DIR__ . '/../trackr-bd/includes/class-trackr-bd-helpers.php';
