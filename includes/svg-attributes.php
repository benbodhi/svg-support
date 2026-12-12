<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

class bodhi_svg_attributes extends \enshrined\svgSanitize\data\AllowedAttributes {

	/**
	 * Returns an array of attributes
	 *
	 * @return array
	 */
	public static function getAttributes() {

		$defaults   = parent::getAttributes();
		$attributes = apply_filters( 'svg_allowed_attributes', $defaults );

		// A callback that returns anything but an array would otherwise make every
		// SVG upload fatal inside the sanitizer, so fall back to the library's list
		return is_array( $attributes ) ? $attributes : $defaults;
	}
}