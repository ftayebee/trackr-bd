<?php

use PHPUnit\Framework\TestCase;

/**
 * Stock WooCommerce moves cash-on-delivery orders to Processing during checkout. With "when the order is confirmed",
 * that move is not the shop confirming the order, so it must not count as the Purchase.
 */
class CodCheckoutTest extends TestCase {

	private static function order( string $method ) {
		return new class( $method ) {
			private $method;

			public function __construct( $method ) {
				$this->method = $method;
			}

			public function get_payment_method() {
				return $this->method;
			}
		};
	}

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_did'] = array();
	}

	public function test_cod_during_classic_checkout_is_automatic(): void {
		$GLOBALS['trackr_bd_test_did'] = array( 'woocommerce_checkout_order_processed' => 1 );

		$this->assertTrue( Trackr_BD_Helpers::is_automatic_cod_processing( self::order( 'cod' ) ) );
	}

	public function test_cod_during_block_checkout_is_automatic(): void {
		$GLOBALS['trackr_bd_test_did'] = array( 'woocommerce_store_api_checkout_order_processed' => 1 );

		$this->assertTrue( Trackr_BD_Helpers::is_automatic_cod_processing( self::order( 'cod' ) ) );
	}

	public function test_cod_set_later_by_the_shop_counts(): void {
		$this->assertFalse( Trackr_BD_Helpers::is_automatic_cod_processing( self::order( 'cod' ) ) );
	}

	public function test_a_paid_gateway_during_checkout_counts(): void {
		$GLOBALS['trackr_bd_test_did'] = array( 'woocommerce_checkout_order_processed' => 1 );

		$this->assertFalse( Trackr_BD_Helpers::is_automatic_cod_processing( self::order( 'bkash' ) ) );
	}
}
