<?php

use PHPUnit\Framework\TestCase;

/** An order counts as sent only when the server container accepted it, so a paused or misconfigured one can be retried. */
class WebhookDeliveredTest extends TestCase {

	private static function response( int $code ): array {
		return array( 'response' => array( 'code' => $code ), 'body' => '' );
	}

	public function test_a_2xx_is_delivered(): void {
		$this->assertTrue( Trackr_BD_Helpers::is_webhook_delivered( self::response( 200 ) ) );
		$this->assertTrue( Trackr_BD_Helpers::is_webhook_delivered( self::response( 204 ) ) );
	}

	public function test_errors_and_other_codes_are_not(): void {
		foreach ( array( 403, 404, 500, 503, 301 ) as $code ) {
			$this->assertFalse( Trackr_BD_Helpers::is_webhook_delivered( self::response( $code ) ), (string) $code );
		}
		$this->assertFalse( Trackr_BD_Helpers::is_webhook_delivered( false ) );
		$this->assertFalse( Trackr_BD_Helpers::is_webhook_delivered( new WP_Error( 'x', 'down' ) ) );
	}
}
