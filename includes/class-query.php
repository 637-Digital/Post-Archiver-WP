<?php
/**
 * Front-end query exclusion and 404 for archived posts.
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Post_Archive_Query
 */
class Post_Archive_Query {

	/**
	 * Hook registrations.
	 */
	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'exclude_from_queries' ) );
		add_action( 'template_redirect', array( __CLASS__, 'block_singular_view' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'exclude_from_wp_sitemaps' ), 10, 2 );

		// Yoast SEO.
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( __CLASS__, 'yoast_exclude_ids' ) );

		// Rank Math.
		add_filter( 'rank_math/sitemap/entry', array( __CLASS__, 'rank_math_skip_archived' ), 10, 3 );
	}

	/**
	 * Remove archived from front-end queries (main + Avada secondary WP_Query).
	 *
	 * @param WP_Query $query Query.
	 */
	public static function exclude_from_queries( $query ) {
		// Leave normal wp-admin list tables alone (they set status explicitly, including Archived).
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		// Allow explicit requests for archived only (admin tools / intentional lookups).
		$status = $query->get( 'post_status' );
		if ( self::query_explicitly_allows_archived( $status ) ) {
			return;
		}

		// Editors using the REST API may list posts; do not rewrite their chosen statuses.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' ) ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		if ( ! self::query_targets_posts( $post_type ) ) {
			return;
		}

		// Default publish / empty status already omits archived (publicly_queryable false).
		if ( empty( $status ) || 'publish' === $status ) {
			return;
		}

		// "any" already respects exclude_from_search; archived is registered with that flag.
		if ( 'any' === $status ) {
			return;
		}

		if ( is_array( $status ) ) {
			$filtered = array_values(
				array_filter(
					$status,
					static function ( $item ) {
						return POST_ARCHIVE_STATUS !== $item;
					}
				)
			);
			if ( $filtered !== $status ) {
				$query->set( 'post_status', $filtered ? $filtered : 'publish' );
			}
		}
	}

	/**
	 * Whether post_status already intentionally includes archived.
	 *
	 * @param string|array $status Status value(s).
	 * @return bool
	 */
	private static function query_explicitly_allows_archived( $status ) {
		if ( POST_ARCHIVE_STATUS === $status ) {
			return true;
		}

		if ( is_array( $status ) && in_array( POST_ARCHIVE_STATUS, $status, true ) && count( $status ) === 1 ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether this query is for posts (or mixed types including post).
	 *
	 * @param string|array $post_type Post type(s).
	 * @return bool
	 */
	private static function query_targets_posts( $post_type ) {
		if ( empty( $post_type ) || 'post' === $post_type || 'any' === $post_type ) {
			return true;
		}

		if ( is_array( $post_type ) && in_array( 'post', $post_type, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Force 404 for singular archived posts on the front end.
	 */
	public static function block_singular_view() {
		if ( is_admin() || ! is_singular( 'post' ) ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( POST_ARCHIVE_STATUS !== $post->post_status ) {
			return;
		}

		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Exclude archived from core sitemaps.
	 *
	 * @param array  $args      Query args.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function exclude_from_wp_sitemaps( $args, $post_type ) {
		if ( 'post' !== $post_type ) {
			return $args;
		}

		if ( empty( $args['post_status'] ) ) {
			$args['post_status'] = array( 'publish' );
		}

		if ( is_array( $args['post_status'] ) ) {
			$args['post_status'] = array_values(
				array_filter(
					$args['post_status'],
					static function ( $item ) {
						return POST_ARCHIVE_STATUS !== $item;
					}
				)
			);
		} elseif ( POST_ARCHIVE_STATUS === $args['post_status'] ) {
			$args['post_status'] = 'publish';
		}

		return $args;
	}

	/**
	 * Collect archived post IDs for Yoast exclusion.
	 *
	 * @param array $excluded Existing excluded IDs.
	 * @return array
	 */
	public static function yoast_exclude_ids( $excluded ) {
		$ids = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => POST_ARCHIVE_STATUS,
				'fields'                 => 'ids',
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $ids ) ) {
			return $excluded;
		}

		return array_values( array_unique( array_merge( (array) $excluded, $ids ) ) );
	}

	/**
	 * Skip archived posts in Rank Math sitemap entries.
	 *
	 * @param array|false $url  URL data.
	 * @param string      $type Entry type.
	 * @param mixed       $object Object.
	 * @return array|false
	 */
	public static function rank_math_skip_archived( $url, $type, $object ) {
		if ( 'post' !== $type || ! $object instanceof WP_Post ) {
			return $url;
		}

		if ( POST_ARCHIVE_STATUS === $object->post_status ) {
			return false;
		}

		return $url;
	}
}
