<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** GTM loads from the path the server container serves it at, once. */
class GtmLoaderTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_options']  = array(
			'trackr_bd_web_container_id'  => 'GTM-ABC1234',
			'trackr_bd_web_container_url' => 'https://data.shop.example.com',
		);
		$GLOBALS['trackr_bd_test_requests'] = array();
	}

	public function test_without_a_serving_path_it_is_gtm_js(): void {
		$this->assertSame( 'https://data.shop.example.com/gtm.js?id=GTM-ABC1234', Trackr_BD_Gtm_Loader::url() );
	}

	public function test_a_serving_path_replaces_gtm_js_and_the_id(): void {
		update_option( 'trackr_bd_gtm_serving_path', '/abc123' );
		$this->assertSame( 'https://data.shop.example.com/abc123/', Trackr_BD_Gtm_Loader::url() );

		update_option( 'trackr_bd_web_container_url', 'https://shop.example.com/metrics' );
		$this->assertSame( 'https://shop.example.com/metrics/abc123/', Trackr_BD_Gtm_Loader::url() );
	}

	public function test_google_has_no_serving_path(): void {
		update_option( 'trackr_bd_gtm_serving_path', '/abc123' );
		update_option( 'trackr_bd_web_container_url', '' );
		$this->assertSame( 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', Trackr_BD_Gtm_Loader::url() );
	}

	public static function paths(): array {
		return array(
			array( '/abc123', '/abc123' ),
			array( ' abc123/ ', '/abc123' ),
			array( 'https://data.shop.example.com/abc123/?l=x', '/abc123' ),
			array( 'https://shop.example.com/metrics/abc123/', '/abc123', 'https://shop.example.com/metrics' ),
			array( '/a/b-c_d.js', '/a/b-c_d.js' ),
			array( '', '' ),
			array( '/', '' ),
			array( '/gtm.js?id=GTM-ABC1234', '' ),
			array( null, '' ),
			array( "/a';alert(1)//", null ),
			array( '/a/../b', null ),
			array( '/a//b', null ),
			array( '<script>', null ),
		);
	}

	#[DataProvider('paths')]
	public function test_sanitize_path( $entered, $expected, string $server = 'https://data.shop.example.com' ): void {
		$this->assertSame( $expected, Trackr_BD_Gtm_Loader::sanitize_path( $entered, $server ) );
	}

	private static function answer( int $code, string $body ): string {
		$GLOBALS['trackr_bd_test_http'] = function () use ( $code, $body ) {
			return array( 'response' => array( 'code' => $code ), 'body' => $body );
		};
		return Trackr_BD_Gtm_Loader::problem();
	}

	public function test_the_check_reports_a_refused_path_and_a_wrong_container(): void {
		$this->assertStringContainsString( 'HTTP 400', self::answer( 400, '' ) );
		$this->assertSame( 'https://data.shop.example.com/gtm.js?id=GTM-ABC1234', $GLOBALS['trackr_bd_test_requests'][0][0] );
		$this->assertStringContainsString( 'not with the container GTM-ABC1234', self::answer( 200, 'x="GTM-OTHER99"' ) );
		$this->assertSame( '', self::answer( 200, 'x="GTM-ABC1234"' ) );
	}

	/** The printed snippet, run in node on a page that has the given scripts. Returns the script URLs it added. */
	private static function loaded( array $page_scripts = array(), string $layer = 'dataLayer', string $setup = '' ): array {
		ob_start();
		$class = new ReflectionClass( Trackr_BD_Tracking_Code::class );
		( new ReflectionMethod( Trackr_BD_Tracking_Code::class, 'print_default_gtm_code' ) )->invoke( $class->newInstanceWithoutConstructor() );
		preg_match( '#<script[^>]*>(.*)</script>#s', ob_get_clean(), $match );
		$js   = str_replace( "'script','dataLayer'", "'script'," . json_encode( $layer ), $match[1] );
		$file = tempnam( sys_get_temp_dir(), 'gtm' ) . '.js';
		file_put_contents(
			$file,
			'var added=[],me={type:"",src:"",text:' . json_encode( $js ) . '},window={},document={scripts:' . json_encode( $page_scripts ) . '.concat([me]),currentScript:me,'
			. 'getElementsByTagName:function(){return[{parentNode:{insertBefore:function(n){added.push(n.src)}}}]},createElement:function(){return{}}};'
			. $setup . $js . ';console.log(JSON.stringify(added));'
		);
		$out = json_decode( (string) shell_exec( 'node ' . escapeshellarg( $file ) ), true );
		unlink( $file );
		return $out;
	}

	public function test_the_snippet_requests_the_configured_url_once(): void {
		$this->assertSame( array( 'https://data.shop.example.com/gtm.js?id=GTM-ABC1234' ), self::loaded() );
		$this->assertSame( array( 'https://data.shop.example.com/gtm.js?id=GTM-ABC1234&l=other' ), self::loaded( array(), 'other' ) );

		update_option( 'trackr_bd_gtm_serving_path', '/abc123' );
		$this->assertSame( array( 'https://data.shop.example.com/abc123/' ), self::loaded() );
		$this->assertSame( array( 'https://data.shop.example.com/abc123/?l=other' ), self::loaded( array(), 'other' ) );
	}

	public function test_the_snippet_does_not_load_a_container_that_is_already_loading(): void {
		$inline = static function ( $id, $type = '' ) {
			return array( array( 'src' => '', 'type' => $type, 'text' => "w[l].push({'gtm.start':1})...'" . $id . "'" ) );
		};
		$this->assertSame( array(), self::loaded( $inline( 'GTM-ABC1234' ) ) );
		$this->assertSame( array(), self::loaded( array( array( 'src' => 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', 'type' => '', 'text' => '' ) ) ) );
		$this->assertSame( array(), self::loaded( array(), 'dataLayer', 'window.google_tag_manager={"GTM-ABC1234":{}};' ) );

		$this->assertCount( 1, self::loaded( $inline( 'GTM-OTHER99' ) ), 'another container is not ours' );
		$this->assertCount( 1, self::loaded( $inline( 'GTM-ABC1234', 'text/plain' ) ), 'a blocked script loads nothing' );
	}
}
