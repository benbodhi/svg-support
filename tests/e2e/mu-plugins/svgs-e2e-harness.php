<?php
/**
 * Plugin Name: SVG Support e2e harness
 * Description: Test-only. Loaded into the wp-env development site by .wp-env.json; never shipped.
 *
 * 1. A later admin_footer_text callback that only accepts a string, the shape
 *    of WPFront Scroll Top 3.1.0. SVG Support 2.6.4 passed it null from its
 *    own footer filter, which fataled and took down the Media Library.
 * 2. A record of every PHP notice, warning and deprecation raised from SVG
 *    Support's own files during the request, printed as JSON in
 *    #svgs-e2e-php-errors at the end of each page so specs can assert it is
 *    empty. A page whose element is missing did not finish rendering.
 */

add_filter(
	'admin_footer_text',
	function ( string $text ) {
		return $text;
	},
	20
);

$GLOBALS['svgs_e2e_php_errors'] = array();

set_error_handler(
	function ( $errno, $errstr, $errfile, $errline ) {
		$file = str_replace( '\\', '/', $errfile );
		if ( false !== strpos( $file, '/plugins/svg-support/' ) && false === strpos( $file, '/plugins/svg-support/vendor/' ) ) {
			$GLOBALS['svgs_e2e_php_errors'][] = sprintf( '[%d] %s in %s:%d', $errno, $errstr, substr( $file, strpos( $file, '/plugins/svg-support/' ) + 21 ), $errline );
		}
		return false; // Let PHP and WordPress handle it as usual too.
	}
);

$svgs_e2e_print_errors = function () {
	printf(
		'<script type="application/json" id="svgs-e2e-php-errors">%s</script>',
		wp_json_encode( $GLOBALS['svgs_e2e_php_errors'] )
	);
};
add_action( 'admin_print_footer_scripts', $svgs_e2e_print_errors, PHP_INT_MAX );
add_action( 'wp_print_footer_scripts', $svgs_e2e_print_errors, PHP_INT_MAX );
