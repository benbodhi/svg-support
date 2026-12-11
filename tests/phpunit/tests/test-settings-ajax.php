<?php
/**
 * The settings screen's autosave endpoint (wp_ajax_bodhi_svgs_autosave):
 * nonce, capability and payload checks, and what it stores.
 *
 * @group settings
 * @group security
 */
class Test_Settings_Ajax extends WP_Ajax_UnitTestCase {

	private function call( array $post ) {
		$_POST = $post;
		try {
			$this->_handleAjax( 'bodhi_svgs_autosave' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return json_decode( $this->_last_response, true );
	}

	public function test_bad_nonce_is_rejected() {
		$this->_setRole( 'administrator' );
		$before = get_option( 'bodhi_svgs_settings' );

		$this->expectException( WPAjaxDieStopException::class );
		try {
			$this->call( array( 'nonce' => 'nope', 'bodhi_svgs_settings' => array( 'advanced_mode' => 'on' ) ) );
		} finally {
			$this->assertSame( $before, get_option( 'bodhi_svgs_settings' ) );
		}
	}

	public function test_user_without_manage_options_is_rejected() {
		$this->_setRole( 'editor' );
		$before = get_option( 'bodhi_svgs_settings' );

		$response = $this->call(
			array(
				'nonce'               => wp_create_nonce( 'bodhi_svgs_autosave' ),
				'bodhi_svgs_settings' => array( 'restrict' => array( 'editor' ) ),
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( $before, get_option( 'bodhi_svgs_settings' ) );
	}

	public function test_non_array_payload_is_rejected() {
		$this->_setRole( 'administrator' );
		$before = get_option( 'bodhi_svgs_settings' );

		$response = $this->call(
			array(
				'nonce'               => wp_create_nonce( 'bodhi_svgs_autosave' ),
				'bodhi_svgs_settings' => 'advanced_mode=on',
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( $before, get_option( 'bodhi_svgs_settings' ) );
	}

	public function test_valid_payload_is_sanitized_and_stored() {
		$this->_setRole( 'administrator' );

		$response = $this->call(
			array(
				'nonce'               => wp_create_nonce( 'bodhi_svgs_autosave' ),
				'bodhi_svgs_settings' => array(
					'advanced_mode'          => 'on',
					'restrict'               => array( 'administrator', 'editor' ),
					'css_target'             => 'my-svg"><script>alert(1)</script>',
					'sanitize_svg_front_end' => 'on',
				),
			)
		);

		$this->assertTrue( $response['success'] );

		$stored = get_option( 'bodhi_svgs_settings' );
		$this->assertSame( 'on', $stored['advanced_mode'] );
		$this->assertSame( array( 'administrator', 'editor' ), $stored['restrict'] );
		$this->assertSame( 'on', $stored['sanitize_svg_front_end'] );
		$this->assertSame( array( 'none' ), $stored['sanitize_on_upload_roles'] );
		$this->assertStringNotContainsString( '<', $stored['css_target'] );
		$this->assertStringNotContainsString( '"', $stored['css_target'] );
	}

	/** Saving twice must not change the stored value: update_option() runs the sanitize callback again. */
	public function test_sanitize_callback_is_idempotent() {
		$once  = bodhi_svgs_settings_sanitize(
			array(
				'css_target' => 'a"b<c>&d',
				'restrict'   => 'administrator',
			)
		);
		$twice = bodhi_svgs_settings_sanitize( $once );

		$this->assertSame( $once['restrict'], $twice['restrict'] );
		$this->assertSame( $once['sanitize_on_upload_roles'], $twice['sanitize_on_upload_roles'] );
		$this->assertSame( $once['sanitize_svg_front_end'], $twice['sanitize_svg_front_end'] );
	}
}
