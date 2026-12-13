<?php

use PHPUnit\Framework\TestCase;

class ConnectTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options']  = array();
		$GLOBALS['trackr_bd_test_requests'] = array();
	}

	private static function respond( int $code, $body ): void {
		$GLOBALS['trackr_bd_test_http'] = function () use ( $code, $body ) {
			return array(
				'response' => array( 'code' => $code ),
				'body'     => is_string( $body ) ? $body : json_encode( $body ),
			);
		};
	}

	public function test_a_200_saves_the_server_url_and_the_key(): void {
		self::respond(
			200,
			array(
				'public_id'      => 'ztiy0qna',
				'name'           => 'Boighar',
				'status'         => 'running',
				'region'         => 'global',
				'plan'           => 'pro',
				'builtin_url'    => 'https://ztiy0qna.trackr.bd',
				'server_url'     => 'https://data.shop.example.com',
				'custom_domains' => array( 'data.shop.example.com' ),
			)
		);

		$info = Trackr_BD_Connect::fetch( '  ctk_abc123def456  ' );

		$this->assertIsArray( $info );
		$this->assertSame( 'Boighar', $info['name'] );
		$this->assertSame( 'https://data.shop.example.com', get_option( 'trackr_bd_web_container_url' ) );
		$this->assertSame( 'ctk_abc123def456', get_option( 'trackr_bd_api_key' ) );
		$this->assertFalse( $GLOBALS['trackr_bd_test_autoload']['trackr_bd_api_key'], 'the key is not autoloaded' );

		[ $url, $args ] = $GLOBALS['trackr_bd_test_requests'][0];
		$this->assertSame( 'https://api.trackr.bd/api/v1/plugin/container', $url );
		$this->assertSame( 'Bearer ctk_abc123def456', $args['headers']['Authorization'] );
	}

	public function test_a_401_is_an_error_and_saves_nothing(): void {
		self::respond( 401, array( 'error' => 'invalid_api_key' ) );

		$result = Trackr_BD_Connect::fetch( 'ctk_wrong' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertStringContainsString( "That API key wasn't accepted", $result->get_error_message() );
		$this->assertFalse( get_option( 'trackr_bd_web_container_url' ) );
		$this->assertFalse( get_option( 'trackr_bd_api_key' ) );
	}

	public function test_an_empty_key_is_an_error_without_a_request(): void {
		$result = Trackr_BD_Connect::fetch( '   ' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array(), $GLOBALS['trackr_bd_test_requests'] );
	}

	public function test_a_response_without_a_server_url_is_an_error(): void {
		self::respond( 200, array( 'name' => 'x' ) );

		$this->assertInstanceOf( WP_Error::class, Trackr_BD_Connect::fetch( 'ctk_abc' ) );
	}

	public function test_the_saved_key_is_shown_masked(): void {
		update_option( 'trackr_bd_api_key', 'ctk_abcdefgh1234' );

		$this->assertSame( '••••1234', Trackr_BD_Connect::masked_key() );
	}
}
