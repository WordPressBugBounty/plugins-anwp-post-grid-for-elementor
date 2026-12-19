<?php
/**
 * AnWP Post Grid :: mention of our free translation plugin on the plugin's own admin screens.
 *
 * A card on the Welcome page and one line on the Settings page. One dismissal removes both.
 *
 * @since   1.6.1
 * @package AnWP_Post_Grid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AnWP Multilingual mention.
 *
 * @since 1.6.1
 */
class AnWP_Post_Grid_Multilingual_Mention {

	/**
	 * Plugin slug on WordPress.org (also its folder name).
	 */
	const PLUGIN_SLUG = 'anwp-multilingual-translation';

	/**
	 * Option set once the mention is dismissed.
	 */
	const DISMISSED_OPTION = 'anwp_pg_multilingual_dismissed';

	/**
	 * Name of the dismiss query arg, and its nonce action.
	 */
	const DISMISS_ACTION = 'anwp_pg_multilingual_dismiss';

	/**
	 * Constructor.
	 *
	 * @since 1.6.1
	 */
	public function __construct() {
		add_action( 'admin_init', [ $this, 'dismiss' ] );
		add_action( 'anwp-pg-el/welcome/after_quick_start', [ $this, 'render_card' ] );
		add_action( 'anwp-pg-el/settings/before_config', [ $this, 'render_line' ] );
	}

	/**
	 * Show the mention?
	 *
	 * Not when it was dismissed, when the site already has AnWP Multilingual or another translation plugin,
	 * or when its WordPress is too old to run AnWP Multilingual.
	 *
	 * @return bool
	 * @since 1.6.1
	 */
	public function is_visible() {
		return ! get_option( self::DISMISSED_OPTION ) && is_wp_version_compatible( '6.5' ) && ! $this->has_translation_plugin();
	}

	/**
	 * Is AnWP Multilingual installed (active or not), or another translation plugin active?
	 *
	 * @return bool
	 * @since 1.6.1
	 */
	private function has_translation_plugin() {

		if ( function_exists( 'polyglotter' ) || is_dir( WP_PLUGIN_DIR . '/' . self::PLUGIN_SLUG ) ) {
			return true;
		}

		// WPML, Polylang, TranslatePress, Weglot.
		foreach ( [ 'ICL_SITEPRESS_VERSION', 'POLYLANG_VERSION', 'TRP_PLUGIN_VERSION', 'WEGLOT_VERSION' ] as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Welcome page card.
	 *
	 * @since 1.6.1
	 */
	public function render_card() {

		if ( ! $this->is_visible() ) {
			return;
		}

		$posts = [
			'en' => [ 'A weekend in the mountains', 'December 12, 2026' ],
			'de' => [ 'Ein Wochenende in den Bergen', '12. Dezember 2026' ],
		];
		?>
		<div class="pg-welcome__card pg-ml">
			<div class="pg-ml__main">
				<?php $this->render_icon( 48 ); ?>
				<div>
					<h2><?php echo esc_html__( 'Translate your Elementor site, free', 'anwp-post-grid' ); ?></h2>
					<p><?php echo esc_html__( 'AnWP Multilingual is our free translation plugin. It translates your posts and Elementor pages with AI, and your post grids show visitors the posts in their language.', 'anwp-post-grid' ); ?></p>
					<div class="pg-ml__actions">
						<?php $this->render_plugin_link( 'button' ); ?>
						<a class="pg-ml__more" href="https://anwp.pro/multilingual/?utm_source=plugin-admin&utm_medium=referral&utm_campaign=multilingual&utm_content=post-grid-welcome" target="_blank" rel="noopener">
							<?php echo esc_html__( 'How it works', 'anwp-post-grid' ); ?>
							<span class="dashicons dashicons-external" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php echo esc_html__( '(opens in a new tab)', 'anwp-post-grid' ); ?></span>
						</a>
					</div>
				</div>
			</div>
			<div class="pg-ml__demo" aria-hidden="true">
				<?php foreach ( $posts as $lang => $post ) : ?>
					<div class="pg-ml__post">
						<div class="pg-ml__image">
							<svg viewBox="0 0 180 64" preserveAspectRatio="xMidYMid slice" focusable="false"><circle cx="146" cy="18" r="8" fill="#fff"/><path d="M0 64 46 26l28 22 30-30 76 46z" fill="#b9cad6"/><path d="M0 64l34-18 40 18z" fill="#93abbb"/></svg>
							<span class="pg-ml__lang"><?php echo esc_html( strtoupper( $lang ) ); ?></span>
						</div>
						<div class="pg-ml__title" lang="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( $post[0] ); ?><span><?php echo esc_html( $post[1] ); ?></span></div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php $this->render_dismiss_link(); ?>
		</div>
		<?php
	}

	/**
	 * Settings page line.
	 *
	 * @since 1.6.1
	 */
	public function render_line() {

		if ( ! $this->is_visible() ) {
			return;
		}
		?>
		<div class="pg-ml-line">
			<?php $this->render_icon( 28 ); ?>
			<p>
				<strong><?php echo esc_html__( 'Translate your Elementor site, free.', 'anwp-post-grid' ); ?></strong>
				<?php echo esc_html__( 'With AnWP Multilingual, your post grids show visitors the posts in their language.', 'anwp-post-grid' ); ?>
			</p>
			<?php
			$this->render_plugin_link( 'pg-ml-line__link' );
			$this->render_dismiss_link();
			?>
		</div>
		<?php
	}

	/**
	 * Dismiss the mention (nonce-checked link).
	 *
	 * @since 1.6.1
	 */
	public function dismiss() {

		if ( ! isset( $_GET[ self::DISMISS_ACTION ] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		check_admin_referer( self::DISMISS_ACTION );

		update_option( self::DISMISSED_OPTION, 1, false );

		wp_safe_redirect( remove_query_arg( [ self::DISMISS_ACTION, '_wpnonce' ] ) );
		exit;
	}

	/**
	 * Plugin icon.
	 *
	 * @param int $size Width and height, px.
	 *
	 * @since 1.6.1
	 */
	private function render_icon( $size ) {
		printf( '<img class="pg-ml__icon" src="%1$s" width="%2$d" height="%2$d" alt="">', esc_url( AnWP_Post_Grid::url( 'admin/img/anwp-multilingual.svg' ) ), absint( $size ) );
	}

	/**
	 * "View Plugin": WordPress's own plugin window, or the WordPress.org page for a user who can't install plugins.
	 *
	 * @param string $css_class Link class.
	 *
	 * @since 1.6.1
	 */
	private function render_plugin_link( $css_class ) {

		if ( ! current_user_can( 'install_plugins' ) ) {
			printf(
				'<a class="%1$s" href="%2$s" target="_blank" rel="noopener">%3$s<span class="screen-reader-text"> %4$s</span></a>',
				esc_attr( $css_class ),
				esc_url( 'https://wordpress.org/plugins/' . self::PLUGIN_SLUG . '/' ),
				esc_html__( 'View Plugin', 'anwp-post-grid' ),
				esc_html__( '(opens in a new tab)', 'anwp-post-grid' )
			);

			return;
		}

		add_thickbox();
		wp_enqueue_script( 'plugin-install' );

		printf(
			'<a class="%1$s thickbox open-plugin-details-modal" href="%2$s" data-title="AnWP Multilingual Translation">%3$s</a>',
			esc_attr( $css_class ),
			esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::PLUGIN_SLUG . '&TB_iframe=true&width=772&height=600' ) ),
			esc_html__( 'View Plugin', 'anwp-post-grid' )
		);
	}

	/**
	 * Dismiss link.
	 *
	 * @since 1.6.1
	 */
	private function render_dismiss_link() {
		printf(
			'<a class="pg-ml__dismiss" href="%1$s"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><span class="screen-reader-text">%2$s</span></a>',
			esc_url( wp_nonce_url( add_query_arg( self::DISMISS_ACTION, '1' ), self::DISMISS_ACTION ) ),
			esc_html__( 'Dismiss', 'anwp-post-grid' )
		);
	}
}
