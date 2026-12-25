<?php

use PHPUnit\Framework\TestCase;

/** Following the guide (Connect, GTM ID, Purchase timing) must leave ecommerce events and order webhooks working. */
class ActivateTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options'] = array();
	}

	private static function activate(): void {
		( new ReflectionMethod( Trackr_BD_Plugin_Activate::class, 'init' ) )->invoke( ( new ReflectionClass( Trackr_BD_Plugin_Activate::class ) )->newInstanceWithoutConstructor() );
	}

	/** Runs in its own process: the WooCommerce class can't be undefined again. */
	#[PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_activation_on_a_shop_turns_on_ecommerce_events_and_order_webhooks(): void {
		eval( 'class WooCommerce {}' );
		self::activate();

		foreach ( array( 'trackr_bd_data_layer_ecommerce', 'trackr_bd_data_layer_user_data', 'trackr_bd_data_layer_leads', 'trackr_bd_webhooks_enable', 'trackr_bd_webhooks_purchase', 'trackr_bd_webhooks_refund' ) as $option ) {
			$this->assertSame( 'yes', get_option( $option ), $option );
		}
		$this->assertSame( 'code', get_option( 'trackr_bd_placement' ) );
	}

	public function test_activation_without_a_shop_collects_no_customer_data_and_sends_no_webhooks(): void {
		self::activate();

		$this->assertSame(
			array(
				'trackr_bd_placement'        => 'code',
				'trackr_bd_data_layer_leads' => 'yes',
			),
			$GLOBALS['trackr_bd_test_options']
		);
	}

	public function test_an_existing_install_keeps_its_settings_and_gains_none(): void {
		$saved = array(
			'trackr_bd_version'              => '1.0.1',
			'trackr_bd_placement'            => 'disable',
			'trackr_bd_data_layer_user_data' => 'yes',
			'trackr_bd_webhooks_enable'      => '',
		);
		$GLOBALS['trackr_bd_test_options'] = $saved;

		self::activate();

		$this->assertSame( $saved, $GLOBALS['trackr_bd_test_options'] );
	}
}
