<?php
/**
 * Admin notices and list-table helpers.
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Post_Archive_Admin_UI
 */
class Post_Archive_Admin_UI {

	/**
	 * Hook registrations.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render_notices' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'display_post_states' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_styles' ) );
	}

	/**
	 * Show Archived state label in the posts list when viewing "All".
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Post.
	 * @return array
	 */
	public static function display_post_states( $states, $post ) {
		if ( 'post' !== $post->post_type ) {
			return $states;
		}

		if ( POST_ARCHIVE_STATUS === $post->post_status ) {
			// Avoid duplicating when already filtered to Archived.
			$status = isset( $_REQUEST['post_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['post_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( POST_ARCHIVE_STATUS !== $status ) {
				$states['archived'] = _x( 'Archived', 'post state', 'post-archive' );
			}
		}

		return $states;
	}

	/**
	 * Light styling for the archive metabox button spacing.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_admin_styles( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			return;
		}

		$css = '#post_archive_box .button { margin-top: 4px; }';
		wp_add_inline_style( 'wp-admin', $css );
	}

	/**
	 * Admin success / warning notices after archive actions.
	 */
	public static function render_notices() {
		if ( empty( $_GET['post_archive_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$notice  = sanitize_key( wp_unslash( $_GET['post_archive_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = '';
		if ( ! empty( $_GET['post_archive_message'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$message = sanitize_text_field( rawurldecode( wp_unslash( $_GET['post_archive_message'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$count = isset( $_GET['post_archive_count'] ) ? absint( $_GET['post_archive_count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slugs = isset( $_GET['post_archive_slugs'] ) ? absint( $_GET['post_archive_slugs'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$class = 'notice-success';
		$text  = '';

		switch ( $notice ) {
			case 'archived':
				$text = __( 'Post sent to Archive. Its URL slug was freed with an _old suffix.', 'post-archive' );
				break;

			case 'restored':
				$text = __( 'Post restored to Draft and the original slug was reclaimed.', 'post-archive' );
				break;

			case 'restored_slug_kept':
				$class = 'notice-warning';
				$text  = $message
					? $message
					: __( 'Post restored to Draft, but the original slug could not be reclaimed.', 'post-archive' );
				break;

			case 'bulk_archived':
				$text = sprintf(
					/* translators: %d: number of posts */
					_n( '%d post sent to Archive.', '%d posts sent to Archive.', $count, 'post-archive' ),
					$count
				);
				break;

			case 'bulk_restored':
				$text = sprintf(
					/* translators: %d: number of posts */
					_n( '%d post restored to Draft.', '%d posts restored to Draft.', $count, 'post-archive' ),
					$count
				);
				if ( $slugs > 0 ) {
					$class = 'notice-warning';
					$text .= ' ' . sprintf(
						/* translators: %d: number of posts */
						_n(
							'%d post kept its archived slug because the original was in use.',
							'%d posts kept their archived slugs because the originals were in use.',
							$slugs,
							'post-archive'
						),
						$slugs
					);
				}
				break;

			case 'archive_error':
			case 'restore_error':
				$class = 'notice-error';
				$text  = $message
					? $message
					: __( 'Something went wrong while updating the post archive state.', 'post-archive' );
				break;

			default:
				return;
		}

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $text )
		);
	}
}
