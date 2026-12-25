<?php

use PHPUnit\Framework\TestCase;

/** contact-form-7.js run in node against the event Contact Form 7 dispatches. */
class LeadScriptTest extends TestCase {

	private static function pushed( array $detail ): array {
		$script = file_get_contents( __DIR__ . '/../trackr-bd/assets/js/contact-form-7.js' );
		$file   = tempnam( sys_get_temp_dir(), 'cf7' ) . '.js';
		file_put_contents(
			$file,
			'var on={},window={},document={addEventListener:function(n,f){on[n]=f;}},varTrackrBdLead={event:"Lead"};' . $script
			. ';on.wpcf7mailsent({detail:' . json_encode( $detail ) . '});console.log(JSON.stringify({names:Object.keys(on),layer:window.dataLayer}));'
		);
		$out = json_decode( (string) shell_exec( 'node ' . escapeshellarg( $file ) ), true );
		unlink( $file );
		return $out;
	}

	protected function setUp(): void {
		if ( 0 !== strpos( trim( (string) shell_exec( 'node --version 2>&1' ) ), 'v' ) ) {
			$this->markTestSkipped( 'node is not installed' );
		}
	}

	public function test_a_sent_message_is_one_lead(): void {
		$out = self::pushed(
			array(
				'contactFormId' => 7,
				'apiResponse'   => array(
					'trackr_bd' => array( 'event_id' => 'generate_lead_abc', 'form_name' => 'Ask a Question', 'user_data' => array( 'phone' => '12125550123' ) ),
				),
			)
		);

		$this->assertSame( array( 'wpcf7mailsent' ), $out['names'], 'listens for success only' );
		$this->assertCount( 2, $out['layer'] );
		$this->assertEquals(
			array(
				'event'       => 'Lead',
				'form_id'     => '7',
				'form_name'   => 'Ask a Question',
				'form_plugin' => 'contact-form-7',
				'event_id'    => 'generate_lead_abc',
				'user_data'   => array( 'phone' => '12125550123' ),
			),
			$out['layer'][1]
		);
	}

	public function test_a_response_without_our_data_still_counts(): void {
		$out = self::pushed( array( 'contactFormId' => 7 ) );
		$this->assertMatchesRegularExpression( '/^generate_lead_[a-f0-9]+$/', $out['layer'][1]['event_id'] );
	}
}
