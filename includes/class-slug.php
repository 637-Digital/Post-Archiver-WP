<?php
/**
 * Slug vacation and restore helpers.
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Post_Archive_Slug
 */
class Post_Archive_Slug {

	/**
	 * Hook registrations (none required beyond static helpers).
	 */
	public static function init() {
		// Intentionally empty — used as a service class.
	}

	/**
	 * Whether a slug is already used by another post of the same type.
	 *
	 * @param string $slug          Candidate post_name.
	 * @param int    $exclude_id    Post ID to exclude.
	 * @param string $post_type     Post type.
	 * @return bool
	 */
	public static function slug_is_taken( $slug, $exclude_id, $post_type = 'post' ) {
		global $wpdb;

		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID != %d LIMIT 1",
				$slug,
				$post_type,
				(int) $exclude_id
			)
		);

		return $existing_id > 0;
	}

	/**
	 * Build an archived slug from the original, with collision fallback.
	 *
	 * @param string $original_slug Original post_name.
	 * @param int    $post_id       Post ID.
	 * @param string $post_type     Post type.
	 * @return string
	 */
	public static function build_archived_slug( $original_slug, $post_id, $post_type = 'post' ) {
		$candidate = $original_slug . '_old';

		if ( self::slug_is_taken( $candidate, $post_id, $post_type ) ) {
			$candidate = $original_slug . '_old-' . (int) $post_id;
		}

		return $candidate;
	}

	/**
	 * Apply archived slug and store the original.
	 *
	 * @param int $post_id Post ID.
	 * @return string|WP_Error New slug or error.
	 */
	public static function vacate_slug( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'post_archive_invalid', __( 'Only blog posts can be archived.', 'post-archive' ) );
		}

		$original = $post->post_name;

		if ( '' === $original ) {
			$original = sanitize_title( $post->post_title );
		}

		// Preserve the first original if re-archiving somehow.
		$stored = get_post_meta( $post_id, POST_ARCHIVE_META_ORIGINAL_SLUG, true );
		if ( ! $stored ) {
			update_post_meta( $post_id, POST_ARCHIVE_META_ORIGINAL_SLUG, $original );
		} else {
			$original = $stored;
		}

		$new_slug = self::build_archived_slug( $original, $post_id, $post->post_type );

		$result = wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $new_slug,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $new_slug;
	}

	/**
	 * Attempt to restore the original slug.
	 *
	 * @param int $post_id Post ID.
	 * @return array{restored:bool,slug:string,message?:string}
	 */
	public static function restore_original_slug( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return array(
				'restored' => false,
				'slug'     => '',
				'message'  => __( 'Post not found.', 'post-archive' ),
			);
		}

		$original = get_post_meta( $post_id, POST_ARCHIVE_META_ORIGINAL_SLUG, true );

		if ( ! $original ) {
			return array(
				'restored' => false,
				'slug'     => $post->post_name,
				'message'  => __( 'No original slug was stored for this post.', 'post-archive' ),
			);
		}

		if ( self::slug_is_taken( $original, $post_id, $post->post_type ) ) {
			return array(
				'restored' => false,
				'slug'     => $post->post_name,
				'message'  => sprintf(
					/* translators: %s: original URL slug */
					__( 'Original slug “%s” is already in use. The archived slug was kept — rename in the editor if needed.', 'post-archive' ),
					$original
				),
			);
		}

		$result = wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => $original,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return array(
				'restored' => false,
				'slug'     => $post->post_name,
				'message'  => $result->get_error_message(),
			);
		}

		delete_post_meta( $post_id, POST_ARCHIVE_META_ORIGINAL_SLUG );

		return array(
			'restored' => true,
			'slug'     => $original,
		);
	}
}
