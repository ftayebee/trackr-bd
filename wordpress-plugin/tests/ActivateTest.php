<?php

use PHPUnit\Framework\TestCase;

/** Following the guide (Connect, GTM ID, Purchase timing) must leave ecommerce events and order webhooks working. */
class ActivateTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options'] = array();
	}

	public function test_activation_turns_on_ecommerce_events_and_order_webhooks(): void {
		( new ReflectionMethod( Trackr_BD_Plugin_Activate::class, 'init' ) )->invoke( ( new ReflectionClass( Trackr_BD_Plugin_Activate::class ) )->newInstanceWithoutConstructor() );

		foreach ( array( 'trackr_bd_data_layer_ecommerce', 'trackr_bd_data_layer_user_data', 'trackr_bd_data_layer_leads', 'trackr_bd_webhooks_enable', 'trackr_bd_webhooks_purchase', 'trackr_bd_webhooks_refund' ) as $option ) {
			$this->assertSame( 'yes', get_option( $option ), $option );
		}
		$this->assertSame( 'code', get_option( 'trackr_bd_placement' ) );
	}

	public function test_reactivation_keeps_what_the_admin_turned_off(): void {
		update_option( 'trackr_bd_webhooks_enable', '' );

		( new ReflectionMethod( Trackr_BD_Plugin_Activate::class, 'init' ) )->invoke( ( new ReflectionClass( Trackr_BD_Plugin_Activate::class ) )->newInstanceWithoutConstructor() );

		$this->assertSame( '', get_option( 'trackr_bd_webhooks_enable' ) );
	}
}
