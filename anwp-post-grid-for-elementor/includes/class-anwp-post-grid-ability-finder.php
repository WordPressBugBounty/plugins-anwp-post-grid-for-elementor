<?php
/**
 * AnWP Post Grid - find IDs by name or address for AI agents.
 *
 * The abilities and the widget settings take IDs, a user says "the Recipes category" or gives the address of a page.
 * An agent without a shell or another WordPress tool has no other way from one to the other.
 *
 * @package AnWP_Post_Grid
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * AnWP Post Grid - Ability Finder class.
 *
 * @since 1.7.0
 */
class AnWP_Post_Grid_Ability_Finder {

	/**
	 * What can be found. All but "pages" are the values of "ids_of" in the settings of a widget.
	 */
	const TYPES = [ 'pages', 'categories', 'tags', 'authors', 'posts' ];

	/**
	 * Most items in one answer.
	 */
	const LIMIT = 20;

	/**
	 * Posts are read in batches: the ones the user can't edit are left out after the query.
	 */
	const BATCH = 100;

	/**
	 * Most batches for one search.
	 */
	const MAX_BATCHES = 10;

	/**
	 * Can the current user edit this page with Elementor?
	 *
	 * @var callable
	 */
	private $can_edit;

	/**
	 * Did the last search stop before the end?
	 *
	 * @var bool
	 */
	private $is_incomplete = false;

	/**
	 * Constructor.
	 *
	 * @param callable $can_edit Gets a post ID, returns bool.
	 *
	 * @since 1.7.0
	 */
	public function __construct( $can_edit ) {
		$this->can_edit = $can_edit;
	}

	/**
	 * Find items. An exact slug comes first, then the names that contain the text.
	 *
	 * @param string $type   One of TYPES.
	 * @param string $search Part of a name, a slug or an address. Empty: the latest pages and posts, the biggest categories.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	public function find( $type, $search ) {

		$search     = trim( $search );
		$address    = $this->get_address( $search );
		$is_address = '' !== $address;
		$search     = $is_address ? $address : $search;

		if ( $is_address && ! $this->is_our_host( (string) wp_parse_url( $address, PHP_URL_HOST ) ) ) {
			return $this->answer( [], 'This address is on another site.' );
		}

		switch ( $type ) {
			case 'categories':
				$items = $this->find_terms( 'category', $search, $is_address );
				break;

			case 'tags':
				$items = $this->find_terms( 'post_tag', $search, $is_address );
				break;

			case 'authors':
				$items = $this->find_authors( $search, $is_address );
				break;

			default:
				$items = $this->find_posts( 'pages' === $type, $search, $is_address );
		}

		if ( ! $items && $this->is_incomplete ) {
			return $this->answer( [], 'Nothing found among the latest ' . self::BATCH * self::MAX_BATCHES . ' pages, there are more. Search for a longer part of the name, or use the address.' );
		}

		if ( ! $items ) {
			return $this->answer( [], $is_address ? 'There is nothing of this type at this address, or the user can\'t use it. Search for the name.' : 'Nothing found. Search for one word of the name, or look in another "type".' );
		}

		return $this->answer( array_slice( $items, 0, self::LIMIT ), count( $items ) > self::LIMIT || $this->is_incomplete ? 'There are more. Search for a longer part of the name.' : '' );
	}

	/**
	 * Answer of the ability.
	 *
	 * @param array  $items Items.
	 * @param string $note  Note, empty when there is nothing to say.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function answer( $items, $note ) {
		return [ 'items' => $items ] + ( $note ? [ 'note' => $note ] : [] );
	}

	/**
	 * Full address, when the text is one. Users write it in many ways: "https://site.com/food/", "site.com/food", "/food/".
	 *
	 * @param string $search Text.
	 *
	 * @return string Empty when it is a name.
	 * @since 1.7.0
	 */
	private function get_address( $search ) {

		if ( preg_match( '#^https?://#i', $search ) ) {
			return $search;
		}

		if ( 0 === strpos( $search, '//' ) ) {
			return 'https:' . $search;
		}

		// A path starts at the domain, also when WordPress is in a folder.
		if ( 0 === strpos( $search, '/' ) ) {
			return preg_replace( '#^(https?://[^/]+).*$#i', '$1', home_url() ) . $search;
		}

		return $this->is_our_host( preg_replace( '#[/?\#:].*$#s', '', $search ) ) ? 'https://' . $search : '';
	}

	/**
	 * Is this the host of the site, with or without "www."?
	 *
	 * @param string $host Host.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_our_host( $host ) {

		$clean = static function ( $name ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $name ) );
		};

		return '' !== $host && in_array( $clean( $host ), [ $clean( wp_parse_url( home_url(), PHP_URL_HOST ) ), $clean( wp_parse_url( site_url(), PHP_URL_HOST ) ) ], true );
	}

	/**
	 * Pages a widget can be added to, or posts a widget can show.
	 *
	 * @param bool   $pages      Pages?
	 * @param string $search     Text.
	 * @param bool   $is_address Is the text an address?
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function find_posts( $pages, $search, $is_address ) {

		$args = [
			'post_type'              => $pages ? get_post_types_by_support( 'elementor' ) : array_merge( [ 'post' ], array_keys( anwp_post_grid()->settings->get_cpt_list_options() ) ),
			'post_status'            => $pages ? 'any' : 'publish',
			'posts_per_page'         => self::BATCH,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			// The elements of a page can take a megabyte, so the meta is read only for the pages that are listed.
			'update_post_meta_cache' => false,
		];

		// WordPress reads an empty list as "post".
		if ( ! $args['post_type'] ) {
			return [];
		}

		if ( $is_address ) {
			$id      = $this->get_id_by_address( $search );
			$queries = $id ? [ [ 'post__in' => [ $id ] ] ] : [];
		} elseif ( '' === $search ) {
			$queries = [
				[
					'orderby' => [
						'modified' => 'DESC',
						'ID'       => 'DESC',
					],
				],
			];
		} else {
			$slug    = sanitize_title( $search );
			$queries = [
				[
					's'              => $search,
					'search_columns' => [ 'post_title' ],
					'orderby'        => 'relevance',
				],
			];

			if ( '' !== $slug ) {
				array_unshift( $queries, [ 'post_name__in' => [ $slug ] ] );
			}
		}

		$items = [];

		foreach ( $queries as $query ) {
			for ( $batch = 1; $batch <= self::MAX_BATCHES; $batch++ ) {
				$posts = get_posts( $query + [ 'paged' => $batch ] + $args );

				foreach ( $posts as $post ) {
					if ( isset( $items[ $post->ID ] ) || ( $pages && ! $this->is_page( $post->ID ) ) ) {
						continue;
					}

					$items[ $post->ID ] = $this->describe_post( $post, $pages );

					// One more than the answer holds: there are more.
					if ( count( $items ) > self::LIMIT ) {
						return array_values( $items );
					}
				}

				if ( count( $posts ) < self::BATCH ) {
					continue 2;
				}
			}

			$this->is_incomplete = true;
		}

		return array_values( $items );
	}

	/**
	 * One post of the answer.
	 *
	 * @param WP_Post $post  Post.
	 * @param bool    $pages Is it a page to edit?
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function describe_post( $post, $pages ) {
		return [
			'id'        => $post->ID,
			'title'     => $this->clean_name( $post->post_title ),
			'post_type' => $post->post_type,
			'status'    => $post->post_status,
			'url'       => (string) get_permalink( $post ),
		] + ( $pages ? [ 'built_with_elementor' => 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) ] : [] );
	}

	/**
	 * Name as a person reads it: WordPress stores "Food & Drink" as "Food &amp; Drink".
	 *
	 * @param string $name Name.
	 *
	 * @return string
	 * @since 1.7.0
	 */
	private function clean_name( $name ) {
		return AnWP_Post_Grid_Ability_Controls::strip_text( wp_specialchars_decode( $name, ENT_QUOTES ) );
	}

	/**
	 * Can a widget be added here? The Kit (site settings of Elementor) is stored as a template too, but it has no content.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 * @since 1.7.0
	 */
	private function is_page( $post_id ) {
		return call_user_func( $this->can_edit, $post_id ) && 'kit' !== get_post_meta( $post_id, '_elementor_template_type', true );
	}

	/**
	 * Post ID by the address of the page itself or of its editor.
	 *
	 * @param string $address Address on this site.
	 *
	 * @return int
	 * @since 1.7.0
	 */
	private function get_id_by_address( $address ) {

		$query = $this->get_query( $address );

		if ( false !== strpos( (string) wp_parse_url( $address, PHP_URL_PATH ), '/wp-admin/post.php' ) ) {
			return absint( $query['post'] ?? 0 );
		}

		// url_to_postid() knows these, and takes any other query for the address without it, often the home page.
		if ( ! array_intersect_key( $query, array_flip( [ 'p', 'page_id', 'attachment_id' ] ) ) ) {
			foreach ( get_post_types( [], 'objects' ) as $post_type ) {
				if ( $post_type->query_var && isset( $query[ $post_type->query_var ] ) ) {
					$post = get_page_by_path( $query[ $post_type->query_var ], OBJECT, $post_type->name );

					return $post ? $post->ID : 0;
				}
			}

			$archives = array_merge( [ 'cat', 'author', 'author_name', 's', 'post_type', 'm', 'year', 'name', 'pagename' ], array_filter( wp_list_pluck( get_taxonomies( [], 'objects' ), 'query_var' ) ) );

			if ( array_intersect_key( $query, array_flip( array_values( $archives ) ) ) ) {
				return 0;
			}
		}

		return url_to_postid( $address );
	}

	/**
	 * Query of an address, only simple values.
	 *
	 * @param string $address Address.
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function get_query( $address ) {

		wp_parse_str( (string) wp_parse_url( $address, PHP_URL_QUERY ), $query );

		return array_filter( $query, 'is_string' );
	}

	/**
	 * Slug at the end of an address.
	 *
	 * @param string $address Address.
	 *
	 * @return string Empty for the home page.
	 * @since 1.7.0
	 */
	private function get_slug_by_address( $address ) {

		$path = untrailingslashit( (string) wp_parse_url( $address, PHP_URL_PATH ) );

		return untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) === $path ? '' : sanitize_title( basename( $path ) );
	}

	/**
	 * What a category, tag or author address points to. Without pretty permalinks, and in wp-admin, it is in the query.
	 *
	 * @param string $address   Address.
	 * @param array  $id_keys   Query keys with an ID.
	 * @param array  $slug_keys Query keys with a slug.
	 *
	 * @return array ID and slug, one of them empty.
	 * @since 1.7.0
	 */
	private function read_address( $address, $id_keys, $slug_keys ) {

		$query = $this->get_query( $address );

		foreach ( $id_keys as $key ) {
			if ( isset( $query[ $key ] ) ) {
				return [ absint( $query[ $key ] ), '' ];
			}
		}

		foreach ( $slug_keys as $key ) {
			if ( isset( $query[ $key ] ) ) {
				return [ 0, sanitize_title( basename( $query[ $key ] ) ) ];
			}
		}

		return [ 0, $this->get_slug_by_address( $address ) ];
	}

	/**
	 * Categories or tags.
	 *
	 * @param string $taxonomy   Taxonomy.
	 * @param string $search     Text.
	 * @param bool   $is_address Is the text an address?
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function find_terms( $taxonomy, $search, $is_address ) {

		$args = [
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'number'                 => self::LIMIT + 1,
			'orderby'                => 'count',
			'order'                  => 'DESC',
			'update_term_meta_cache' => false,
		];

		$is_tag = 'post_tag' === $taxonomy;

		if ( $is_address ) {
			// The editor of a term in another taxonomy.
			if ( ( $this->get_query( $search )['taxonomy'] ?? $taxonomy ) !== $taxonomy ) {
				return [];
			}

			list( $id, $slug ) = $this->read_address( $search, $is_tag ? [ 'tag_ID', 'tag_id' ] : [ 'tag_ID', 'cat' ], $is_tag ? [ 'tag' ] : [ 'category_name' ] );

			$terms = $id ? get_terms( [ 'include' => [ $id ] ] + $args ) : ( '' === $slug ? [] : get_terms( [ 'slug' => $slug ] + $args ) );
		} else {
			$slug  = sanitize_title( $search );
			$terms = array_merge(
				'' === $slug ? [] : get_terms( [ 'slug' => $slug ] + $args ),
				// As WordPress stores it.
				get_terms( [ 'search' => _wp_specialchars( $search ) ] + $args )
			);
		}

		$items = [];

		foreach ( $terms as $term ) {
			$parent = $term->parent ? get_term( $term->parent, $taxonomy ) : null;

			$items[ $term->term_id ] = [
				'id'    => $term->term_id,
				'name'  => $this->clean_name( $term->name ),
				'slug'  => $term->slug,
				'posts' => $term->count,
			] + ( $parent instanceof WP_Term ? [ 'parent' => $this->clean_name( $parent->name ) ] : [] );
		}

		return array_values( $items );
	}

	/**
	 * Authors: only users with published posts, whose names are public. The search never looks at logins or emails.
	 *
	 * @param string $search     Text.
	 * @param bool   $is_address Is the text an address?
	 *
	 * @return array
	 * @since 1.7.0
	 */
	private function find_authors( $search, $is_address ) {

		$args = [
			'has_published_posts' => get_post_types( [ 'public' => true ] ),
			'orderby'             => 'display_name',
			'number'              => self::LIMIT + 1,
			'fields'              => [ 'ID', 'display_name' ],
		];

		if ( $is_address ) {
			list( $id, $slug ) = $this->read_address( $search, [ 'user_id', 'author' ], [ 'author_name' ] );

			if ( ! $id && '' === $slug ) {
				return [];
			}

			$args += $id ? [ 'include' => [ $id ] ] : [ 'nicename__in' => [ $slug ] ];
		} elseif ( '' !== $search ) {
			$args['search']         = '*' . _wp_specialchars( $search ) . '*';
			$args['search_columns'] = [ 'display_name' ];
		}

		$items = [];

		foreach ( get_users( $args ) as $user ) {
			$items[] = [
				'id'   => (int) $user->ID,
				'name' => $this->clean_name( $user->display_name ),
			];
		}

		return $items;
	}
}
