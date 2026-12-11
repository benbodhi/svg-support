<?php
/**
 * Every hook callback the plugin registers has a contract here, so an
 * untested hook can't ship again. 2.6.4 shipped bodhi_svgs_admin_footer_text()
 * echoing from a filter, which passed null to every later admin_footer_text
 * callback and took the Media Library down with a fatal TypeError in another
 * plugin.
 *
 * - test_every_registered_callback_has_a_contract fails when a callback is
 *   added (or moved to another hook) without an entry in filters() or ACTIONS.
 * - test_filter_contract calls each filter callback with typical arguments
 *   that are NOT about an SVG and checks it prints nothing and returns the
 *   value unchanged (or the type the hook expects).
 * - test_core_hook_names_exist checks that every core hook the plugin uses is
 *   still fired by WordPress, so a renamed or removed hook can't silently turn
 *   a feature off.
 *
 * @group hooks
 */
class Test_Hook_Contracts extends WP_UnitTestCase {

	/**
	 * Action callbacks: return values are ignored, so they only need to be
	 * known. Keyed "hook|callback".
	 */
	const ACTIONS = array(
		'init|bodhi_svgs_register_meta',
		'admin_init|bodhi_svgs_register_settings',
		'admin_init|bodhi_svgs_remove_old_sanitize_setting',
		'admin_init|bodhi_svgs_advanced_mode',
		'admin_init|bodhi_svgs_display_thumbs',
		'admin_init|bodhi_svgs_version_updates',
		'admin_menu|bodhi_svgs_admin_menu',
		'load-settings_page_svg-support|bodhi_svgs_help_tab',
		'admin_enqueue_scripts|bodhi_svgs_admin_css',
		'admin_enqueue_scripts|bodhi_svgs_admin_settings_assets',
		'enqueue_block_editor_assets|bodhi_svgs_block_editor',
		'wp_enqueue_scripts|bodhi_svgs_frontend_js',
		'wp_enqueue_scripts|bodhi_svgs_frontend_css',
		'wp_enqueue_scripts|bodhi_svgs_inline',
		'save_post|bodhi_svgs_save_featured_image_meta',
		'shutdown|bodhi_svgs_sanitize_remaining_upload_bits',
		'add_attachment|bodhi_svgs_sanitize_upload_bits_attachment',
		'wp_ajax_bodhi_svgs_autosave|bodhi_svgs_autosave_settings',
		'wp_ajax_bodhi_svgs_featured_image_inline_toggle|bodhi_svgs_featured_image_inline_toggle',
		'activate_svg-support/svg-support.php|bodhi_svgs_plugin_activation',
		'deactivate_svg-support/svg-support.php|bodhi_svgs_plugin_deactivation',
		// Core fires rest_insert_attachment with do_action(); the plugin
		// registers it with add_filter(), which works the same.
		'rest_insert_attachment|bodhi_svgs_rest_insert_attachment',
	);

	/**
	 * Core hooks the plugin uses that core does not fire. Each entry is a
	 * known issue: the callback is dead code. Remove the entry when the hook
	 * is fixed or dropped.
	 */
	const KNOWN_UNFIRED_HOOKS = array(
		// Not a core hook in any version: bodhi_svgs_rest_pre_upload() never
		// runs. REST uploads are still sanitized by the upload prefilters.
		'rest_pre_upload_file',
	);

	/**
	 * Core hooks whose names core builds at run time, with the template it
	 * uses in the source.
	 */
	const DYNAMIC_CORE_HOOKS = array(
		'wp_handle_upload_prefilter'   => '"{$action}_prefilter"',
		'wp_handle_sideload_prefilter' => '"{$action}_prefilter"',
	);

	/** @var int */
	private static $png_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$png_id = $factory->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'file'           => '2026/12/photo.png',
				'post_title'     => 'photo',
			)
		);
	}

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// register_setting() runs on admin_init, which tests don't fire.
		bodhi_svgs_register_settings();

		// bodhi_svgs_auto_insert_class() is only declared when Advanced Mode is
		// on as the file loads, and the suite loads the plugin with defaults.
		if ( ! function_exists( 'bodhi_svgs_auto_insert_class' ) ) {
			$options                                       = $GLOBALS['bodhi_svgs_options'];
			$GLOBALS['bodhi_svgs_options']['advanced_mode'] = 'on';
			include dirname( BODHI_SVGS_PLUGIN_FILE ) . '/functions/attribute-control.php';
			$GLOBALS['bodhi_svgs_options'] = $options;
		}
	}

	public function tear_down() {
		unset( $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	/**
	 * Filter contracts, keyed "hook|callback". Each case gives the arguments
	 * (a closure, so it can use fixtures) and the expected return: 'same'
	 * (returned unchanged) or a callable that asserts on the result.
	 */
	private function filters() {
		$png  = self::$png_id;
		$tmp  = get_temp_dir();
		$same = 'same';

		return array(
			'admin_footer_text|bodhi_svgs_admin_footer_text' => array(
				'dashboard'     => array( fn() => array( 'Thank you.' ), $same ),
				'media library' => array(
					function () {
						set_current_screen( 'upload' );
						return array( 'Thank you.' );
					},
					fn( $r ) => $this->assertStringContainsString( 'svgs-rating-link', $r ),
				),
			),
			// Registered by register_setting() on admin_init.
			'sanitize_option_bodhi_svgs_settings|bodhi_svgs_settings_sanitize' => array(
				'array' => array(
					fn() => array( array( 'restrict' => array( 'administrator' ) ) ),
					fn( $r ) => $this->assertSame( array( 'administrator' ), $r['restrict'] ),
				),
			),
			'plugin_action_links_svg-support/svg-support.php|bodhi_svgs_plugin_action_links' => array(
				'adds settings' => array(
					fn() => array( array( 'deactivate' => '<a>Deactivate</a>' ) ),
					function ( $r ) {
						$this->assertSame( '<a>Deactivate</a>', $r['deactivate'] );
						$this->assertStringContainsString( 'page=svg-support', $r[0] );
					},
				),
			),
			'plugin_row_meta|bodhi_svgs_plugin_meta_links' => array(
				'other plugin' => array( fn() => array( array( 'a' ), 'akismet/akismet.php' ), $same ),
				'this plugin'  => array(
					fn() => array( array( 'a' ), plugin_basename( BODHI_SVGS_PLUGIN_FILE ) ),
					fn( $r ) => $this->assertCount( 4, $r ),
				),
			),
			'upload_mimes|bodhi_svgs_multisite_settings' => array(
				'passthrough' => array( fn() => array( array( 'jpg|jpeg|jpe' => 'image/jpeg' ) ), $same ),
			),
			'upload_mimes|bodhi_svgs_upload_mimes' => array(
				'admin gets svg' => array(
					fn() => array( array( 'jpg|jpeg|jpe' => 'image/jpeg' ) ),
					function ( $r ) {
						$this->assertSame( 'image/jpeg', $r['jpg|jpeg|jpe'] );
						$this->assertSame( 'image/svg+xml', $r['svg'] );
					},
				),
			),
			'wp_check_filetype_and_ext|bodhi_svgs_upload_check' => array(
				'png'        => array( fn() => array( array( 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => false ), $tmp . 'x.png', 'x.png', null ), $same ),
				'unresolved' => array( fn() => array( array( 'ext' => false, 'type' => false, 'proper_filename' => false ), $tmp . 'x.exe', 'x.exe', null ), $same ),
			),
			'wp_check_filetype_and_ext|bodhi_svgs_allow_svg_upload' => array(
				'png' => array( fn() => array( array( 'ext' => 'png', 'type' => 'image/png', 'proper_filename' => false ), $tmp . 'x.png', 'x.png', null ), $same ),
			),
			'wp_prevent_unsupported_mime_type_uploads|bodhi_svgs_allow_unsupported_svg_upload' => array(
				'png'     => array( fn() => array( true, 'image/png' ), $same ),
				'unknown' => array( fn() => array( true, null ), $same ),
				'svg'     => array( fn() => array( true, 'image/svg+xml' ), fn( $r ) => $this->assertFalse( $r ) ),
			),
			'wp_prepare_attachment_for_js|bodhi_svgs_response_for_svg' => array(
				'png' => array(
					fn() => array( wp_prepare_attachment_for_js( $png ), get_post( $png ), array() ),
					$same,
				),
			),
			'wp_generate_attachment_metadata|bodhi_svgs_generate_svg_attachment_metadata' => array(
				'png' => array( fn() => array( array( 'width' => 10, 'height' => 5, 'file' => '2026/12/photo.png' ), $png, 'create' ), $same ),
			),
			'wp_handle_upload_prefilter|bodhi_svgs_sanitize_svg' => array(
				'png' => array( fn() => array( array( 'name' => 'x.png', 'type' => 'image/png', 'tmp_name' => $tmp . 'x.png', 'error' => 0, 'size' => 1 ) ), $same ),
			),
			'wp_handle_sideload_prefilter|bodhi_svgs_sanitize_svg' => array(
				'png' => array( fn() => array( array( 'name' => 'x.png', 'type' => 'image/png', 'tmp_name' => $tmp . 'x.png', 'error' => 0, 'size' => 1 ) ), $same ),
			),
			'xmlrpc_methods|bodhi_svgs_xmlrpc_methods' => array(
				'keeps methods' => array(
					fn() => array( array( 'demo.sayHello' => 'this:sayHello' ) ),
					fn( $r ) => $this->assertSame( 'this:sayHello', $r['demo.sayHello'] ),
				),
			),
			'wp_upload_bits|bodhi_svgs_watch_upload_bits' => array(
				'png'   => array( fn() => array( array( 'name' => 'x.png', 'bits' => 'x', 'time' => null ) ), $same ),
				'error' => array( fn() => array( 'Invalid file type' ), $same ),
			),
			'wp_unique_filename|bodhi_svgs_note_upload_bits_file' => array(
				'png' => array( fn() => array( 'x.png', '.png', $tmp, null, array(), 'x.png' ), $same ),
			),
			'wp_calculate_image_srcset|bodhi_svgs_disable_srcset' => array(
				'jpg'   => array(
					fn() => array( array( 300 => array( 'url' => 'https://example.org/a-300x200.jpg', 'descriptor' => 'w', 'value' => 300 ) ), array( 600, 400 ), 'https://example.org/a.jpg', array(), $png ),
					$same,
				),
				'empty' => array( fn() => array( array(), array( 1, 1 ), 'https://example.org/a.jpg', array(), $png ), $same ),
				'svg'   => array(
					fn() => array( array( 300 => array( 'url' => 'https://example.org/a.svg', 'descriptor' => 'w', 'value' => 300 ) ), array( 600, 400 ), 'https://example.org/a.svg', array(), $png ),
					fn( $r ) => $this->assertSame( array(), $r ),
				),
			),
			'wp_get_attachment_image_src|bodhi_svgs_dimension_fallback' => array(
				'false' => array( fn() => array( false, $png, 'full', false ), $same ),
				'png'   => array( fn() => array( array( 'https://example.org/a.png', 0, 0, false ), $png, 'full', false ), $same ),
			),
			'rest_pre_upload_file|bodhi_svgs_rest_pre_upload' => array(
				'png' => array( fn() => array( array( 'name' => 'x.png', 'type' => 'image/png', 'tmp_name' => $tmp . 'x.png' ), new WP_REST_Request( 'POST', '/wp/v2/media' ) ), $same ),
			),
			'wp_handle_upload|bodhi_svgs_handle_upload_check' => array(
				'png' => array( fn() => array( array( 'file' => $tmp . 'x.png', 'url' => 'https://example.org/x.png', 'type' => 'image/png' ), 'upload' ), $same ),
			),
			// Advanced Mode only: registered when the option is on at load time.
			'image_send_to_editor|bodhi_svgs_auto_insert_class' => array(
				'png' => array( fn() => array( '<img src="https://example.org/a.png" alt="" width="10" height="10" class="alignnone size-full" />', $png, '', '', 'none', '', 'full', '' ), $same ),
				'svg' => array(
					fn() => array( '<img src="https://example.org/a.svg" alt="" width="10" height="10" class="alignnone size-full" />', $png, '', '', 'none', '', 'full', '' ),
					fn( $r ) => $this->assertSame( '<img src="https://example.org/a.svg" class="style-svg"/>', $r ),
				),
			),
			'admin_post_thumbnail_html|bodhi_svgs_featured_image_meta' => array(
				'no thumbnail' => array( fn() => array( '<p>Set featured image</p>', 0, null ), $same ),
			),
			'post_thumbnail_html|bodhi_svgs_add_class_to_thumbnail' => array(
				'png' => array( fn() => array( '<img src="https://example.org/a.png" class="wp-post-image" />', 0, $png, 'full', '' ), $same ),
			),
			'bodhi_svgs_thumbs_final_output|bodhi_svgs_final_output' => array(
				'null' => array( fn() => array( null ), fn( $r ) => $this->assertSame( '', $r ) ),
			),
		);
	}

	/** Every plugin callback on every hook, as "hook|callback" => accepted_args. */
	private function registered_callbacks() {
		$found      = array();
		$plugin_dir = wp_normalize_path( dirname( BODHI_SVGS_PLUGIN_FILE ) ) . '/';

		foreach ( $GLOBALS['wp_filter'] as $hook => $wp_hook ) {
			foreach ( $wp_hook->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$function = $callback['function'];
					if ( ! is_string( $function ) && ! $function instanceof Closure ) {
						continue;
					}
					if ( is_string( $function ) && ! function_exists( $function ) ) {
						continue;
					}
					$file = wp_normalize_path( ( new ReflectionFunction( $function ) )->getFileName() );
					if ( 0 !== strpos( $file, $plugin_dir ) || false !== strpos( $file, '/vendor/' ) || false !== strpos( $file, '/tests/' ) ) {
						continue;
					}
					$name                         = is_string( $function ) ? $function : 'closure@' . basename( $file );
					$found[ "$hook|$name" ] = $callback['accepted_args'];
				}
			}
		}

		return $found;
	}

	public function test_every_registered_callback_has_a_contract() {
		$known      = array_merge( self::ACTIONS, array_keys( $this->filters() ) );
		$registered = array_keys( $this->registered_callbacks() );

		$this->assertNotEmpty( $registered );
		$this->assertSame(
			array(),
			array_values( array_diff( $registered, $known ) ),
			'Add a contract to Test_Hook_Contracts for each new hook callback: an entry in filters() with typical arguments, or in ACTIONS.'
		);
	}

	public function data_filter_cases() {
		$cases = array();
		foreach ( $this->filters() as $key => $variants ) {
			foreach ( array_keys( $variants ) as $variant ) {
				$cases[ "$key ($variant)" ] = array( $key, $variant );
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider data_filter_cases
	 */
	public function test_filter_contract( $key, $variant ) {
		list( $hook, $callback ) = explode( '|', $key );

		if ( 'bodhi_svgs_final_output' === $callback && ! function_exists( $callback ) ) {
			// Declared inside bodhi_svgs_display_thumbs(), on the Media Library
			// screen only. That runs on admin_init, before WordPress sets the
			// screen, so today it is never declared (a known issue).
			$this->markTestSkipped( 'bodhi_svgs_final_output() is only declared by bodhi_svgs_display_thumbs().' );
		}
		$this->assertTrue( is_callable( $callback ), "$callback does not exist." );

		// Callbacks hooked only in Advanced Mode or on one screen are still
		// called, with add_filter()'s default of one argument.
		list( $args_fn, $expect ) = $this->filters()[ $key ][ $variant ];
		$args                     = $args_fn();
		$accepted                 = $this->registered_callbacks()[ $key ] ?? 1;
		$args                     = array_slice( $args, 0, $accepted );

		ob_start();
		$result = call_user_func_array( $callback, $args );
		$output = ob_get_clean();

		$this->assertSame( '', $output, "$callback must not print from a filter." );

		if ( 'same' === $expect ) {
			$this->assertSame( $args[0], $result, "$callback must return the value unchanged." );
		} else {
			// A null input (an earlier callback that broke) must come back as the hook's type.
			$type = null === $args[0] ? 'string' : gettype( $args[0] );
			$this->assertSame( $type, gettype( $result ), "$callback must return the type the hook expects." );
			$expect( $result );
		}
	}

	/**
	 * A later callback that only accepts a string still runs on every screen:
	 * the shape of WPFront Scroll Top 3.1.0, which broke on 2.6.4.
	 */
	public function test_typed_later_callbacks_still_run_on_plugin_screens() {
		$typed = array(
			'admin_footer_text'                               => fn( string $v ) => $v,
			'plugin_action_links_svg-support/svg-support.php' => fn( array $v ) => $v,
			'plugin_row_meta'                                 => fn( array $v ) => $v,
			'upload_mimes'                                    => fn( array $v ) => $v,
		);
		foreach ( $typed as $hook => $closure ) {
			add_filter( $hook, $closure, PHP_INT_MAX );
		}

		foreach ( array( 'upload', 'settings_page_svg-support', 'plugins', 'dashboard' ) as $screen ) {
			set_current_screen( $screen );
			ob_start();
			$this->assertIsString( apply_filters( 'admin_footer_text', 'Thank you.' ) );
			$this->assertIsArray( apply_filters( 'plugin_action_links_svg-support/svg-support.php', array(), 'svg-support/svg-support.php', array(), 'all' ) );
			$this->assertIsArray( apply_filters( 'plugin_row_meta', array(), 'svg-support/svg-support.php', array(), 'all' ) );
			$this->assertIsArray( apply_filters( 'upload_mimes', get_allowed_mime_types() ) );
			$this->assertSame( '', ob_get_clean(), "Nothing may be printed on $screen." );
		}
	}

	public function test_core_hook_names_exist() {
		$names = array();
		foreach ( array_merge( self::ACTIONS, array_keys( $this->filters() ) ) as $key ) {
			$hook = explode( '|', $key )[0];
			// Plugin-owned and dynamic hooks are fired by name patterns.
			if ( 0 === strpos( $hook, 'bodhi_svgs_' ) || 0 === strpos( $hook, 'wp_ajax_' ) || preg_match( '/^(de)?activate_|^plugin_action_links_|^sanitize_option_|^load-/', $hook ) ) {
				continue;
			}
			$names[ $hook ] = true;
		}

		$core = '';
		foreach ( glob( ABSPATH . '*.php' ) as $file ) {
			$core .= file_get_contents( $file );
		}
		foreach ( array( ABSPATH . WPINC, ABSPATH . 'wp-admin' ) as $dir ) {
			$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$core .= file_get_contents( $file->getPathname() );
				}
			}
		}

		$missing = array();
		foreach ( array_keys( $names ) as $hook ) {
			$name  = isset( self::DYNAMIC_CORE_HOOKS[ $hook ] ) ? self::DYNAMIC_CORE_HOOKS[ $hook ] : "'$hook'";
			$fired = preg_match( '/(apply_filters|do_action)(_ref_array|_deprecated)?\(\s*' . preg_quote( $name, '/' ) . '/', $core );
			if ( ! $fired ) {
				$missing[] = $hook;
			}
		}
		sort( $missing );

		$this->assertSame( self::KNOWN_UNFIRED_HOOKS, $missing, 'WordPress does not fire these hooks, so their callbacks never run.' );
	}
}
