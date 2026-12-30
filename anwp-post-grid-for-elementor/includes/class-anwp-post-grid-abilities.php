<?php
/**
 * AnWP Post Grid - WordPress Abilities for AI agents.
 *
 * Registers what an agent (Angie, Claude Code, Cursor) can do with our widgets. The MCP Adapter bundled
 * with Elementor and Angie serve the abilities, we add no server and no endpoint.
 * Ability names and input schemas are a public contract: add a new name, never change a shipped one.
 * Texts in this class are read by agents, not shown in the UI, so they aren't translated.
 *
 * @package AnWP_Post_Grid
 * @since   1.7.0
 */

use Elementor\Plugin;
use Elementor\User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AnWP Post Grid - Abilities class.
 *
 * @since 1.7.0
 */
class AnWP_Post_Grid_Abilities {

	/**
	 * Category slug and the namespace of all ability names.
	 */
	const CATEGORY = 'anwp-post-grid';

	/**
	 * Address of the guide for MCP clients.
	 */
	const GUIDE_URI = 'anwp-post-grid://guide';

	/**
	 * More elements than this are folded in the outline of a page.
	 */
	const MAX_ELEMENTS = 300;

	/**
	 * Seconds a save waits for another save of the same page.
	 */
	const LOCK_SECONDS = 5;

	/**
	 * Control map.
	 *
	 * @var AnWP_Post_Grid_Ability_Controls
	 */
	private $controls;

	/**
	 * Constructor.
	 *
	 * @since 1.7.0
	 */
	public function __construct() {

		// WordPress 6.9+ only.
		if ( ! function_exists( 'wp_register_ability' ) || ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		$this->controls = new AnWP_Post_Grid_Ability_Controls();

		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	/**
	 * Is the switch "AI Agent Tools" in the plugin settings on? It is by default.
	 * Asked when WordPress collects the abilities, not in the constructor: a filter in the functions.php of a theme would come too late there.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_enabled() {

		/**
		 * Switch the abilities for AI agents on or off. Off: nothing is registered.
		 *
		 * @param bool $enabled Value of the plugin setting.
		 *
		 * @since 1.7.0
		 */
		return (bool) apply_filters( 'anwp-pg-el/abilities/enabled', 'no' !== AnWP_Post_Grid_Settings::get_value( 'ai_agent_tools', 'yes' ) );
	}

	/**
	 * Register the category. Angie uses its description as the instructions for all our abilities.
	 *
	 * @since 1.7.0
	 */
	public function register_category() {

		if ( ! $this->is_enabled() ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => 'AnWP Post Grid',
				'description' => 'Post grids, sliders and tickers of the AnWP Post Grid plugin on Elementor pages. '
					. 'Read anwp-post-grid/guide first. Then: list-widgets to pick a widget, get-widget-schema for its settings, find for the IDs of the page and of categories, get-page-widgets for the page, '
					. 'add-widget or update-widget with dry_run to check, and once more without it to save. '
					. 'Changes to a published or scheduled page are staged: the user reviews and publishes them in Elementor.',
			]
		);
	}

	/**
	 * Register the abilities.
	 *
	 * @since 1.7.0
	 */
	public function register_abilities() {

		if ( ! $this->is_enabled() ) {
			return;
		}

		$widget = [
			'type'        => 'string',
			'enum'        => wp_list_pluck( anwp_post_grid()->elements->get_widgets_registry(), 'slug' ),
			'description' => 'Widget name from list-widgets.',
		];

		$this->register_read(
			'guide',
			[
				'label'            => 'AnWP Post Grid: guide',
				'description'      => 'AnWP Post Grid: how to build with the post grid widgets. Which widget fits which job, the order of the steps, and the settings that pick the posts. Read it before the other AnWP Post Grid abilities.',
				'output_schema'    => [ 'type' => 'string' ],
				'execute_callback' => [ $this, 'get_guide' ],
			],
			[
				'type'     => 'resource',
				'uri'      => self::GUIDE_URI,
				'mimeType' => 'text/markdown',
			]
		);

		$this->register_read(
			'list-widgets',
			[
				'label'            => 'AnWP Post Grid: list widgets',
				'description'      => 'AnWP Post Grid: all post grid, slider and ticker widgets with their names and what they look like. "available" is false for a Premium widget without an active license and for a widget switched off in Elementor: it can\'t be added.',
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'note'    => [ 'type' => 'string' ],
						'widgets' => [
							'type'  => 'array',
							'items' => [ 'type' => 'object' ],
						],
					],
				],
				'execute_callback' => [ $this, 'list_widgets' ],
			]
		);

		$this->register_read(
			'find',
			[
				'label'            => 'AnWP Post Grid: find IDs',
				'description'      => 'AnWP Post Grid: find the ID of something by its name or address, because the other abilities take IDs. Send "type" and "search". '
					. 'Types: "pages" for post_id: pages, posts and templates the user can edit with Elementor. '
					. '"categories", "tags", "authors" and "posts" for widget settings with the same word in "ids_of", for example filter_by_category.',
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'type'   => [
							'type'        => 'string',
							'enum'        => AnWP_Post_Grid_Ability_Finder::TYPES,
							'description' => 'What to look for.',
						],
						'search' => [
							'type'        => 'string',
							'default'     => '',
							'maxLength'   => 500,
							'description' => 'Part of the name, or the address (URL). Empty: the latest or the biggest ones.',
						],
					],
					'required'             => [ 'type' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'items' => [
							'type'  => 'array',
							'items' => [ 'type' => 'object' ],
						],
						'note'  => [ 'type' => 'string' ],
					],
				],
				'execute_callback' => [ $this, 'find' ],
			]
		);

		$this->register_read(
			'get-widget-schema',
			[
				'label'            => 'AnWP Post Grid: get widget settings',
				'description'      => 'AnWP Post Grid: the settings of one widget: type, allowed values, limits and defaults. '
					. 'How to read it: no "default" means empty or off. On / off settings are booleans. '
					. '"depends_on" lists the settings that must have these values first, and "key!" in it means "is not". '
					. '"responsive" settings take a value per device: add the device to the key ("grid_cols_tablet"). '
					. 'A long answer is replaced by "index", a list of keys: call again with "keys".',
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'widget' => $widget,
						'part'   => [
							'type'        => 'string',
							'enum'        => [ 'main', 'style' ],
							'default'     => 'main',
							'description' => 'main: posts, layout and content. style: colors, typography, borders and backgrounds.',
						],
						'keys'   => [
							'type'        => 'array',
							'items'       => [ 'type' => 'string' ],
							'description' => 'Only these settings, from both parts.',
						],
					],
					'required'             => [ 'widget' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'widget'   => [ 'type' => 'string' ],
						'controls' => [ 'type' => 'object' ],
						'index'    => [ 'type' => 'object' ],
					],
				],
				'execute_callback' => [ $this, 'get_widget_schema' ],
			]
		);

		$this->register_read(
			'get-page-widgets',
			[
				'label'               => 'AnWP Post Grid: get page outline',
				'description'         => 'AnWP Post Grid: the elements of one Elementor page with their ids, parents and order, to find a container for a new widget or a post grid widget to change. '
					. 'Our widgets come with the settings that differ from the defaults, no "settings" means all defaults. "not_shown" lists settings that only the Elementor editor can show, for example an uploaded icon. '
					. '"staged" is true when you see your own unpublished changes instead of the live page.',
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'post_id'   => [
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => 'ID of the page, post or Elementor template, from find.',
						],
						'parent_id' => [
							'type'        => 'string',
							'description' => 'Only what is inside this element. For a page with too many elements for one answer.',
						],
					],
					'required'             => [ 'post_id' ],
					'additionalProperties' => false,
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'post_id'  => [ 'type' => 'integer' ],
						'staged'   => [ 'type' => 'boolean' ],
						'total'    => [ 'type' => 'integer' ],
						'elements' => [
							'type'  => 'array',
							'items' => [ 'type' => 'object' ],
						],
					],
				],
				'permission_callback' => [ $this, 'can_edit_page' ],
				'execute_callback'    => [ $this, 'get_page_widgets' ],
			]
		);

		$this->register_read(
			'validate-settings',
			[
				'label'            => 'AnWP Post Grid: check settings',
				'description'      => 'AnWP Post Grid: check settings for a widget without saving anything. An error blocks a save, a warning doesn\'t. "coerced" shows the values that would be stored in another form.',
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'widget'   => $widget,
						'settings' => [
							'type'        => 'object',
							'description' => 'Settings by key, as in get-widget-schema. null resets a setting to its default.',
						],
					],
					'required'             => [ 'widget', 'settings' ],
					'additionalProperties' => false,
				],
				'output_schema'    => [
					'type'       => 'object',
					'properties' => [
						'valid'    => [ 'type' => 'boolean' ],
						'errors'   => [ 'type' => 'array' ],
						'warnings' => [ 'type' => 'array' ],
						'coerced'  => [ 'type' => 'array' ],
					],
				],
				'execute_callback' => [ $this, 'validate_settings' ],
			]
		);

		$page = [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'ID of the page, post or Elementor template, from find.',
		];

		$dry_run = [
			'type'        => 'boolean',
			'default'     => false,
			'description' => 'true: only check, nothing is saved.',
		];

		// Loose on purpose: WordPress checks it after the save, and a mismatch would report a saved change as failed.
		$output = [
			'type'       => 'object',
			'properties' => [
				'post_id'     => [ 'type' => 'integer' ],
				'element_id'  => [ 'type' => 'string' ],
				'saved'       => [ 'type' => 'boolean' ],
				'staged'      => [ 'type' => 'boolean' ],
				'valid'       => [ 'type' => 'boolean' ],
				'errors'      => [ 'type' => 'array' ],
				'warnings'    => [ 'type' => 'array' ],
				'coerced'     => [ 'type' => 'array' ],
				'edit_url'    => [ 'type' => 'string' ],
				'preview_url' => [ 'type' => 'string' ],
				'note'        => [ 'type' => 'string' ],
			],
		];

		$this->register_write(
			'add-widget',
			[
				'label'            => 'AnWP Post Grid: add widget',
				'description'      => 'AnWP Post Grid: add one post grid, slider or ticker widget to an Elementor page. Call it with dry_run first: a setting with an error blocks the save. '
					. 'A published or scheduled page isn\'t changed: the widget goes to an unpublished draft that the user reviews and publishes in Elementor ("staged": true). '
					. 'Each call adds a new widget: if you don\'t know whether a call worked, look at get-page-widgets before you repeat it.',
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'post_id'   => $page,
						'widget'    => $widget,
						'settings'  => [
							'type'        => 'object',
							'description' => 'Settings by key, as in get-widget-schema. Only those that differ from the defaults.',
						],
						'parent_id' => [
							'type'        => 'string',
							'description' => 'ID of a container or a column from get-page-widgets. Without it the widget gets a new container at the top level of the page.',
						],
						'position'  => [
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => 'Place inside the parent, or at the top level of the page without parent_id. 0 is the first. Without it: the last.',
						],
						'dry_run'   => $dry_run,
					],
					'required'             => [ 'post_id', 'widget' ],
					'additionalProperties' => false,
				],
				'output_schema'    => $output,
				'execute_callback' => [ $this, 'add_widget' ],
			],
			false
		);

		$this->register_write(
			'update-widget',
			[
				'label'            => 'AnWP Post Grid: update widget',
				'description'      => 'AnWP Post Grid: change settings of a post grid, slider or ticker widget that is already on an Elementor page. Settings you don\'t send stay as they are. Call it with dry_run first: a setting with an error blocks the save. '
					. 'A published or scheduled page isn\'t changed: the change goes to an unpublished draft that the user reviews and publishes in Elementor ("staged": true).',
				'input_schema'     => [
					'type'                 => 'object',
					'properties'           => [
						'post_id'    => $page,
						'element_id' => [
							'type'        => 'string',
							'minLength'   => 1,
							'description' => 'ID of the widget from get-page-widgets.',
						],
						'settings'   => [
							'type'          => 'object',
							'minProperties' => 1,
							'description'   => 'Settings to change, as in get-widget-schema. null resets a setting to its default.',
						],
						'dry_run'    => $dry_run,
					],
					'required'             => [ 'post_id', 'element_id', 'settings' ],
					'additionalProperties' => false,
				],
				'output_schema'    => $output,
				'execute_callback' => [ $this, 'update_widget' ],
			],
			true
		);
	}

	/**
	 * Register an ability that changes nothing.
	 *
	 * @param string $name Name without the namespace.
	 * @param array  $args Ability args.
	 * @param array  $mcp  Additional MCP meta.
	 *
	 * @since 1.7.0
	 */
	private function register_read( $name, $args, $mcp = [] ) {
		$this->register(
			$name,
			$args + [
				// No input: some clients send an empty object, others nothing.
				'input_schema'        => [
					'type'    => 'object',
					'default' => [],
				],
				'permission_callback' => [ $this, 'can_edit_posts' ],
			],
			[
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			],
			$mcp
		);
	}

	/**
	 * Register an ability that changes a page.
	 *
	 * @param string $name       Name without the namespace.
	 * @param array  $args       Ability args.
	 * @param bool   $idempotent Does the same call twice change nothing more?
	 *
	 * @since 1.7.0
	 */
	private function register_write( $name, $args, $idempotent ) {
		$this->register(
			$name,
			$args + [ 'permission_callback' => [ $this, 'can_edit_page' ] ],
			[
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => $idempotent,
			]
		);
	}

	/**
	 * Register an ability.
	 *
	 * @param string $name        Name without the namespace.
	 * @param array  $args        Ability args.
	 * @param array  $annotations WordPress picks the REST method by them: "readonly" is GET, "destructive" with "idempotent" DELETE, the rest POST.
	 * @param array  $mcp         Additional MCP meta.
	 *
	 * @since 1.7.0
	 */
	private function register( $name, $args, $annotations, $mcp = [] ) {
		wp_register_ability(
			self::CATEGORY . '/' . $name,
			$args + [
				'category'      => self::CATEGORY,
				'ability_class' => AnWP_Post_Grid_Ability::class,
				'meta'          => [
					// The Angie sidebar lists only abilities with REST access. It still needs a login and our permission callback.
					'show_in_rest' => true,
					'mcp'          => $mcp + [
						'public' => true,
						'type'   => 'tool',
					],
					'annotations'  => $annotations,
				],
			]
		);
	}

	/**
	 * Permission for abilities that aren't about one page.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	public function can_edit_posts() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Can the current user edit this page with Elementor (its Role Manager included)?
	 * The answer is the same for a missing page and for one the user can't edit.
	 *
	 * @param mixed $input Ability input. An MCP client can get here before the input is checked.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	public function can_edit_page( $input ) {

		$post_id = $this->get_post_id( $input );

		$this->forget_old_data();

		return $this->is_page_editable( $post_id );
	}

	/**
	 * `wp mcp-adapter serve` is one long process: forget what it read before the user changed something in the browser.
	 *
	 * @since 1.7.0
	 */
	private function forget_old_data() {
		if ( defined( 'WP_CLI' ) && WP_CLI && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Can the current user edit this page with Elementor?
	 *
	 * @param int $post_id Page ID.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	public function is_page_editable( $post_id ) {

		if ( ! $post_id || ! User::is_current_user_can_edit( $post_id ) ) {
			return false;
		}

		$document = Plugin::$instance->documents->get( $post_id );

		return $document && $document->is_editable_by_current_user();
	}

	/**
	 * Page ID from the input. Over GET it is a string.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return int
	 * @since 1.7.0
	 */
	private function get_post_id( $input ) {
		return is_array( $input ) && is_scalar( $input['post_id'] ?? null ) ? absint( $input['post_id'] ) : 0;
	}

	/**
	 * Is the widget registered on this site? A Premium one needs an active license.
	 *
	 * @param string $slug Widget name.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_available( $slug ) {
		return ! is_wp_error( $this->controls->get_widget( $slug ) );
	}

	/**
	 * Ability "guide".
	 *
	 * @return string Markdown.
	 * @since 1.7.0
	 */
	public function get_guide() {

		$widgets = [
			'free'    => [],
			'premium' => [],
		];

		foreach ( anwp_post_grid()->elements->get_widgets_registry() as $row ) {
			$widgets[ $row['pro'] ? 'premium' : 'free' ][] = sprintf(
				'- `%1$s` (%2$s): %3$s%4$s',
				$row['slug'],
				$row['title'],
				$row['desc'],
				$this->is_available( $row['slug'] ) ? '' : ' Not available on this site.'
			);
		}

		return implode(
			"\n",
			array_merge(
				[
					'# AnWP Post Grid',
					'',
					'Elementor widgets that show posts as grids, lists, sliders and tickers. They read the posts of the site by themselves: you set which posts and how they look, you never type post titles or images.',
					'',
					'## Steps',
					'',
					'1. `anwp-post-grid/list-widgets`: pick a widget with `available: true`.',
					'2. `anwp-post-grid/get-widget-schema`: read its settings. `part: "main"` has posts, layout and content, `part: "style"` has colors, typography, borders and backgrounds.',
					'3. `anwp-post-grid/find`: get the ID of the page, and of the categories, tags, authors or posts to show, by name or address.',
					'4. `anwp-post-grid/get-page-widgets`: find the place for a new widget (a container, or a position between the top elements of the page), or the id of a widget that is already on the page.',
					'5. `anwp-post-grid/add-widget` or `anwp-post-grid/update-widget` with `dry_run: true`. Fix the errors and read the warnings. `anwp-post-grid/validate-settings` checks settings without a page.',
					'6. Call it again without `dry_run`.',
					'',
					'Send only the settings that differ from the defaults.',
					'',
					'## Staged changes',
					'',
					'A change to a published or scheduled page is saved as an unpublished draft of that page, so visitors see nothing yet. The draft belongs to the WordPress user you work as, and only that user sees it in Elementor. Always tell the user to open the edit link, look at the page and publish it. A page with another status, for example a draft, is changed directly (`staged: false`).',
					'',
					'If the page is open in Elementor during the change, the user has to reload it before the next save there.',
					'',
					'## Which posts',
					'',
					'- `query_source`: `posts`, `related` (posts related to the current one, for a single post template) or a custom post type that is enabled in the plugin settings.',
					'- `posts_to_show`: the order. `latest` is the default. `custom` shows the posts from `include_ids` and ignores the filters, `limit` and `offset`.',
					'- `filter_by_category`, `filter_by_tag`, `filter_by_author` and the `exclude_by_` settings take lists of IDs, not names. `anwp-post-grid/find` gives the IDs.',
					'- `limit`: how many posts. Hero Block has no `limit`: it always shows 5. `offset` skips the first ones.',
					'',
					'## Good to know',
					'',
					'- Some widgets have `show_load_more` and `show_pagination`. Turn on one of them, not both.',
					'- A setting with `responsive: true` has a value for desktop (`grid_cols`) and one per device (`grid_cols_tablet`, `grid_cols_mobile`). Check the defaults of the devices before you change them.',
					'- Font settings work only after the switch in their `depends_on` is on.',
					'- The Advanced tab, global styles, and moving or deleting widgets are only in the Elementor editor.',
					'',
					'## Free widgets',
					'',
				],
				$widgets['free'],
				[
					'',
					'## Premium widgets',
					'',
					'They need AnWP Post Grid Premium with an active license.',
					'',
				],
				$widgets['premium']
			)
		);
	}

	/**
	 * Ability "list-widgets".
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public function list_widgets() {

		$widgets = [];

		foreach ( anwp_post_grid()->elements->get_widgets_registry() as $row ) {
			$widgets[] = [
				'name'      => $row['slug'],
				'title'     => $row['title'],
				'desc'      => $row['desc'],
				'pro'       => $row['pro'],
				'available' => $this->is_available( $row['slug'] ),
				'demo_url'  => $row['demo_url'],
			];
		}

		return [
			'note'    => 'New here? Read the guide first: the ability "anwp-post-grid/guide", or the MCP resource ' . self::GUIDE_URI . '.',
			'widgets' => $widgets,
		];
	}

	/**
	 * Ability "find".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public function find( $input ) {

		$this->forget_old_data();

		return ( new AnWP_Post_Grid_Ability_Finder( [ $this, 'is_page_editable' ] ) )->find( $input['type'], (string) ( $input['search'] ?? '' ) );
	}

	/**
	 * Ability "get-widget-schema".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function get_widget_schema( $input ) {
		return $this->controls->get_map( $input['widget'], $input['part'] ?? 'main', wp_parse_list( $input['keys'] ?? [] ) );
	}

	/**
	 * Ability "validate-settings".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function validate_settings( $input ) {

		$result = ( new AnWP_Post_Grid_Ability_Validator( $this->controls ) )->validate( $input['widget'], rest_sanitize_object( $input['settings'] ) );

		// The rest of the result is for saving.
		return is_wp_error( $result ) ? $result : array_intersect_key( $result, array_flip( [ 'valid', 'errors', 'warnings', 'coerced' ] ) );
	}

	/**
	 * Ability "get-page-widgets".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function get_page_widgets( $input ) {

		if ( ! $this->can_edit_page( $input ) ) {
			return $this->error( 'anwp_pg_page_not_found', 'There is no such page, or you can\'t edit it with Elementor.', 403 );
		}

		$post_id  = $this->get_post_id( $input );
		$document = Plugin::$instance->documents->get( $post_id );
		$post     = $document->get_main_post();

		// The user's own unpublished changes, as the editor loads them.
		$current  = Plugin::$instance->documents->get_doc_or_auto_save( $post_id, get_current_user_id() );
		$elements = $this->clean_elements( $current->get_elements_data() );

		$parent_id = (string) ( $input['parent_id'] ?? '' );

		if ( '' !== $parent_id ) {
			$parent = $this->find_element( $elements, $parent_id );

			if ( ! $parent ) {
				return $this->error( 'anwp_pg_unknown_element', 'There is no element with this parent_id on the page.' );
			}

			$elements = $parent['elements'];
		}

		$rows   = $this->get_rows( $elements, $parent_id );
		$output = [
			'post_id'              => $post_id,
			'title'                => AnWP_Post_Grid_Ability_Controls::strip_text( $post->post_title, 200 ),
			'post_type'            => $post->post_type,
			'status'               => $post->post_status,
			'built_with_elementor' => $document->is_built_with_elementor(),
			'staged'               => $current->get_post()->ID !== $post_id,
			'edit_url'             => $document->get_edit_url(),
			'total'                => count( $rows ),
			'elements'             => $this->fold_rows( $rows ),
		];

		if ( count( $output['elements'] ) < $output['total'] ) {
			$output['note'] = 'Not all elements are listed. Call again with the id of an element as "parent_id" to see what is inside it.';
		}

		return $output;
	}

	/**
	 * Ability "add-widget".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function add_widget( $input ) {
		return $this->change_page(
			$input,
			function ( &$elements ) use ( $input ) {
				$check = $this->check_settings( $input['widget'], $input['settings'] ?? [] );

				if ( is_wp_error( $check ) ) {
					return $check;
				}

				$parent_id = (string) ( $input['parent_id'] ?? '' );
				$new       = [
					'id'         => $this->get_new_id( $elements ),
					'elType'     => 'widget',
					'widgetType' => $input['widget'],
					'settings'   => $check['settings'],
					'elements'   => [],
				];

				$check['element_id'] = $new['id'];

				if ( '' === $parent_id ) {
					$new      = $this->wrap_widget( $new, $elements );
					$siblings = &$elements;
				} else {
					$parent = &$this->find_element( $elements, $parent_id );
					$error  = $this->get_parent_error( $parent, $input['widget'] );

					if ( $error ) {
						return $this->error( 'anwp_pg_invalid_parent', $error );
					}

					$siblings = &$parent['elements'];
				}

				array_splice( $siblings, min( (int) ( $input['position'] ?? PHP_INT_MAX ), count( $siblings ) ), 0, [ $new ] );

				return $check;
			}
		);
	}

	/**
	 * Ability "update-widget".
	 *
	 * @param array $input Ability input.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	public function update_widget( $input ) {
		return $this->change_page(
			$input,
			function ( &$elements ) use ( $input ) {
				$element = &$this->find_element( $elements, (string) $input['element_id'] );

				if ( ! $element ) {
					return $this->error( 'anwp_pg_unknown_element', 'There is no element with this element_id on the page. Call get-page-widgets to get the ids.' );
				}

				if ( ! in_array( $element['widgetType'] ?? '', wp_list_pluck( anwp_post_grid()->elements->get_widgets_registry(), 'slug' ), true ) ) {
					return $this->error( 'anwp_pg_not_our_widget', 'This element is not an AnWP Post Grid widget. Only these widgets can be changed here.' );
				}

				$settings = $element['settings'] ?? [];
				$check    = $this->check_settings( $element['widgetType'], $input['settings'], $settings );

				if ( is_wp_error( $check ) ) {
					return $check;
				}

				$settings = array_diff_key( array_merge( $settings, $check['settings'] ), array_flip( $check['reset'] ) );

				// Elementor prints a linked global style instead of the value of the widget.
				foreach ( $check['unlink_globals'] as $key ) {
					$settings['__globals__'][ $key ] = '';
				}

				// And it takes a dynamic tag instead of the value, for example for a color.
				foreach ( array_merge( array_keys( $check['settings'] ), $check['reset'] ) as $key ) {
					if ( ! empty( $settings['__dynamic__'][ $key ] ) ) {
						unset( $settings['__dynamic__'][ $key ] );

						$check['warnings'][] = [
							'key'     => $key,
							'message' => 'This setting had a dynamic tag of Elementor. Saving a value here removes the tag.',
						];
					}
				}

				$element['settings'] = $settings;
				$check['element_id'] = $input['element_id'];

				return $check;
			}
		);
	}

	/**
	 * Check settings before a save.
	 *
	 * @param string $widget   Widget name.
	 * @param mixed  $settings New settings.
	 * @param array  $current  Settings the widget already has.
	 *
	 * @return array|WP_Error Result of the validator.
	 * @since 1.7.0
	 */
	private function check_settings( $widget, $settings, $current = [] ) {

		$check = ( new AnWP_Post_Grid_Ability_Validator( $this->controls ) )->validate( $widget, rest_sanitize_object( $settings ), $current );

		// A client reads the default status 500 as "try again".
		return is_wp_error( $check ) ? $this->error( $check->get_error_code(), $check->get_error_message() ) : $check;
	}

	/**
	 * Change the elements of a page and save them.
	 *
	 * @param array    $input  Ability input.
	 * @param callable $change Gets the elements by reference. Returns the result of the validator with "element_id", or WP_Error.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	private function change_page( $input, $change ) {

		$post_id = $this->get_post_id( $input );
		$dry_run = rest_sanitize_boolean( $input['dry_run'] ?? false );
		$lock    = $dry_run ? '' : $this->lock_page( $post_id );

		if ( is_wp_error( $lock ) ) {
			return $lock;
		}

		// Whatever other plugins print while Elementor saves would break the JSON answer.
		$level = ob_get_level();
		ob_start();

		try {
			return $this->run_change( $input, $change, $dry_run );
		} catch ( Throwable $e ) {
			// Elementor refuses invalid data of an atomic element this way, and other plugins can fail in their save hooks.
			return $this->error( 'anwp_pg_save_failed', 'Elementor could not save the page: ' . AnWP_Post_Grid_Ability_Controls::strip_text( $e->getMessage() ), 500 );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}

			$this->unlock_page( $lock );
		}
	}

	/**
	 * Read the page, change it, save it, and describe what happened.
	 *
	 * @param array    $input   Ability input.
	 * @param callable $change  See change_page().
	 * @param bool     $dry_run Don't save.
	 *
	 * @return array|WP_Error
	 * @since 1.7.0
	 */
	private function run_change( $input, $change, $dry_run ) {

		// Also forgets what a long WP-CLI process has read before.
		if ( ! $this->can_edit_page( $input ) ) {
			return $this->error( 'anwp_pg_page_not_found', 'There is no such page, or you can\'t edit it with Elementor.', 403 );
		}

		$post_id  = $this->get_post_id( $input );
		$document = Plugin::$instance->documents->get( $post_id, false );

		// The user's own unpublished changes, as the editor loads them: edits stack.
		$current = Plugin::$instance->documents->get_doc_or_auto_save( $post_id, get_current_user_id() );

		// The second one can be an autosave of the block editor with a text that was never saved: Elementor would replace it.
		foreach ( [ $document, $current ] as $version ) {
			if ( ! $version->is_built_with_elementor() && '' !== trim( $version->get_post()->post_content ) ) {
				return $this->error( 'anwp_pg_not_elementor', 'This page, or the user\'s unsaved draft of it, has content that was not made with Elementor. The user has to open it with "Edit with Elementor" and save it there first.' );
			}
		}

		$elements = $this->clean_elements( $current->get_elements_data() );
		$check    = $change( $elements );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( ! $check['valid'] && ! $dry_run ) {
			return $this->error( 'anwp_pg_invalid_settings', 'Nothing was saved. ' . $this->describe_errors( $check['errors'] ), 400, [ 'errors' => $check['errors'] ] );
		}

		$status  = get_post_status( $post_id );
		$staged  = in_array( $status, [ 'private', 'future' ], true ) || is_post_status_viewable( $status );

		// Elementor loads an autosave only when it is newer than the page. A page that was created as scheduled, for example by an import, has its publish date here.
		$ahead = $staged ? strtotime( $document->get_main_post()->post_modified_gmt . ' UTC' ) - time() : -1;

		if ( $ahead > 0 ) {
			return $this->error( 'anwp_pg_future_page', 'The last change of this page is dated in the future, so Elementor would not show a draft of it. The user has to open the page in WordPress and save it once, then call again.' );
		}

		// Saved in this very second: the draft needs a later one.
		if ( 0 === $ahead && ! $dry_run ) {
			sleep( 1 );
		}

		$dropped = $this->get_dropped_elements( $elements );

		if ( isset( $dropped[ $check['element_id'] ] ) ) {
			return $this->error( 'anwp_pg_lost_place', 'This place is inside an element that doesn\'t work on this site now, for example from an inactive plugin. Elementor would remove it with everything in it. Nothing was saved, use another place.' );
		}

		if ( $dropped ) {
			$check['warnings'][] = [
				'message' => 'The page has elements that don\'t work on this site now, for example from an inactive plugin. Elementor '
					. ( $dry_run ? 'removes them with every save: ' : 'removed them with this save: ' ) . implode( ', ', array_unique( $dropped ) ) . '. '
					. ( $dry_run ? 'Ask the user before you save.' : 'Tell the user.' ),
			];
		}

		if ( ! $dry_run ) {
			$saved = $this->save_elements( $document, $elements, $staged );

			// Elementor drops an element it can't load without an error.
			if ( ! $saved || ! $this->find_element( $saved, $check['element_id'] ) ) {
				return $this->error( 'anwp_pg_save_failed', 'Elementor did not save the change. Look at the page with get-page-widgets before you try again.', 500 );
			}
		}

		$output = [
			'post_id'    => $post_id,
			'element_id' => $check['element_id'],
			'status'     => $status,
			'saved'      => ! $dry_run,
			'staged'     => $staged,
			'valid'      => $check['valid'],
			'errors'     => $check['errors'],
			'warnings'   => $check['warnings'],
			'coerced'    => $check['coerced'],
			'edit_url'   => $document->get_edit_url(),
		];

		if ( $dry_run ) {
			// The ID of a new widget is made on save.
			if ( ! isset( $input['element_id'] ) ) {
				unset( $output['element_id'] );
			}

			$output['note'] = 'Nothing was saved, this was a check. ' . ( $check['valid'] ? 'Call again without dry_run to save.' : 'Fix the errors first.' );

			return $output;
		}

		$preview_url = $this->get_preview_url( $document, $staged );

		if ( $preview_url ) {
			$output['preview_url'] = $preview_url;
		}

		$output['note'] = $this->get_saved_note( $staged, $status, $current->get_post()->ID !== $post_id );

		return $output;
	}

	/**
	 * What to tell the user after a save.
	 *
	 * @param bool   $staged     Saved as an unpublished draft of a live or scheduled page.
	 * @param string $status     Status of the page.
	 * @param bool   $had_staged There was such a draft before.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function get_saved_note( $staged, $status, $had_staged ) {

		$reload = ' If the page is open in Elementor now, it has to be reloaded first: a save from the old view removes this change.';

		if ( ! $staged ) {
			return sprintf( 'Saved on the page itself, its status is "%s". Tell the user to open edit_url and look at it.', $status ) . $reload;
		}

		$note = sprintf(
			'Saved as an unpublished draft%1$s. %3$s Tell the user to open edit_url as the WordPress user "%2$s" (nobody else sees this draft), look at the page and publish it.',
			$had_staged ? ' together with earlier unpublished changes of this page' : '',
			wp_get_current_user()->user_login,
			'future' === $status ? 'The page is scheduled: on its date it goes live without this change, unless the user publishes the draft before.' : 'Visitors still see the old page.'
		);

		// It publishes a private page for everyone, so it is named only for a page that is public already.
		if ( 'publish' === $status && wp_has_ability( 'elementor/publish-document' ) ) {
			$note .= ' If the user asks you to publish it, use elementor/publish-document.';
		}

		return $note . $reload;
	}

	/**
	 * A link that shows the change.
	 *
	 * @param \Elementor\Core\Base\Document $document Page.
	 * @param bool                          $staged   Saved as an unpublished draft of a live page.
	 *
	 * @return string Empty when no link would work.
	 * @since 1.7.0
	 */
	private function get_preview_url( $document, $staged ) {

		if ( ! $staged ) {
			return (string) get_preview_post_link( $document->get_main_id() );
		}

		// WordPress shows an unpublished draft of a live page only with a nonce of the user's browser session.
		// An agent with an Application Password or WP-CLI has no session, and its link would be an error page.
		return wp_get_session_token() ? (string) $document->get_wp_preview_url() : '';
	}

	/**
	 * Save the elements. A live page isn't touched: the change goes to the user's own autosave, where the Elementor editor
	 * looks first. Elementor has the same in Document_Mutator, but only since 4.3.0 and as an internal class.
	 *
	 * @param \Elementor\Core\Base\Document $document Page.
	 * @param array                         $elements Elements.
	 * @param bool                          $staged   Is the page live?
	 *
	 * @return array Elements after the save, empty when it failed.
	 * @since 1.7.0
	 */
	private function save_elements( $document, $elements, $staged ) {

		$post_id = $document->get_main_id();

		// WordPress checks the page template of an autosave against the post type "revision", which has none,
		// and writes "default" to the live page instead.
		$keep_template = static function ( $check, $object_id, $meta_key ) use ( $post_id ) {
			return '_wp_page_template' === $meta_key && (int) $object_id === $post_id ? false : $check;
		};

		if ( $staged ) {
			add_filter( 'update_post_metadata', $keep_template, 10, 3 );
		}

		try {
			$is_new = $staged && ! $document->get_autosave_id();
			$target = $staged ? $document->get_autosave( 0, true ) : $document;

			if ( ! $target ) {
				return [];
			}

			if ( $is_new ) {
				$this->remove_old_meta( $post_id, $target->get_post()->ID );
			}

			if ( ! $target->is_built_with_elementor() ) {
				$target->set_is_built_with_elementor( true );
			}

			return $target->save( [ 'elements' => $elements ] ) ? $this->clean_elements( $target->get_elements_data() ) : [];
		} finally {
			remove_filter( 'update_post_metadata', $keep_template, 10 );
		}
	}

	/**
	 * WordPress keeps one autosave per user and uses the old row again. Elementor copies the settings of the page over it,
	 * but a setting the page doesn't have any more stays, and would come back to the page when the draft is published.
	 *
	 * @param int $post_id     Page ID.
	 * @param int $autosave_id Autosave ID.
	 *
	 * @since 1.7.0
	 */
	private function remove_old_meta( $post_id, $autosave_id ) {

		foreach ( array_keys( (array) get_metadata( 'post', $autosave_id ) ) as $key ) {
			$is_copied = 0 === strpos( $key, '_elementor' ) || in_array( $key, [ '_wp_page_template', '_thumbnail_id' ], true );

			if ( $is_copied && ! metadata_exists( 'post', $post_id, $key ) ) {
				delete_metadata( 'post', $autosave_id, $key );
			}
		}
	}

	/**
	 * Put a new widget into a container of its own: Elementor allows no widget at the top level of a page.
	 *
	 * @param array $widget   Widget.
	 * @param array $elements Elements of the page.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function wrap_widget( $widget, $elements ) {

		$has_containers = (bool) Plugin::$instance->elements_manager->get_element_types( 'container' );

		$box = [
			'id'       => $this->get_new_id( $elements ),
			'elType'   => $has_containers ? 'container' : 'column',
			'settings' => $has_containers ? [] : [
				'_column_size' => 100,
				'_inline_size' => null,
			],
			'elements' => [ $widget ],
			'isInner'  => false,
		];

		return $has_containers ? $box : [
			'id'       => $this->get_new_id( $elements ),
			'elType'   => 'section',
			'settings' => [],
			'elements' => [ $box ],
			'isInner'  => false,
		];
	}

	/**
	 * Why a widget can't go into this element.
	 *
	 * @param array|null $element Element.
	 * @param string     $widget  Widget name.
	 *
	 * @return string Empty when it can.
	 * @since 1.7.0
	 */
	private function get_parent_error( $element, $widget ) {

		if ( ! $element ) {
			return 'There is no element with this parent_id on the page. Call get-page-widgets to get the ids.';
		}

		if ( 'widget' === $element['elType'] ) {
			return 'This parent_id is a widget. Use a container or a column.';
		}

		if ( 'section' === $element['elType'] ) {
			return 'This parent_id is a section, and a section holds only columns. Use one of them: ' . implode( ', ', array_column( $element['elements'], 'id' ) ) . '.';
		}

		$type    = Plugin::$instance->elements_manager->get_element_types( $element['elType'] );
		$allowed = $type ? ( $type->get_config()['allowed_child_types'] ?? [] ) : [];

		return $allowed && ! in_array( $widget, $allowed, true ) ? 'This parent_id takes only: ' . implode( ', ', $allowed ) . '. Use a container or a column.' : '';
	}

	/**
	 * New element ID in the form of the editor.
	 *
	 * @param array $elements Elements of the page.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function get_new_id( $elements ) {

		do {
			$id = substr( md5( wp_generate_uuid4() ), 0, 7 );
		} while ( $this->find_element( $elements, $id ) );

		return $id;
	}

	/**
	 * Elements that Elementor would remove from the page with a save: it can't load them, and drops them with everything inside.
	 * Don't ask Elementor for the list: Document::get_elements_raw_data() can migrate the data and write it to the live page.
	 *
	 * @param array $elements Elements after clean_elements().
	 * @param bool  $is_lost  Is their parent one of these elements?
	 *
	 * @return array Element types by element ID.
	 * @since 1.7.0
	 */
	private function get_dropped_elements( $elements, $is_lost = false ) {

		$dropped = [];

		foreach ( $elements as $element ) {
			$is_widget = 'widget' === $element['elType'];
			$type      = $is_widget ? $element['widgetType'] : $element['elType'];
			$lost      = $is_lost || ! ( $is_widget ? Plugin::$instance->widgets_manager->get_widget_types( $type ) : Plugin::$instance->elements_manager->get_element_types( $type ) );

			if ( $lost ) {
				$dropped[ (string) ( $element['id'] ?? '' ) ] = AnWP_Post_Grid_Ability_Controls::strip_text( $type, 100 );
			}

			$dropped += $this->get_dropped_elements( $element['elements'], $lost );
		}

		return $dropped;
	}

	/**
	 * Errors as one text: MCP clients get only the message of an error.
	 *
	 * @param array $errors Errors of the validator.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function describe_errors( $errors ) {

		$output = [];

		foreach ( $errors as $error ) {
			$output[] = '"' . $error['key'] . '": ' . $error['message'] . ( empty( $error['suggestion'] ) ? '' : ' Did you mean "' . $error['suggestion'] . '"?' );
		}

		return implode( ' ', $output );
	}

	/**
	 * Agents send calls in parallel, and each one reads the page, changes it and saves all of it:
	 * without a lock the second save removes the change of the first.
	 *
	 * @param int $post_id Page ID.
	 *
	 * @return string|WP_Error Lock name.
	 * @since 1.7.0
	 */
	private function lock_page( $post_id ) {
		global $wpdb;

		$lock = 'anwp_pg_' . md5( DB_NAME . $wpdb->prefix . $post_id );

		// "0" means another call holds it. No answer at all (a server without these locks) doesn't stop the save.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock, self::LOCK_SECONDS ) ) ) {
			return $this->error( 'anwp_pg_page_busy', 'Another change of this page is being saved. Nothing was saved by this call, try again in a few seconds.', 409 );
		}

		// Read before the lock, by the permission check.
		wp_cache_delete( $post_id, 'posts' );
		wp_cache_delete( $post_id, 'post_meta' );

		return $lock;
	}

	/**
	 * Release the lock of a page.
	 *
	 * @param string $lock Lock name, empty when there is none.
	 *
	 * @since 1.7.0
	 */
	private function unlock_page( $lock ) {
		global $wpdb;

		if ( $lock ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
	}

	/**
	 * Error with an HTTP status.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @param array  $data    More data.
	 *
	 * @return WP_Error
	 * @since 1.7.0
	 */
	private function error( $code, $message, $status = 400, $data = [] ) {
		return new WP_Error( $code, $message, [ 'status' => $status ] + $data );
	}

	/**
	 * Elements in a form that is safe to walk through. Damaged ones, which Elementor can't load either, are left out.
	 *
	 * @param mixed $elements Elements.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function clean_elements( $elements ) {

		$output = [];

		foreach ( is_array( $elements ) ? $elements : [] as $element ) {
			if ( ! is_array( $element ) || ! is_string( $element['elType'] ?? null ) || ( 'widget' === $element['elType'] && ! is_string( $element['widgetType'] ?? null ) ) ) {
				continue;
			}

			if ( isset( $element['settings'] ) && ! is_array( $element['settings'] ) ) {
				$element['settings'] = [];
			}

			$element['elements'] = $this->clean_elements( $element['elements'] ?? [] );

			$output[] = $element;
		}

		return $output;
	}

	/**
	 * Find an element in the tree, by reference.
	 *
	 * @param array  $elements Elements after clean_elements().
	 * @param string $id       Element ID.
	 *
	 * @return array|null
	 * @since 1.7.0
	 */
	private function &find_element( &$elements, $id ) {

		$found = null;

		foreach ( $elements as &$element ) {
			if ( (string) ( $element['id'] ?? '' ) === $id ) {
				return $element;
			}

			$child = &$this->find_element( $element['elements'], $id );

			if ( null !== $child ) {
				return $child;
			}

			unset( $child );
		}

		return $found;
	}

	/**
	 * The tree as a flat list in page order.
	 *
	 * @param array  $elements  Elements after clean_elements().
	 * @param string $parent_id ID of their parent, empty at the top of the page.
	 * @param int    $depth     Depth, 0 for the first level of the answer.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function get_rows( $elements, $parent_id, $depth = 0 ) {

		$rows  = [];
		$slugs = wp_list_pluck( anwp_post_grid()->elements->get_widgets_registry(), 'slug' );

		foreach ( $elements as $position => $element ) {
			$id       = AnWP_Post_Grid_Ability_Controls::strip_text( $element['id'] ?? '', 50 );
			$widget   = $element['widgetType'] ?? '';
			$settings = (array) ( $element['settings'] ?? [] );
			$children = $element['elements'];

			$row = [
				'id'        => $id,
				'parent_id' => $parent_id,
				'position'  => $position,
				'depth'     => $depth,
				'type'      => AnWP_Post_Grid_Ability_Controls::strip_text( $element['elType'] ?? '', 50 ),
			];

			if ( '' !== $widget ) {
				$row['widget'] = AnWP_Post_Grid_Ability_Controls::strip_text( $widget, 100 );
			} else {
				$row['children'] = count( $children );
			}

			// The name from the Navigator, or the text of a heading: tells an agent where "the hero" is.
			$label = AnWP_Post_Grid_Ability_Controls::strip_text( $settings['_title'] ?? $settings['title'] ?? '', 80 );

			if ( '' !== $label ) {
				$row['label'] = $label;
			}

			if ( in_array( $widget, $slugs, true ) ) {
				$row += $this->describe_widget( $widget, $settings );
			}

			$rows[] = $row;

			if ( $children ) {
				array_push( $rows, ...$this->get_rows( $children, $id, $depth + 1 ) );
			}
		}

		return $rows;
	}

	/**
	 * Settings of one of our widgets.
	 *
	 * @param string $widget   Widget name.
	 * @param array  $settings Saved settings.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function describe_widget( $widget, $settings ) {

		$described = $this->controls->describe_settings( $widget, $settings );

		if ( is_wp_error( $described ) ) {
			return [ 'available' => false ];
		}

		return array_filter(
			[
				'settings'      => $described['settings'],
				'not_shown'     => $described['not_shown'],
				// These win over the setting with the same key.
				'global_styles' => array_filter( array_map( [ AnWP_Post_Grid_Ability_Controls::class, 'strip_text' ], (array) ( $settings['__globals__'] ?? [] ) ) ),
			]
		);
	}

	/**
	 * Drop the deepest levels of a big page until the list is short enough. Our widgets always stay.
	 *
	 * @param array $rows Rows.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function fold_rows( $rows ) {

		$slugs = wp_list_pluck( anwp_post_grid()->elements->get_widgets_registry(), 'slug' );
		$depth = $rows ? max( wp_list_pluck( $rows, 'depth' ) ) : 0;

		while ( count( $rows ) > self::MAX_ELEMENTS && $depth > 0 ) {
			--$depth;

			$rows = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $depth, $slugs ) {
						return $row['depth'] <= $depth || in_array( $row['widget'] ?? '', $slugs, true );
					}
				)
			);
		}

		return array_slice( $rows, 0, self::MAX_ELEMENTS );
	}
}
