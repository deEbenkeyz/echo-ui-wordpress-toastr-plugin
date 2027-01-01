<?php
/**
 * Updates from GitHub releases.
 *
 * @package Echo_UI_Toasts
 */

namespace Echo_UI_Toasts\Tests\Unit;

use Brain\Monkey\Functions;
use Echo_UI_Toastr_Updater;
use Echo_UI_Toasts\Tests\TestCase;

/**
 * Tests Echo_UI_Toastr_Updater.
 */
class UpdaterTest extends TestCase {
	const FILE = 'echo-ui-wordpress-toastr-plugin/echo-ui-wordpress-toastr-plugin.php';

	/**
	 * Cached release.
	 *
	 * @var mixed
	 */
	private $cache = false;

	/**
	 * Response code and body GitHub gives.
	 *
	 * @var array<int,mixed>
	 */
	private $response = array( 200, '' );

	/**
	 * Requests made.
	 *
	 * @var array<int,array<int,mixed>>
	 */
	private $requests = array();

	protected function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
			define( 'WEEK_IN_SECONDS', 604800 );
		}

		Functions\stubs(
			array(
				'wp_safe_remote_get'               => function ( $url, $args ) {
					$this->requests[] = array( $url, $args );
					return $this->response;
				},
				'wp_remote_retrieve_response_code' => static function ( $response ) {
					return $response[0];
				},
				'wp_remote_retrieve_body'          => static function ( $response ) {
					return $response[1];
				},
				'get_site_transient'               => function () {
					return $this->cache;
				},
				'set_site_transient'               => function ( $key, $value ) {
					$this->cache = $value;
					return true;
				},
				'wpautop'                          => static function ( $text ) {
					return "<p>$text</p>";
				},
			)
		);

		$this->release();
	}

	private function release( $changes = array() ) {
		$this->response = array(
			200,
			json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				array_merge(
					array(
						'version'      => '9.1.0',
						'requires'     => '6.0',
						'requires_php' => '7.4',
						'tested'       => '7.1',
						'released'     => '2027-01-02',
						'changelog'    => 'Faster <script>x</script>',
					),
					$changes
				)
			),
		);
	}

	private function check( $file = self::FILE ) {
		return ( new Echo_UI_Toastr_Updater() )->check( false, array(), $file );
	}

	public function test_offers_the_latest_release() {
		$update = $this->check();

		$this->assertSame( '9.1.0', $update['version'] );
		$this->assertSame(
			'https://github.com/deEbenkeyz/echo-ui-wordpress-toastr-plugin/releases/download/v9.1.0/echo-ui-wordpress-toastr-plugin-9.1.0.zip',
			$update['package']
		);
		$this->assertStringNotContainsString( 'example.test', $this->requests[0][1]['user-agent'] );
	}

	public function test_tested_version_covers_minor_releases() {
		Functions\when( 'get_bloginfo' )->justReturn( '7.1.5' );
		$this->assertSame( '7.1.5', $this->check()['tested'] );

		Functions\when( 'get_bloginfo' )->justReturn( '7.10' );
		$this->assertSame( '7.1', $this->check()['tested'] );
	}

	public function test_slug_follows_the_installed_folder() {
		Functions\when( 'plugin_basename' )->justReturn( 'toasts-main/echo-ui-wordpress-toastr-plugin.php' );
		$update = $this->check( 'toasts-main/echo-ui-wordpress-toastr-plugin.php' );

		$this->assertSame( 'toasts-main', $update['slug'] );
		$this->assertStringEndsWith( '/echo-ui-wordpress-toastr-plugin-9.1.0.zip', $update['package'] );
	}

	public function test_other_github_plugins_are_left_alone() {
		$this->assertFalse( $this->check( 'other/other.php' ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_the_file_cannot_choose_the_download() {
		$this->release( array( 'package' => 'https://evil.test/x.zip' ) );
		$this->assertStringStartsWith( Echo_UI_Toastr_Updater::REPOSITORY . '/releases/download/', $this->check()['package'] );

		$this->cache = false;
		$this->release( array( 'version' => '1.0/../../../evil' ) );
		$this->assertFalse( $this->check() );
	}

	public function test_failures_fall_back_to_the_last_good_copy() {
		$this->response = array( 404, 'Not Found' );
		$this->assertFalse( $this->check() );

		$this->release();
		$this->check();

		$this->response = array( 200, 'not json' );
		$this->assertSame( '9.1.0', $this->check()['version'] );
	}

	public function test_details_window_escapes_the_changelog() {
		$updater = new Echo_UI_Toastr_Updater();
		$args    = (object) array( 'slug' => dirname( self::FILE ) );
		$details = $updater->details( false, 'plugin_information', $args );

		$this->assertSame( '9.1.0', $details->version );
		$this->assertStringContainsString( '&lt;script&gt;', $details->sections['changelog'] );
		$this->assertFalse( $updater->details( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertFalse( $updater->details( false, 'query_plugins', (object) array() ) );
	}
}
