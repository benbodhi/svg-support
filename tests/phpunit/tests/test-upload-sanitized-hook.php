<?php
/**
 * The bodhi_svgs_upload_sanitized filter (2.6.5): when it runs, what it is
 * given, and what a callback can and can't change.
 *
 * @group upload
 * @group rest
 * @group hooks
 */
class Test_Upload_Sanitized_Hook extends WP_Test_REST_TestCase {

	const PAYLOAD = '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="20" onload="alert(1)"><script>alert(1)</script><text x="1" y="15">HOOK</text></svg>';

	/** @var array */
	private $options;

	/** @var array */
	private $tmp = array();

	/** @var array Each call to the filter: context, request, and the file's bytes at that point. */
	private $calls = array();

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->options = $GLOBALS['bodhi_svgs_options'];
		$GLOBALS['bodhi_svgs_options']['restrict']                 = array( 'administrator' );
		$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'none' );

		// See Test_REST_Upload: the suite's multipart uploads run this prefilter.
		add_filter( 'wp_handle_mock_upload_prefilter', 'bodhi_svgs_sanitize_svg' );

		add_filter( 'bodhi_svgs_upload_sanitized', array( $this, 'record' ), 10, 3 );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// REST_REQUEST can't be defined per test, so send the nonce the
		// plugin's check expects outside a real REST request.
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'media-form' );
	}

	public function tear_down() {
		foreach ( $this->tmp as $path ) {
			if ( file_exists( $path ) ) {
				unlink( $path );
			}
		}
		unset( $_REQUEST['_wpnonce'] );
		$GLOBALS['bodhi_svgs_options'] = $this->options;
		$this->remove_added_uploads();
		parent::tear_down();
	}

	public function record( $file, $context, $request ) {
		$this->calls[] = array(
			'context' => $context,
			'request' => $request,
			'bytes'   => file_get_contents( $file['tmp_name'] ),
		);
		return $file;
	}

	private function temp_svg( $bytes = self::PAYLOAD ) {
		$tmp = wp_tempnam( 'hook.svg' );
		file_put_contents( $tmp, $bytes );
		$this->tmp[] = $tmp;
		return $tmp;
	}

	private function raw_request() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/svg+xml' );
		$request->set_header( 'Content-Disposition', 'attachment; filename=hook.svg' );
		$request->set_body( self::PAYLOAD );
		return $request;
	}

	private function multipart_request() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'hook.svg',
					'type'     => 'image/svg+xml',
					'tmp_name' => $this->temp_svg(),
					'error'    => 0,
					'size'     => strlen( self::PAYLOAD ),
				),
			)
		);
		$request->set_header( 'Content-Disposition', 'attachment; filename=hook.svg' );
		return $request;
	}

	private function stored_bytes( WP_REST_Response $response ) {
		return file_get_contents( get_attached_file( $response->get_data()['id'] ) );
	}

	/* ---- Context and arguments ---- */

	public function data_rest_requests() {
		return array(
			'raw body'  => array( 'raw_request' ),
			'multipart' => array( 'multipart_request' ),
		);
	}

	/**
	 * @dataProvider data_rest_requests
	 */
	public function test_rest_upload_runs_the_filter_with_its_request( $builder ) {
		$request  = $this->{$builder}();
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'rest', $this->calls[0]['context'] );
		$this->assertSame( $request, $this->calls[0]['request'] );
		$this->assertNull( bodhi_svgs_current_rest_request(), 'The request must be forgotten once it is handled.' );
	}

	/**
	 * @dataProvider data_rest_requests
	 */
	public function test_the_filter_sees_the_sanitized_file( $builder ) {
		rest_get_server()->dispatch( $this->{$builder}() );

		$this->assertStringContainsString( 'HOOK', $this->calls[0]['bytes'] );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $this->calls[0]['bytes'] );
		$this->assertStringNotContainsStringIgnoringCase( 'onload', $this->calls[0]['bytes'] );
	}

	public function test_sideload_runs_the_filter_without_a_request() {
		$id = media_handle_sideload( array( 'name' => 'hook.svg', 'tmp_name' => $this->temp_svg() ) );

		$this->assertIsInt( $id );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'sideload', $this->calls[0]['context'] );
		$this->assertNull( $this->calls[0]['request'] );
	}

	public function test_media_library_upload_runs_the_filter_as_upload() {
		$file = array(
			'name'     => 'hook.svg',
			'type'     => 'image/svg+xml',
			'tmp_name' => $this->temp_svg(),
			'error'    => 0,
			'size'     => strlen( self::PAYLOAD ),
		);

		$result = apply_filters( 'wp_handle_upload_prefilter', $file );

		$this->assertArrayNotHasKey( 'error', array_filter( $result ) );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( 'upload', $this->calls[0]['context'] );
		$this->assertNull( $this->calls[0]['request'] );
	}

	/* ---- What a callback can do ---- */

	public function test_setting_error_rejects_the_upload() {
		add_filter(
			'bodhi_svgs_upload_sanitized',
			function ( $file ) {
				$file['error'] = 'Not on this site.';
				return $file;
			},
			20
		);

		$response = rest_get_server()->dispatch( $this->raw_request() );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertStringContainsString( 'Not on this site.', wp_json_encode( $response->get_data() ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids' ) ) );
	}

	public function test_changing_name_renames_the_stored_file() {
		add_filter(
			'bodhi_svgs_upload_sanitized',
			function ( $file, $context ) {
				$file['name'] = $context . '-renamed.svg';
				return $file;
			},
			20,
			2
		);

		$response = rest_get_server()->dispatch( $this->multipart_request() );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'rest-renamed.svg', wp_basename( get_attached_file( $response->get_data()['id'] ) ) );
	}

	/* ---- What a callback can't do ---- */

	public function test_tmp_name_cannot_be_swapped_for_an_unsanitized_file() {
		$dirty = $this->temp_svg();
		add_filter(
			'bodhi_svgs_upload_sanitized',
			function ( $file ) use ( $dirty ) {
				$file['tmp_name'] = $dirty;
				return $file;
			},
			20
		);

		$response = rest_get_server()->dispatch( $this->multipart_request() );

		$this->assertSame( 201, $response->get_status() );
		$stored = $this->stored_bytes( $response );
		$this->assertStringContainsString( 'HOOK', $stored );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $stored );
	}

	public function test_a_non_array_return_is_ignored() {
		add_filter( 'bodhi_svgs_upload_sanitized', '__return_null', 20 );

		$response = rest_get_server()->dispatch( $this->raw_request() );

		$this->assertSame( 201, $response->get_status() );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $this->stored_bytes( $response ) );
	}

	/* ---- When it doesn't run ---- */

	public function test_not_run_when_the_role_skips_sanitization() {
		$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'administrator' );

		$response = rest_get_server()->dispatch( $this->multipart_request() );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array(), $this->calls );
	}

	public function test_not_run_for_other_file_types() {
		$file = array(
			'name'     => 'canola.jpg',
			'type'     => 'image/jpeg',
			'tmp_name' => DIR_TESTDATA . '/images/canola.jpg',
			'error'    => 0,
			'size'     => 1,
		);

		apply_filters( 'wp_handle_upload_prefilter', $file );

		$this->assertSame( array(), $this->calls );
	}

	public function test_not_run_when_sanitizing_fails() {
		$tmp  = $this->temp_svg( '<svg xmlns="http://www.w3.org/2000/svg"><unclosed' );
		$file = array(
			'name'     => 'broken.svg',
			'type'     => 'image/svg+xml',
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);

		$result = apply_filters( 'wp_handle_upload_prefilter', $file );

		$this->assertNotEmpty( $result['error'] );
		$this->assertSame( array(), $this->calls );
	}
}
