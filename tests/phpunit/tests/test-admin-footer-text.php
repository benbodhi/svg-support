<?php
/**
 * bodhi_svgs_admin_footer_text() is an admin_footer_text filter callback. It
 * must return the footer text, never echo it: a callback added after it gets
 * whatever it returns, and one with a string type hint (WPFront Scroll Top
 * 3.1.0) threw a fatal TypeError on null and broke the Media Library grid.
 *
 * @group admin
 */
class Test_Admin_Footer_Text extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}

	public function tear_down() {
		unset( $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	/**
	 * Run the filter the way admin-footer.php does, with a later callback that
	 * only accepts a string, and return what that callback received.
	 */
	private function filter_on_screen( $screen_id ) {
		set_current_screen( $screen_id );

		$received = null;
		$later    = function ( string $text ) use ( &$received ) {
			$received = $text;
			return $text;
		};
		add_filter( 'admin_footer_text', $later, 20 );

		ob_start();
		$result = apply_filters( 'admin_footer_text', 'Thank you for creating with WordPress.' );
		$output = ob_get_clean();

		remove_filter( 'admin_footer_text', $later, 20 );

		$this->assertSame( '', $output, 'The callback must not echo anything.' );
		$this->assertSame( $result, $received );

		return $result;
	}

	public function test_rating_text_is_returned_on_media_library() {
		$text = $this->filter_on_screen( 'upload' );

		$this->assertIsString( $text );
		$this->assertStringContainsString( 'SVG Support', $text );
		$this->assertStringContainsString( 'class="svgs-rating-link"', $text );
	}

	public function test_rating_text_is_returned_on_settings_page() {
		$text = $this->filter_on_screen( 'settings_page_svg-support' );

		$this->assertStringContainsString( 'class="svgs-rating-link"', $text );
	}

	public function test_default_text_is_passed_through_on_other_screens() {
		$this->assertSame(
			'Thank you for creating with WordPress.',
			$this->filter_on_screen( 'dashboard' )
		);
	}
}
