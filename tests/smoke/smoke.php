<?php
/**
 * Smoke test for WordPress versions the PHPUnit suite can't run on (its
 * PHPUnit 9 setup needs WordPress 5.9+), above all the minimum supported
 * version. Run with WP-CLI against a site with SVG Support active:
 *
 *   wp eval-file wp-content/plugins/svg-support/tests/smoke/smoke.php
 *
 * Exits non-zero, listing what failed, if any check fails.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$svgs_smoke_failures = array();
$svgs_smoke_errors   = array();

set_error_handler(
	function ( $errno, $errstr, $errfile, $errline ) use ( &$svgs_smoke_errors ) {
		if ( false !== strpos( str_replace( '\\', '/', $errfile ), '/plugins/svg-support/' ) ) {
			$svgs_smoke_errors[] = "[$errno] $errstr in $errfile:$errline";
		}
		return false;
	}
);

$svgs_check = function ( $ok, $what ) use ( &$svgs_smoke_failures ) {
	WP_CLI::log( ( $ok ? 'ok   ' : 'FAIL ' ) . $what );
	if ( ! $ok ) {
		$svgs_smoke_failures[] = $what;
	}
};

global $wp_version;
WP_CLI::log( "WordPress $wp_version, PHP " . PHP_VERSION . ', SVG Support ' . BODHI_SVGS_VERSION );

require_once ABSPATH . 'wp-admin/includes/admin.php';

$svgs_admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $svgs_admin->ID );
$GLOBALS['bodhi_svgs_options']['restrict']                 = array( 'administrator' );
$GLOBALS['bodhi_svgs_options']['sanitize_on_upload_roles'] = array( 'none' );

// Upload through core: MIME checks, the sideload prefilter, metadata.
$svgs_tmp = wp_tempnam( 'smoke.svg' );
file_put_contents( $svgs_tmp, '<svg xmlns="http://www.w3.org/2000/svg" width="80" height="40" onload="alert(1)"><script>alert(1)</script><text x="1" y="20">SMOKE</text></svg>' );
$svgs_id = media_handle_sideload( array( 'name' => 'smoke.svg', 'tmp_name' => $svgs_tmp ) );

$svgs_check( is_int( $svgs_id ), 'an administrator can upload an SVG' . ( is_wp_error( $svgs_id ) ? ': ' . $svgs_id->get_error_message() : '' ) );

if ( is_int( $svgs_id ) ) {
	$svgs_stored = file_get_contents( get_attached_file( $svgs_id ) );
	$svgs_check( false === stripos( $svgs_stored, '<script' ) && false === stripos( $svgs_stored, 'onload' ), 'the stored SVG is sanitized' );
	$svgs_check( false !== strpos( $svgs_stored, 'SMOKE' ), 'the stored SVG keeps its content' );

	$svgs_meta = wp_get_attachment_metadata( $svgs_id );
	$svgs_check( 80 === ( $svgs_meta['width'] ?? null ) && 40 === ( $svgs_meta['height'] ?? null ), 'attachment metadata has the SVG dimensions' );

	$svgs_js = wp_prepare_attachment_for_js( $svgs_id );
	$svgs_check( isset( $svgs_js['sizes']['full']['url'] ), 'the Media Library gets a full-size URL' );

	$svgs_check( false === strpos( wp_get_attachment_image( $svgs_id, 'full' ), 'srcset' ), 'no srcset for SVGs' );

	wp_delete_attachment( $svgs_id, true );
}

// A role outside "Restrict to roles" can't upload one.
$svgs_editor = wp_insert_user( array( 'user_login' => 'svgs-smoke-editor-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $svgs_editor );
$svgs_tmp = wp_tempnam( 'smoke.svg' );
file_put_contents( $svgs_tmp, '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>' );
$svgs_denied = media_handle_sideload( array( 'name' => 'smoke.svg', 'tmp_name' => $svgs_tmp ) );
$svgs_check( is_wp_error( $svgs_denied ), 'an editor cannot upload an SVG when uploads are restricted to administrators' );
if ( file_exists( $svgs_tmp ) ) {
	unlink( $svgs_tmp );
}
wp_set_current_user( $svgs_admin->ID );
wp_delete_user( $svgs_editor );

// Filters return values and print nothing, with a later strictly typed callback.
add_filter( 'admin_footer_text', function ( string $text ) { return $text; }, 20 );
foreach ( array( 'upload', 'settings_page_svg-support', 'dashboard' ) as $svgs_screen ) {
	set_current_screen( $svgs_screen );
	ob_start();
	try {
		$svgs_text = apply_filters( 'admin_footer_text', 'Thank you.' );
		$svgs_ok   = is_string( $svgs_text );
	} catch ( Throwable $e ) {
		$svgs_ok = false;
	}
	$svgs_check( $svgs_ok && '' === ob_get_clean(), "admin_footer_text returns a string on $svgs_screen" );
}

// Front-end scripts in Advanced Mode point at files that exist.
$GLOBALS['bodhi_svgs_options']['advanced_mode']          = 'on';
$GLOBALS['bodhi_svgs_options']['sanitize_svg_front_end'] = 'on';
$GLOBALS['wp_scripts']                                   = new WP_Scripts();
do_action( 'wp_enqueue_scripts' );
foreach ( array( 'bodhi_svg_inline', 'bodhi-dompurify-library' ) as $svgs_handle ) {
	$svgs_src = wp_scripts()->registered[ $svgs_handle ]->src ?? '';
	$svgs_rel = substr( strtok( $svgs_src, '?' ), strlen( BODHI_SVGS_PLUGIN_URL ) );
	$svgs_check( $svgs_src && file_exists( BODHI_SVGS_PLUGIN_PATH . ltrim( $svgs_rel, '/' ) ), "$svgs_handle is enqueued from a file that exists" );
}

restore_error_handler();
$svgs_check( array() === $svgs_smoke_errors, 'no PHP notices, warnings or deprecations from the plugin' . ( $svgs_smoke_errors ? ":\n  " . implode( "\n  ", $svgs_smoke_errors ) : '' ) );

if ( $svgs_smoke_failures ) {
	WP_CLI::error( count( $svgs_smoke_failures ) . ' smoke check(s) failed.' );
}
WP_CLI::success( 'All smoke checks passed.' );
