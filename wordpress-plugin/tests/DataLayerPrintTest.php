<?php

use PHPUnit\Framework\TestCase;

/**
 * Pages like the product page are often cached whole (LiteSpeed, WP Rocket, Cloudflare). An event ID printed by PHP
 * would then be the same for every visitor, and Meta would drop the repeats, so unseeded IDs are made in the browser.
 */
class DataLayerPrintTest extends TestCase {

	private static function printed( array $event ): string {
		ob_start();
		Trackr_BD_Helpers::print_data_layer_event( $event );
		return (string) ob_get_clean();
	}

	public function test_an_unseeded_event_id_is_made_in_the_browser(): void {
		$html = self::printed( array( 'event' => 'view_item', 'ecommerce' => array( 'value' => 5 ) ) );

		$this->assertDoesNotMatchRegularExpression( '/view_item_[a-f0-9]{16}/', $html, 'no ID baked into the HTML' );
		$this->assertStringContainsString( 'getRandomValues', $html );
		$this->assertStringContainsString( '"view_item_"', $html );
	}

	public function test_a_seeded_event_id_is_printed_as_is(): void {
		$html = self::printed( array( 'event' => 'purchase', 'event_id' => 'purchase_42' ) );

		$this->assertStringContainsString( '"event_id": "purchase_42"', $html );
		$this->assertStringNotContainsString( 'getRandomValues', $html );
	}

	public function test_the_suffix_is_left_out_of_the_id_name(): void {
		$html = self::printed( array( 'event' => 'view_item_trackr' ) );

		$this->assertStringContainsString( '"view_item_"', $html );
	}

	public function test_the_printed_script_makes_a_valid_id(): void {
		$node = trim( (string) shell_exec( 'node --version 2>&1' ) );
		if ( 0 !== strpos( $node, 'v' ) ) {
			$this->markTestSkipped( 'node is not installed' );
		}
		$html = self::printed( array( 'event' => 'view_item' ) );
		preg_match( '#<script[^>]*>(.*)</script>#s', $html, $m );
		$file = tempnam( sys_get_temp_dir(), 'dl' ) . '.js';
		file_put_contents( $file, 'var window = { crypto: globalThis.crypto }; var dataLayer;' . $m[1] . ';console.log(JSON.stringify(window.dataLayer));' );
		$out = json_decode( (string) shell_exec( 'node ' . escapeshellarg( $file ) ), true );
		unlink( $file );

		$this->assertSame( array( 'ecommerce' => null ), $out[0] );
		$this->assertMatchesRegularExpression( '/^view_item_[a-f0-9]{16}$/', $out[1]['event_id'] );
	}
}
