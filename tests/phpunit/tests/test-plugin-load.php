<?php
/**
 * The plugin must load without a notice, warning or deprecation from its own
 * files on every supported PHP version. tests/phpunit/bootstrap.php records
 * them while svg-support.php is required, because PHPUnit only converts them
 * to failures inside a test.
 *
 * @group load
 */
class Test_Plugin_Load extends WP_UnitTestCase {

	public function test_plugin_loads_without_php_errors() {
		$this->assertSame( array(), $GLOBALS['svgs_test_load_errors'] ?? null );
	}

	public function test_version_constant_matches_header() {
		$header = get_file_data( BODHI_SVGS_PLUGIN_FILE, array( 'Version' => 'Version' ) );
		$this->assertSame( $header['Version'], BODHI_SVGS_VERSION );
	}

	/**
	 * Load-time defaults: a fresh install restricts uploads to administrators,
	 * sanitizes on the front end and lets nobody bypass upload sanitization.
	 */
	public function test_fresh_install_defaults_are_secure() {
		$options = get_option( 'bodhi_svgs_settings' );

		$this->assertSame( array( 'administrator' ), $options['restrict'] );
		$this->assertSame( 'on', $options['sanitize_svg_front_end'] );
		$this->assertSame( array(), $options['sanitize_on_upload_roles'] );
	}
}
