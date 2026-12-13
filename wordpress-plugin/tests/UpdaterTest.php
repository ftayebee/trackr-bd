<?php

use PHPUnit\Framework\TestCase;

class UpdaterTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['trackr_bd_test_transients'] = array();
		$GLOBALS['trackr_bd_test_requests']   = array();
	}

	private static function feed( string $version ): void {
		$GLOBALS['trackr_bd_test_http'] = function () use ( $version ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'version'      => $version,
						'download_url' => 'https://trackr.bd/downloads/trackr-bd.zip',
						'requires'     => '6.0',
						'tested'       => '6.7',
						'requires_php' => '7.4',
						'changelog'    => 'Fixes.',
					)
				),
			);
		};
	}

	public function test_a_newer_version_adds_an_update(): void {
		self::feed( '1.2.0' );

		$transient = Trackr_BD_Updater::instance()->check( (object) array( 'response' => array() ) );

		$this->assertArrayHasKey( 'trackr-bd/trackr-bd.php', $transient->response );
		$update = $transient->response['trackr-bd/trackr-bd.php'];
		$this->assertSame( '1.2.0', $update->new_version );
		$this->assertSame( 'https://trackr.bd/downloads/trackr-bd.zip', $update->package );
		$this->assertSame( 'trackr-bd', $update->slug );
	}

	public function test_the_same_version_adds_nothing(): void {
		self::feed( '1.0.0' );

		$transient = Trackr_BD_Updater::instance()->check( (object) array( 'response' => array() ) );

		$this->assertSame( array(), $transient->response );
	}

	public function test_the_feed_is_cached(): void {
		self::feed( '1.2.0' );

		Trackr_BD_Updater::instance()->check( (object) array( 'response' => array() ) );
		Trackr_BD_Updater::instance()->check( (object) array( 'response' => array() ) );

		$this->assertCount( 1, $GLOBALS['trackr_bd_test_requests'] );
		$this->assertSame( 'https://api.trackr.bd/api/v1/plugin/update', $GLOBALS['trackr_bd_test_requests'][0][0] );
	}

	public function test_a_package_that_is_not_https_is_ignored(): void {
		$GLOBALS['trackr_bd_test_http'] = function () {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode( array( 'version' => '9.0.0', 'download_url' => 'http://evil.example/x.zip' ) ),
			);
		};

		$transient = Trackr_BD_Updater::instance()->check( (object) array( 'response' => array() ) );

		$this->assertSame( array(), $transient->response );
	}

	public function test_plugin_information_for_our_slug(): void {
		self::feed( '1.2.0' );

		$info = Trackr_BD_Updater::instance()->plugins_api( false, 'plugin_information', (object) array( 'slug' => 'trackr-bd' ) );

		$this->assertSame( '1.2.0', $info->version );
		$this->assertSame( 'https://trackr.bd/downloads/trackr-bd.zip', $info->download_link );
		$this->assertFalse( Trackr_BD_Updater::instance()->plugins_api( false, 'plugin_information', (object) array( 'slug' => 'other' ) ) );
	}
}
