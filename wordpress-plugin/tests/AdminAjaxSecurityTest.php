<?php

use PHPUnit\Framework\TestCase;

/** The admin AJAX actions are for administrators: a customer's account (which gets a frontend nonce) can't use them. */
class AdminAjaxSecurityTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options']      = array( 'trackr_bd_webhooks_container_url' => 'https://d.example.com', 'trackr_bd_webhooks_purchase' => 'yes' );
		$GLOBALS['trackr_bd_test_nonce_action'] = null;
		$GLOBALS['trackr_bd_test_requests']     = array();
	}

	private function call( callable $handler ): Trackr_BD_Test_Json_Response {
		try {
			$handler();
		} catch ( Trackr_BD_Test_Json_Response $response ) {
			return $response;
		}
		$this->fail( 'no JSON response' );
	}

	public function test_the_webhook_test_refuses_a_non_admin(): void {
		$GLOBALS['trackr_bd_test_can'] = false;
		$ajax                          = ( new ReflectionClass( Trackr_BD_Admin_Ajax::class ) )->newInstanceWithoutConstructor();

		$response = $this->call( array( $ajax, 'trackr_bd_webhook_test' ) );

		$this->assertFalse( $response->success );
		$this->assertSame( 403, $response->status );
	}

	public function test_the_admin_actions_use_their_own_nonce_not_the_frontend_one(): void {
		$GLOBALS['trackr_bd_test_can'] = false;
		$ajax                          = ( new ReflectionClass( Trackr_BD_Admin_Ajax::class ) )->newInstanceWithoutConstructor();
		$connect                       = ( new ReflectionClass( Trackr_BD_Connect::class ) )->newInstanceWithoutConstructor();

		$this->call( array( $ajax, 'trackr_bd_webhook_test' ) );
		$this->assertSame( TRACKR_BD_ADMIN_AJAX_SECURITY, $GLOBALS['trackr_bd_test_nonce_action'] );

		$this->call( array( $connect, 'ajax_connect' ) );
		$this->assertSame( TRACKR_BD_ADMIN_AJAX_SECURITY, $GLOBALS['trackr_bd_test_nonce_action'] );
		$this->assertNotSame( TRACKR_BD_AJAX_SECURITY, TRACKR_BD_ADMIN_AJAX_SECURITY );
	}

	protected function tearDown(): void {
		$GLOBALS['trackr_bd_test_can'] = true;
	}
}
