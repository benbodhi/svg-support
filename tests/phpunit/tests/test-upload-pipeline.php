<?php
/**
 * End to end through core's own upload code (media_handle_sideload(), which
 * runs wp_handle_sideload(), the MIME and extension checks and attachment
 * metadata), rather than calling the plugin's prefilter directly. Covers who
 * may upload an SVG under the "Restrict to roles" setting, what gets stored
 * and how the attachment then renders.
 *
 * @group upload
 * @group security
 */
class Test_Upload_Pipeline extends WP_UnitTestCase {

	const PAYLOAD = '<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="120" height="60" viewBox="0 0 120 60" onload="alert(1)">
  <script>alert(document.domain)</script>
  <rect width="120" height="60" fill="#c00"/>
  <text x="10" y="35">PIPELINE</text>
</svg>';

	/** @var array */
	private $options;

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->options = $GLOBALS['bodhi_svgs_options'];
		$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'none' );
	}

	public function tear_down() {
		$GLOBALS['bodhi_svgs_options'] = $this->options;
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/** Sideload $bytes as $name, as a new user with $role, with uploads restricted to $restrict. */
	private function sideload_as( $role, array $restrict, $name = 'pipeline.svg', $bytes = self::PAYLOAD ) {
		$GLOBALS['bodhi_svgs_options']['restrict'] = $restrict;
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$tmp = wp_tempnam( $name );
		file_put_contents( $tmp, $bytes );

		$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ) );
		if ( file_exists( $tmp ) ) {
			unlink( $tmp );
		}
		return $id;
	}

	public function test_allowed_role_upload_is_stored_sanitized() {
		$id = $this->sideload_as( 'administrator', array( 'administrator' ) );

		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		$this->assertSame( 'image/svg+xml', get_post_mime_type( $id ) );

		$stored = file_get_contents( get_attached_file( $id ) );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $stored );
		$this->assertStringNotContainsStringIgnoringCase( 'onload', $stored );
		$this->assertStringContainsString( 'PIPELINE', $stored );
	}

	public function test_attachment_renders_with_dimensions_and_no_srcset() {
		$id = $this->sideload_as( 'administrator', array( 'administrator' ) );
		$this->assertIsInt( $id );

		$meta = wp_get_attachment_metadata( $id );
		$this->assertSame( 120, $meta['width'] );
		$this->assertSame( 60, $meta['height'] );

		$src = wp_get_attachment_image_src( $id, 'full' );
		$this->assertStringEndsWith( '.svg', $src[0] );
		$this->assertSame( array( 120, 60 ), array( $src[1], $src[2] ) );

		$html = wp_get_attachment_image( $id, 'full' );
		$this->assertStringContainsString( '.svg"', $html );
		$this->assertStringNotContainsString( 'srcset', $html );

		$js = wp_prepare_attachment_for_js( $id );
		$this->assertSame( 120, (int) $js['sizes']['full']['width'] );
		$this->assertSame( 60, (int) $js['sizes']['full']['height'] );
	}

	public function data_role_restrictions() {
		return array(
			'editor, admins only'         => array( 'editor', array( 'administrator' ), false ),
			'author, admins only'         => array( 'author', array( 'administrator' ), false ),
			'editor, admins and editors'  => array( 'editor', array( 'administrator', 'editor' ), true ),
			'author, admins and authors'  => array( 'author', array( 'administrator', 'author' ), true ),
			'subscriber, subscribers'     => array( 'subscriber', array( 'subscriber' ), false ),
		);
	}

	/**
	 * @dataProvider data_role_restrictions
	 */
	public function test_role_restriction( $role, array $restrict, $allowed ) {
		$id = $this->sideload_as( $role, $restrict );

		if ( $allowed ) {
			$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
			$this->assertStringNotContainsStringIgnoringCase( '<script', file_get_contents( get_attached_file( $id ) ) );
		} else {
			$this->assertWPError( $id, "A $role must not be able to upload an SVG when uploads are restricted to " . implode( ', ', $restrict ) . '.' );
		}
	}

	public function test_non_svg_uploads_are_untouched_for_restricted_roles() {
		$bytes = file_get_contents( DIR_TESTDATA . '/images/canola.jpg' );
		$id    = $this->sideload_as( 'editor', array( 'administrator' ), 'canola.jpg', $bytes );

		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $id ) );
		$this->assertSame( $bytes, file_get_contents( get_attached_file( $id ) ) );
	}

	public function test_svg_with_a_disguised_extension_is_rejected() {
		$id = $this->sideload_as( 'administrator', array( 'administrator' ), 'innocent.png' );

		$this->assertWPError( $id );
	}
}
