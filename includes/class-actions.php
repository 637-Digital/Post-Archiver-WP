<?php
/**
 * Archive / restore actions (row, bulk, edit screen).
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Post_Archive_Actions
 */
class Post_Archive_Actions {

	/**
	 * Hook registrations.
	 */
	public static function init() {
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_post_archive_send', array( __CLASS__, 'handle_send_action' ) );
		add_action( 'admin_action_post_archive_restore', array( __CLASS__, 'handle_restore_action' ) );

		add_filter( 'bulk_actions-edit-post', array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-post', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );

		add_action( 'add_meta_boxes', array( __CLASS__, 'register_metabox' ) );
		add_action( 'admin_post_post_archive_metabox', array( __CLASS__, 'handle_metabox_submit' ) );

		add_filter( 'removable_query_args', array( __CLASS__, 'removable_query_args' ) );
	}

	/**
	 * Whether the current user can archive/restore this post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function current_user_can_manage( $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Archive a post: vacate slug + set status.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function archive_post( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'post_archive_invalid', __( 'Only blog posts can be archived.', 'post-archive' ) );
		}

		if ( POST_ARCHIVE_STATUS === $post->post_status ) {
			return true;
		}

		if ( 'trash' === $post->post_status ) {
			return new WP_Error( 'post_archive_trash', __( 'Trashed posts cannot be archived. Restore from Trash first.', 'post-archive' ) );
		}

		$slug_result = Post_Archive_Slug::vacate_slug( $post_id );
		if ( is_wp_error( $slug_result ) ) {
			return $slug_result;
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => POST_ARCHIVE_STATUS,
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/**
		 * Fires after a post is archived.
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'post_archive_archived', $post_id );

		return true;
	}

	/**
	 * Restore an archived post to draft and try reclaiming the slug.
	 *
	 * @param int $post_id Post ID.
	 * @return array{success:bool,slug_restored:bool,message?:string}|WP_Error
	 */
	public static function restore_post( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'post_archive_invalid', __( 'Only blog posts can be restored from archive.', 'post-archive' ) );
		}

		if ( POST_ARCHIVE_STATUS !== $post->post_status ) {
			return new WP_Error( 'post_archive_not_archived', __( 'This post is not archived.', 'post-archive' ) );
		}

		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'draft',
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$slug_info = Post_Archive_Slug::restore_original_slug( $post_id );

		/**
		 * Fires after a post is restored from archive.
		 *
		 * @param int  $post_id     Post ID.
		 * @param bool $slug_ok     Whether original slug was reclaimed.
		 */
		do_action( 'post_archive_restored', $post_id, ! empty( $slug_info['restored'] ) );

		return array(
			'success'       => true,
			'slug_restored' => ! empty( $slug_info['restored'] ),
			'message'       => isset( $slug_info['message'] ) ? $slug_info['message'] : '',
		);
	}

	/**
	 * Add row actions on Posts list.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( 'post' !== $post->post_type || ! self::current_user_can_manage( $post->ID ) ) {
			return $actions;
		}

		if ( 'trash' === $post->post_status ) {
			return $actions;
		}

		if ( POST_ARCHIVE_STATUS === $post->post_status ) {
			$url = wp_nonce_url(
				admin_url( 'admin.php?action=post_archive_restore&post=' . $post->ID ),
				'post_archive_restore_' . $post->ID
			);
			$actions['post_archive_restore'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Restore to Draft', 'post-archive' )
			);
		} else {
			$url = wp_nonce_url(
				admin_url( 'admin.php?action=post_archive_send&post=' . $post->ID ),
				'post_archive_send_' . $post->ID
			);
			$actions['post_archive_send'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Send to Archive', 'post-archive' )
			);
		}

		return $actions;
	}

	/**
	 * Handle single Send to Archive row action.
	 */
	public static function handle_send_action() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( ! $post_id || ! self::current_user_can_manage( $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to archive this post.', 'post-archive' ) );
		}

		check_admin_referer( 'post_archive_send_' . $post_id );

		$result = self::archive_post( $post_id );

		$redirect = add_query_arg(
			array(
				'post_type'            => 'post',
				'post_archive_notice'  => is_wp_error( $result ) ? 'archive_error' : 'archived',
				'post_archive_message' => is_wp_error( $result ) ? rawurlencode( $result->get_error_message() ) : '',
			),
			admin_url( 'edit.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handle single Restore to Draft row action.
	 */
	public static function handle_restore_action() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( ! $post_id || ! self::current_user_can_manage( $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to restore this post.', 'post-archive' ) );
		}

		check_admin_referer( 'post_archive_restore_' . $post_id );

		$result = self::restore_post( $post_id );

		$args = array(
			'post_type'           => 'post',
			'post_archive_notice' => 'restored',
		);

		if ( is_wp_error( $result ) ) {
			$args['post_archive_notice']  = 'restore_error';
			$args['post_archive_message'] = rawurlencode( $result->get_error_message() );
		} elseif ( empty( $result['slug_restored'] ) && ! empty( $result['message'] ) ) {
			$args['post_archive_notice']  = 'restored_slug_kept';
			$args['post_archive_message'] = rawurlencode( $result['message'] );
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'edit.php' ) ) );
		exit;
	}

	/**
	 * Register bulk actions.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function register_bulk_actions( $actions ) {
		$actions['post_archive_bulk_archive'] = __( 'Send to Archive', 'post-archive' );
		$actions['post_archive_bulk_restore'] = __( 'Restore to Draft', 'post-archive' );
		return $actions;
	}

	/**
	 * Handle bulk archive/restore.
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $doaction     Action name.
	 * @param array  $post_ids     Post IDs.
	 * @return string
	 */
	public static function handle_bulk_actions( $redirect_url, $doaction, $post_ids ) {
		if ( 'post_archive_bulk_archive' === $doaction ) {
			$done = 0;
			foreach ( $post_ids as $post_id ) {
				if ( ! self::current_user_can_manage( $post_id ) ) {
					continue;
				}
				$result = self::archive_post( $post_id );
				if ( ! is_wp_error( $result ) ) {
					++$done;
				}
			}
			$redirect_url = add_query_arg(
				array(
					'post_archive_notice' => 'bulk_archived',
					'post_archive_count'  => $done,
				),
				$redirect_url
			);
		}

		if ( 'post_archive_bulk_restore' === $doaction ) {
			$done      = 0;
			$slug_warn = 0;
			foreach ( $post_ids as $post_id ) {
				if ( ! self::current_user_can_manage( $post_id ) ) {
					continue;
				}
				$result = self::restore_post( $post_id );
				if ( ! is_wp_error( $result ) ) {
					++$done;
					if ( empty( $result['slug_restored'] ) ) {
						++$slug_warn;
					}
				}
			}
			$redirect_url = add_query_arg(
				array(
					'post_archive_notice' => 'bulk_restored',
					'post_archive_count'  => $done,
					'post_archive_slugs'  => $slug_warn,
				),
				$redirect_url
			);
		}

		return $redirect_url;
	}

	/**
	 * Side metabox on post editor.
	 */
	public static function register_metabox() {
		add_meta_box(
			'post_archive_box',
			__( 'Post Archive', 'post-archive' ),
			array( __CLASS__, 'render_metabox' ),
			'post',
			'side',
			'high'
		);
	}

	/**
	 * Render archive/restore metabox.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_metabox( $post ) {
		if ( ! self::current_user_can_manage( $post->ID ) ) {
			echo '<p>' . esc_html__( 'You cannot change the archive state of this post.', 'post-archive' ) . '</p>';
			return;
		}

		$is_archived = ( POST_ARCHIVE_STATUS === $post->post_status );
		$action      = $is_archived ? 'restore' : 'archive';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="post_archive_metabox" />';
		echo '<input type="hidden" name="post_id" value="' . esc_attr( (string) $post->ID ) . '" />';
		echo '<input type="hidden" name="post_archive_do" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( 'post_archive_metabox_' . $post->ID );

		if ( $is_archived ) {
			echo '<p>' . esc_html__( 'This post is archived. Visitors cannot view it. Restoring sets it to Draft and tries to reclaim the original slug.', 'post-archive' ) . '</p>';
			submit_button( __( 'Restore to Draft', 'post-archive' ), 'secondary', 'submit', false );
		} else {
			echo '<p>' . esc_html__( 'Archiving removes the post from the public site and frees its URL slug (appends _old).', 'post-archive' ) . '</p>';
			submit_button( __( 'Send to Archive', 'post-archive' ), 'primary', 'submit', false );
		}

		echo '</form>';
	}

	/**
	 * Handle metabox form submit.
	 */
	public static function handle_metabox_submit() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$do      = isset( $_POST['post_archive_do'] ) ? sanitize_key( wp_unslash( $_POST['post_archive_do'] ) ) : '';

		if ( ! $post_id || ! self::current_user_can_manage( $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this post.', 'post-archive' ) );
		}

		check_admin_referer( 'post_archive_metabox_' . $post_id );

		$args = array(
			'post'                 => $post_id,
			'action'               => 'edit',
			'post_archive_notice'  => '',
			'post_archive_message' => '',
		);

		if ( 'archive' === $do ) {
			$result = self::archive_post( $post_id );
			if ( is_wp_error( $result ) ) {
				$args['post_archive_notice']  = 'archive_error';
				$args['post_archive_message'] = rawurlencode( $result->get_error_message() );
			} else {
				$args['post_archive_notice'] = 'archived';
			}
		} elseif ( 'restore' === $do ) {
			$result = self::restore_post( $post_id );
			if ( is_wp_error( $result ) ) {
				$args['post_archive_notice']  = 'restore_error';
				$args['post_archive_message'] = rawurlencode( $result->get_error_message() );
			} elseif ( empty( $result['slug_restored'] ) && ! empty( $result['message'] ) ) {
				$args['post_archive_notice']  = 'restored_slug_kept';
				$args['post_archive_message'] = rawurlencode( $result['message'] );
			} else {
				$args['post_archive_notice'] = 'restored';
			}
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'post.php' ) ) );
		exit;
	}

	/**
	 * Allow our notice args to be stripped from the URL after display.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public static function removable_query_args( $args ) {
		$args[] = 'post_archive_notice';
		$args[] = 'post_archive_message';
		$args[] = 'post_archive_count';
		$args[] = 'post_archive_slugs';
		return $args;
	}
}
