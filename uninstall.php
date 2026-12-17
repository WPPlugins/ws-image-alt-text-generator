<?php
/**
 * Uninstall routine for Image Alt Text Generator by Winning Solutions
 *
 * This file runs when the plugin is uninstalled.
 *
 * @package ws_img_alt_generator
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete all plugin options.
delete_option( 'wsimgaltgen_api_key' );
delete_option( 'wsimgaltgen_api_error' );
delete_option( 'wsimgaltgen_language' );
delete_option( 'wsimgaltgen_generate_title' );
delete_option( 'wsimgaltgen_generate_alt' );
delete_option( 'wsimgaltgen_generate_description' );
delete_option( 'wsimgaltgen_generate_caption' );
delete_option( 'wsimgaltgen_use_seo_keywords' );
delete_option( 'wsimgaltgen_auto_generate_on_upload' );
delete_option( 'wsimgaltgen_credits_last' );

// Delete transients.
delete_transient( 'wsimgaltgen_api_validation' );
delete_transient( 'wsimgaltgen_credits' );
delete_transient( 'wsimgaltgen_recent_uploads' );
delete_transient( 'wsimgaltgen_upload_queue' );
delete_transient( 'wsimgaltgen_credits_lock' );

// Clear per-user bulk queue transients (best effort).
if ( function_exists( 'get_users' ) ) {
	$wsimgaltgen_user_ids = get_users(
		array(
			'fields' => 'ID',
		)
	);
	foreach ( $wsimgaltgen_user_ids as $wsimgaltgen_user_id ) {
		delete_transient( 'wsimgaltgen_bulk_queue_' . (int) $wsimgaltgen_user_id );
	}
}

// Clear scheduled cron events for this plugin.
wp_clear_scheduled_hook( 'wsimgaltgen_process_upload_queue' );
wp_clear_scheduled_hook( 'wsimgaltgen_process_pending' );

// Remove the markers of uploads that still wait for their image sizes.
delete_post_meta_by_key( '_wsimgaltgen_auto_pending' );

// Note: We do not delete generated alt text from images as that would affect content.
