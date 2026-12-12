<?php
/**
 * Regression tests for the bugs the 2.6.5 test-suite audit found. Each test
 * fails on 2.6.4.
 *
 * @group regressions
 */
class Test_Audit_Regressions extends WP_UnitTestCase {

	const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="60" viewBox="0 0 120 60" onload="alert(1)"><script>alert(1)</script><rect width="120" height="60"/><text x="5" y="30">REGRESSION</text></svg>';

	/** @var array */
	private $options;

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$this->options = $GLOBALS['bodhi_svgs_options'];
		$GLOBALS['bodhi_svgs_options']['restrict']                 = array( 'administrator' );
		$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'none' );
	}

	public function tear_down() {
		$GLOBALS['bodhi_svgs_options'] = $this->options;
		$GLOBALS['current_screen']     = null;
		$GLOBALS['wp_scripts']         = null;
		$GLOBALS['wp_styles']          = null;
		remove_image_size( 'svgs_regression' );
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/** Sideload the test SVG through core as an administrator. */
	private function sideload() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$tmp = wp_tempnam( 'regression.svg' );
		file_put_contents( $tmp, self::SVG );
		$id = media_handle_sideload( array( 'name' => 'regression.svg', 'tmp_name' => $tmp ) );
		if ( file_exists( $tmp ) ) {
			unlink( $tmp );
		}

		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		return $id;
	}

	/* ---- The inline renderers must not replace String.prototype.endsWith ---- */

	public function data_renderer_files() {
		return array(
			'jQuery'           => array( 'js/svgs-inline.js' ),
			'jQuery, minified' => array( 'js/min/svgs-inline-min.js' ),
			'vanilla'          => array( 'js/svgs-inline-vanilla.js' ),
			'vanilla, min'     => array( 'js/min/svgs-inline-vanilla-min.js' ),
		);
	}

	/**
	 * 2.6.4 assigned its own endsWith() unconditionally, which dropped the
	 * position argument for every other script on the page. Only a polyfill
	 * guarded by a feature check is allowed.
	 *
	 * @dataProvider data_renderer_files
	 */
	public function test_renderer_never_overrides_native_endsWith( $file ) {
		$source = preg_replace( '/\s+/', '', file_get_contents( dirname( BODHI_SVGS_PLUGIN_FILE ) . '/' . $file ) );

		$assignments = substr_count( $source, 'String.prototype.endsWith=' );
		$guarded     = substr_count( $source, 'if(!String.prototype.endsWith){String.prototype.endsWith=' )
			+ substr_count( $source, 'String.prototype.endsWith||(String.prototype.endsWith=' );

		$this->assertSame( $assignments, $guarded, "$file assigns String.prototype.endsWith without checking for the native method." );
	}

	/* ---- No dead code on the Media Library screen ---- */

	/**
	 * 2.6.4 tried to start an output buffer on admin_init for the Media
	 * Library. admin_init runs before the screen is set, so it never did.
	 * The code is gone, and nothing on that hook may start a buffer.
	 */
	public function test_admin_init_starts_no_output_buffer_on_media_library() {
		set_current_screen( 'upload' );
		$level      = ob_get_level();
		$plugin_dir = wp_normalize_path( dirname( BODHI_SVGS_PLUGIN_FILE ) ) . '/';
		$ran        = 0;

		// Only the plugin's callbacks: core's own send headers.
		foreach ( $GLOBALS['wp_filter']['admin_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_string( $callback['function'] ) && function_exists( $callback['function'] ) ) {
					$file = wp_normalize_path( ( new ReflectionFunction( $callback['function'] ) )->getFileName() );
					if ( 0 === strpos( $file, $plugin_dir ) ) {
						call_user_func( $callback['function'] );
						$ran++;
					}
				}
			}
		}

		$this->assertGreaterThan( 0, $ran );

		$this->assertSame( $level, ob_get_level() );
		$this->assertFalse( has_filter( 'rest_pre_upload_file' ), 'rest_pre_upload_file is not a WordPress hook.' );
	}

	/* ---- Sizes registered with add_image_size() ---- */

	public function test_metadata_uses_registered_custom_image_sizes() {
		add_image_size( 'svgs_regression', 300, 200 );

		$meta = wp_get_attachment_metadata( $this->sideload() );

		$this->assertArrayHasKey( 'svgs_regression', $meta['sizes'] );
		$this->assertSame( 300, $meta['sizes']['svgs_regression']['width'] );
		// 120×60 scaled to 300 wide.
		$this->assertEquals( 150, $meta['sizes']['svgs_regression']['height'] );
		$this->assertSame( 'image/svg+xml', $meta['sizes']['svgs_regression']['mime-type'] );
	}

	/* ---- svg_allowed_tags / svg_allowed_attributes returning a non-array ---- */

	public function data_broken_allow_lists() {
		return array(
			'tags: null'        => array( 'svg_allowed_tags', '__return_null' ),
			'tags: string'      => array( 'svg_allowed_tags', '__return_empty_string' ),
			'attributes: false' => array( 'svg_allowed_attributes', '__return_false' ),
			'attributes: null'  => array( 'svg_allowed_attributes', '__return_null' ),
		);
	}

	/**
	 * In 2.6.4 a callback like this made every SVG upload a fatal TypeError.
	 * The library's own list is used instead, so uploads still sanitize.
	 *
	 * @dataProvider data_broken_allow_lists
	 */
	public function test_non_array_allow_list_falls_back_to_defaults( $hook, $callback ) {
		add_filter( $hook, $callback );

		$this->assertIsArray( bodhi_svg_tags::getTags() );
		$this->assertIsArray( bodhi_svg_attributes::getAttributes() );
		$this->assertContains( 'svg', bodhi_svg_tags::getTags() );

		$stored = file_get_contents( get_attached_file( $this->sideload() ) );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $stored );
		$this->assertStringNotContainsStringIgnoringCase( 'onload', $stored );
		$this->assertStringContainsString( 'REGRESSION', $stored );
	}

	public function test_array_allow_list_filters_still_apply() {
		add_filter(
			'svg_allowed_tags',
			function ( $tags ) {
				return array_values( array_diff( $tags, array( 'text' ) ) );
			}
		);

		$this->assertNotContains( 'text', bodhi_svg_tags::getTags() );

		$stored = file_get_contents( get_attached_file( $this->sideload() ) );
		$this->assertStringNotContainsString( 'REGRESSION', $stored );
	}

	/* ---- Settings sanitize given something that isn't an array ---- */

	public function test_settings_sanitize_keeps_saved_settings_for_a_scalar() {
		$saved = array(
			'restrict'                 => array( 'administrator', 'editor' ),
			'sanitize_svg_front_end'   => 'on',
			'sanitize_on_upload_roles' => array( 'none' ),
			'css_target'               => 'my-svg',
		);
		update_option( 'bodhi_svgs_settings', $saved );

		$out = bodhi_svgs_settings_sanitize( 'not-an-array' );

		$this->assertSame( $saved['restrict'], $out['restrict'] );
		$this->assertSame( 'on', $out['sanitize_svg_front_end'] );
		$this->assertSame( 'my-svg', $out['css_target'] );
	}

	public function test_settings_sanitize_treats_null_as_an_empty_form() {
		// options.php posts nothing when every box is unticked.
		$out = bodhi_svgs_settings_sanitize( null );

		$this->assertSame( array( 'none' ), $out['restrict'] );
		$this->assertSame( array( 'none' ), $out['sanitize_on_upload_roles'] );
		$this->assertFalse( $out['sanitize_svg_front_end'] );
	}

	public function test_saving_a_scalar_option_keeps_the_settings() {
		bodhi_svgs_register_settings();
		$saved = array(
			'restrict'                 => array( 'administrator' ),
			'sanitize_svg_front_end'   => 'on',
			'sanitize_on_upload_roles' => array( 'none' ),
		);
		update_option( 'bodhi_svgs_settings', $saved );

		update_option( 'bodhi_svgs_settings', 'garbage' );

		$stored = get_option( 'bodhi_svgs_settings' );
		$this->assertIsArray( $stored );
		$this->assertSame( array( 'administrator' ), $stored['restrict'] );
	}

	/* ---- Block editor script only on the post editor ---- */

	private function enqueue_block_editor_assets( $screen ) {
		$GLOBALS['bodhi_svgs_options']['advanced_mode'] = 'on';
		$GLOBALS['wp_scripts']                          = null;
		$GLOBALS['wp_styles']                           = null;
		wp_scripts();
		wp_styles();

		if ( $screen ) {
			set_current_screen( $screen );
		} else {
			$GLOBALS['current_screen'] = null;
		}

		bodhi_svgs_block_editor();
		return wp_scripts();
	}

	public function data_non_post_editors() {
		return array(
			'widgets'                   => array( 'widgets' ),
			'site editor'               => array( 'site-editor' ),
			'customizer (no screen set)' => array( null ),
		);
	}

	/**
	 * @dataProvider data_non_post_editors
	 */
	public function test_block_editor_script_is_not_loaded_outside_the_post_editor( $screen ) {
		$this->enqueue_block_editor_assets( $screen );

		$this->assertFalse( wp_script_is( 'bodhi-svgs-gutenberg-filters', 'enqueued' ) );
	}

	/**
	 * With the widgets editor open, core logs _doing_it_wrong() if the post
	 * editor's scripts are queued. WP_UnitTestCase fails on an unexpected one.
	 */
	public function test_widgets_screen_does_not_trigger_doing_it_wrong() {
		$this->enqueue_block_editor_assets( 'widgets' );
		wp_enqueue_script( 'wp-edit-widgets' );

		wp_check_widget_editor_deps();

		$this->assertFalse( wp_script_is( 'wp-editor', 'enqueued' ) );
	}

	public function test_block_editor_script_is_loaded_on_the_post_editor() {
		$scripts = $this->enqueue_block_editor_assets( 'post' );

		$this->assertTrue( wp_script_is( 'bodhi-svgs-gutenberg-filters', 'enqueued' ) );

		$deps = $scripts->registered['bodhi-svgs-gutenberg-filters']->deps;
		$this->assertNotContains( 'wp-edit-post', $deps );
		foreach ( $deps as $dep ) {
			$this->assertArrayHasKey( $dep, $scripts->registered, "Dependency $dep is not a registered script." );
		}
	}

	public function test_block_editor_script_is_not_loaded_outside_advanced_mode() {
		$this->enqueue_block_editor_assets( 'post' );
		$GLOBALS['bodhi_svgs_options']['advanced_mode'] = '';
		$GLOBALS['wp_scripts']                          = null;
		wp_scripts();

		bodhi_svgs_block_editor();

		$this->assertFalse( wp_script_is( 'bodhi-svgs-gutenberg-filters', 'enqueued' ) );
	}
}
