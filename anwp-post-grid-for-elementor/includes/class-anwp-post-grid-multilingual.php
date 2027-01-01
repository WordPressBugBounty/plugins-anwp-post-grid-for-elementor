<?php
/**
 * AnWP Post Grid :: AnWP Multilingual support.
 *
 * AnWP Multilingual narrows post lists to the page's language by itself. Two things it can't know:
 * - a REST call (load more, pagination, header filter) has no language in its address (PG-BUG-039);
 * - the category, tag and post IDs saved in a widget are the ones picked in the original language (PG-BUG-040).
 *
 * Without AnWP Multilingual nothing here changes a query.
 *
 * @since   1.6.1
 * @package AnWP_Post_Grid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AnWP Multilingual support.
 *
 * @since 1.6.1
 */
class AnWP_Post_Grid_Multilingual {

	/**
	 * Constructor.
	 *
	 * @since 1.6.1
	 */
	public function __construct() {
		$this->hooks();
	}

	/**
	 * Initiate our hooks.
	 *
	 * @since 1.6.1
	 */
	public function hooks() {

		// Priority 20: after Premium adds its custom taxonomy terms (10).
		add_filter( 'anwp-pg-el/public/get_grid_posts_args', [ $this, 'translate_query_args' ], 20 );
		add_filter( 'anwp-pg-el/public/header_filter_term_id', [ $this, 'translate_term_id' ] );

		add_filter( 'polyglotter/rest_language_from_referer', [ $this, 'use_referer_language' ], 10, 2 );
		add_filter( 'polyglotter/segmenter/elementor_rules', [ $this, 'mark_widgets_without_text' ] );
	}

	/**
	 * Language of the current request.
	 *
	 * @return string Language slug. Empty without AnWP Multilingual, and on a site with one language.
	 * @since 1.6.1
	 */
	public function get_language() {
		return function_exists( 'polyglotter_current_language' ) ? (string) polyglotter_current_language() : '';
	}

	/**
	 * Make the IDs saved in a widget work in the page's language.
	 *
	 * Filters get the translated IDs next to the saved ones: a post translated before its category stays in the
	 * original category, also after that category is translated. AnWP Multilingual keeps the list in one language.
	 * Hand-picked posts are swapped, as that list is not narrowed.
	 *
	 * @param array $args WP_Query args.
	 *
	 * @return array
	 * @since 1.6.1
	 */
	public function translate_query_args( $args ) {

		if ( ! is_array( $args ) || '' === $this->get_language() ) {
			return $args;
		}

		if ( ! empty( $args['include'] ) ) {
			$args['include'] = $this->translate_ids( $args['include'], 'post' );
		}

		foreach ( [
			'category__in'     => 'term',
			'tag__in'          => 'term',
			'category__not_in' => 'term',
			'exclude'          => 'post',
		] as $key => $type ) {
			if ( ! empty( $args[ $key ] ) ) {
				$args[ $key ] = $this->add_translated_ids( $args[ $key ], $type );
			}
		}

		if ( ! empty( $args['tax_query'] ) && is_array( $args['tax_query'] ) ) {
			$args['tax_query'] = $this->translate_tax_query( $args['tax_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		return $args;
	}

	/**
	 * Translation of a term in the page's language.
	 *
	 * @param int $term_id Term ID.
	 *
	 * @return int The same ID when there is no translation.
	 * @since 1.6.1
	 */
	public function translate_term_id( $term_id ) {
		return '' === $this->get_language() ? $term_id : $this->translate_id( absint( $term_id ), 'term' );
	}

	/**
	 * Name of a post or term for the editor's pickers, with its language: "Yoga (DE)".
	 * A picker lists every language, so the same name can appear twice.
	 *
	 * @param string $name Post title or term name.
	 * @param int    $id   Post or term ID.
	 * @param string $type 'post' or 'term'.
	 *
	 * @return string The plain name without AnWP Multilingual, on a site with one language, and for content shared by all languages.
	 * @since 1.8.0
	 */
	public function add_language_to_name( $name, $id, $type ) {

		if ( ! function_exists( 'polyglotter_languages' ) || count( polyglotter_languages( false ) ) < 2 ) {
			return $name;
		}

		// get_language() is an internal AnWP Multilingual method: if it changes, show the plain name.
		try {
			$language = polyglotter()->relations->get_language( absint( $id ), $type );
		} catch ( Throwable $e ) {
			return $name;
		}

		// A language slug (Polyglotter_Languages::SLUG_PATTERN), not the "every language" mark.
		return is_string( $language ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $language ) ? $name . ' (' . strtoupper( $language ) . ')' : $name;
	}

	/**
	 * Let a public posts call without `lang` answer in the language of its page (Referer).
	 *
	 * Our own JS sends `lang`, which wins. This covers an older Premium script or a cached one.
	 *
	 * @param bool            $from_referer Whether the Referer is used.
	 * @param WP_REST_Request $request      Request object.
	 *
	 * @return bool
	 * @since 1.6.1
	 */
	public function use_referer_language( $from_referer, $request ) {
		return $request instanceof WP_REST_Request && str_starts_with( $request->get_route(), '/' . AnWP_Post_Grid_REST::REST_NAMESPACE . '/posts/' ) ? true : $from_referer;
	}

	/**
	 * Hero Block has no text of its own. Say so, or a translation run reports it as a widget it can't read.
	 * The texts of the other widgets are listed in wpml-config.xml.
	 *
	 * @param array $rules Setting paths by widget type.
	 *
	 * @return array
	 * @since 1.6.1
	 */
	public function mark_widgets_without_text( $rules ) {
		return is_array( $rules ) ? $rules + [ 'anwp-pg-hero-block' => [] ] : $rules;
	}

	/**
	 * Translate the term IDs of a tax query. Clauses by slug (post formats) stay as they are.
	 *
	 * @param array $tax_query Tax query, nested groups included.
	 *
	 * @return array
	 * @since 1.6.1
	 */
	private function translate_tax_query( $tax_query ) {

		foreach ( $tax_query as $key => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}

			if ( ! isset( $clause['taxonomy'] ) ) {
				$tax_query[ $key ] = $this->translate_tax_query( $clause );
			} elseif ( 'term_id' === ( $clause['field'] ?? 'term_id' ) && ! empty( $clause['terms'] ) ) {
				// AND asks for a post in every term, so there the translation replaces the original.
				$tax_query[ $key ]['terms'] = 'AND' === strtoupper( $clause['operator'] ?? 'IN' ) ? $this->translate_ids( $clause['terms'], 'term' ) : $this->add_translated_ids( $clause['terms'], 'term' );
			}
		}

		return $tax_query;
	}

	/**
	 * A list of IDs followed by their translations.
	 *
	 * @param array|string $ids  IDs.
	 * @param string       $type 'post' or 'term'.
	 *
	 * @return int[]
	 * @since 1.6.1
	 */
	private function add_translated_ids( $ids, $type ) {
		$ids = wp_parse_id_list( $ids );

		return array_values( array_unique( array_merge( $ids, $this->translate_ids( $ids, $type ) ) ) );
	}

	/**
	 * Translate a list of IDs, order kept.
	 *
	 * @param array|string $ids  IDs.
	 * @param string       $type 'post' or 'term'.
	 *
	 * @return int[]
	 * @since 1.6.1
	 */
	private function translate_ids( $ids, $type ) {

		$translated = [];

		foreach ( wp_parse_id_list( $ids ) as $id ) {
			$translated[] = $this->translate_id( $id, $type );
		}

		return array_values( array_unique( $translated ) );
	}

	/**
	 * Translation of one post or term in the page's language.
	 *
	 * @param int    $id   Post or term ID.
	 * @param string $type 'post' or 'term'.
	 *
	 * @return int The same ID when there is no translation, or the translated post isn't published.
	 * @since 1.6.1
	 */
	private function translate_id( $id, $type ) {

		// get_translations() is an internal AnWP Multilingual method: if it changes, keep the saved ID instead of breaking the page.
		try {
			$translations = polyglotter()->relations->get_translations( $id, $type );
		} catch ( Throwable $e ) {
			return $id;
		}

		$translated_id = is_array( $translations ) ? absint( $translations[ $this->get_language() ] ?? 0 ) : 0;

		if ( ! $translated_id || ( 'post' === $type && 'publish' !== get_post_status( $translated_id ) ) ) {
			return $id;
		}

		return $translated_id;
	}
}
