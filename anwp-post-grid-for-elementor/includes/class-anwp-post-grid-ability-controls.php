<?php
/**
 * AnWP Post Grid - control map for AI agents.
 *
 * Reads the controls of our Elementor widgets and describes them in a short form an agent can use.
 * The validator (AnWP_Post_Grid_Ability_Validator) checks settings against the same controls.
 * Texts in this class are read by agents, not shown in the UI, so they aren't translated.
 *
 * @package AnWP_Post_Grid
 * @since   1.7.0
 */

use Elementor\Core\Frontend\Performance;
use Elementor\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AnWP Post Grid - Ability Controls class.
 *
 * @since 1.7.0
 */
class AnWP_Post_Grid_Ability_Controls {

	/**
	 * A bigger map is replaced by the key index.
	 */
	const MAX_BYTES = 24000;

	/**
	 * More options than this are cut in the map. The validator still checks the full list.
	 */
	const MAX_OPTIONS = 60;

	/**
	 * All our section ids start with this. Any other section was added by another plugin.
	 */
	const SECTION_PREFIX = 'section_anwp_';

	/**
	 * Elementor control type => type in the map. A data control of another type is listed as not supported.
	 */
	const TYPES = [
		'anwp-id-selector' => 'array',
		'choose'           => 'string',
		'color'            => 'string',
		'dimensions'       => 'object',
		'font'             => 'string',
		'icons'            => 'object',
		'number'           => 'number',
		'popover_toggle'   => 'boolean',
		'select'           => 'string',
		'select2'          => 'string',
		'slider'           => 'object',
		'switcher'         => 'boolean',
		'text'             => 'string',
		'textarea'         => 'string',
	];

	/**
	 * Controls that store nothing.
	 */
	const UI_TYPES = [ 'section', 'tab', 'tabs', 'divider', 'heading', 'raw_html', 'deprecated_notice', 'alert', 'notice', 'button' ];

	/**
	 * All Elementor devices except desktop, longer suffixes first ("_tablet_extra" before "_tablet").
	 */
	const DEVICES = [ 'mobile_extra', 'tablet_extra', 'widescreen', 'laptop', 'tablet', 'mobile' ];

	/**
	 * Controls per widget, for this request. No transient: hooks and the active devices change them.
	 *
	 * @var array
	 */
	private $controls = [];

	/**
	 * Get the control map of a widget.
	 *
	 * @param string $widget_name Widget name, "anwp-pg-classic-grid".
	 * @param string $part        "main" or "style".
	 * @param array  $keys        Only these keys, from both parts.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function get_map( $widget_name, $part = 'main', $keys = [] ) {

		if ( ! in_array( $part, [ 'main', 'style' ], true ) ) {
			return new WP_Error( 'anwp_pg_unknown_part', 'Unknown part. Use "main" or "style".' );
		}

		$controls = $this->get_controls( $widget_name );

		if ( is_wp_error( $controls ) ) {
			return $controls;
		}

		$map = [
			'widget'  => $widget_name,
			'part'    => $part,
			'devices' => $this->get_devices(),
			'parts'   => array_merge(
				[
					'main'  => 0,
					'style' => 0,
				],
				array_count_values( array_column( $controls, 'pg_part' ) )
			),
		];

		if ( $keys ) {
			$keys = array_map( 'strval', array_filter( (array) $keys, 'is_scalar' ) );

			// "grid_cols_tablet" is described by "grid_cols".
			foreach ( $keys as $i => $key ) {
				if ( ! isset( $controls[ $key ] ) && isset( $controls[ self::get_base_key( $key ) ] ) ) {
					$keys[ $i ] = self::get_base_key( $key );
				}
			}

			$unknown  = array_values( array_diff( $keys, array_keys( $controls ) ) );
			$selected = array_intersect_key( $controls, array_flip( $keys ) );

			unset( $map['part'] );

			if ( $unknown ) {
				$map['unknown_keys'] = $unknown;
			}
		} else {
			$selected = array_filter(
				$controls,
				static function ( $control ) use ( $part ) {
					return $part === $control['pg_part'];
				}
			);
		}

		$map['controls'] = [];

		foreach ( $selected as $key => $control ) {
			if ( isset( self::TYPES[ $control['type'] ] ) ) {
				$map['controls'][ $key ] = $this->describe_control( $control, $controls );
			} else {
				$map['not_supported'][] = $key;
			}
		}

		// An empty list would be "[]" in JSON where clients expect an object.
		if ( ! $map['controls'] ) {
			unset( $map['controls'] );

			return $map;
		}

		if ( strlen( wp_json_encode( $map ) ) <= self::MAX_BYTES ) {
			return $map;
		}

		$index = [];

		foreach ( array_keys( $map['controls'] ) as $key ) {
			$index[ $key ] = $this->get_label( $controls[ $key ] );
		}

		unset( $map['controls'] );

		$map['index'] = $index;
		$map['note']  = 'The full map is too long. This is the list of keys with their labels: call again with "keys" to get the details of the ones you need.';

		return $map;
	}

	/**
	 * Get the data controls of a widget, as Elementor registers them for the editor.
	 * Added: "pg_part" ("main" or "style"), "pg_section" (section label), "pg_devices" (active devices with their own value).
	 *
	 * @param string $widget_name Widget name.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function get_controls( $widget_name ) {

		$widget = $this->get_widget( $widget_name );

		if ( is_wp_error( $widget ) ) {
			return $widget;
		}

		if ( ! isset( $this->controls[ $widget_name ] ) ) {
			$this->controls[ $widget_name ] = $this->prepare_controls( $this->read_stack( $widget ) );
		}

		return $this->controls[ $widget_name ];
	}

	/**
	 * Get one of our widgets.
	 *
	 * @param string $widget_name Widget name.
	 *
	 * @return \Elementor\Widget_Base|WP_Error
	 * @since 1.7.0
	 */
	public function get_widget( $widget_name ) {

		$slugs = wp_list_pluck( anwp_post_grid()->elements->get_widgets_registry(), 'slug' );

		if ( ! is_string( $widget_name ) || ! in_array( $widget_name, $slugs, true ) ) {
			return new WP_Error( 'anwp_pg_unknown_widget', 'This is not an AnWP Post Grid widget. Call list-widgets to get the names.' );
		}

		$widget = Plugin::$instance->widgets_manager->get_widget_types( $widget_name );

		if ( ! $widget ) {
			return new WP_Error( 'anwp_pg_widget_unavailable', 'This widget is not available on this site. It can be switched off in the Element Manager of Elementor, and the "anwp-pg-pro-" widgets need AnWP Post Grid Premium with an active license.' );
		}

		return $widget;
	}

	/**
	 * Active devices with their own value, without desktop.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public function get_devices() {
		return array_keys( Plugin::$instance->breakpoints->get_active_breakpoints() );
	}

	/**
	 * Is this an on / off control?
	 *
	 * @param array $control Control.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	public static function is_toggle( $control ) {
		return 'boolean' === ( self::TYPES[ $control['type'] ] ?? '' );
	}

	/**
	 * Option values of a select, select2 or choose control.
	 *
	 * @param array $control Control.
	 *
	 * @return array Strings. PHP turns a "3" key into an integer.
	 * @since 1.7.0
	 */
	public static function get_option_values( $control ) {
		return array_map( 'strval', array_keys( (array) ( $control['options'] ?? [] ) ) );
	}

	/**
	 * Get a condition in the form of the map: on / off controls read as true / false, "key!" means "is not".
	 *
	 * @param array $condition Elementor condition.
	 * @param array $controls  All controls of the widget.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public static function describe_condition( $condition, $controls ) {

		$output = [];

		foreach ( $condition as $key => $value ) {
			$pure_key = rtrim( $key, '!' );

			if ( isset( $controls[ $pure_key ] ) && self::is_toggle( $controls[ $pure_key ] ) && ! is_array( $value ) ) {
				$is_on = '' !== $value && 'no' !== $value;

				$output[ $pure_key ] = $pure_key === $key ? $is_on : ! $is_on;
			} else {
				$output[ $key ] = $value;
			}
		}

		return $output;
	}

	/**
	 * Read all controls of a widget with their labels and options.
	 *
	 * On the front end Elementor drops options and labels to save time, and it counts WP-CLI as front end
	 * (`wp mcp-adapter serve` runs there). Build the stack once as the editor does, then put everything back,
	 * so a widget rendered later in this request isn't affected.
	 *
	 * @param \Elementor\Widget_Base $widget Widget.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function read_stack( $widget ) {

		// The class is missing in older Elementor versions: they always keep the full stack.
		if ( ! class_exists( Performance::class ) || ! Performance::should_optimize_controls() ) {
			return $this->merge_stack( $widget->get_stack( false ) );
		}

		$is_frontend = new ReflectionProperty( Performance::class, 'is_frontend' );

		if ( PHP_VERSION_ID < 80100 ) {
			$is_frontend->setAccessible( true );
		}

		$manager = Plugin::$instance->controls_manager;

		try {
			$is_frontend->setValue( null, false );
			$manager->delete_stack( $widget );

			return $this->merge_stack( $widget->get_stack( false ) );
		} finally {
			$is_frontend->setValue( null, true );
			$manager->delete_stack( $widget );
		}
	}

	/**
	 * All controls of a stack in one list.
	 *
	 * @param array $stack Elementor stack.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function merge_stack( $stack ) {
		return ( $stack['controls'] ?? [] ) + ( $stack['style_controls'] ?? [] );
	}

	/**
	 * Keep the controls an agent can set and sort them into parts.
	 *
	 * @param array $stack All controls.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function prepare_controls( $stack ) {

		$controls = [];
		$devices  = $this->get_devices();

		foreach ( $stack as $key => $control ) {
			if (
				in_array( $control['type'], self::UI_TYPES, true )
				|| '_' === $key[0]
				|| 0 !== strpos( $control['section'] ?? '', self::SECTION_PREFIX )
				|| ! $this->is_reachable( $control, $stack )
			) {
				continue;
			}

			// Elementor can register a copy per device instead of one control with "is_responsive". Fold it into its parent.
			$base_key = empty( $control['parent'] ) ? '' : $this->get_base_key( $key );

			if ( $base_key && isset( $controls[ $base_key ] ) ) {
				$device = substr( $key, strlen( $base_key ) + 1 );

				if ( in_array( $device, $devices, true ) ) {
					$controls[ $base_key ]['pg_devices'][] = $device;

					if ( isset( $control['default'] ) ) {
						$controls[ $base_key ][ $device . '_default' ] = $control['default'];
					}
				}

				continue;
			}

			$control['pg_devices'] = [];
			$control['pg_section'] = $this->get_label( $stack[ $control['section'] ] ?? [] );

			if ( ! empty( $control['is_responsive'] ) ) {
				$control['pg_devices'] = isset( $control['responsive']['devices'] )
					? array_values( array_intersect( $devices, $control['responsive']['devices'] ) )
					: $devices;
			}

			$controls[ $key ] = $control;
		}

		$prefixes = $this->get_style_prefixes( $controls );

		foreach ( $controls as $key => $control ) {
			$is_style = 'color' === $control['type'];

			foreach ( $prefixes as $prefix ) {
				$is_style = $is_style || 0 === strpos( $key, $prefix );
			}

			$controls[ $key ]['pg_part'] = $is_style ? 'style' : 'main';
		}

		return $controls;
	}

	/**
	 * Can the condition of a control be met at all?
	 * The background group registers its image, video and slideshow fields also when the widget doesn't offer these types.
	 *
	 * @param array $control Control.
	 * @param array $stack   All controls.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_reachable( $control, $stack ) {

		foreach ( $control['condition'] ?? [] as $key => $value ) {
			$pure_key = preg_replace( '/(\[[a-z_]+])?!?$/i', '', $key );

			if ( ! isset( $stack[ $pure_key ] ) ) {
				return false;
			}

			if ( $pure_key === $key && in_array( $stack[ $key ]['type'], [ 'select', 'choose' ], true ) ) {
				$allowed   = self::get_option_values( $stack[ $key ] );
				$allowed[] = (string) ( $stack[ $key ]['default'] ?? '' );

				if ( ! array_intersect( array_map( 'strval', (array) $value ), $allowed ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Key prefixes of the group controls (typography, text shadow, border, background).
	 *
	 * A layout control stays in "main" also when it writes CSS ("grid_cols", "card_height").
	 *
	 * @param array $controls Controls.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function get_style_prefixes( $controls ) {

		$prefixes = [];

		foreach ( $controls as $key => $control ) {
			if ( ! empty( $control['groupPrefix'] ) ) {
				$prefixes[] = $control['groupPrefix'];
			} elseif ( 'select' === $control['type'] && '_border' === substr( $key, -7 ) && isset( $controls[ substr( $key, 0, -6 ) . 'width' ] ) ) {
				$prefixes[] = substr( $key, 0, -6 );
			} elseif ( 'choose' === $control['type'] && '_background' === substr( $key, -11 ) && isset( $controls[ substr( $key, 0, -10 ) . 'color' ] ) ) {
				$prefixes[] = substr( $key, 0, -10 );
			}
		}

		return array_unique( $prefixes );
	}

	/**
	 * "grid_cols_tablet" => "grid_cols".
	 *
	 * @param string $key Setting key.
	 *
	 * @return string Empty when the key has no device suffix.
	 * @since 1.7.0
	 */
	public static function get_base_key( $key ) {

		foreach ( self::DEVICES as $device ) {
			$suffix = '_' . $device;

			if ( strlen( $key ) > strlen( $suffix ) && substr( $key, -strlen( $suffix ) ) === $suffix ) {
				return substr( $key, 0, -strlen( $suffix ) );
			}
		}

		return '';
	}

	/**
	 * Describe a control. No "default" means empty or off.
	 *
	 * @param array $control  Control.
	 * @param array $controls All controls of the widget.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function describe_control( $control, $controls ) {

		$output = [
			'type'    => self::TYPES[ $control['type'] ],
			'label'   => $this->get_label( $control ),
			'section' => $control['pg_section'],
		];

		switch ( $control['type'] ) {
			case 'select':
			case 'select2':
			case 'choose':
				if ( 'select2' === $control['type'] && ! empty( $control['multiple'] ) ) {
					$output['type'] = 'array';
				}

				$output += $this->describe_options( $control );
				break;

			case 'number':
				foreach ( [ 'min', 'max', 'step' ] as $limit ) {
					if ( is_numeric( $control[ $limit ] ?? '' ) ) {
						$output[ $limit ] = $control[ $limit ] + 0;
					}
				}
				break;

			case 'slider':
			case 'dimensions':
				$unit            = $control['default']['unit'] ?? 'px';
				$output['units'] = self::get_units( $control );

				foreach ( [ 'min', 'max' ] as $limit ) {
					if ( is_numeric( $control['range'][ $unit ][ $limit ] ?? '' ) ) {
						$output[ $limit ] = $control['range'][ $unit ][ $limit ] + 0;
					}
				}
				break;

			case 'anwp-id-selector':
				$output['ids_of'] = $control['context'] ?? 'posts';
				break;

			case 'color':
			case 'font':
			case 'icons':
				$output['format'] = 'icons' === $control['type'] ? 'icon' : $control['type'];
				break;
		}

		$default = $this->describe_default( $control, $control['default'] ?? '' );

		if ( null !== $default ) {
			$output['default'] = $default;
		}

		if ( $control['pg_devices'] ) {
			$output['responsive'] = true;

			foreach ( $control['pg_devices'] as $device ) {
				$default = $this->describe_default( $control, $control[ $device . '_default' ] ?? '' );

				if ( null !== $default ) {
					$output['device_defaults'][ $device ] = $default;
				}
			}
		}

		if ( ! empty( $control['condition'] ) ) {
			$output['depends_on'] = self::describe_condition( $control['condition'], $controls );
		}

		return $output;
	}

	/**
	 * Option values and labels. Labels are left out when they say the same as the values.
	 *
	 * @param array $control Control.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function describe_options( $control ) {

		$values = self::get_option_values( $control );
		$labels = [];

		foreach ( (array) ( $control['options'] ?? [] ) as $option ) {
			$labels[] = $this->clean_text( is_array( $option ) ? ( $option['title'] ?? '' ) : $option );
		}

		$output = [ 'enum' => array_slice( $values, 0, self::MAX_OPTIONS ) ];

		if ( array_map( 'strtolower', $values ) !== array_map( 'strtolower', $labels ) ) {
			$output['enum_labels'] = array_slice( $labels, 0, self::MAX_OPTIONS );
		}

		if ( count( $values ) > self::MAX_OPTIONS ) {
			$output['enum_total'] = count( $values );
		}

		return $output;
	}

	/**
	 * A default value in the form an agent sends it.
	 *
	 * @param array $control Control.
	 * @param mixed $value   Default from the control.
	 *
	 * @return mixed Null when it is empty or off.
	 * @since 1.7.0
	 */
	private function describe_default( $control, $value ) {

		$value = $this->describe_value( $control, $value );

		return in_array( $value, [ '', false, [] ], true ) ? null : $value;
	}

	/**
	 * A stored value in the form an agent sends it.
	 *
	 * @param array $control Control.
	 * @param mixed $value   Value from the control or from a saved widget.
	 *
	 * @return mixed
	 * @since 1.7.0
	 */
	private function describe_value( $control, $value ) {

		// The widgets compare with the "return_value", so a saved false, "no" or 1 is off.
		if ( 'switcher' === $control['type'] ) {
			return is_scalar( $value ) && (string) ( $control['return_value'] ?? 'yes' ) === (string) $value;
		}

		if ( 'popover_toggle' === $control['type'] ) {
			return ! in_array( $value, [ '', 'no', null, false ], true );
		}

		if ( 'anwp-id-selector' === $control['type'] ) {
			return array_values( wp_parse_id_list( is_array( $value ) ? $value : (string) $value ) );
		}

		// Elementor saves "15" and 15 alike. In a list of options "15" is a name and stays a string.
		$is_number = in_array( $control['type'], [ 'number', 'slider', 'dimensions' ], true );

		if ( ! is_array( $value ) ) {
			return $is_number && is_numeric( $value ) ? $value + 0 : self::strip_text( $value, AnWP_Post_Grid_Ability_Validator::MAX_TEXT );
		}

		unset( $value['sizes'], $value['isLinked'] );
		ksort( $value );

		foreach ( $value as $key => $item ) {
			$value[ $key ] = $is_number && is_numeric( $item ) ? $item + 0 : self::strip_text( $item, AnWP_Post_Grid_Ability_Validator::MAX_TEXT );
		}

		// An empty slider, dimensions or icon still has its unit or library.
		$filled = array_diff( array_diff_key( $value, array_flip( [ 'unit', 'library' ] ) ), [ '' ] );

		return $filled ? $value : '';
	}

	/**
	 * Settings of a saved widget that differ from the defaults, in the form an agent sends them.
	 * Left out: what isn't in the map (Advanced tab, devices that aren't active).
	 *
	 * @param string $widget_name Widget name.
	 * @param array  $settings    Saved settings.
	 *
	 * @return array|WP_Error {
	 *     @type array $settings  Values by key.
	 *     @type array $not_shown Keys that are set, but only the Elementor editor can show and change them.
	 * }
	 * @since 1.7.0
	 */
	public function describe_settings( $widget_name, $settings ) {

		$controls = $this->get_controls( $widget_name );

		if ( is_wp_error( $controls ) ) {
			return $controls;
		}

		$output = [
			'settings'  => [],
			'not_shown' => [],
		];

		foreach ( $settings as $key => $value ) {
			$key      = (string) $key;
			$base_key = isset( $controls[ $key ] ) ? $key : self::get_base_key( $key );
			$control  = $controls[ $base_key ] ?? null;

			if ( ! $control ) {
				continue;
			}

			// A control without a rule, or an uploaded SVG icon.
			if ( ! isset( self::TYPES[ $control['type'] ] ) || ( 'icons' === $control['type'] && is_array( $value['value'] ?? null ) ) ) {
				if ( $value && ( $control['default'] ?? '' ) !== $value ) {
					$output['not_shown'][] = $key;
				}
				continue;
			}

			$default = 'default';

			if ( $base_key !== $key ) {
				$device  = substr( $key, strlen( $base_key ) + 1 );
				$default = $device . '_default';

				if ( ! in_array( $device, $control['pg_devices'], true ) ) {
					continue;
				}
			}

			$value = $this->describe_value( $control, $value );

			if ( $this->describe_value( $control, $control[ $default ] ?? '' ) !== $value ) {
				$output['settings'][ $key ] = $value;
			}
		}

		return $output;
	}

	/**
	 * Units of a slider or dimensions control.
	 *
	 * @param array $control Control.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public static function get_units( $control ) {
		return empty( $control['size_units'] ) ? [ $control['default']['unit'] ?? 'px' ] : array_values( $control['size_units'] );
	}

	/**
	 * Label of a control as plain text.
	 *
	 * @param array $control Control.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function get_label( $control ) {
		return $this->clean_text( $control['label'] ?? '' );
	}

	/**
	 * Plain text, 200 characters at most.
	 *
	 * @param mixed $text Text.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function clean_text( $text ) {
		return mb_substr( html_entity_decode( wp_strip_all_tags( (string) $text, true ), ENT_QUOTES, 'UTF-8' ), 0, 200 );
	}

	/**
	 * A text without tags and control characters. Anything that isn't text becomes empty.
	 *
	 * @param mixed $text   Text.
	 * @param int   $length Longest text.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	public static function strip_text( $text, $length = 200 ) {

		if ( ! is_scalar( $text ) ) {
			return '';
		}

		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_check_invalid_utf8( (string) $text ) );

		// A "<" that doesn't open a tag is text ("< Previous"), but strip_tags() can cut it and the text after it.
		$text = preg_replace( '/<(?![a-z\/!?])/i', "\x01", $text );
		$text = str_replace( "\x01", '<', wp_strip_all_tags( $text ) );

		return mb_substr( $text, 0, $length );
	}
}
