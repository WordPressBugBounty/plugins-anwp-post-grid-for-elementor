<?php
/**
 * AnWP Post Grid - checks widget settings sent by AI agents.
 *
 * An error blocks the write. A value in another form ("20px", true, a list of IDs) is turned into what
 * the Elementor editor stores and reported back.
 * Texts in this class are read by agents, not shown in the UI, so they aren't translated.
 *
 * @package AnWP_Post_Grid
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AnWP Post Grid - Ability Validator class.
 *
 * @since 1.7.0
 */
class AnWP_Post_Grid_Ability_Validator {

	/**
	 * Longer texts are cut.
	 */
	const MAX_TEXT = 500;

	/**
	 * Control map.
	 *
	 * @var AnWP_Post_Grid_Ability_Controls
	 */
	private $map;

	/**
	 * Constructor.
	 *
	 * @param AnWP_Post_Grid_Ability_Controls $map Control map.
	 *
	 * @since 1.7.0
	 */
	public function __construct( AnWP_Post_Grid_Ability_Controls $map ) {
		$this->map = $map;
	}

	/**
	 * Check and convert settings.
	 *
	 * @param string $widget_name Widget name.
	 * @param array  $settings    New settings. Null resets a key to its default.
	 * @param array  $current     Settings the widget already has.
	 *
	 * @return array|WP_Error {
	 *     @type bool  $valid    No errors.
	 *     @type array $errors   Rows with "key" and "message", an unknown key can have a "suggestion".
	 *     @type array $warnings Rows with "key" and "message".
	 *     @type array $coerced  Rows with "key", "from" and "to".
	 *     @type array $settings Settings to save.
	 *     @type array $reset    Keys to remove.
	 *     @type array $unlink_globals Keys of "__globals__" to empty, or the global style wins over the new value.
	 * }
	 * @since 1.7.0
	 */
	public function validate( $widget_name, $settings, $current = [] ) {

		$controls = $this->map->get_controls( $widget_name );

		if ( is_wp_error( $controls ) ) {
			return $controls;
		}

		$result = [
			'valid'    => true,
			'errors'   => [],
			'warnings' => [],
			'coerced'  => [],
			'settings' => [],
			'reset'    => [],
		];

		$globals = array_filter( (array) ( $current['__globals__'] ?? [] ) );
		$unlink  = [];

		foreach ( (array) $settings as $key => $value ) {
			$key     = (string) $key;
			$control = $this->find_control( $key, $controls );

			if ( is_wp_error( $control ) ) {
				$result['errors'][] = array_filter(
					[
						'key'        => $key,
						'message'    => $control->get_error_message(),
						'suggestion' => (string) $control->get_error_data(),
					]
				);
				continue;
			}

			$global_key = empty( $control['groupType'] ) ? $key : $control['groupPrefix'] . $control['groupType'];

			if ( null === $value ) {
				$result['reset'][] = $key;

				if ( isset( $globals[ $key ] ) ) {
					$unlink[] = $key;
				}
				continue;
			}

			$clean = $this->clean_value( $value, $control );

			if ( is_wp_error( $clean ) ) {
				$result['errors'][] = [
					'key'     => $key,
					'message' => $clean->get_error_message(),
				];
				continue;
			}

			$result['settings'][ $key ] = $clean;

			if ( isset( $globals[ $global_key ] ) ) {
				$unlink[]             = $global_key;
				$result['warnings'][] = [
					'key'     => $key,
					'message' => 'Linked to a global style of the site. Saving a value here removes that link from "' . $global_key . '".',
				];
			}

			if ( $this->without_editor_keys( $clean ) !== $this->without_editor_keys( $value ) ) {
				$result['coerced'][] = [
					'key'  => $key,
					'from' => $value,
					'to'   => $clean,
				];
			}

			$range_warning = $this->get_range_warning( $clean, $control );

			if ( $range_warning ) {
				$result['warnings'][] = [
					'key'     => $key,
					'message' => $range_warning,
				];
			}
		}

		$result['unlink_globals'] = array_values( array_unique( $unlink ) );

		$result['valid']    = ! $result['errors'];
		$result['warnings'] = array_merge( $result['warnings'], $this->get_condition_warnings( $widget_name, $controls, $result, (array) $current ) );

		return $result;
	}

	/**
	 * Find the control of a setting key.
	 *
	 * @param string $key      Setting key, can end with a device.
	 * @param array  $controls Controls of the widget.
	 *
	 * @return array|WP_Error Error data: the key that was probably meant.
	 * @since 1.7.0
	 */
	private function find_control( $key, $controls ) {

		if ( 0 === strpos( $key, '_' ) ) {
			return new WP_Error( 'anwp_pg_not_supported', 'Settings of the Advanced tab and global styles can only be changed in the Elementor editor.' );
		}

		$base_key = isset( $controls[ $key ] ) ? $key : AnWP_Post_Grid_Ability_Controls::get_base_key( $key );

		if ( ! isset( $controls[ $base_key ] ) ) {
			return new WP_Error( 'anwp_pg_unknown_key', 'This widget has no such setting.', $this->suggest_key( $key, array_keys( $controls ) ) );
		}

		$control = $controls[ $base_key ];

		if ( ! isset( AnWP_Post_Grid_Ability_Controls::TYPES[ $control['type'] ] ) ) {
			return new WP_Error( 'anwp_pg_not_supported', 'This setting can only be changed in the Elementor editor.' );
		}

		if ( $base_key !== $key ) {
			if ( ! $control['pg_devices'] ) {
				return new WP_Error( 'anwp_pg_not_responsive', 'This setting has one value for all devices.', $base_key );
			}

			if ( ! in_array( substr( $key, strlen( $base_key ) + 1 ), $control['pg_devices'], true ) ) {
				return new WP_Error( 'anwp_pg_inactive_device', 'This device is not active on the site. Active devices: ' . implode( ', ', $control['pg_devices'] ) . '.' );
			}
		}

		return $control;
	}

	/**
	 * Closest known key.
	 *
	 * @param string $key  Unknown key.
	 * @param array  $keys Known keys.
	 *
	 * @return string Empty when nothing is close.
	 * @since 1.7.0
	 */
	private function suggest_key( $key, $keys ) {

		// levenshtein() takes 255 characters at most before PHP 8.0.
		if ( '' === $key || strlen( $key ) > 100 ) {
			return '';
		}

		$best     = '';
		$distance = max( 2, (int) floor( strlen( $key ) / 3 ) ) + 1;

		foreach ( $keys as $known ) {
			$known_distance = levenshtein( strtolower( $key ), strtolower( $known ) );

			if ( $known_distance < $distance ) {
				$best     = $known;
				$distance = $known_distance;
			}
		}

		return $best;
	}

	/**
	 * Convert a value to what the editor stores.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return mixed|WP_Error
	 * @since 1.7.0
	 */
	private function clean_value( $value, $control ) {

		switch ( $control['type'] ) {
			case 'switcher':
			case 'popover_toggle':
				return $this->clean_toggle( $value, $control );

			case 'select':
			case 'choose':
				return $this->clean_option( $value, $control );

			case 'select2':
				return $this->clean_select2( $value, $control );

			case 'number':
				return $this->clean_number( $value, $control );

			case 'slider':
				return $this->clean_slider( $value, $control );

			case 'dimensions':
				return $this->clean_dimensions( $value, $control );

			case 'color':
				return $this->clean_color( $value );

			case 'font':
				return $this->clean_font( $value );

			case 'icons':
				return $this->clean_icon( $value );

			case 'anwp-id-selector':
				return $this->clean_ids( $value, $control );
		}

		return $this->clean_text( $value );
	}

	/**
	 * On / off. Elementor stores the "return_value" of the control or an empty string, never "no".
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_toggle( $value, $control ) {

		$return_value = (string) ( $control['return_value'] ?? 'yes' );
		$text         = is_scalar( $value ) ? strtolower( (string) $value ) : null;

		if ( true === $value || in_array( $text, [ 'yes', 'true', 'on', '1', strtolower( $return_value ) ], true ) ) {
			return $return_value;
		}

		if ( false === $value || in_array( $text, [ '', 'no', 'false', 'off', '0' ], true ) ) {
			return '';
		}

		return $this->error( 'Use true or false.' );
	}

	/**
	 * One of the options.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_option( $value, $control ) {

		$options = AnWP_Post_Grid_Ability_Controls::get_option_values( $control );
		$is_text = is_string( $value ) || is_int( $value ) || is_float( $value );

		if ( $is_text && in_array( (string) $value, $options, true ) ) {
			return (string) $value;
		}

		// An unset control: the empty value isn't always in the list of options.
		if ( '' === $value && '' === (string) ( $control['default'] ?? '' ) ) {
			return '';
		}

		if ( ! $options ) {
			return $this->error( 'This setting has no options on this site.' );
		}

		$listed = implode( ', ', array_slice( $options, 0, AnWP_Post_Grid_Ability_Controls::MAX_OPTIONS ) );

		return $this->error( 'Use one of: ' . $listed . ( count( $options ) > AnWP_Post_Grid_Ability_Controls::MAX_OPTIONS ? ', ...' : '' ) );
	}

	/**
	 * One option or a list of options.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return string|array|WP_Error
	 * @since 1.7.0
	 */
	private function clean_select2( $value, $control ) {

		if ( empty( $control['multiple'] ) ) {
			return $this->clean_option( $value, $control );
		}

		$output = [];

		foreach ( '' === $value ? [] : (array) $value as $item ) {
			$item = $this->clean_option( $item, $control );

			if ( is_wp_error( $item ) ) {
				return $item;
			}

			$output[] = $item;
		}

		return array_values( array_unique( $output ) );
	}

	/**
	 * Number inside the limits of the control.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return int|float|string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_number( $value, $control ) {

		if ( '' === $value ) {
			return '';
		}

		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return $this->error( 'Use a number.' );
		}

		$value = $value + 0;

		if ( is_numeric( $control['min'] ?? '' ) && $value < $control['min'] ) {
			return $this->error( 'The minimum is ' . $control['min'] . '.' );
		}

		if ( is_numeric( $control['max'] ?? '' ) && $value > $control['max'] ) {
			return $this->error( 'The maximum is ' . $control['max'] . '.' );
		}

		return $value;
	}

	/**
	 * Slider: { size, unit }. A number or "20px" is accepted too.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	private function clean_slider( $value, $control ) {

		$value = is_array( $value ) ? $value : $this->split_unit( $value );

		if ( ! is_array( $value ) || ! array_key_exists( 'size', $value ) || array_diff( array_keys( $value ), [ 'size', 'unit', 'sizes' ] ) ) {
			return $this->error( 'Use { "size": 20, "unit": "px" }.' );
		}

		$unit = $this->clean_unit( $value['unit'] ?? '', $control );

		if ( is_wp_error( $unit ) ) {
			return $unit;
		}

		$size = $this->clean_size( $value['size'], $unit );

		if ( is_wp_error( $size ) ) {
			return $size;
		}

		return [
			'unit'  => $unit,
			'size'  => $size,
			'sizes' => [],
		];
	}

	/**
	 * Dimensions: { top, right, bottom, left, unit }. A number or "20px" sets all sides.
	 *
	 * @param mixed $value   Value.
	 * @param array $control Control.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	private function clean_dimensions( $value, $control ) {

		$sides = [ 'top', 'right', 'bottom', 'left' ];

		if ( ! is_array( $value ) ) {
			$value = $this->split_unit( $value );
			$value = $value ? array_fill_keys( $sides, $value['size'] ) + [ 'unit' => $value['unit'] ] : [];
		}

		if ( ! array_intersect( $sides, array_keys( $value ) ) || array_diff( array_keys( $value ), $sides, [ 'unit', 'isLinked' ] ) ) {
			return $this->error( 'Use { "top": 10, "right": 10, "bottom": 10, "left": 10, "unit": "px" }.' );
		}

		$unit = $this->clean_unit( $value['unit'] ?? '', $control );

		if ( is_wp_error( $unit ) ) {
			return $unit;
		}

		$output = [ 'unit' => $unit ];

		foreach ( $sides as $side ) {
			$size = $this->clean_size( $value[ $side ] ?? '', $unit );

			if ( is_wp_error( $size ) ) {
				return $size;
			}

			$output[ $side ] = (string) $size;
		}

		$output['isLinked'] = 1 === count( array_unique( array_intersect_key( $output, array_flip( $sides ) ) ) );

		return $output;
	}

	/**
	 * "20px" => size 20, unit "px". An empty unit means the default one.
	 *
	 * @param mixed $value Value.
	 *
	 * @return array|null
	 * @since 1.7.0
	 */
	private function split_unit( $value ) {

		if ( ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) && preg_match( '/^(-?(?:\d+\.?\d*|\.\d+))\s*([a-z%]*)$/iD', trim( (string) $value ), $parts ) ) {
			return [
				'size' => $parts[1] + 0,
				'unit' => strtolower( $parts[2] ),
			];
		}

		return null;
	}

	/**
	 * Unit the control offers.
	 *
	 * @param mixed $unit    Unit, empty for the default one.
	 * @param array $control Control.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_unit( $unit, $control ) {

		$units = AnWP_Post_Grid_Ability_Controls::get_units( $control );

		if ( '' === $unit ) {
			return $control['default']['unit'] ?? $units[0];
		}

		return in_array( $unit, $units, true ) ? $unit : $this->error( 'Use one of these units: ' . implode( ', ', $units ) . '.' );
	}

	/**
	 * Size: a number, or with the unit "custom" one CSS length or function.
	 *
	 * @param mixed  $size Size.
	 * @param string $unit Unit.
	 *
	 * @return int|float|string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_size( $size, $unit ) {

		if ( '' === $size || null === $size ) {
			return '';
		}

		if ( 'custom' === $unit ) {
			$size = is_scalar( $size ) ? trim( (string) $size ) : '';

			// Goes into the CSS file as is: no quotes, braces or semicolons, and every bracket is closed.
			return $this->has_closed_brackets( $size ) && preg_match( '/^(?:-?[\d.]+[a-z%]*|(?:calc|min|max|clamp|var)\([\w\s.,%()+*\/-]+\))$/iD', $size )
				? $size
				: $this->error( 'With the unit "custom" use a CSS length or calc(), min(), max(), clamp(), var().' );
		}

		return is_numeric( $size ) && is_finite( (float) $size ) ? $size + 0 : $this->error( 'The size must be a number.' );
	}

	/**
	 * An open bracket would swallow the CSS rules after it.
	 *
	 * @param string $text Text.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function has_closed_brackets( $text ) {

		$depth = 0;

		foreach ( str_split( $text ) as $char ) {
			if ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char && --$depth < 0 ) {
				return false;
			}
		}

		return 0 === $depth;
	}

	/**
	 * Color.
	 *
	 * @param mixed $value Value.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_color( $value ) {

		$value   = is_string( $value ) ? trim( $value ) : null;
		$pattern = '/^(?:|transparent|#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgb|hsl)a?\([\d\s.,%\/]+\)|var\(\s*--e-global-color-[a-z0-9_-]+\s*\))$/iD';

		return null !== $value && preg_match( $pattern, $value )
			? $value
			: $this->error( 'Use a hex, rgb(), rgba() or hsl() color, or var( --e-global-color-ID ).' );
	}

	/**
	 * Font family Elementor knows.
	 *
	 * @param mixed $value Value.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_font( $value ) {

		if ( '' === $value ) {
			return '';
		}

		if ( is_string( $value ) ) {
			foreach ( array_keys( \Elementor\Fonts::get_fonts() ) as $font ) {
				if ( 0 === strcasecmp( (string) $font, trim( $value ) ) ) {
					return (string) $font;
				}
			}
		}

		return $this->error( 'Elementor has no such font. Use one family name, for example "Roboto".' );
	}

	/**
	 * Icon: { value, library } or the Font Awesome classes.
	 *
	 * @param mixed $value Value.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	private function clean_icon( $value ) {

		$libraries = [
			'fas' => 'fa-solid',
			'far' => 'fa-regular',
			'fab' => 'fa-brands',
		];

		$icon    = is_array( $value ) ? ( $value['value'] ?? null ) : $value;
		$icon    = is_string( $icon ) ? trim( $icon ) : null;
		$library = is_array( $value ) ? ( $value['library'] ?? '' ) : '';

		if ( '' === $icon ) {
			return [
				'value'   => '',
				'library' => '',
			];
		}

		if ( '' === $library && null !== $icon ) {
			$library = $libraries[ strtok( $icon, ' ' ) ] ?? '';
		}

		if ( null === $icon || ! preg_match( '/^[a-z0-9 _-]+$/iD', $icon ) || ! is_string( $library ) || ! preg_match( '/^[a-z0-9_-]+$/iD', $library ) ) {
			return $this->error( 'Use { "value": "fas fa-star", "library": "fa-solid" }. An uploaded SVG can only be set in the Elementor editor.' );
		}

		$prefix = array_search( $library, $libraries, true );

		if ( $prefix ) {
			if ( ! preg_match( '/^' . $prefix . ' fa-([a-z0-9-]+)$/D', $icon, $match ) || ! $this->has_font_awesome_icon( $match[1], $library ) ) {
				return $this->error( 'Elementor has no such icon in "' . $library . '". The value looks like "' . $prefix . ' fa-name", with a Font Awesome 5 name.' );
			}
		} elseif ( ! isset( \Elementor\Icons_Manager::get_icon_manager_tabs()[ $library ] ) ) {
			return $this->error( 'This icon library is not on the site. Use fa-solid, fa-regular or fa-brands.' );
		}

		return [
			'value'   => $icon,
			'library' => $library,
		];
	}

	/**
	 * Is the icon in the Font Awesome list of Elementor? A missing one prints nothing and logs PHP warnings.
	 *
	 * @param string $icon    Name without "fa-".
	 * @param string $library "fa-solid", "fa-regular" or "fa-brands".
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function has_font_awesome_icon( $icon, $library ) {

		$list = wp_json_file_decode( ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/json/' . substr( $library, 3 ) . '.json', [ 'associative' => true ] );

		return isset( $list['icons'][ $icon ] );
	}

	/**
	 * IDs of posts, categories, tags or authors. The control stores a comma-separated string.
	 *
	 * @param mixed $value   List of IDs or a comma-separated string.
	 * @param array $control Control.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_ids( $value, $control ) {

		if ( is_string( $value ) ) {
			$value = '' === trim( $value ) ? [] : array_map( 'trim', explode( ',', $value ) );
		}

		$ids     = [];
		$missing = [];

		foreach ( (array) $value as $id ) {
			if ( ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) || $id < 1 ) {
				return $this->error( 'Use a list of IDs, for example [ 12, 34 ]. anwp-post-grid/find gives the ID of a name.' );
			}

			$ids[] = (int) $id;

			if ( ! $this->is_readable( (int) $id, $control['context'] ?? 'posts' ) ) {
				$missing[] = (int) $id;
			}
		}

		// One answer for "doesn't exist" and "not allowed to see it".
		if ( $missing ) {
			return $this->error( 'Not found in ' . ( $control['context'] ?? 'posts' ) . ': ' . implode( ', ', $missing ) . '.' );
		}

		return implode( ',', array_unique( $ids ) );
	}

	/**
	 * Does the item exist, and can the current user see it?
	 *
	 * @param int    $id      ID.
	 * @param string $context "posts", "categories", "tags" or "authors".
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_readable( $id, $context ) {

		switch ( $context ) {
			case 'categories':
				return get_term( $id, 'category' ) instanceof WP_Term;

			case 'tags':
				return get_term( $id, 'post_tag' ) instanceof WP_Term;

			case 'authors':
				return get_userdata( $id ) && ( current_user_can( 'list_users' ) || get_current_user_id() === $id || count_user_posts( $id, get_post_types( [ 'public' => true ] ), true ) > 0 );
		}

		return get_post( $id ) && ( is_post_publicly_viewable( $id ) || current_user_can( 'read_post', $id ) );
	}

	/**
	 * Plain text.
	 *
	 * @param mixed $value Value.
	 *
	 * @return string|WP_Error
	 * @since 1.7.0
	 */
	private function clean_text( $value ) {

		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return $this->error( 'Use a text.' );
		}

		return AnWP_Post_Grid_Ability_Controls::strip_text( $value, self::MAX_TEXT );
	}

	/**
	 * A slider size the editor's slider doesn't reach. It works, so it isn't an error.
	 *
	 * @param mixed $value   Converted value.
	 * @param array $control Control.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function get_range_warning( $value, $control ) {

		if ( 'slider' !== $control['type'] || ! is_numeric( $value['size'] ) ) {
			return '';
		}

		$range = $control['range'][ $value['unit'] ] ?? [];
		$min   = $range['min'] ?? '';
		$max   = $range['max'] ?? '';

		if ( ( is_numeric( $min ) && $value['size'] < $min ) || ( is_numeric( $max ) && $value['size'] > $max ) ) {
			return sprintf( 'Outside the range of the editor: %s to %s %s.', $min, $max, $value['unit'] );
		}

		return '';
	}

	/**
	 * Settings that are saved but do nothing until another setting is changed.
	 *
	 * @param string $widget_name Widget name.
	 * @param array  $controls    Controls of the widget.
	 * @param array  $result      Result so far.
	 * @param array  $current     Settings the widget already has.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function get_condition_warnings( $widget_name, $controls, $result, $current ) {

		$widget   = $this->map->get_widget( $widget_name );
		$warnings = [];
		$values   = [];

		foreach ( $controls as $key => $control ) {
			$values[ $key ] = $control['default'] ?? '';
		}

		$values = array_merge( $values, array_diff_key( $current, array_flip( $result['reset'] ) ), $result['settings'] );

		foreach ( array_keys( $result['settings'] ) as $key ) {
			$control = $this->find_control( $key, $controls );
			$unmet   = [];

			foreach ( $control['condition'] ?? [] as $condition_key => $condition_value ) {
				$one = [ 'condition' => [ $condition_key => $condition_value ] ];

				if ( ! $widget->is_control_visible( $one, $values, $controls ) ) {
					$unmet += $one['condition'];
				}
			}

			if ( $unmet ) {
				$warnings[] = [
					'key'     => $key,
					'message' => 'Saved, but it has no effect until: ' . $this->describe_unmet( $unmet, $controls ) . '.',
				];
			}
		}

		return $warnings;
	}

	/**
	 * "show_load_more = true, layout is not a".
	 *
	 * @param array $condition Elementor condition.
	 * @param array $controls  Controls of the widget.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function describe_unmet( $condition, $controls ) {

		$output = [];

		foreach ( AnWP_Post_Grid_Ability_Controls::describe_condition( $condition, $controls ) as $key => $value ) {
			$names = [];

			foreach ( (array) $value as $item ) {
				if ( is_bool( $item ) ) {
					$names[] = $item ? 'true' : 'false';
				} else {
					$names[] = '' === $item ? 'empty' : $item;
				}
			}

			$output[] = rtrim( $key, '!' ) . ( '!' === substr( $key, -1 ) ? ' is not ' : ' = ' ) . implode( ' or ', $names );
		}

		return implode( ', ', $output );
	}

	/**
	 * Keys only the editor uses are no reason to report a changed value.
	 *
	 * @param mixed $value Value.
	 *
	 * @return mixed
	 * @since 1.7.0
	 */
	private function without_editor_keys( $value ) {

		if ( is_array( $value ) ) {
			unset( $value['sizes'], $value['isLinked'] );
			ksort( $value );
		}

		return $value;
	}

	/**
	 * Error of one value.
	 *
	 * @param string $message Message.
	 *
	 * @return WP_Error
	 * @since 1.7.0
	 */
	private function error( $message ) {
		return new WP_Error( 'anwp_pg_invalid_value', $message );
	}
}
