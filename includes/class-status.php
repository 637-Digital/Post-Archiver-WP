<?php
/**
 * Registers the archived post status.
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Post_Archive_Status
 */
class Post_Archive_Status {

	/**
	 * Hook registrations.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'admin_footer-post.php', array( __CLASS__, 'append_status_to_dropdown' ) );
		add_action( 'admin_footer-post-new.php', array( __CLASS__, 'append_status_to_dropdown' ) );
	}

	/**
	 * Register the custom post status.
	 */
	public static function register() {
		register_post_status(
			POST_ARCHIVE_STATUS,
			array(
				'label'                     => _x( 'Archived', 'post status', 'post-archive' ),
				'public'                    => false,
				'internal'                  => false,
				'private'                   => false,
				'protected'                 => true,
				'publicly_queryable'        => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of archived posts */
				'label_count'               => _n_noop(
					'Archived <span class="count">(%s)</span>',
					'Archived <span class="count">(%s)</span>',
					'post-archive'
				),
			)
		);
	}

	/**
	 * Expose archived in the classic editor status dropdown.
	 */
	public static function append_status_to_dropdown() {
		global $post;

		if ( ! $post || 'post' !== $post->post_type ) {
			return;
		}

		$selected = selected( $post->post_status, POST_ARCHIVE_STATUS, false );
		$label    = esc_js( __( 'Archived', 'post-archive' ) );
		$status   = esc_js( POST_ARCHIVE_STATUS );
		?>
		<script>
		jQuery(function ($) {
			var $select = $('#post_status');
			if (!$select.length || $select.find('option[value="<?php echo $status; ?>"]').length) {
				return;
			}
			$select.append('<option value="<?php echo $status; ?>"<?php echo $selected; ?>><?php echo $label; ?></option>');
			<?php if ( POST_ARCHIVE_STATUS === $post->post_status ) : ?>
			$('#post-status-display').text('<?php echo $label; ?>');
			<?php endif; ?>
		});
		</script>
		<?php
	}
}
