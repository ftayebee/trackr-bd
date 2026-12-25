<?php

use PHPUnit\Framework\TestCase;

/** contact-form-7.js run in node against the event Contact Form 7 dispatches. */
class LeadScriptTest extends TestCase {

	private static function pushed( array $detail, string $other_listener = '', int $times = 1 ): array {
		$script = file_get_contents( __DIR__ . '/../trackr-bd/assets/js/contact-form-7.js' );
		$file   = tempnam( sys_get_temp_dir(), 'cf7' ) . '.js';
		file_put_contents(
			$file,
			// The browser runs window's capture listeners, the document's (GTM tags), then window's bubble listeners.
			'var on={},phases=[[],[]],window={dataLayer:[],addEventListener:function(n,f,c){on[n]=1;phases[c?0:1].push(f);}},console_=console.log;console.warn=function(){};var varTrackrBdLead={event:"Lead"};' . $script
			. ';for(var t=0;t<' . $times . ';t++){var e={detail:' . json_encode( $detail ) . '};phases[0].forEach(f=>f(e));' . $other_listener . ';phases[1].forEach(f=>f(e));}'
			. 'console_(JSON.stringify({names:Object.keys(on),layer:window.dataLayer}));'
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

	public function test_a_form_that_is_not_chosen_is_not_a_lead(): void {
		$out = self::pushed( array( 'contactFormId' => 7, 'apiResponse' => array( 'trackr_bd' => array( 'skip' => true ) ) ) );
		$this->assertSame( array(), $out['layer'] );
	}

	public function test_a_gtm_listener_that_pushes_the_same_event_leaves_one_lead(): void {
		$detail = array( 'contactFormId' => 7, 'apiResponse' => array( 'trackr_bd' => array( 'event_id' => 'generate_lead_abc' ) ) );

		$same = self::pushed( $detail, 'window.dataLayer.push({event:"Lead"})' );
		$this->assertSame( array( 'Lead' ), array_values( array_filter( array_column( $same['layer'], 'event' ) ) ) );

		$other = self::pushed( $detail, 'window.dataLayer.push({event:"cf7_sent"})' );
		$this->assertSame( array( 'cf7_sent', 'Lead' ), array_values( array_filter( array_column( $other['layer'], 'event' ) ) ) );
	}

	public function test_the_same_submission_heard_twice_is_one_lead(): void {
		$detail = array( 'contactFormId' => 7, 'apiResponse' => array( 'trackr_bd' => array( 'event_id' => 'generate_lead_abc' ) ) );
		$this->assertCount( 2, self::pushed( $detail, '', 2 )['layer'] );
	}
}
