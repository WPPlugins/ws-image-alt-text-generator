<?php
/**
 * Plugin Name: WS Image Alt Text Generator – AI Auto Alt Text for SEO & Accessibility
 * Plugin URI: https://www.alt-text-generator.com
 * Description: AI image alt text generator for WordPress. Auto-generate and bulk-update alt text in the media library. Works with Yoast SEO and Rank Math.
 * Version: 1.1.0
 * Author: Winning Solutions - Nagel & Mäder GbR
 * Author URI: https://www.winning-solutions.de
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Tested up to: 7.2
 * Text Domain: ws-image-alt-text-generator
 * Domain Path: /languages
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Define plugin constants.
define( 'WSIMGALTGEN_FILE', __FILE__ );
define( 'WSIMGALTGEN_PATH', plugin_dir_path( __FILE__ ) );
define( 'WSIMGALTGEN_URL', plugin_dir_url( __FILE__ ) );
define( 'WSIMGALTGEN_VERSION', '1.1.0' );

/**
 * Admin notice when PHP version is below minimum.
 */
function wsimgaltgen_php_version_notice() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: %s: minimum PHP version */
			__( 'WS Image Alt Text Generator requires PHP %s or higher.', 'ws-image-alt-text-generator' ),
			'7.4'
		)
	);
	echo '</p></div>';
}

/**
 * Admin notice when WordPress version is below minimum.
 */
function wsimgaltgen_wp_version_notice() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: %s: minimum WordPress version */
			__( 'WS Image Alt Text Generator requires WordPress %s or higher.', 'ws-image-alt-text-generator' ),
			'6.3'
		)
	);
	echo '</p></div>';
}

/**
 * Sanitize error messages for safe display in admin UI and JSON responses.
 *
 * @param string $message Raw error message.
 * @return string Sanitized message.
 */
function wsimgaltgen_sanitize_error_message( $message ) {
	$message = is_string( $message ) ? wp_strip_all_tags( $message ) : '';
	$message = trim( preg_replace( '/\s+/', ' ', $message ) );

	if ( '' === $message ) {
		return __( 'An unexpected error occurred. Please try again.', 'ws-image-alt-text-generator' );
	}

	return $message;
}

/**
 * Load plugin text domain for translations.
 */
function wsimgaltgen_load_textdomain() {
	load_plugin_textdomain(
		'ws-image-alt-text-generator',
		false,
		dirname( plugin_basename( WSIMGALTGEN_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'wsimgaltgen_load_textdomain', 0 );

/**
 * Verify AJAX nonce and capabilities
 *
 * @param string $nonce_key The nonce field name.
 * @param string $capability The capability to check.
 * @return bool|WP_Error True on success, WP_Error on failure.
 */
function wsimgaltgen_verify_ajax_request( $nonce_key = 'nonce', $capability = 'upload_files' ) {
	// Check if nonce exists and is a string.
	if ( ! isset( $_POST[ $nonce_key ] ) || ! is_string( $_POST[ $nonce_key ] ) ) {
		return new WP_Error( 'missing_nonce', __( 'Security token is missing.', 'ws-image-alt-text-generator' ) );
	}

	// Verify nonce.
	$nonce = sanitize_text_field( wp_unslash( $_POST[ $nonce_key ] ) );
	if ( ! wp_verify_nonce( $nonce, 'wsimgaltgen-nonce' ) ) {
		return new WP_Error( 'invalid_nonce', __( 'Security check failed.', 'ws-image-alt-text-generator' ) );
	}

	// Check user capability.
	if ( ! current_user_can( $capability ) ) {
		return new WP_Error( 'insufficient_permissions', __( 'You do not have permission to perform this action.', 'ws-image-alt-text-generator' ) );
	}

	return true;
}

/**
 * Initialize the plugin.
 *
 * Loads the required files and initializes the main plugin classes.
 */
function wsimgaltgen_init() {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		add_action( 'admin_notices', 'wsimgaltgen_php_version_notice' );
		return;
	}

	if ( version_compare( get_bloginfo( 'version' ), '6.3', '<' ) ) {
		add_action( 'admin_notices', 'wsimgaltgen_wp_version_notice' );
		return;
	}

	// Load required files.
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-settings.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-api.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-seo.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-image-processor.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-auto-upload.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-admin.php';
	require_once WSIMGALTGEN_PATH . 'includes/class-wsimgaltgen-privacy.php';

	// Initialize component classes.
	new WSIMGALTGEN_Settings();
	new WSIMGALTGEN_API();
	new WSIMGALTGEN_SEO();
	new WSIMGALTGEN_Image_Processor();
	new WSIMGALTGEN_Auto_Upload();
	new WSIMGALTGEN_Admin();
	new WSIMGALTGEN_Privacy();
}

// Hook the initialization function to the 'plugins_loaded' action.
add_action( 'plugins_loaded', 'wsimgaltgen_init' );

/**
 * Add a settings link to the plugin on the plugin page.
 *
 * @param array $links Plugin action links.
 * @return array Modified links.
 */
function wsimgaltgen_add_action_links( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=ws-image-alt-text-generator' ) ) . '">' . esc_html__( 'Settings', 'ws-image-alt-text-generator' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

add_filter( 'plugin_action_links_' . plugin_basename( WSIMGALTGEN_FILE ), 'wsimgaltgen_add_action_links' );

/**
 * Schedule queue processing on activation if items are still waiting.
 *
 * The queue transient can outlive a deactivation. Without a scheduled event,
 * waiting items would only be processed after the next queued upload.
 */
function wsimgaltgen_activate() {
	if ( ! get_option( 'wsimgaltgen_auto_generate_on_upload', false ) ) {
		return;
	}

	$queue = get_transient( 'wsimgaltgen_upload_queue' );
	if ( ! empty( $queue ) && ! wp_next_scheduled( 'wsimgaltgen_process_upload_queue' ) ) {
		wp_schedule_single_event( time() + 30, 'wsimgaltgen_process_upload_queue' );
	}

	if ( ! wp_next_scheduled( 'wsimgaltgen_process_pending' ) ) {
		wp_schedule_single_event( time() + 300, 'wsimgaltgen_process_pending' );
	}
}
register_activation_hook( __FILE__, 'wsimgaltgen_activate' );

/**
 * Remove scheduled events on deactivation.
 *
 * The event callbacks are not registered while the plugin is inactive, so
 * the events would stay in the cron list without any effect.
 */
function wsimgaltgen_deactivate() {
	wp_clear_scheduled_hook( 'wsimgaltgen_process_upload_queue' );
	wp_clear_scheduled_hook( 'wsimgaltgen_process_pending' );
}
register_deactivation_hook( __FILE__, 'wsimgaltgen_deactivate' );
