<?php
/**
 * Front-end scripts: which inline renderer is enqueued for each setting, that
 * every file it points at exists, and that the bundled DOMPurify is enqueued
 * under its real version so caches pick up library updates.
 *
 * @group assets
 */
class Test_Frontend_Assets extends WP_UnitTestCase {

	/** @var array */
	private $options;

	public function set_up() {
		parent::set_up();
		$this->options = $GLOBALS['bodhi_svgs_options'];
		$GLOBALS['wp_scripts'] = new WP_Scripts();
	}

	public function tear_down() {
		$GLOBALS['bodhi_svgs_options'] = $this->options;
		$GLOBALS['wp_scripts']         = null;
		parent::tear_down();
	}

	private function enqueue( array $options ) {
		$GLOBALS['bodhi_svgs_options'] = array_merge( $this->options, $options );
		$GLOBALS['wp_scripts']         = new WP_Scripts();
		do_action( 'wp_enqueue_scripts' );
		return wp_scripts();
	}

	private function local_path( $src ) {
		return dirname( BODHI_SVGS_PLUGIN_FILE ) . '/' . ltrim( substr( strtok( $src, '?' ), strlen( BODHI_SVGS_PLUGIN_URL ) ), '/' );
	}

	public function test_nothing_is_enqueued_outside_advanced_mode() {
		$this->enqueue( array( 'advanced_mode' => '', 'sanitize_svg_front_end' => 'on' ) );

		$this->assertFalse( wp_script_is( 'bodhi_svg_inline', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'bodhi-dompurify-library', 'enqueued' ) );
	}

	public function data_renderers() {
		return array(
			'jQuery, minified'  => array( array(), 'js/min/svgs-inline-min.js', array( 'jquery' ) ),
			'jQuery, expanded'  => array( array( 'use_expanded_js' => 'on' ), 'js/svgs-inline.js', array( 'jquery' ) ),
			'vanilla, minified' => array( array( 'use_vanilla_js' => 'on' ), 'js/min/svgs-inline-vanilla-min.js', array() ),
			'vanilla, expanded' => array( array( 'use_vanilla_js' => 'on', 'use_expanded_js' => 'on' ), 'js/svgs-inline-vanilla.js', array() ),
		);
	}

	/**
	 * @dataProvider data_renderers
	 */
	public function test_renderer_file_and_dependencies( array $options, $file, array $deps ) {
		$scripts = $this->enqueue( array_merge( array( 'advanced_mode' => 'on', 'sanitize_svg_front_end' => 'on' ), $options ) );

		$this->assertTrue( wp_script_is( 'bodhi_svg_inline', 'enqueued' ) );
		$script = $scripts->registered['bodhi_svg_inline'];
		$this->assertStringEndsWith( $file, strtok( $script->src, '?' ) );
		$this->assertFileExists( $this->local_path( $script->src ) );
		$this->assertSame( $deps, $script->deps );
		$this->assertStringContainsString( 'frontSanitizationEnabled="on"', implode( '', $scripts->get_data( 'bodhi_svg_inline', 'after' ) ) );
	}

	public function test_dompurify_is_enqueued_under_its_bundled_version() {
		$scripts = $this->enqueue( array( 'advanced_mode' => 'on', 'sanitize_svg_front_end' => 'on' ) );

		$this->assertTrue( wp_script_is( 'bodhi-dompurify-library', 'enqueued' ) );
		$script = $scripts->registered['bodhi-dompurify-library'];
		$path   = $this->local_path( $script->src );
		$this->assertFileExists( $path );

		$this->assertSame( 1, preg_match( '/@license DOMPurify (\d+\.\d+\.\d+)/', file_get_contents( $path, false, null, 0, 300 ), $m ) );
		$this->assertSame( $m[1], $script->ver, 'Update the version in functions/enqueue.php when DOMPurify is updated.' );
		$this->assertStringNotContainsString( 'sourceMappingURL', file_get_contents( $path ) );
	}

	public function test_dompurify_is_not_enqueued_without_front_end_sanitizing() {
		$this->enqueue( array( 'advanced_mode' => 'on', 'sanitize_svg_front_end' => false ) );

		$this->assertTrue( wp_script_is( 'bodhi_svg_inline', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'bodhi-dompurify-library', 'enqueued' ) );
	}
}
