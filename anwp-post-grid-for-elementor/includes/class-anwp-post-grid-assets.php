<?php
/**
 * AnWP Post Grid :: Front-end assets.
 *
 * CSS, JS and the SVG sprite load only where one of our widgets is. Every widget names its handles in
 * get_style_depends() / get_script_depends(), and Elementor puts them into <head> from the page's saved list.
 * What Elementor can't know in time (a template in a header, an archive, a popup, a shortcode) is covered here:
 * the widget prints its missing CSS right before its own markup.
 *
 * @since   1.8.0
 * @package AnWP_Post_Grid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end assets.
 *
 * @since 1.8.0
 */
class AnWP_Post_Grid_Assets {

	/**
	 * Prefix of our style handles and widget names, core and premium.
	 *
	 * @since 1.8.0
	 */
	const PREFIX = 'anwp-pg-';

	/**
	 * Parent plugin class.
	 *
	 * @var AnWP_Post_Grid
	 * @since 1.8.0
	 */
	protected $plugin = null;

	/**
	 * Load on every page? Null until the first question.
	 *
	 * @var bool|null
	 * @since 1.8.0
	 */
	private $everywhere = null;

	/**
	 * Style handles queued before ours had their turn (priority 9 of wp_enqueue_scripts).
	 *
	 * @var array
	 * @since 1.8.0
	 */
	private $queued_before = [];

	/**
	 * Number of Elementor widgets being printed right now (they can be nested).
	 *
	 * @var int
	 * @since 1.8.0
	 */
	private $widget_depth = 0;

	/**
	 * Has one of our widgets rendered in this request?
	 *
	 * @var bool
	 * @since 1.8.0
	 */
	private $rendered = false;

	/**
	 * Constructor.
	 *
	 * @param AnWP_Post_Grid $plugin Main plugin object.
	 *
	 * @since 1.8.0
	 */
	public function __construct( $plugin ) {
		$this->plugin = $plugin;

		$this->hooks();
	}

	/**
	 * Initiate our hooks.
	 *
	 * @since 1.8.0
	 */
	public function hooks() {

		// On init: a block theme renders the page before wp_enqueue_scripts.
		add_action( 'init', [ $this, 'register' ], 1 );

		add_action( 'wp_enqueue_scripts', [ $this, 'prepare' ], 9 );
		add_action( 'wp_enqueue_scripts', [ $this, 'keep_styles_before_theme' ], PHP_INT_MAX );
		add_action( 'elementor/frontend/after_enqueue_scripts', [ $this, 'enqueue_script_everywhere' ] );
		add_action( 'elementor/css-file/post/enqueue', [ $this, 'enqueue_template_styles' ] );
		add_action( 'elementor/preview/enqueue_styles', [ $this, 'enqueue_editor_style' ] );

		add_action( 'elementor/frontend/widget/before_render', [ $this, 'before_widget' ] );
		add_action( 'elementor/frontend/widget/after_render', [ $this, 'after_widget' ] );
		add_filter( 'elementor/widget/render_content', [ $this, 'add_late_styles' ], 20, 2 );

		add_action( 'wp_footer', [ $this, 'print_svg_icons' ], 99 );
	}

	/**
	 * Register the handles.
	 *
	 * @since 1.8.0
	 */
	public function register() {
		self::register_style( 'anwp-pg-styles', AnWP_Post_Grid::url( 'public/css/' ), AnWP_Post_Grid::VERSION );
		self::register_style( 'anwp-pg-editor', AnWP_Post_Grid::url( 'public/css/' ), AnWP_Post_Grid::VERSION, 'editor' );

		wp_register_script( 'anwp-pg-scripts', AnWP_Post_Grid::url( 'public/js/plugin.min.js' ), [ 'jquery', 'elementor-frontend' ], AnWP_Post_Grid::VERSION, true );
	}

	/**
	 * Register {file}.min.css of a folder, or its RTL version, under one handle.
	 *
	 * One handle for both directions, because Elementor saves handles per page or template and a multilingual
	 * site shows the same template in both. A second call only corrects the file: some plugins set the language after init.
	 *
	 * @param string $handle  Style handle.
	 * @param string $url     URL of the CSS folder, with a trailing slash.
	 * @param string $version Version.
	 * @param string $file    File name without direction and extension.
	 *
	 * @since 1.8.0
	 */
	public static function register_style( $handle, $url, $version, $file = 'styles' ) {
		$src = $url . $file . ( is_rtl() ? '-rtl.min.css' : '.min.css' );

		if ( ! wp_register_style( $handle, $src, [], $version ) ) {
			wp_styles()->registered[ $handle ]->src = $src;
		}
	}

	/**
	 * Load our CSS, JS and SVG sprite on every page, as before 1.8.0?
	 *
	 * @return bool
	 * @since 1.8.0
	 */
	public function load_everywhere() {
		if ( null === $this->everywhere ) {

			/**
			 * Filter: true = load on every page.
			 *
			 * For a site that uses our CSS classes or icons outside a widget, or brings widgets in by AJAX.
			 *
			 * @since 1.8.0
			 *
			 * @param bool $everywhere On by default only with a Premium version that doesn't load by widget (before 1.4.0).
			 */
			$this->everywhere = (bool) apply_filters( 'anwp-pg-el/assets/load_everywhere', AnWP_Post_Grid::is_premium_active() && ! class_exists( 'AnWP_Post_Grid_Premium_Assets' ) );
		}

		return $this->everywhere;
	}

	/**
	 * Data for the script, and the old loading where it is asked for.
	 *
	 * @since 1.8.0
	 */
	public function prepare() {

		$this->register();

		$this->queued_before = array_diff( wp_styles()->queue, $this->get_own_styles( wp_styles()->queue ) );

		wp_localize_script(
			'anwp-pg-scripts',
			'anwpPostGridElementorData',
			[
				'loader'        => AnWP_Post_Grid::url( 'public/img/loader.svg' ),
				'request_error' => __( 'Couldn\'t load posts. Please try again.', 'anwp-post-grid' ),
				'rest_url'      => esc_url_raw( rest_url() ), // Public routes are nonce-less: a cached page's nonce expires and would 403 anonymous visitors.
				'lang'          => $this->plugin->multilingual->get_language(), // Sent back with the REST calls; '' without AnWP Multilingual.
			]
		);

		if ( $this->load_everywhere() ) {
			wp_enqueue_style( 'anwp-pg-styles' );
		}
	}

	/**
	 * Load the script on every page with Elementor content (old loading only).
	 *
	 * @since 1.8.0
	 */
	public function enqueue_script_everywhere() {
		if ( $this->load_everywhere() ) {
			wp_enqueue_script( 'anwp-pg-scripts' );
		}
	}

	/**
	 * Rules for the Elementor editor only: widget icons and "pro" badges in the panel, empty widgets in the preview.
	 *
	 * @since 1.8.0
	 */
	public function enqueue_editor_style() {
		wp_enqueue_style( 'anwp-pg-editor' );
	}

	/**
	 * Keep our CSS before the theme's.
	 *
	 * Elementor queues widget styles at priority 20, after the theme (10). Until 1.8.0 ours came at 9, so a rule in
	 * a child theme won over ours at the same specificity. Move ours back to that place. Core's file goes last, as before.
	 *
	 * @since 1.8.0
	 */
	public function keep_styles_before_theme() {
		$queue = wp_styles()->queue;
		$own   = $this->get_own_styles( $queue );

		if ( ! $own ) {
			return;
		}

		if ( in_array( 'anwp-pg-styles', $own, true ) ) {
			$own   = array_diff( $own, [ 'anwp-pg-styles' ] );
			$own[] = 'anwp-pg-styles';
		}

		$others   = array_values( array_diff( $queue, $own ) );
		$position = 0;

		foreach ( $others as $index => $handle ) {
			if ( in_array( $handle, $this->queued_before, true ) ) {
				$position = $index + 1;
			}
		}

		array_splice( $others, $position, 0, $own );

		wp_styles()->queue = $others;
	}

	/**
	 * Our handles in a list of handles.
	 *
	 * @param array $handles Style handles.
	 *
	 * @return array
	 * @since 1.8.0
	 */
	private function get_own_styles( $handles ) {
		return array_values(
			array_filter(
				$handles,
				static function ( $handle ) {
					return 0 === strpos( $handle, self::PREFIX ); // str_starts_with() needs WordPress 5.9 on PHP 7.4.
				}
			)
		);
	}

	/**
	 * A template's CSS file goes into <head> (header, footer, archive or popup of a theme builder): add ours next to it.
	 *
	 * Elementor saves the handles a template needs on its first view.
	 *
	 * @param \Elementor\Core\Files\CSS\Post $css_file Elementor CSS file.
	 *
	 * @since 1.8.0
	 */
	public function enqueue_template_styles( $css_file ) {
		if ( did_action( 'wp_print_styles' ) ) {
			return;
		}

		$assets = get_post_meta( $css_file->get_post_id(), '_elementor_page_assets', true );

		if ( is_array( $assets ) && ! empty( $assets['styles'] ) && is_array( $assets['styles'] ) ) {
			foreach ( $this->get_own_styles( $assets['styles'] ) as $handle ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * An Elementor widget starts printing.
	 *
	 * @since 1.8.0
	 */
	public function before_widget() {
		++$this->widget_depth;
	}

	/**
	 * An Elementor widget is printed.
	 *
	 * @since 1.8.0
	 */
	public function after_widget() {
		--$this->widget_depth;
	}

	/**
	 * Put the CSS a widget still misses right before its markup.
	 *
	 * Skipped outside of printing: Elementor also renders widgets to save their text into the post content.
	 *
	 * @param string                 $content Widget HTML.
	 * @param \Elementor\Widget_Base $widget  Widget.
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function add_late_styles( $content, $widget ) {
		if ( 0 !== strpos( $widget->get_name(), self::PREFIX ) ) {
			return $content;
		}

		$this->rendered = true;

		if ( $this->widget_depth < 1 ) {
			return $content;
		}

		return $this->get_late_styles( $widget->get_style_depends() ) . $content;
	}

	/**
	 * Tags of the styles that are not on the page yet. Empty while they can still go into <head>, and in the editor.
	 *
	 * The styles are not marked as printed: when a plugin renders a widget and drops the HTML, the CSS would be lost
	 * for the whole page. So the next widget and the footer print the same tag again.
	 *
	 * @param array $handles Style handles.
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function get_late_styles( $handles ) {
		// The Premium sidebar widget asks for its styles also without Elementor.
		if ( ! did_action( 'elementor/loaded' ) ) {
			return '';
		}

		// Elementor's own AJAX is the editor. Widgets of a nested template don't see its edit mode.
		$is_late = wp_doing_ajax() ? ! did_action( 'elementor/ajax/register_actions' ) : did_action( 'wp_head' ) && ! doing_action( 'wp_head' );

		if ( ! $is_late || \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return '';
		}

		$styles = wp_styles();
		$done   = $styles->done;

		ob_start();
		$styles->do_items( $handles );
		$styles->done = $done;

		return ob_get_clean();
	}

	/**
	 * Print the SVG sprite when a widget of ours is on the page.
	 *
	 * The script counts too: in the editor preview the widgets come later, and Elementor can print a widget from its
	 * element cache, without a render.
	 *
	 * @since 1.8.0
	 */
	public function print_svg_icons() {
		if ( $this->rendered || $this->load_everywhere() || wp_script_is( 'anwp-pg-scripts', 'enqueued' ) ) {
			$this->plugin->include_public_svg_icons();
		}
	}

	/**
	 * Style handles of a core widget.
	 *
	 * @param string $widget_name Widget name.
	 *
	 * @return array
	 * @since 1.8.0
	 */
	public static function get_widget_styles( $widget_name ) {

		/**
		 * Filter the style handles of a core widget.
		 *
		 * @since 1.8.0
		 *
		 * @param array  $handles     Style handles.
		 * @param string $widget_name Widget name.
		 */
		return apply_filters( 'anwp-pg-el/assets/widget_styles', [ 'anwp-pg-styles' ], $widget_name );
	}

	/**
	 * Script handles of a core widget.
	 *
	 * @param string $widget_name Widget name.
	 *
	 * @return array
	 * @since 1.8.0
	 */
	public static function get_widget_scripts( $widget_name ) {

		/**
		 * Filter the script handles of a core widget.
		 *
		 * @since 1.8.0
		 *
		 * @param array  $handles     Script handles.
		 * @param string $widget_name Widget name.
		 */
		return apply_filters( 'anwp-pg-el/assets/widget_scripts', [ 'anwp-pg-scripts' ], $widget_name );
	}
}
