<?php
/**
 * Plugin Name:       Post Archive
 * Plugin URI:        https://github.com/637-Digital/Post-Archiver-WP
 * Description:       Archive blog posts with a dedicated status, free their URL slugs, and keep them out of the public front end.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            637 Digital
 * Author URI:        https://637digital.com
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       post-archive
 *
 * @package PostArchive
 */

defined( 'ABSPATH' ) || exit;

define( 'POST_ARCHIVE_VERSION', '1.0.0' );
define( 'POST_ARCHIVE_FILE', __FILE__ );
define( 'POST_ARCHIVE_PATH', plugin_dir_path( __FILE__ ) );
define( 'POST_ARCHIVE_URL', plugin_dir_url( __FILE__ ) );
define( 'POST_ARCHIVE_STATUS', 'archived' );
define( 'POST_ARCHIVE_META_ORIGINAL_SLUG', '_archived_original_slug' );

require_once POST_ARCHIVE_PATH . 'includes/class-status.php';
require_once POST_ARCHIVE_PATH . 'includes/class-slug.php';
require_once POST_ARCHIVE_PATH . 'includes/class-actions.php';
require_once POST_ARCHIVE_PATH . 'includes/class-query.php';
require_once POST_ARCHIVE_PATH . 'includes/class-admin-ui.php';

/**
 * Bootstrap plugin services.
 */
function post_archive_init() {
	Post_Archive_Status::init();
	Post_Archive_Slug::init();
	Post_Archive_Actions::init();
	Post_Archive_Query::init();
	Post_Archive_Admin_UI::init();
}
add_action( 'plugins_loaded', 'post_archive_init' );

/**
 * Activation callback (per-site and network).
 */
function post_archive_activate( $network_wide = false ) {
	if ( is_multisite() && $network_wide ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			post_archive_activate_site();
			restore_current_blog();
		}

		return;
	}

	post_archive_activate_site();
}
register_activation_hook( __FILE__, 'post_archive_activate' );

/**
 * Per-site activation tasks.
 */
function post_archive_activate_site() {
	Post_Archive_Status::register();
	flush_rewrite_rules( false );
}

/**
 * Register status on new sites created after network activation.
 *
 * @param int $blog_id Blog ID.
 */
function post_archive_new_blog( $blog_id ) {
	if ( ! is_plugin_active_for_network( plugin_basename( POST_ARCHIVE_FILE ) ) ) {
		return;
	}

	switch_to_blog( $blog_id );
	post_archive_activate_site();
	restore_current_blog();
}
add_action( 'wp_initialize_site', 'post_archive_on_initialize_site', 10, 1 );

/**
 * Wrapper for wp_initialize_site (WP 5.1+).
 *
 * @param WP_Site $new_site New site object.
 */
function post_archive_on_initialize_site( $new_site ) {
	post_archive_new_blog( (int) $new_site->blog_id );
}
