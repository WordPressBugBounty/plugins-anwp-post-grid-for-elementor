<?php

use Elementor\Group_Control_Typography;
use Elementor\Plugin;
use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Core\Kits\Documents\Tabs\Global_Typography;

/**
 * Elementor Items (Elements)
 *
 * @since   0.1.0
 * @package AnWP_Post_Grid
 */

class AnWP_Post_Grid_Elements {

	/**
	 * Demo sites, the fallback for an empty registry demo_url. Each registry row links
	 * DEMO_URL . 'widgets/<name>/'; until that page exists, the demo site 302s the URL
	 * to one of these two (mu-plugin grid-widget-demo-redirects.php).
	 *
	 * @since 1.4.0
	 */
	const DEMO_URL         = 'https://grid.anwp.pro/';
	const PREMIUM_DEMO_URL = 'https://grid.anwp.pro/premium-demo/';

	/**
	 * Parent plugin class.
	 *
	 * @var AnWP_Post_Grid
	 * @since  0.1.0
	 */
	protected $plugin = null;

	/**
	 * Constructor.
	 *
	 * @param AnWP_Post_Grid $plugin Main plugin object.
	 *
	 * @since  0.1.0
	 *
	 */
	public function __construct( $plugin ) {

		$this->plugin = $plugin;

		// Init Hooks
		$this->hooks();
	}

	/**
	 * Initiate our hooks.
	 *
	 * @since 0.1.0
	 */
	public function hooks() {

		add_action( 'elementor/widgets/register', [ $this, 'init_widgets' ] );

		// Add Plugin actions
		add_filter( 'elementor/editor/localize_settings', [ $this, 'promote_premium_widgets' ] );
		add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'enqueue_editor_promo' ] );

		// Add premium prove at the end of all pages
		add_action( 'anwp-pg-el/element/before_controls_end', [ $this, 'load_promo_tab' ] );

		// Load sections
		add_action( 'anwp-pg-el/general/section_query', [ $this, 'load_query_section' ] );
		add_action( 'anwp-pg-el/general/section_header', [ $this, 'load_header_section' ] );
	}

	/**
	 * Build selector search HTML for a given context.
	 *
	 * Shared by the legacy AJAX handler and the REST controller.
	 *
	 * @param string $context One of: tags, categories, posts, authors.
	 * @param string $search  Search string.
	 *
	 * @return string
	 * @since 1.3.4
	 */
	public function get_selector_search_html( $context, $search ) {

		$search_data = [
			'context' => sanitize_text_field( $context ),
			's'       => sanitize_text_field( $search ),
		];

		switch ( $search_data['context'] ) {
			case 'tags':
				return $this->get_selector_tags_data( $search_data );

			case 'categories':
				return $this->get_selector_categories_data( $search_data );

			case 'authors':
				return $this->get_selector_authors_data( $search_data );

			case 'posts':
				return $this->get_selector_posts_data( $search_data );
		}

		return '';
	}

	/**
	 * Build selector "initial" items for a given context.
	 *
	 * Shared by the legacy AJAX handler and the REST controller.
	 *
	 * @param string $context      One of: tags, categories, posts, authors.
	 * @param array  $data_initial Array of IDs.
	 *
	 * @return mixed
	 * @since 1.3.4
	 */
	public function get_selector_initial_items( $context, $data_initial ) {

		switch ( sanitize_text_field( $context ) ) {
			case 'tags':
				return $this->get_selector_tags_initial( $data_initial );

			case 'categories':
				return $this->get_selector_categories_initial( $data_initial );

			case 'authors':
				return $this->get_selector_authors_initial( $data_initial );

			case 'posts':
				return $this->get_selector_posts_initial( $data_initial );
		}

		return [];
	}

	/**
	 * Get selector Tags data.
	 *
	 * @param array $search_data
	 *
	 * @return false|string
	 * @since 0.8.3
	 */
	private function get_selector_tags_data( $search_data ) {

		$output_data = [];
		$all_terms   = get_terms(
			[
				'number'                 => 50,
				'search'                 => $search_data['s'],
				'orderby'                => 'name',
				'taxonomy'               => 'post_tag',
				'hide_empty'             => false,
				'update_term_meta_cache' => false,
			]
		);

		/** @var WP_Term $term_obj */
		foreach ( $all_terms as $term_obj ) {
			$output_data[] = (object) [
				'id'   => $term_obj->term_id,
				'name' => anwp_post_grid()->multilingual->add_language_to_name( $term_obj->name, $term_obj->term_id, 'term' ),
			];
		}

		ob_start();

		if ( ! empty( $output_data ) ) :
			?>
			<table class="anwp-pg-selector-table">
				<thead>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Post Tag', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</thead>

				<tbody>
				<?php foreach ( $output_data as $term_obj ) : ?>
					<tr data-id="<?php echo absint( $term_obj->id ); ?>" data-name="<?php echo esc_html( $term_obj->name ); ?>">
						<td>
							<button type="button" class="anwp-g-button anwp-pg-selector-action">
								<span class="dashicons dashicons-plus"></span>
							</button>
						</td>
						<td><?php echo esc_html( $term_obj->name ); ?></td>
						<td><?php echo esc_html( $term_obj->id ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>

				<tfoot>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Post Tag', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</tfoot>
			</table>
		<?php else : ?>
			<div class="anwp-alert-warning">- <?php echo esc_html__( 'nothing found', 'anwp-post-grid' ); ?> -</div>
			<?php
		endif;

		return ob_get_clean();
	}

	/**
	 * Get selector Posts data.
	 *
	 * @param array $search_data
	 *
	 * @return false|string
	 * @since 0.8.3
	 */
	private function get_selector_posts_data( $search_data ) {

		$output_data = [];
		$query_args  = [
			'posts_per_page' => 30,
			's'              => $search_data['s'],
			'cache_results'  => false,
		];

		/** @var WP_Post $post_obj */
		foreach ( get_posts( $query_args ) as $post_obj ) {
			$output_data[] = (object) [
				'id'        => $post_obj->ID,
				'name'      => anwp_post_grid()->multilingual->add_language_to_name( $post_obj->post_title, $post_obj->ID, 'post' ),
				'published' => $post_obj->post_date,
			];
		}

		ob_start();

		if ( ! empty( $output_data ) ) :
			?>
			<table class="anwp-pg-selector-table">
				<thead>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Post Title', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'Published', 'anwp-post-grid' ); ?></td>
				</tr>
				</thead>

				<tbody>
				<?php foreach ( $output_data as $post_obj ) : ?>
					<tr data-id="<?php echo absint( $post_obj->id ); ?>" data-name="<?php echo esc_html( $post_obj->name ); ?>">
						<td>
							<button type="button" class="anwp-g-button anwp-pg-selector-action">
								<span class="dashicons dashicons-plus"></span>
							</button>
						</td>
						<td><?php echo esc_html( $post_obj->name ); ?></td>
						<td><?php echo esc_html( $post_obj->id ); ?></td>
						<td><?php echo esc_html( $post_obj->published ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>

				<tfoot>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Post Title', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'Published', 'anwp-post-grid' ); ?></td>
				</tr>
				</tfoot>
			</table>
		<?php else : ?>
			<div class="anwp-alert-warning">- <?php echo esc_html__( 'nothing found', 'anwp-post-grid' ); ?> -</div>
			<?php
		endif;

		return ob_get_clean();
	}

	/**
	 * Get selector Categories data.
	 *
	 * @param array $search_data
	 *
	 * @return false|string
	 * @since 0.8.3
	 */
	private function get_selector_categories_data( $search_data ) {

		$output_data = [];
		$all_terms   = get_terms(
			[
				'number'                 => 50,
				'search'                 => $search_data['s'],
				'orderby'                => 'name',
				'taxonomy'               => 'category',
				'hide_empty'             => false,
				'update_term_meta_cache' => false,
			]
		);

		/** @var WP_Term $term_obj */
		foreach ( $all_terms as $term_obj ) {
			$output_data[] = (object) [
				'id'   => $term_obj->term_id,
				'name' => anwp_post_grid()->multilingual->add_language_to_name( $term_obj->name, $term_obj->term_id, 'term' ),
			];
		}

		ob_start();

		if ( ! empty( $output_data ) ) :
			?>
			<table class="anwp-pg-selector-table">
				<thead>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Category', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</thead>

				<tbody>
				<?php foreach ( $output_data as $term_obj ) : ?>
					<tr data-id="<?php echo absint( $term_obj->id ); ?>" data-name="<?php echo esc_html( $term_obj->name ); ?>">
						<td>
							<button type="button" class="anwp-g-button anwp-pg-selector-action">
								<span class="dashicons dashicons-plus"></span>
							</button>
						</td>
						<td><?php echo esc_html( $term_obj->name ); ?></td>
						<td><?php echo esc_html( $term_obj->id ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>

				<tfoot>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Category', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</tfoot>
			</table>
		<?php else : ?>
			<div class="anwp-alert-warning">- <?php echo esc_html__( 'nothing found', 'anwp-post-grid' ); ?> -</div>
			<?php
		endif;

		return ob_get_clean();
	}

	/**
	 * Get selector Authors data.
	 *
	 * @param array $search_data
	 *
	 * @return false|string
	 * @since 0.8.3
	 */
	private function get_selector_authors_data( $search_data ) {

		$output_data = [];

		$args = [
			'has_published_posts' => true,
			'orderby'             => 'display_name',
			'search'              => $search_data['s'] ? '*' . $search_data['s'] . '*' : '',
			'search_columns'      => [ 'ID', 'user_login', 'user_email', 'user_url', 'user_nicename', 'display_name' ],
			'fields'              => [ 'ID', 'display_name' ],
			'number'              => 50,
			'capability'          => [ 'edit_posts' ],
		];

		// Capability queries were only introduced in WP 5.9.
		if ( version_compare( $GLOBALS['wp_version'], '5.9', '<' ) ) {
			$args['who'] = 'authors';
			unset( $args['capability'] );
		}

		$post_authors = get_users( $args );

		/** @var WP_User $post_author */
		foreach ( $post_authors as $post_author ) {
			$output_data[] = (object) [
				'id'   => $post_author->ID,
				'name' => $post_author->display_name,
			];
		}

		ob_start();

		if ( ! empty( $output_data ) ) :
			?>
			<table class="anwp-pg-selector-table">
				<thead>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Author', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</thead>

				<tbody>
				<?php foreach ( $output_data as $user_obj ) : ?>
					<tr data-id="<?php echo absint( $user_obj->id ); ?>" data-name="<?php echo esc_html( $user_obj->name ); ?>">
						<td>
							<button type="button" class="anwp-g-button anwp-pg-selector-action">
								<span class="dashicons dashicons-plus"></span>
							</button>
						</td>
						<td><?php echo esc_html( $user_obj->name ); ?></td>
						<td><?php echo esc_html( $user_obj->id ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>

				<tfoot>
				<tr>
					<td class="manage-column check-column"></td>
					<td class="manage-column"><?php echo esc_html__( 'Author', 'anwp-post-grid' ); ?></td>
					<td class="manage-column"><?php echo esc_html__( 'ID', 'anwp-post-grid' ); ?></td>
				</tr>
				</tfoot>
			</table>
		<?php else : ?>
			<div class="anwp-alert-warning">- <?php echo esc_html__( 'nothing found', 'anwp-post-grid' ); ?> -</div>
			<?php
		endif;

		return ob_get_clean();
	}

	/**
	 * Get selector Tags initial data.
	 *
	 * @param array $data_initial
	 *
	 * @return array
	 * @since 0.8.3
	 */
	private function get_selector_tags_initial( $data_initial ) {

		$query_args = [
			'number'                 => 50,
			'include'                => $data_initial,
			'orderby'                => 'name',
			'taxonomy'               => 'post_tag',
			'hide_empty'             => false,
			'update_term_meta_cache' => false,
		];

		$results = get_terms( $query_args );

		if ( empty( $results ) || ! is_array( $results ) ) {
			return [];
		}

		$output = [];

		foreach ( $results as $term_obj ) {
			$output[] = [
				'id'   => $term_obj->term_id,
				'name' => anwp_post_grid()->multilingual->add_language_to_name( $term_obj->name, $term_obj->term_id, 'term' ),
			];
		}

		return $output;
	}

	/**
	 * Get selector Categories initial data.
	 *
	 * @param array $data_initial
	 *
	 * @return array
	 * @since 0.8.3
	 */
	private function get_selector_categories_initial( $data_initial ) {

		$query_args = [
			'number'                 => 50,
			'include'                => $data_initial,
			'orderby'                => 'name',
			'taxonomy'               => 'category',
			'hide_empty'             => false,
			'update_term_meta_cache' => false,
		];

		$results = get_terms( $query_args );

		if ( empty( $results ) || ! is_array( $results ) ) {
			return [];
		}

		$output = [];

		foreach ( $results as $term_obj ) {
			$output[] = [
				'id'   => $term_obj->term_id,
				'name' => anwp_post_grid()->multilingual->add_language_to_name( $term_obj->name, $term_obj->term_id, 'term' ),
			];
		}

		return $output;
	}

	/**
	 * Get selector Posts initial data.
	 *
	 * @param array $data_initial
	 *
	 * @return array
	 * @since 0.8.3
	 */
	private function get_selector_posts_initial( $data_initial ) {

		$results = get_posts(
			[
				'posts_per_page' => 30,
				'include'        => $data_initial,
			]
		);

		if ( empty( $results ) || ! is_array( $results ) ) {
			return [];
		}

		$output = [];

		/** @var WP_Post $post_obj */
		foreach ( $results as $post_obj ) {
			$output[] = [
				'id'   => $post_obj->ID,
				'name' => anwp_post_grid()->multilingual->add_language_to_name( $post_obj->post_title, $post_obj->ID, 'post' ),
			];
		}

		return $output;
	}

	/**
	 * Get selector Authors initial data.
	 *
	 * @param array $data_initial
	 *
	 * @return array
	 * @since 0.8.3
	 */
	private function get_selector_authors_initial( $data_initial ) {

		$args = [
			'has_published_posts' => true,
			'orderby'             => 'display_name',
			'fields'              => [ 'ID', 'display_name' ],
			'number'              => 50,
			'capability'          => [ 'edit_posts' ],
			'include'             => $data_initial,
		];

		// Capability queries were only introduced in WP 5.9.
		if ( version_compare( $GLOBALS['wp_version'], '5.9', '<' ) ) {
			$args['who'] = 'authors';
			unset( $args['capability'] );
		}

		$results = get_users( $args );

		if ( empty( $results ) || ! is_array( $results ) ) {
			return [];
		}

		$output = [];

		/** @var WP_User $post_author */
		foreach ( $results as $post_author ) {
			$output[] = [
				'id'   => $post_author->ID,
				'name' => $post_author->display_name,
			];
		}

		return $output;
	}

	/**
	 * Load promo tab
	 *
	 * @param Widget_Base $element
	 *
	 * @since 0.1.0
	 */
	public function load_promo_tab( $element ) {

		if ( AnWP_Post_Grid::is_premium_active() ) {
			return;
		}

		$element->start_controls_section(
			'section_anwp_pro_promo_tab',
			[
				'label' => __( 'Premium Features', 'anwp-post-grid' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$element->add_control(
			'pro_tab_promo',
			[
				'type' => 'raw_html',
				'raw'  => $this->get_pro_tab_template(),
			]
		);

		$element->end_controls_section();
	}

	public function get_pro_tab_template() {

		$titles = array_merge(
			wp_list_pluck( wp_list_filter( $this->get_widgets_registry(), [ 'pro' => true ] ), 'title' ),
			wp_list_pluck( $this->get_premium_features(), 'title' )
		);

		ob_start();
		?>
		<div class="elementor-nerd-box">
			<div class="elementor-nerd-box-title" style="margin-top: 0 !important;"><?php echo esc_html__( 'Premium Features', 'anwp-post-grid' ); ?></div>
			<ul style="margin-top: 15px;">
				<?php foreach ( $titles as $title ) : ?>
					<li><?php echo esc_html( $title ); ?></li>
				<?php endforeach; ?>
			</ul>
			<a class="elementor-nerd-box-link elementor-button elementor-button-default elementor-button-go-pro" href="<?php echo esc_url( self::PREMIUM_DEMO_URL ); ?>" target="_blank">
				<?php echo esc_html__( 'Premium Demo', 'anwp-post-grid' ); ?>
			</a>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * All 19 Post Grid widgets, Premium first (Checkerboard Grid leads, Slanted and Sliced Grid next), then free.
	 * Feeds the Welcome page, the Elementor promo tiles and the "Premium Features" nerd box.
	 *
	 * Row: slug (Elementor widget name), title, desc, image (file in admin/img/welcome/),
	 * demo_url (an empty one falls back to the free or premium demo site), pro, new,
	 * promo_icon (icon classes of the locked promo tile, PRO rows only).
	 *
	 * @return array
	 * @since 1.4.0
	 */
	public function get_widgets_registry() {

		$rows = [
			[
				'slug'       => 'anwp-pg-pro-checkerboard-grid',
				'title'      => __( 'Checkerboard Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Image and text tiles that swap sides like a checkerboard, with big and small posts and 3 tile colors - zigzag on tablets, stacked on phones. Load more, pagination and the header filter.', 'anwp-post-grid' ),
				'image'      => 'checkerboard-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/checkerboard-grid/',
				'pro'        => true,
				'new'        => true,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-checkerboard-grid__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-slanted-grid',
				'title'      => __( 'Slanted Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Posts as slanted image panels with captions below or over the image - responsive columns, load more, pagination and the header filter.', 'anwp-post-grid' ),
				'image'      => 'slanted-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/slanted-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-slanted-grid__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-sliced-grid',
				'title'      => __( 'Sliced Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Dark code-style cards - on hover the featured image slides in as slices while the text scrambles. Load more, pagination and the header filter.', 'anwp-post-grid' ),
				'image'      => 'sliced-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/sliced-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-sliced-grid__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-hex-grid',
				'title'      => __( 'Hex Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Posts as interlocking hexagon tiles - responsive columns, load more, pagination and the header filter.', 'anwp-post-grid' ),
				'image'      => 'hex-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/hex-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-hex-grid__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-news-ticker',
				'title'      => __( 'News Ticker', 'anwp-post-grid' ),
				'desc'       => __( 'A breaking-news headline bar - a continuous marquee, or one post at a time sliding sideways or up.', 'anwp-post-grid' ),
				'image'      => 'news-ticker.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/news-ticker/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-news-ticker__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-card-slider',
				'title'      => __( 'Card Slider', 'anwp-post-grid' ),
				'desc'       => __( 'A card carousel with hover effects and autoplay.', 'anwp-post-grid' ),
				'image'      => 'card-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/card-slider/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-simple-slider__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-hero-slider',
				'title'      => __( 'Hero Slider', 'anwp-post-grid' ),
				'desc'       => __( 'A full-width slider with a Ken Burns effect and post navigation.', 'anwp-post-grid' ),
				'image'      => 'hero-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/hero-slider/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-simple-slider__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-mosaic-slider',
				'title'      => __( 'Mosaic Slider', 'anwp-post-grid' ),
				'desc'       => __( 'Tall cards and stacked pairs mixed into a sliding mosaic, in 3 styles.', 'anwp-post-grid' ),
				'image'      => 'mosaic-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/mosaic-slider/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-simple-slider__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-zooming-grid',
				'title'      => __( 'Scale Grid', 'anwp-post-grid' ),
				'desc'       => __( 'The post under the mouse grows and shows its excerpt - the others stay grayscale.', 'anwp-post-grid' ),
				'image'      => 'zooming-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/scale-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-news-ticker__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-simple-ratio-grid',
				'title'      => __( 'Simple Ratio Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Cards locked to the image aspect ratio you pick, with load more and pagination.', 'anwp-post-grid' ),
				'image'      => 'simple-ratio-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/simple-ratio-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-news-ticker__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-pro-parallax-grid',
				'title'      => __( 'Parallax Grid', 'anwp-post-grid' ),
				'desc'       => __( '3D tilt cards that follow the mouse, with a moving highlight and shadow.', 'anwp-post-grid' ),
				'image'      => 'parallax-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/parallax-grid/',
				'pro'        => true,
				'new'        => false,
				'promo_icon' => 'anwp-pg-pro-promotion-icon anwp-pg-pro-news-ticker__admin-icon',
			],
			[
				'slug'       => 'anwp-pg-simple-grid',
				'title'      => __( 'Simple Grid', 'anwp-post-grid' ),
				'desc'       => __( 'Image cards in a responsive grid - card styles, hover effects, load more and pagination.', 'anwp-post-grid' ),
				'image'      => 'simple-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/simple-grid/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-light-grid',
				'title'      => __( 'Light Grid', 'anwp-post-grid' ),
				'desc'       => __( 'A compact grid - a small thumbnail beside each title and its meta, with load more and pagination.', 'anwp-post-grid' ),
				'image'      => 'light-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/light-grid/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-classic-grid',
				'title'      => __( 'Classic Grid', 'anwp-post-grid' ),
				'desc'       => __( 'The classic blog card: image, title, excerpt and meta, with load more and pagination.', 'anwp-post-grid' ),
				'image'      => 'classic-grid.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/classic-grid/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-classic-blog',
				'title'      => __( 'Classic Blog', 'anwp-post-grid' ),
				'desc'       => __( 'A blog list with the image beside the excerpt, load more and pagination.', 'anwp-post-grid' ),
				'image'      => 'classic-blog.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/classic-blog/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-hero-block',
				'title'      => __( 'Hero Block', 'anwp-post-grid' ),
				'desc'       => __( 'One large featured post with smaller ones beside it - a front-page header.', 'anwp-post-grid' ),
				'image'      => 'hero-block.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/hero-block/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-simple-slider',
				'title'      => __( 'Simple Slider', 'anwp-post-grid' ),
				'desc'       => __( 'An image card carousel with autoplay, loop, arrows and dots.', 'anwp-post-grid' ),
				'image'      => 'simple-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/simple-slider/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-classic-slider',
				'title'      => __( 'Classic Slider', 'anwp-post-grid' ),
				'desc'       => __( 'Classic Grid cards as a carousel - excerpt, autoplay, slide or fade.', 'anwp-post-grid' ),
				'image'      => 'classic-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/classic-slider/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
			[
				'slug'       => 'anwp-pg-flex-slider',
				'title'      => __( 'Flex Slider', 'anwp-post-grid' ),
				'desc'       => __( 'A free-mode carousel: drag through the cards, with autoplay, arrows and dots.', 'anwp-post-grid' ),
				'image'      => 'flex-slider.webp',
				'demo_url'   => self::DEMO_URL . 'widgets/flex-slider/',
				'pro'        => false,
				'new'        => false,
				'promo_icon' => '',
			],
		];

		foreach ( $rows as &$row ) {
			if ( '' === $row['demo_url'] ) {
				$row['demo_url'] = $row['pro'] ? self::PREMIUM_DEMO_URL : self::DEMO_URL;
			}
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Premium features that aren't widgets. Feeds the Welcome page and the "Premium Features" nerd box.
	 *
	 * Row: slug, title, desc, icon (dashicon name without the "dashicons-" prefix).
	 *
	 * @return array
	 * @since 1.4.0
	 */
	public function get_premium_features() {
		return [
			[
				'slug'  => 'header-filter',
				'title' => __( 'Header Category Filter', 'anwp-post-grid' ),
				'desc'  => __( 'Category tabs above a grid - visitors filter posts without a page reload.', 'anwp-post-grid' ),
				'icon'  => 'filter',
			],
			[
				'slug'  => 'advanced-pagination',
				'title' => __( 'Advanced Pagination', 'anwp-post-grid' ),
				'desc'  => __( 'Page numbers with previous / next, ellipsis and custom labels.', 'anwp-post-grid' ),
				'icon'  => 'controls-forward',
			],
			[
				'slug'  => 'custom-taxonomy',
				'title' => __( 'Custom Taxonomy', 'anwp-post-grid' ),
				'desc'  => __( 'Filter any widget by terms from a custom taxonomy, not only categories and tags.', 'anwp-post-grid' ),
				'icon'  => 'tag',
			],
			[
				'slug'  => 'taxonomy-redirects',
				'title' => __( 'Taxonomy Redirects', 'anwp-post-grid' ),
				'desc'  => __( 'Send a category or tag archive to a page of your choice (301).', 'anwp-post-grid' ),
				'icon'  => 'randomize',
			],
			[
				'slug'  => 'widget-blocks',
				'title' => __( 'Widget Blocks', 'anwp-post-grid' ),
				'desc'  => __( 'Design a block with Elementor and show it in any sidebar or footer widget area.', 'anwp-post-grid' ),
				'icon'  => 'welcome-widgets-menus',
			],
		];
	}

	/**
	 * Locked Premium widget tiles for the Elementor panel, built from the registry.
	 *
	 * @return array
	 * @since 1.4.0
	 */
	public function get_promotion_widgets() {

		$tiles = [];

		foreach ( wp_list_filter( $this->get_widgets_registry(), [ 'pro' => true ] ) as $row ) {
			$tiles[] = [
				'name'       => $row['slug'],
				'title'      => $row['title'] . ' [anwp]', // [anwp] is the panel search keyword
				'icon'       => $row['promo_icon'] . ' anwp-pg-promo--' . $row['slug'], // admin/js/editor-promo.js finds the tile by this class
				'categories' => '[ "anwp-pg", "anwp" ]',
			];
		}

		return $tiles;
	}

	/**
	 * Promote Premium Widgets
	 *
	 * @param array $config
	 *
	 * @return array
	 * @since 0.6.2
	 */
	public function promote_premium_widgets( $config ) {

		if ( AnWP_Post_Grid::is_premium_active() ) {
			return $config;
		}

		if ( ! isset( $config['promotionWidgets'] ) || ! is_array( $config['promotionWidgets'] ) ) {
			$config['promotionWidgets'] = [];
		}

		$config['promotionWidgets'] = array_merge( $config['promotionWidgets'], $this->get_promotion_widgets() );

		return $config;
	}

	/**
	 * Texts and links of the card a locked Premium tile opens in the Elementor panel.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public function get_editor_promo_data() {

		$tiles = [];

		foreach ( wp_list_filter( $this->get_widgets_registry(), [ 'pro' => true ] ) as $row ) {
			$tiles[ $row['slug'] ] = [
				'title'    => $row['title'],
				'desc'     => $row['desc'],
				'demo_url' => $row['demo_url'],
			];
		}

		return [
			'product'     => 'AnWP Post Grid Premium',
			'demo_text'   => __( 'Live demo', 'anwp-post-grid' ),
			'button_text' => __( 'Get Premium', 'anwp-post-grid' ),
			'premium_url' => 'https://anwp.pro/anwp-post-grid-for-elementor-premium/?utm_source=plugin-admin&utm_medium=referral&utm_campaign=post-grid&utm_content=editor-tile',
			'tiles'       => $tiles,
		];
	}

	/**
	 * Load the script that opens our own card on the locked Premium tiles.
	 *
	 * @since 1.7.0
	 */
	public function enqueue_editor_promo() {

		if ( AnWP_Post_Grid::is_premium_active() ) {
			return;
		}

		wp_enqueue_script( 'anwp-pg-editor-promo', AnWP_Post_Grid::url( 'admin/js/editor-promo.js' ), [], AnWP_Post_Grid::VERSION, true );
		wp_add_inline_script( 'anwp-pg-editor-promo', 'window.anwpPgPromo = ' . wp_json_encode( $this->get_editor_promo_data() ) . ';', 'before' );
	}

	/**
	 * Init Widgets
	 * Include widgets files and register them
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 *
	 * @throws Exception
	 * @since 0.1.0
	 */
	public function init_widgets( $widgets_manager ) {

		$widgets = [
			'AnWP_Post_Grid_Element_Simple_Grid',    // @since 0.1.0
			'AnWP_Post_Grid_Element_Light_Grid',     // @since 0.1.0
			'AnWP_Post_Grid_Element_Classic_Grid',   // @since 0.1.0
			'AnWP_Post_Grid_Element_Simple_Slider',  // @since 0.6.0
			'AnWP_Post_Grid_Element_Classic_Slider', // @since 0.6.0
			'AnWP_Post_Grid_Element_Hero_Block',     // @since 0.6.1
			'AnWP_Post_Grid_Element_Classic_Blog',   // @since 0.6.2
			'AnWP_Post_Grid_Element_Flex_Slider',    // @since 0.9.0
		];

		foreach ( $widgets as $widget_class ) {
			$widgets_manager->register( new $widget_class() );
		}
	}

	/**
	 * Get All available posts show options.
	 *
	 * @return array
	 * @since 0.1.0
	 */
	public function get_posts_to_show_options() {

		$options = [
			'latest'        => __( 'Latest (published)', 'anwp-post-grid' ),
			'oldest'        => __( 'Oldest (published)', 'anwp-post-grid' ),
			'latest_mod'    => __( 'Latest (modified)', 'anwp-post-grid' ),
			'oldest_mod'    => __( 'Oldest (modified)', 'anwp-post-grid' ),
			'title_asc'     => __( 'Sorted by Title (A-Z)', 'anwp-post-grid' ),
			'title_desc'    => __( 'Sorted by Title (Z-A)', 'anwp-post-grid' ),
			'comment_count' => __( 'Most commented', 'anwp-post-grid' ),
			'custom'        => __( 'Custom', 'anwp-post-grid' ),
		];

		if ( AnWP_Post_Grid::is_pvc_active() ) {
			$options['post_views'] = esc_html__( 'Most viewed', 'anwp-post-grid' );
		}

		return $options;
	}

	/**
	 * Get All available sources.
	 *
	 * @return array
	 * @since 0.8.4
	 */
	public function get_source_options() {

		$general_options = [
			'posts'   => __( 'Posts', 'anwp-post-grid' ),
			'related' => __( 'Related', 'anwp-post-grid' ),
		];

		$cpt_options = anwp_post_grid()->settings->get_cpt_list_options();

		return array_merge( $general_options, $cpt_options );
	}

	/**
	 * Get available related order options.
	 *
	 * @return array
	 * @since 0.8.4
	 */
	public function get_related_order_options() {

		$options = [
			'latest'        => __( 'Latest', 'anwp-post-grid' ),
			'oldest'        => __( 'Oldest', 'anwp-post-grid' ),
			'comment_count' => __( 'Most commented', 'anwp-post-grid' ),
		];

		if ( AnWP_Post_Grid::is_pvc_active() ) {
			$options['post_views'] = esc_html__( 'Most viewed', 'anwp-post-grid' );
		}

		return $options;
	}

	/**
	 * Get Post Formats
	 *
	 * @return array|null
	 * @since 0.1.0
	 */
	public function get_post_format_options() {

		static $options = null;

		if ( null === $options ) {

			$options = $this->get_post_format_term();

			if ( ! empty( $options ) ) {
				$options = array_map(
					function ( $el ) {
						return ltrim( $el, 'post-format-' );
					},
					$options
				);

				$options = array_combine( $options, $options );
				$options = array_map( 'ucfirst', $options );
			}

			$options = array_merge(
				[
					'all'      => __( 'All Formats', 'anwp-post-grid' ),
					'standard' => __( 'Standard', 'anwp-post-grid' ),
				],
				$options
			);
		}

		return $options;
	}

	/**
	 * Get Post Formats Term
	 *
	 * @return array|null
	 * @since 0.1.0
	 */
	public function get_post_format_term() {

		static $options = null;

		if ( null === $options ) {

			$options = get_terms(
				[
					'taxonomy'   => 'post_format',
					'hide_empty' => false,
					'fields'     => 'slugs',
				]
			);

			if ( empty( $options ) || is_wp_error( $options ) ) {
				$options = [];
			}
		}

		return $options;
	}

	/**
	 * Get grid posts.
	 *
	 * @param $options
	 * @param $output
	 *
	 * @return array
	 */
	public function get_grid_posts( $options, $output = '' ) {

		$args = $this->get_grid_posts_args( $options, $output );

		if ( null === $args ) {
			return [];
		}

		$posts = get_posts( $args );

		if ( 'ids' === $output ) {
			// The ids query runs with numberposts -1, and WP_Query drops "offset" without a limit, so skip the offset posts here (PG-BUG-038).
			return empty( $args['offset'] ) ? $posts : array_slice( $posts, absint( $args['offset'] ) );
		}

		// SECURITY: the "Post Content" excerpt source trims raw post_content, which skips the password check
		// get_the_excerpt() does. Blank it here so every layout, theme template copy and REST route is covered.
		// get_post() hands out a fresh WP_Post per call, so the object cache and the page's own post are untouched.
		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post && post_password_required( $post ) ) {
				$post->post_content = '';
			}
		}

		$this->prime_grid_posts( $posts, (object) $options );

		return $posts;
	}

	/**
	 * Load the images and authors of all cards at once. WordPress does it only in the main loop,
	 * so each card would ask the database for its own: 2 queries per image and 2 per author.
	 *
	 * @param array  $posts
	 * @param object $options Same as in get_grid_posts(). "with_images" false = the widget shows no images.
	 *
	 * @since 1.8.0
	 */
	private function prime_grid_posts( $posts, $options ) {

		$posts = array_filter(
			$posts,
			function ( $post ) {
				return $post instanceof WP_Post;
			}
		);

		if ( $options->with_images ?? true ) {
			$image_ids = array_filter( array_map( 'get_post_thumbnail_id', $posts ) );

			if ( $image_ids ) {
				_prime_post_caches( array_unique( $image_ids ), false, true );
			}
		}

		// The args of a REST call name the layout and have "yes" for settings the widget doesn't have, so look at what the layout prints.
		// Without a layout the settings are the widget's own.
		$layout       = $options->layout ?? '';
		$show_author  = 'yes' === ( $options->show_author ?? '' ) && ( ! $layout || in_array( $layout, [ 'classic', 'd' ], true ) );
		$show_excerpt = 'classic' === $layout || ( 'yes' === ( $options->show_excerpt ?? '' ) && ( ! $layout || in_array( $layout, [ 'd', 'cb', 'sc' ], true ) ) );

		// WordPress also loads the author of a post when it has to build the excerpt itself.
		$build_excerpt = $show_excerpt && 'post_content' !== ( $options->excerpt_source ?? '' );
		$author_ids    = [];

		foreach ( $posts as $post ) {
			if ( $show_author || ( $build_excerpt && '' === $post->post_excerpt && ! post_password_required( $post ) ) ) {
				$author_ids[] = (int) $post->post_author;
			}
		}

		if ( $author_ids ) {
			cache_users( array_unique( $author_ids ) );
		}
	}

	/**
	 * Number of posts for the pagination: all that match, without the offset ones (PG-BUG-038).
	 * Asks the database for the number, not for the ID of every post.
	 *
	 * @param object|array $options Same as in get_grid_posts().
	 *
	 * @return int
	 * @since 1.8.0
	 */
	public function get_grid_posts_count( $options ) {

		$args = $this->get_grid_posts_args( $options, 'ids' );

		if ( null === $args ) {
			return 0;
		}

		// What get_posts() does with its own keys. It can't be used here: it always turns the row count off.
		$args = wp_parse_args(
			$args,
			[
				'numberposts'      => 5,
				'post_type'        => 'post',
				'suppress_filters' => true,
			]
		);

		if ( empty( $args['post_status'] ) ) {
			$args['post_status'] = 'attachment' === $args['post_type'] ? 'inherit' : 'publish';
		}

		if ( ! empty( $args['category'] ) ) {
			$args['cat'] = $args['category'];
		}

		if ( ! empty( $args['include'] ) ) {
			$args['post__in']       = wp_parse_id_list( $args['include'] );
			$args['posts_per_page'] = count( $args['post__in'] );
		} elseif ( ! empty( $args['exclude'] ) ) {
			$args['post__not_in'] = wp_parse_id_list( $args['exclude'] );
		}

		// The limit, the way WP_Query reads it: the last one that is set wins.
		$limit = (int) get_option( 'posts_per_page' );

		foreach ( [ 'numberposts', 'posts_per_page', 'showposts' ] as $limit_key ) {
			if ( ! empty( $args[ $limit_key ] ) ) {
				$limit = (int) $args[ $limit_key ];
			}
		}

		$no_limit = -1 === $limit || ! empty( $args['nopaging'] );

		$offset = absint( $args['offset'] ?? 0 );
		$query  = new WP_Query(
			array_merge(
				$args,
				[
					'fields'                 => 'ids',
					'posts_per_page'         => 1,
					'posts_per_archive_page' => 0,
					'showposts'              => 0,
					'nopaging'               => false,
					'paged'                  => 1,
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => false,
				]
			)
		);

		$total = max( 0, $query->found_posts - $offset );

		// A limit set by the filter below caps the total, as it did when the IDs were counted.
		return $no_limit ? $total : min( abs( $limit ), $total );
	}

	/**
	 * Build the get_posts() args of a widget.
	 *
	 * @param object|array $options
	 * @param string       $output 'ids' = no limit, IDs only.
	 *
	 * @return array|null Null when there is nothing to show.
	 * @since 1.8.0
	 */
	private function get_grid_posts_args( $options, $output = '' ) {

		/*
		|--------------------------------------------------------------------
		| Merge options into defaults array.
		|--------------------------------------------------------------------
		*/
		$options = (object) wp_parse_args(
			$options,
			[
				'posts_to_show'          => 'latest',
				'include_ids'            => '',
				'exclude_ids'            => '',
				'exclude_by_category'    => '',
				'exclude_by_author'      => '',
				'filter_by_category'     => '',
				'filter_by_tag'          => '',
				'filter_by_post_format'  => '',
				'filter_by_author'       => '',
				'published_in_last_days' => 0,
				'limit'                  => 3,
				'offset'                 => 0,
				'query_source'           => '',
				'related_posts'          => '',
				'related_posts_order'    => '',
			]
		);

		/*
		|--------------------------------------------------------------------
		| Init query args
		|--------------------------------------------------------------------
		*/
		$args = [
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
		];

		if ( 'related' === $options->query_source ) {

			$current_post = get_post( ! empty( $options->related_post_id ) ? $options->related_post_id : '' );

			if ( ! $current_post ) {
				return null;
			}

			// SECURITY: related_post_id is client-controlled on the public REST routes. An unpublished or non-public
			// anchor would show its terms and author through the posts it "relates" to.
			if ( ! empty( $options->related_post_id ) && ( 'publish' !== get_post_status( $current_post ) || ! is_post_type_viewable( $current_post->post_type ) ) ) {
				return null;
			}

			// Hide current post
			$args['post__not_in'] = [ $current_post->ID ];

			// Limit
			$args['numberposts'] = 'ids' === $output ? - 1 : intval( $options->limit );

			if ( absint( $options->offset ) ) {
				$args['offset'] = absint( $options->offset );
			}

			if ( 'related_category' === $options->related_posts ) {

				$categories = get_the_category( $current_post->ID );

				if ( ! empty( $categories ) && is_array( $categories ) ) {

					$category_ids = [];

					foreach ( $categories as $individual_category ) {
						$category_ids[] = $individual_category->term_id;
					}

					$args['category__in'] = $category_ids;
				} else {
					return null;
				}
			} elseif ( 'related_tag' === $options->related_posts ) {

				$tags = get_the_tags( $current_post->ID );

				if ( ! empty( $tags ) && is_array( $tags ) ) {

					$tags_ids = [];

					foreach ( $tags as $individual_tag ) {
						$tags_ids[] = $individual_tag->term_id;
					}

					$args['tag__in'] = $tags_ids;
				} else {
					return null;
				}
			} elseif ( 'related_author' === $options->related_posts ) {
				$args['author'] = $current_post->post_author;
			}

			// OrderBy
			if ( 'post_views' === $options->related_posts_order && ! AnWP_Post_Grid::is_pvc_active() ) {
				$options->related_posts_order = '';
			}

			if ( ! empty( $options->related_posts_order ) ) {

				switch ( $options->related_posts_order ) {
					case 'comment_count':
					case 'post_views':
						$args['orderby'] = $options->related_posts_order;
						break;

					case 'oldest':
						$args['order'] = 'ASC';
						break;
				}
			}
		} else {

			if ( in_array( $options->query_source, array_keys( anwp_post_grid()->settings->get_cpt_list_options() ), true ) ) {
				$args['post_type'] = $options->query_source;
			}

			if ( 'custom' === $options->posts_to_show ) {

				$args['include'] = $options->include_ids;

			} else {

				// Limit
				$args['numberposts'] = 'ids' === $output ? - 1 : intval( $options->limit );

				// OrderBy
				if ( 'post_views' === $options->posts_to_show && ! AnWP_Post_Grid::is_pvc_active() ) {
					$options->posts_to_show = '';
				}

				if ( ! empty( $options->posts_to_show ) ) {

					switch ( $options->posts_to_show ) {
						case 'comment_count':
						case 'post_views':
							$args['orderby'] = $options->posts_to_show;
							break;

						case 'oldest':
							$args['order'] = 'ASC';
							break;

						case 'oldest_mod':
							$args['order']   = 'ASC';
							$args['orderby'] = 'modified';
							break;

						case 'latest_mod':
							$args['orderby'] = 'modified';
							break;

						case 'title_asc':
							$args['order']   = 'ASC';
							$args['orderby'] = 'title';
							break;

						case 'title_desc':
							$args['orderby'] = 'title';
							break;
					}
				}

				// Category
				if ( ! empty( $options->filter_by_category ) ) {
					$args['category__in'] = wp_parse_id_list( $options->filter_by_category );
				}

				// Tag
				if ( ! empty( $options->filter_by_tag ) ) {
					$args['tag__in'] = wp_parse_id_list( $options->filter_by_tag );
				}

				// Post Formats
				if ( $options->filter_by_post_format && 'standard' !== $options->filter_by_post_format && 'all' !== $options->filter_by_post_format ) {
					$args['tax_query'] = [
						[
							'taxonomy' => 'post_format',
							'field'    => 'slug',
							'terms'    => 'post-format-' . sanitize_key( $options->filter_by_post_format ),
						],
					];
				} elseif ( 'standard' === $options->filter_by_post_format && ! empty( $this->get_post_format_term() ) ) {
					$args['tax_query'] = [
						[
							'taxonomy' => 'post_format',
							'field'    => 'slug',
							'terms'    => $this->get_post_format_term(),
							'operator' => 'NOT IN',
						],
					];
				}

				// filter_by_author
				if ( ! empty( $options->filter_by_author ) ) {
					$args['author__in'] = wp_parse_id_list( $options->filter_by_author );
				}

				// exclude_ids
				if ( ! empty( $options->exclude_ids ) ) {
					$args['exclude'] = $options->exclude_ids;
				}

				// exclude_by_category
				if ( ! empty( $options->exclude_by_category ) ) {
					$args['category__not_in'] = wp_parse_id_list( $options->exclude_by_category );
				}

				// exclude_by_author
				if ( ! empty( $options->exclude_by_author ) ) {
					$args['author__not_in'] = wp_parse_id_list( $options->exclude_by_author );
				}

				// offset
				if ( absint( $options->offset ) ) {
					$args['offset'] = absint( $options->offset );
				}

				// published_in_last_days
				if ( $options->published_in_last_days > 0 ) {
					$args['date_query'] = [ 'after' => absint( $options->published_in_last_days ) . ' days ago' ];
				}
			}
		}

		if ( 'ids' === $output ) {
			$args['fields'] = 'ids';
		}

		// The filter may return whatever get_posts() takes: a string of args too, or nothing for the defaults.
		return wp_parse_args( apply_filters( 'anwp-pg-el/public/get_grid_posts_args', $args, $options ) );
	}

	/**
	 * Return an image URI.
	 *
	 * @param string   $size The image size you want to return.
	 * @param bool     $allow_placeholder
	 * @param int|null $pre_post_id
	 *
	 * @return string         The image URI.
	 * @since 0.1.0
	 */
	public function get_post_image_uri( $size = 'full', $allow_placeholder = true, $pre_post_id = null ) {
		return $this->get_post_image( $size, $allow_placeholder, $pre_post_id )['url'];
	}

	/**
	 * Return the image of a post: its URL, width and height (0 when they aren't known).
	 *
	 * @param string   $size The image size you want to return.
	 * @param bool     $allow_placeholder
	 * @param int|null $pre_post_id
	 *
	 * @return array{url: string, width: int, height: int}
	 * @since 1.8.0
	 */
	public function get_post_image( $size = 'full', $allow_placeholder = true, $pre_post_id = null ) {

		$no_image = [
			'url'    => '',
			'width'  => 0,
			'height' => 0,
		];

		$post_id = $pre_post_id ? : get_the_ID();

		// If featured image is present, use that.
		if ( has_post_thumbnail( $post_id ) ) {
			$image = $this->get_attachment_image( get_post_thumbnail_id( $post_id ), $size );

			if ( $image ) {
				return $image;
			}
		}

		if ( in_array( get_post_type( $post_id ), array_keys( anwp_post_grid()->settings->get_cpt_list_options() ), true ) ) {
			$media_url = anwp_post_grid()->settings->get_cpt_media_url( $post_id, $size );

			if ( $media_url ) {
				return array_merge( $no_image, [ 'url' => $media_url ] );
			}
		}

		/*
		|--------------------------------------------------------------------
		| Video Post Format
		|--------------------------------------------------------------------
		*/
		// Get image for video post format
		if ( 'video' === get_post_format( $post_id ) ) {

			$video_data = array(
				'source' => get_post_meta( $post_id, '_anwp_extras_video_source', true ), // site, youtube or vimeo
				'url'    => get_post_meta( $post_id, '_anwp_extras_video_id', true ),
			);

			// Check youtube id
			if ( 'youtube' === $video_data['source'] || empty( $video_data['source'] ) ) {

				// Try to get video ID
				$video_id = $this->get_youtube_id( $video_data['url'] );

				if ( $video_id ) {
					return [
						'url'    => esc_url( sprintf( 'https://img.youtube.com/vi/%s/maxresdefault.jpg', $video_id ) ),
						'width'  => 1280,
						'height' => 720,
					];
				}
			}
		}

		/*
		|--------------------------------------------------------------------
		| Gallery Post Format
		|--------------------------------------------------------------------
		*/
		// Get image for gallery post type
		if ( 'gallery' === get_post_format( $post_id ) ) {

			$gallery_images = get_post_meta( $post_id, '_anwp_extras_gallery_images', true );

			if ( ! empty( $gallery_images ) && is_array( $gallery_images ) ) {

				reset( $gallery_images );
				$image = $this->get_attachment_image( key( $gallery_images ), $size );

				if ( $image ) {
					return $image;
				}
			}
		}

		if ( 'post' === get_post_type( $post_id ) && 'video' !== get_post_format( $post_id ) ) {
			// Check for any attached image.
			$media = get_attached_media( 'image', $post_id );

			// If an image is present, then use it.
			if ( is_array( $media ) && 0 < count( $media ) ) {
				$image = $this->get_attachment_image( current( $media )->ID, $size );

				if ( $image ) {
					return $image;
				}
			}
		}

		if ( ! $allow_placeholder ) {
			return $no_image;
		}

		// Get default image from plugin options
		$attachment_id = AnWP_Post_Grid_Settings::get_value( 'default_featured_image' );
		$image         = absint( $attachment_id ) ? $this->get_attachment_image( $attachment_id, 'full' ) : [];

		return $image ? : [
			'url'    => AnWP_Post_Grid::url( 'public/img/empty_image.jpg' ),
			'width'  => 500,
			'height' => 300,
		];
	}

	/**
	 * An image of the media library as get_post_image() returns it, or an empty array.
	 *
	 * @param int    $attachment_id
	 * @param string $size
	 *
	 * @return array
	 * @since 1.8.0
	 */
	private function get_attachment_image( $attachment_id, $size ) {
		$image = wp_get_attachment_image_src( $attachment_id, sanitize_key( $size ) );

		if ( empty( $image[0] ) ) {
			return [];
		}

		return [
			'url'    => $image[0],
			'width'  => absint( $image[1] ?? 0 ),
			'height' => absint( $image[2] ?? 0 ),
		];
	}

	/**
	 * The src, width, height and loading attributes of a card image, escaped.
	 *
	 * @param string   $size The image size you want to return.
	 * @param bool     $allow_placeholder
	 * @param int|null $post_id
	 * @param bool     $lazy False = no `loading="lazy"` where Elementor doesn't set it.
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function get_post_image_attributes( $size = 'full', $allow_placeholder = true, $post_id = null, $lazy = true ) {
		return $this->get_image_attributes( $this->get_post_image( $size, $allow_placeholder, $post_id ), $lazy );
	}

	/**
	 * The src, width, height and loading attributes of an image from get_post_image(), escaped.
	 *
	 * Elementor loads the first images of a page at once and the rest lazy, but it skips an image without a size or
	 * with a `loading` of its own. So `loading="lazy"` is printed only where Elementor will not see the image.
	 *
	 * @param array $image
	 * @param bool  $lazy False = no `loading="lazy"` where Elementor doesn't set it.
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function get_image_attributes( $image, $lazy = true ) {
		$attributes = 'src="' . esc_url( $image['url'] ) . '"';
		$has_size   = $image['width'] && $image['height'];

		if ( $has_size ) {
			$attributes .= sprintf( ' width="%d" height="%d"', $image['width'], $image['height'] );
		}

		if ( $lazy && ( ! $has_size || ! $this->is_image_loading_optimized() ) ) {
			$attributes .= ' loading="lazy"';
		}

		return $attributes;
	}

	/**
	 * Will Elementor's image loading option still go over the HTML that is being rendered now?
	 *
	 * It does for the page content, for everything between the header and the content of a classic theme, and for a
	 * block theme's template. It doesn't for a REST answer, the editor, a popup or a footer template.
	 *
	 * @return bool
	 * @since 1.8.0
	 */
	private function is_image_loading_optimized() {
		$module = \Elementor\Plugin::$instance->modules_manager->get_modules( 'image-loading-optimization' );

		// No module before Elementor 3.21, no filter with the option off.
		if ( ! $module || ! has_filter( 'wp_content_img_tag', [ $module, 'loading_optimization_image' ] ) ) {
			return false;
		}

		if ( doing_filter( 'the_content' ) ) {
			$images_priority = has_filter( 'the_content', 'wp_filter_content_tags' );

			if ( false !== $images_priority && $GLOBALS['wp_filter']['the_content']->current_priority() < $images_priority ) {
				return true;
			}
		}

		// A block theme renders its template before wp_head and filters the images of the whole result.
		if ( ! empty( $GLOBALS['_wp_current_template_content'] ) && ! did_action( 'wp_head' ) ) {
			return true;
		}

		return in_array( get_class( $module ) . '::handle_buffer_content', array_column( ob_get_status( true ), 'name' ), true );
	}

	/**
	 * Get Youtube ID from url
	 *
	 * @param $url
	 *
	 * @return string Youtube ID or empty string
	 */
	public function get_youtube_id( $url ) {

		if ( mb_strlen( $url ) <= 11 ) {
			return $url;
		}

		preg_match( "/^(?:http(?:s)?:\/\/)?(?:www\.)?(?:m\.)?(?:youtu\.be\/|youtube\.com\/(?:(?:watch)?\?(?:.*&)?v(?:i)?=|(?:embed|v|vi|user)\/))([^\?&\"'>]+)/", $url, $matches );

		return isset( $matches[1] ) ? $matches[1] : '';
	}

	/**
	 * Render category block/badge
	 *
	 * @param WP_Term $term_obj
	 * @param string  $class
	 */
	public function render_post_category_link_filled( $term_obj, $class = '' ) {

		$theme_slug = get_option( 'template' );

		// Try to get theme category color
		switch ( $theme_slug ) {
			case 'aneto':
				$category_color = get_metadata( 'term', $term_obj->term_id, '_anwp_extras_category_color', true );
				break;

			case 'colormag':
				if ( function_exists( 'colormag_category_color' ) ) {
					$category_color = colormag_category_color( $term_obj->term_id );
				}
				break;
		}

		if ( empty( $category_color ) && 'no' !== AnWP_Post_Grid_Settings::get_value( 'show_category_color' ) ) {
			$color          = get_term_meta( $term_obj->term_id, '_anwp_pg_category_color', true );
			$category_color = empty( $color ) ? '#1565C0' : "#{$color}";
		} else {
			$category_color = empty( $category_color ) ? '#1565C0' : $category_color;
		}

		$style_value = 'background-color: ' . $category_color;

		if ( 'no' !== AnWP_Post_Grid_Settings::get_value( 'show_category_color' ) && get_term_meta( $term_obj->term_id, '_anwp_pg_category_text_color', true ) ) {
			$text_color   = get_term_meta( $term_obj->term_id, '_anwp_pg_category_text_color', true );
			$style_value .= ';color: #' . $text_color;
		}

		echo '<div class="anwp-pg-category__wrapper-filled px-2 d-flex align-items-center ' . esc_attr( $class ) . ' anwp-pg-category-parent-' . esc_attr( $term_obj->parent ) . '" style="' . esc_attr( $style_value ) . '">';
		echo '<span>' . esc_html( $term_obj->name ) . '</span>';
		echo '</div>';
	}

	/**
	 * Render category block/badge
	 *
	 * @param WP_Term $term_obj
	 * @param string  $class
	 */
	public function render_post_category_link( $term_obj, $class = '' ) {

		$theme_slug = get_option( 'template' );

		// Try to get theme category color
		switch ( $theme_slug ) {
			case 'aneto':
				$category_color = get_metadata( 'term', $term_obj->term_id, '_anwp_extras_category_color', true );
				break;

			case 'colormag':
				if ( function_exists( 'colormag_category_color' ) ) {
					$category_color = colormag_category_color( $term_obj->term_id );
				}
				break;
		}

		if ( empty( $category_color ) && 'no' !== AnWP_Post_Grid_Settings::get_value( 'show_category_color' ) ) {
			$color          = get_term_meta( $term_obj->term_id, '_anwp_pg_category_color', true );
			$category_color = empty( $color ) ? '#1565C0' : "#{$color}";
		} else {
			$category_color = empty( $category_color ) ? '#1565C0' : $category_color;
		}

		$category_color = empty( $category_color ) ? '#1565C0' : $category_color;
		$style_value    = 'color: ' . $category_color;

		if ( 'no' !== AnWP_Post_Grid_Settings::get_value( 'show_category_color' ) && get_term_meta( $term_obj->term_id, '_anwp_pg_category_text_color', true ) ) {
			$text_color  = get_term_meta( $term_obj->term_id, '_anwp_pg_category_text_color', true );
			$style_value = ';color: #' . $text_color;
		}

		echo '<div class="anwp-pg-category__wrapper d-flex align-items-center ' . esc_attr( $class ) . ' anwp-pg-category-parent-' . esc_attr( $term_obj->parent ) . '" style="' . esc_attr( $style_value ) . '">';
		echo esc_html( $term_obj->name );
		echo '</div>';
	}

	/**
	 * Render post date
	 *
	 * @param int $post_id
	 *
	 * @return string
	 * @since 0.1.0
	 */
	public function get_post_date( $post_id ) {

		$time_string = '<time class="anwp-pg-published anwp-pg-updated" datetime="%1$s">%2$s</time>';

		if ( get_the_time( 'U', $post_id ) !== get_the_modified_time( 'U', $post_id ) ) {
			// The label is inside the second <time>, so it is hidden together with it.
			$time_string = '<time class="anwp-pg-published" datetime="%1$s">%2$s</time><time class="anwp-pg-updated" datetime="%3$s"><span class="screen-reader-text"> %5$s </span>%4$s</time>';
		}

		$time_string = sprintf(
			$time_string,
			esc_attr( get_the_date( DATE_W3C, $post_id ) ),
			esc_html( get_the_date( '', $post_id ) ),
			esc_attr( get_the_modified_date( DATE_W3C, $post_id ) ),
			esc_html( get_the_modified_date( '', $post_id ) ),
			esc_html_x( 'Updated on', 'post date', 'anwp-post-grid' )
		);

		// Wrap the time string in a link, and preface it with 'Posted on'.
		return '<span class="screen-reader-text">' . esc_html_x( 'Posted on', 'post date', 'anwp-post-grid' ) . ' </span>' . $time_string;
	}

	/**
	 * The number of comments with a hidden "comments" for screen readers, escaped.
	 *
	 * @param int $post_id
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function get_post_comments( $post_id ) {
		$comments = intval( get_comments_number( $post_id ) );

		return $comments . '<span class="screen-reader-text"> ' . esc_html( _n( 'comment', 'comments', $comments, 'anwp-post-grid' ) ) . '</span>';
	}

	/**
	 * The number of views (Post Views Counter) with a hidden "views" for screen readers, escaped.
	 *
	 * @param int $post_id
	 *
	 * @return string
	 * @since 1.8.0
	 */
	public function get_post_views( $post_id ) {
		$views = intval( pvc_get_post_views( $post_id ) );

		return $views . '<span class="screen-reader-text"> ' . esc_html( _n( 'view', 'views', $views, 'anwp-post-grid' ) ) . '</span>';
	}

	/**
	 * Get teaser grid classes
	 *
	 * Columns come from the `--anwp-pg-cols` variable that the grid_cols `selectors` set on the
	 * posts wrapper, at Elementor's breakpoints (PG-BUG-016), so no column classes are returned.
	 * Kept for theme template overrides that still call it.
	 *
	 * @param object $data
	 * @param int    $default_desktop
	 * @param int    $default_tablet
	 * @param int    $default_mobile
	 *
	 * @return string
	 * @since 0.1.0
	 */
	public function get_teaser_grid_classes( $data, $default_desktop = 3, $default_tablet = 2, $default_mobile = 1 ) {
		return '';
	}

	/**
	 * Get "load more" data
	 *
	 * @param $data
	 * @param $template
	 *
	 * @return string
	 * @since 0.5.2
	 */
	public function get_serialized_load_more_data( $data, $template = '' ) {

		if ( isset( $data->grid_posts ) ) {
			unset( $data->grid_posts );
		}

		$default_data = [
			'posts_to_show'          => 'latest',
			'include_ids'            => '',
			'exclude_ids'            => '',
			'exclude_by_category'    => '',
			'filter_by_category'     => '',
			'filter_by_tag'          => '',
			'filter_by_post_format'  => '',
			'filter_by_author'       => '',
			'published_in_last_days' => 0,
			'limit'                  => 3,
			'offset'                 => 0,
			'grid_cols'              => 3,
			'grid_cols_tablet'       => 2,
			'grid_cols_mobile'       => 1,
			'grid_thumbnail_size'    => 'large',
			'show_category'          => 'yes',
			'category_limit'         => 1,
			'show_date'              => 'yes',
			'show_author'            => 'yes',
			'show_comments'          => 'yes',
			'card_height'            => '180',
			'show_excerpt'           => 'yes',
			'excerpt_num_words'      => '',
			'excerpt_source'         => '',
			'excerpt_html'           => '',
			'layout'                 => '',
			'show_read_more'         => '',
			'read_more_label'        => '',
			'read_more_class'        => '',
			'post_image_width'       => '1_3',
			'show_post_icon'         => 'yes',
			'query_source'           => '',
			'related_posts'          => '',
			'related_posts_order'    => '',
			'card_height_mobile'     => '',
			'card_height_tablet'     => '',
			'filter_by_c_tax'        => '',
			'labels_by_c_tax'        => '',
		];

		// Signed with the rest: the header filter's term is checked against this list (AnWP_Post_Grid_REST::sanitize_post_query_args()).
		$default_data['header_filter_categories'] = '';

		$options = wp_parse_args( $data, $default_data );

		$output = array_intersect_key( $options, $default_data );

		if ( 'related' === $output['query_source'] ) {
			$output['related_post_id'] = get_post()->ID;
		}

		// Replace null with empty string
		$output = array_map(
			function ( $e ) {
				return is_null( $e ) ? '' : $e;
			},
			$output
		);

		// SECURITY: lets the public REST routes tell a widget-rendered blob from a hand-made one.
		$output['sig'] = anwp_post_grid()->rest->sign_post_query_args( $output );

		return wp_json_encode( $output );
	}

	/**
	 * Load Query section
	 *
	 * @param Widget_Base $element
	 *
	 * @since 0.8.3
	 */
	public function load_query_section( $element ) {

		$element_name = $element->get_name();

		/*
		|--------------------------------------------------------------------
		| Prepare widget dependent options
		|--------------------------------------------------------------------
		*/
		switch ( $element_name ) {
			case 'anwp-pg-classic-slider':
			case 'anwp-pg-simple-slider':
			case 'anwp-pg-flex-slider':
				$default_posts_limits = 6;
				break;

			case 'anwp-pg-pro-card-slider':
			case 'anwp-pg-pro-hero-slider':
				$default_posts_limits = 5;
				break;

			case 'anwp-pg-pro-mosaic-slider':
				$default_posts_limits = 12;
				break;

			case 'anwp-pg-pro-news-ticker':
				$default_posts_limits = 10;
				break;

			case 'anwp-pg-pro-zooming-grid':
				$default_posts_limits = 4;
				break;

			default:
				$default_posts_limits = 3;
		}

		/*
		|--------------------------------------------------------------------
		| Query Section
		|--------------------------------------------------------------------
		*/
		$element->start_controls_section(
			'section_anwp_grid_options',
			[
				'label' => __( 'Query', 'anwp-post-grid' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$element->add_control(
			'query_source',
			[
				'label'       => __( 'Source', 'anwp-post-grid' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'posts',
				'options'     => anwp_post_grid()->elements->get_source_options(),
				'label_block' => true,
			]
		);

		$element->add_control(
			'posts_to_show',
			[
				'label'       => __( 'Posts to Show', 'anwp-post-grid' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'latest',
				'options'     => anwp_post_grid()->elements->get_posts_to_show_options(),
				'label_block' => true,
				'condition'   => [
					'query_source!' => 'related',
				],
			]
		);

		$element->add_control(
			'hr',
			[
				'type'          => Controls_Manager::DIVIDER,
				'query_source!' => 'related',
			]
		);

		$element->add_control(
			'include_ids',
			[
				'label'       => __( 'Selected Posts', 'anwp-post-grid' ),
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated Post IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'label_block' => true,
				'context'     => 'posts',
				'condition'   => [
					'posts_to_show' => 'custom',
					'query_source!' => 'related',
				],
			]
		);

		$element->add_control(
			'filter_by_category',
			[
				'label'       => __( 'Filter by Category', 'anwp-post-grid' ),
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated Category IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'label_block' => true,
				'context'     => 'categories',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'filter_by_tag',
			[
				'label'       => __( 'Filter by Tag', 'anwp-post-grid' ),
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated Tag IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'label_block' => true,
				'context'     => 'tags',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'filter_by_post_format',
			[
				'label'       => __( 'Filter by Post Format', 'anwp-post-grid' ),
				'type'        => Controls_Manager::SELECT,
				'multiple'    => true,
				'label_block' => true,
				'default'     => 'all',
				'options'     => anwp_post_grid()->elements->get_post_format_options(),
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source'   => 'posts',
				],
			]
		);

		$element->add_control(
			'filter_by_author',
			[
				'label'       => __( 'Filter by Author', 'anwp-post-grid' ),
				'label_block' => true,
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated User IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'context'     => 'authors',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'hr2',
			[
				'type'      => Controls_Manager::DIVIDER,
				'condition' => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		/*
		|--------------------------------------------------------------------
		| Hide Limit Section in Hero Block
		|--------------------------------------------------------------------
		*/
		if ( ! in_array( $element_name, [ 'anwp-pg-hero-block' ], true ) ) {
			$element->add_control(
				'limit',
				[
					'label'       => __( 'Posts Limit', 'anwp-post-grid' ),
					'label_block' => false,
					'description' => __( 'Set post limit. Use "-1" to show all.', 'anwp-post-grid' ),
					'type'        => Controls_Manager::NUMBER,
					'min'         => - 1,
					'step'        => 1,
					'default'     => $default_posts_limits,
					'condition'   => [
						'posts_to_show!' => 'custom',
					],
				]
			);

			$element->add_control(
				'hr3',
				[
					'type'      => Controls_Manager::DIVIDER,
					'condition' => [
						'posts_to_show!' => 'custom',
					],
				]
			);
		}

		/*
		|--------------------------------------------------------------------
		| Hero Block - Fallback
		|--------------------------------------------------------------------
		*/
		if ( 'anwp-pg-hero-block' === $element_name ) {
			$element->add_control(
				'hero_fallback_notice',
				[
					'label'     => '',
					'type'      => Controls_Manager::RAW_HTML,
					'raw'       => __( 'Set fallback of what to show if relevant results are less than 5.', 'anwp-post-grid' ),
					'condition' => [
						'posts_to_show!' => 'custom',
						'query_source!'  => 'related',
					],
				]
			);

			$element->add_control(
				'hero_fallback_option',
				[
					'label'       => __( 'Fallback Options', 'anwp-post-grid' ),
					'type'        => Controls_Manager::SELECT,
					'options'     => [
						'hide'          => __( 'hide widget', 'anwp-post-grid' ),
						'latest'        => __( 'Latest', 'anwp-post-grid' ),
						'oldest'        => __( 'Oldest', 'anwp-post-grid' ),
						'comment_count' => __( 'Most commented', 'anwp-post-grid' ),
					],
					'default'     => 'hide',
					'condition'   => [
						'posts_to_show!' => 'custom',
						'query_source!'  => 'related',
					],
					'label_block' => true,
				]
			);

			$element->add_control(
				'hr3_hero',
				[
					'type'      => Controls_Manager::DIVIDER,
					'condition' => [
						'posts_to_show!' => 'custom',
						'query_source!'  => 'related',
					],
				]
			);
		}

		$element->add_control(
			'exclude_ids',
			[
				'label'       => __( 'Exclude Posts', 'anwp-post-grid' ),
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated Post IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'label_block' => true,
				'context'     => 'posts',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source'   => 'posts',
				],
			]
		);

		$element->add_control(
			'exclude_by_category',
			[
				'label'       => __( 'Exclude by Category', 'anwp-post-grid' ),
				'label_block' => true,
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated Category IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'context'     => 'categories',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'exclude_by_author',
			[
				'label'       => __( 'Exclude by Author', 'anwp-post-grid' ),
				'label_block' => true,
				'type'        => 'anwp-id-selector',
				'description' => __( 'Comma-separated User IDs. Click on magnifying glass to open search panel.', 'anwp-post-grid' ),
				'context'     => 'authors',
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'hr4',
			[
				'type'      => Controls_Manager::DIVIDER,
				'condition' => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'offset',
			[
				'label'       => __( 'Posts Offset', 'anwp-post-grid' ),
				'description' => __( 'number of post to pass over', 'anwp-post-grid' ),
				'label_block' => false,
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 1,
				'default'     => 0,
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'hr5',
			[
				'type'      => Controls_Manager::DIVIDER,
				'condition' => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'published_in_last_days',
			[
				'label'       => __( 'Published in Last days', 'anwp-post-grid' ),
				'label_block' => false,
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => 0,
				'condition'   => [
					'posts_to_show!' => 'custom',
					'query_source!'  => 'related',
				],
			]
		);

		$element->add_control(
			'related_posts',
			[
				'label'       => __( 'Show Related posts', 'anwp-post-grid' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => [
					'related_category' => __( 'with the same category', 'anwp-post-grid' ),
					'related_tag'      => __( 'with the same tag', 'anwp-post-grid' ),
					'related_author'   => __( 'from the same author', 'anwp-post-grid' ),
				],
				'default'     => 'related_category',
				'condition'   => [
					'query_source' => 'related',
				],
				'label_block' => true,
			]
		);

		$element->add_control(
			'related_posts_order',
			[
				'label'     => __( 'Related posts order', 'anwp-post-grid' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => anwp_post_grid()->elements->get_related_order_options(),
				'default'   => 'latest',
				'condition' => [
					'query_source' => 'related',
				],
			]
		);

		$element->end_controls_section();
	}

	/**
	 * Load Header section
	 *
	 * @param Widget_Base $element
	 *
	 * @since 0.8.3
	 */
	public function load_header_section( $element ) {

		/*
		|--------------------------------------------------------------------
		| Header
		|--------------------------------------------------------------------
		*/
		$element->start_controls_section(
			'section_anwp_grid_header',
			[
				'label' => __( 'Widget Header', 'anwp-post-grid' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$element->add_control(
			'grid_widget_title',
			[
				'label'       => __( 'Title', 'anwp-post-grid' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Enter your title', 'anwp-post-grid' ),
			]
		);

		$element->add_control(
			'header_style',
			[
				'label'        => __( 'Header Style', 'anwp-post-grid' ),
				'type'         => Controls_Manager::SELECT,
				'options'      => [
					'a' => __( 'Style A', 'anwp-post-grid' ),
					'b' => __( 'Style B', 'anwp-post-grid' ),
					'c' => __( 'Style C', 'anwp-post-grid' ),
					'd' => __( 'Style D', 'anwp-post-grid' ),
					'e' => __( 'Style E', 'anwp-post-grid' ),
					'f' => __( 'Style F', 'anwp-post-grid' ),
					'g' => __( 'Style G', 'anwp-post-grid' ),
				],
				'default'      => 'b',
				'prefix_class' => 'anwp-pg-widget-header-style--',
			]
		);

		$element->add_control(
			'header_size',
			[
				'label'   => __( 'Header Text HTML Tag', 'anwp-post-grid' ),
				'type'    => Controls_Manager::SELECT,
				'options' => [
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				],
				'default' => 'h3',
			]
		);

		$element->add_control(
			'title_color',
			[
				'label'     => __( 'Header Text Color', 'anwp-post-grid' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .anwp-pg-widget-header__title' => 'color: {{VALUE}};',
				],
			]
		);

		$element->add_control(
			'header_icon',
			[
				'label' => __( 'Header Icon', 'anwp-post-grid' ),
				'type'  => Controls_Manager::ICONS,
			]
		);

		$element->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .anwp-pg-widget-header__title',
				'global'   => [
					'default' => Global_Typography::TYPOGRAPHY_PRIMARY,
				],
			]
		);

		$element->add_control(
			'secondary_color',
			[
				'label'     => __( 'Secondary Color', 'anwp-post-grid' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#61CE70',
				'selectors' => [
					'{{WRAPPER}} .anwp-pg-widget-header__secondary-line'                       => 'background-color: {{VALUE}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--b .anwp-pg-widget-header__title' => 'background-color: {{VALUE}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--c .anwp-pg-widget-header__title' => 'background-color: {{VALUE}};',
				],
			]
		);

		$element->add_control(
			'header_margin_bottom',
			[
				'label'      => __( 'Bottom Margin', 'anwp-post-grid' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range'      => [
					'px' => [
						'min'  => 0,
						'max'  => 50,
						'step' => 1,
					],
				],
				'default'    => [
					'unit' => 'px',
					'size' => 15,
				],
				'selectors'  => [
					'{{WRAPPER}} .anwp-pg-widget-header' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$element->add_control(
			'secondary_line_size',
			[
				'label'      => __( 'Secondary Line Size', 'anwp-post-grid' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px' ],
				'range'      => [
					'px' => [
						'min'  => 0,
						'max'  => 50,
						'step' => 1,
					],
				],
				'default'    => [
					'unit' => 'px',
					'size' => 2,
				],
				'selectors'  => [
					'{{WRAPPER}}.anwp-pg-widget-header-style--b .anwp-pg-widget-header__secondary-line' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--c .anwp-pg-widget-header__secondary-line' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--d .anwp-pg-widget-header__secondary-line' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--e .anwp-pg-widget-header__secondary-line' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--f .anwp-pg-widget-header__secondary-line' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--g .anwp-pg-widget-header__secondary-line' => 'width: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}}.anwp-pg-widget-header-style--g .anwp-pg-widget-header__title'          => 'margin-left: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$element->end_controls_section();

	}

	/**
	 * Add the "Dim Other Cards on Hover" control to a core grid (Simple, Light, Classic Grid, Classic Blog).
	 *
	 * Call it inside an open controls section. The value reaches the markup as a `prefix_class` on the
	 * widget element (`anwp-pg-dim-{effect}`); None prints no class, so saved pages render unchanged.
	 * CSS: scss/public/blocks/_display-options.scss.
	 *
	 * @param Widget_Base $element
	 *
	 * @since 1.5.0
	 */
	public function add_dim_on_hover_control( $element ) {

		$element->add_control(
			'dim_on_hover_divider',
			[
				'type' => Controls_Manager::DIVIDER,
			]
		);

		$element->add_control(
			'dim_on_hover',
			[
				'label'        => __( 'Dim Other Cards on Hover', 'anwp-post-grid' ),
				'description'  => __( 'Hovering a card, or reaching it with the keyboard, fades the other cards. Touch screens are not affected.', 'anwp-post-grid' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '',
				'options'      => [
					''          => __( 'None', 'anwp-post-grid' ),
					'grayscale' => __( 'Grayscale', 'anwp-post-grid' ),
					'opacity'   => __( 'Opacity', 'anwp-post-grid' ),
					'blur'      => __( 'Blur', 'anwp-post-grid' ),
				],
				'prefix_class' => 'anwp-pg-dim-',
			]
		);
	}

	/**
	 * Add the "Card Entrance Animation" control to a core grid (Simple, Light, Classic Grid, Classic Blog).
	 *
	 * Call it inside an open controls section. The value reaches the markup as a `prefix_class` on the
	 * widget element (`anwp-pg-entrance-{preset}`); None prints no class, so saved pages render unchanged.
	 * JS: `initEntrance()` in public/js/plugin.js. CSS: scss/public/blocks/_display-options.scss.
	 *
	 * @param Widget_Base $element
	 *
	 * @since 1.5.0
	 */
	public function add_entrance_control( $element ) {

		$element->add_control(
			'card_entrance',
			[
				'label'        => __( 'Card Entrance Animation', 'anwp-post-grid' ),
				'description'  => __( 'Cards animate in as they scroll into view, and so does each new batch from Load More or pagination. Cards already on screen when the page opens show at once. Visitors who turn off motion in their system settings see no animation. Plays on the published page, not in the editor preview.', 'anwp-post-grid' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => '',
				'options'      => [
					''        => __( 'None', 'anwp-post-grid' ),
					'fade-up' => __( 'Fade Up', 'anwp-post-grid' ),
					'fade'    => __( 'Fade', 'anwp-post-grid' ),
					'scale'   => __( 'Scale', 'anwp-post-grid' ),
				],
				'prefix_class' => 'anwp-pg-entrance-',
			]
		);
	}

	/**
	 * Get Post card height
	 *
	 * The height comes from --anwp-pg-card-h, which the card_height `selectors` set per
	 * Elementor device. Kept (with its arguments) for template overrides that call it.
	 *
	 * @param object $args
	 *
	 * @return string
	 * @since 0.8.3
	 */
	public function get_post_card_height( $args, $default_size = 180 ) {
		return 'anwp-pg-card-height';
	}

	/**
	 * Get slider responsive values (data-pg-responsive).
	 *
	 * slides_to_show / slides_to_scroll for desktop and every active Elementor device.
	 * Render mode keeps one control per responsive setting, so an unsaved device value is
	 * missing from the settings: it gets the control's `{device}_default` (tablet / mobile).
	 * Devices without a value are left out and inherit in JS, as in Elementor.
	 *
	 * @param Widget_Base $widget Slider widget.
	 * @param object      $data   Widget settings.
	 *
	 * @return array
	 * @since 1.4.0
	 */
	public function get_slider_responsive( $widget, $data ) {
		$output  = [];
		$devices = array_keys( Plugin::$instance->breakpoints->get_active_breakpoints() );

		foreach ( [ 'slides_to_show', 'slides_to_scroll' ] as $name ) {
			$control         = $widget->get_controls( $name );
			$output[ $name ] = absint( isset( $data->{$name} ) ? $data->{$name} : $control['default'] );

			foreach ( $devices as $device ) {
				$key   = $name . '_' . $device;
				$value = '';

				if ( isset( $data->{$key} ) ) {
					$value = $data->{$key};
				} elseif ( isset( $control[ $device . '_default' ] ) ) {
					$value = $control[ $device . '_default' ];
				}

				if ( '' !== $value ) {
					$output[ $key ] = absint( $value );
				}
			}
		}

		return $output;
	}

	/**
	 * Get Post categories
	 *
	 * @param int $post_id
	 *
	 * @return array
	 * @since 0.8.5
	 */
	public function get_post_categories( $post_id, $data = [] ) {

		if ( ! empty( $data->labels_by_c_tax ) ) {

			// SECURITY: labels_by_c_tax is client-controlled on the public REST routes. Allow what the control offers: public taxonomies.
			$c_taxonomy = is_string( $data->labels_by_c_tax ) ? get_taxonomy( $data->labels_by_c_tax ) : false;

			if ( ! $c_taxonomy || ! $c_taxonomy->public ) {
				return [];
			}

			return apply_filters( 'anwp-pg-el/public/replace_category_label_by_c_tax', $post_id, $data->labels_by_c_tax );
		}

		$output = get_the_category( $post_id );

		if ( empty( $output ) ) {
			return [];
		}

		/*
		|--------------------------------------------------------------------
		| Order
		|--------------------------------------------------------------------
		*/
		$category_order = AnWP_Post_Grid_Settings::get_value( 'category_ordering' );

		if ( ! empty( $category_order ) ) {

			$output = array_map(
				function ( $arr ) {
					$arr->anwp_pg_parent = absint( $arr->parent ) ? 1 : 0;

					return $arr;
				},
				$output
			);

			if ( 'parent_children' === $category_order ) {
				$output = wp_list_sort( $output, [ 'anwp_pg_parent' => 'ASC' ] );

			} elseif ( 'children_parent' === $category_order ) {
				$output = wp_list_sort( $output, [ 'anwp_pg_parent' => 'DESC' ] );
			}
		}

		return $output;
	}
}

