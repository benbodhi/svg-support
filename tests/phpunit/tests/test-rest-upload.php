<?php
/**
 * POST /wp/v2/media: the block editor's upload path. Covers multipart uploads
 * (how the editor sends files) and raw-body uploads (Content-Type:
 * image/svg+xml, as API clients send them), WordPress 6.8+'s check for image
 * types the server can't resize, and role restrictions.
 *
 * @group upload
 * @group rest
 * @group security
 */
class Test_REST_Upload extends WP_Test_REST_TestCase {

	const PAYLOAD = '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="20" onload="alert(1)"><script>alert(1)</script><text x="1" y="15">REST</text></svg>';

	/** @var array */
	private $options;

	/** @var array */
	private $tmp = array();

	public function set_up() {
		parent::set_up();
		$this->options = $GLOBALS['bodhi_svgs_options'];
		$GLOBALS['bodhi_svgs_options']['restrict']                 = array( 'administrator' );
		$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'none' );

		// Under the test suite core uploads multipart files with the action
		// 'wp_handle_mock_upload' (to skip is_uploaded_file()), so the prefilter
		// it runs is wp_handle_mock_upload_prefilter. On a real site it runs
		// wp_handle_upload_prefilter, which the plugin hooks: mirror that.
		add_filter( 'wp_handle_mock_upload_prefilter', 'bodhi_svgs_sanitize_svg' );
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

	private function login( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		// A real REST request defines REST_REQUEST, which the plugin's nonce
		// check exempts. It can't be defined per test, so send the media-form
		// nonce the check otherwise expects.
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'media-form' );
	}

	private function multipart_request() {
		$tmp = wp_tempnam( 'rest.svg' );
		file_put_contents( $tmp, self::PAYLOAD );
		$this->tmp[] = $tmp;

		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'rest.svg',
					'type'     => 'image/svg+xml',
					'tmp_name' => $tmp,
					'error'    => 0,
					'size'     => strlen( self::PAYLOAD ),
				),
			)
		);
		$request->set_header( 'Content-Disposition', 'attachment; filename=rest.svg' );
		return $request;
	}

	private function raw_request() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/svg+xml' );
		$request->set_header( 'Content-Disposition', 'attachment; filename=rest.svg' );
		$request->set_body( self::PAYLOAD );
		return $request;
	}

	private function assert_stored_sanitized( WP_REST_Response $response ) {
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		$data = $response->get_data();
		$this->assertSame( 'image/svg+xml', $data['mime_type'] );

		$stored = file_get_contents( get_attached_file( $data['id'] ) );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $stored );
		$this->assertStringNotContainsStringIgnoringCase( 'onload', $stored );
		$this->assertStringContainsString( 'REST', $stored );
	}

	public function test_multipart_upload_is_sanitized() {
		$this->login( 'administrator' );
		$this->assert_stored_sanitized( rest_get_server()->dispatch( $this->multipart_request() ) );
	}

	public function test_raw_body_upload_is_sanitized() {
		$this->login( 'administrator' );
		$this->assert_stored_sanitized( rest_get_server()->dispatch( $this->raw_request() ) );
	}

	public function test_restricted_role_is_refused() {
		$this->login( 'author' );

		foreach ( array( 'multipart' => $this->multipart_request(), 'raw' => $this->raw_request() ) as $kind => $request ) {
			$response = rest_get_server()->dispatch( $request );
			$this->assertGreaterThanOrEqual( 400, $response->get_status(), "$kind upload by an author must fail." );
		}

		$this->assertSame( 0, (int) ( new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'any', 'post_mime_type' => 'image/svg+xml', 'fields' => 'ids' ) ) )->found_posts );
	}
}
