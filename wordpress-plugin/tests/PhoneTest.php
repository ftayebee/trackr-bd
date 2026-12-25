<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Phone numbers get the calling code of their address's country; anything doubtful keeps its own digits. */
class PhoneTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options'] = array();
	}

	public static function phones(): array {
		return array(
			'US local'                         => array( '(212) 555-0123', 'US', '12125550123' ),
			'US with 1'                        => array( '1-212-555-0123', 'US', '12125550123' ),
			'US with +1'                       => array( '+1 212.555.0123', 'US', '12125550123' ),
			'US with extension'                => array( '212-555-0123 ext. 45', 'US', '12125550123' ),
			'US with x extension'              => array( '212-555-0123 x45', 'US', '12125550123' ),
			'US, too short'                    => array( '555-0123', 'US', '' ),
			'US, ten digits from 1'            => array( '1712345678', 'US', '1712345678' ),
			'US shop, foreign number'          => array( '+44 20 7946 0958', 'US', '442079460958' ),
			'US shop, foreign of ten digits'   => array( '+65 8123 4567', 'US', '6581234567' ),
			'US shop, dialled 011'             => array( '011 44 20 7946 0958', 'US', '442079460958' ),
			'US shop, Bangladeshi mobile'      => array( '01712-345678', 'US', '8801712345678' ),
			'US shop, +880 with a local zero'  => array( '+880 01712 345678', 'US', '8801712345678' ),
			'Canada'                           => array( '416 555 0123', 'CA', '14165550123' ),
			'UK local'                         => array( '020 7946 0958', 'GB', '442079460958' ),
			'UK landline from 01'              => array( '01632 960123', 'GB', '441632960123' ),
			'UK +44 (0)'                       => array( '+44 (0)20 7946 0958', 'GB', '442079460958' ),
			'India'                            => array( '98765 43210', 'IN', '919876543210' ),
			'India with 91'                    => array( '919876543210', 'IN', '919876543210' ),
			'Singapore'                        => array( '8123 4567', 'SG', '6581234567' ),
			'Bangladesh'                       => array( '01712-345678', 'BD', '8801712345678' ),
			'lower-case country'               => array( '2125550123', 'us', '12125550123' ),
			'unlisted country keeps digits'    => array( '01511 234567', 'DE', '01511234567' ),
			'no country is Bangladesh'         => array( '01712-345678', '', '8801712345678' ),
			'BD shop, US number'               => array( '+1 (212) 555-0123', 'BD', '12125550123' ),
			'BD shop, UK number dialled 00'    => array( '0044 20 7946 0958', 'BD', '442079460958' ),
			'BD with 880'                      => array( '+880 1712-345678', 'BD', '8801712345678' ),
			'BD, too short'                    => array( '01712', 'BD', '' ),
			'too long for any country'         => array( '12345678901234567890', 'US', '' ),
			'filler'                           => array( '000-000-0000', 'US', '' ),
			'an email in the phone field'      => array( 'ann@example.com', 'US', '' ),
			'nothing in it'                    => array( 'n/a', 'US', '' ),
		);
	}

	#[DataProvider('phones')]
	public function test_normalize( string $raw, string $country, string $expected ): void {
		$this->assertSame( $expected, Trackr_BD_Phone::normalize( $raw, $country ) );
	}

	public function test_the_setting_is_the_country_of_a_number_without_an_address(): void {
		update_option( 'trackr_bd_phone_country', 'US' );
		$this->assertSame( array( 'phone' => '12125550123' ), Trackr_BD_Helpers::normalize_user_data_phones( array( 'phone' => '212-555-0123' ) ) );
	}

	public function test_each_phone_uses_its_own_address(): void {
		$data = Trackr_BD_Helpers::normalize_user_data_phones(
			array(
				'billing_country'  => 'US',
				'billing_phone'    => '212-555-0123',
				'shipping_country' => 'GB',
				'shipping_phone'   => '020 7946 0958',
			)
		);
		$this->assertSame( '12125550123', $data['billing_phone'] );
		$this->assertSame( '442079460958', $data['shipping_phone'] );
	}

	public function test_shipping_without_a_country_uses_billing(): void {
		$data = Trackr_BD_Helpers::normalize_user_data_phones( array( 'billing_country' => 'US', 'shipping_phone' => '212-555-0123' ) );
		$this->assertSame( '12125550123', $data['shipping_phone'] );
	}

	public function test_sanitize_country(): void {
		$this->assertSame( 'US', Trackr_BD_Phone::sanitize_country( 'US' ) );
		$this->assertSame( '', Trackr_BD_Phone::sanitize_country( 'XX' ) );
		$this->assertSame( '', Trackr_BD_Phone::sanitize_country( array( 'US' ) ) );
	}
}
