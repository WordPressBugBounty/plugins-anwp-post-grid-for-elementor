<?php
/**
 * AnWP Post Grid - one ability.
 *
 * Loaded only while abilities are registered (WordPress 6.9+), as WP_Ability doesn't exist before that.
 *
 * @package AnWP_Post_Grid
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AnWP Post Grid - Ability class.
 *
 * @since 1.7.0
 */
class AnWP_Post_Grid_Ability extends WP_Ability {

	/**
	 * Decode an input sent as one JSON string.
	 *
	 * A read-only ability runs over GET. When its input has a list or an object inside, the Angie sidebar
	 * sends "?input={...}", and WordPress refuses that text as "not of type object".
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return mixed
	 * @since 1.7.0
	 */
	public function normalize_input( $input = null ) {

		if ( is_string( $input ) && '{' === substr( ltrim( $input ), 0, 1 ) ) {
			$decoded = json_decode( $input, true );
			$input   = is_array( $decoded ) ? $decoded : $input;
		}

		return parent::normalize_input( $input );
	}
}
