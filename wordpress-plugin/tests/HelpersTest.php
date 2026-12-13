<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HelpersTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options'] = array();
	}

	public static function phones(): array {
		return array(
			'local with dash'          => array( '01712-345678', '8801712345678' ),
			'plus 880'                 => array( '+8801712345678', '8801712345678' ),
			'880 digits'               => array( '8801712345678', '8801712345678' ),
			'no leading zero'          => array( '1712345678', '8801712345678' ),
			'spaces'                   => array( '017 1234 5678', '8801712345678' ),
			'00 international prefix'  => array( '008801712345678', '8801712345678' ),
			'880 then the local zero'  => array( '+880 01712345678', '8801712345678' ),
			'non-BD keeps its digits'  => array( '+44 20 7946 0958', '442079460958' ),
			'empty'                    => array( '', '' ),
			'no digits at all'         => array( 'n/a', '' ),
		);
	}

	#[DataProvider('phones')]
	public function test_normalize_bd_phone( string $raw, string $expected ): void {
		$this->assertSame( $expected, Trackr_BD_Helpers::normalize_bd_phone( $raw ) );
	}

	public function test_event_id_is_deterministic_when_seeded(): void {
		$this->assertSame( 'purchase_123', Trackr_BD_Helpers::event_id( 'purchase', '123' ) );
		$this->assertSame( 'refund_123', Trackr_BD_Helpers::event_id( 'refund', 123 ) );
	}

	public function test_event_id_drops_characters_that_are_unsafe_in_a_js_string(): void {
		$this->assertSame( 'purchase_12scriptabc', Trackr_BD_Helpers::event_id( 'purchase', "12'</script>abc" ) );
	}

	public function test_event_id_is_random_when_unseeded(): void {
		$a = Trackr_BD_Helpers::event_id( 'add_to_cart' );
		$b = Trackr_BD_Helpers::event_id( 'add_to_cart' );
		$this->assertMatchesRegularExpression( '/^add_to_cart_[a-f0-9]{16}$/', $a );
		$this->assertNotSame( $a, $b );
	}

	public function test_webhook_url(): void {
		$this->assertNull( Trackr_BD_Helpers::webhook_url( '' ) );
		$this->assertNull( Trackr_BD_Helpers::webhook_url( '   ' ) );
		$this->assertSame( 'https://d.x.com/trackr/wp', Trackr_BD_Helpers::webhook_url( 'https://d.x.com/' ) );
		$this->assertSame( 'https://d.x.com/trackr/wp', Trackr_BD_Helpers::webhook_url( 'https://d.x.com' ) );
	}

	public function test_purchase_timing_defaults_to_checkout(): void {
		$this->assertSame( 'checkout', Trackr_BD_Helpers::purchase_timing() );
		update_option( 'trackr_bd_purchase_timing', 'confirmed' );
		$this->assertSame( 'confirmed', Trackr_BD_Helpers::purchase_timing() );
		update_option( 'trackr_bd_purchase_timing', 'nonsense' );
		$this->assertSame( 'checkout', Trackr_BD_Helpers::purchase_timing() );
	}

	public function test_user_data_phones_are_normalised(): void {
		$data = Trackr_BD_Helpers::normalize_user_data_phones(
			array(
				'billing_phone'  => '01712-345678',
				'shipping_phone' => '+8801812345678',
				'billing_email'  => 'a@example.com',
			)
		);
		$this->assertSame( '8801712345678', $data['billing_phone'] );
		$this->assertSame( '8801812345678', $data['shipping_phone'] );
		$this->assertSame( 'a@example.com', $data['billing_email'] );
	}
}
