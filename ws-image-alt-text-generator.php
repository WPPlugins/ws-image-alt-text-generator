<?php
/**
 * Plugin Name: WS Image Alt Text Generator
 * Description: Automatically generate alt text and titles for images using AI. Compatible with many SEO plugins.
 * Version: 1.0.4
 * Author: Winning Solutions - Nagel & Mäder GbR
 * Author URI: https://www.winning-solutions.de
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Tested up to: 6.8
 * Text Domain: ws-image-alt-text-generator
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Define plugin constants
define('WSIMGALTGEN_FILE', __FILE__);
define('WSIMGALTGEN_PATH', plugin_dir_path(__FILE__));
define('WSIMGALTGEN_URL', plugin_dir_url(__FILE__));
define('WSIMGALTGEN_VERSION', '1.0.3');

/**
 * Verify AJAX nonce and capabilities
 *
 * @param string $nonce_key The nonce field name.
 * @param string $capability The capability to check.
 * @return bool|WP_Error True on success, WP_Error on failure.
 */
function wsimgaltgen_verify_ajax_request($nonce_key = 'nonce', $capability = 'upload_files') {
    // Check if nonce exists and is a string.
    if (!isset($_POST[$nonce_key]) || !is_string($_POST[$nonce_key])) {
        return new WP_Error('missing_nonce', __('Security token is missing.', 'ws-image-alt-text-generator'));
    }

    // Verify nonce.
    $nonce = sanitize_text_field(wp_unslash($_POST[$nonce_key]));
    if (!wp_verify_nonce($nonce, 'wsimgaltgen-nonce')) {
        return new WP_Error('invalid_nonce', __('Security check failed.', 'ws-image-alt-text-generator'));
    }

    // Check user capability.
    if (!current_user_can($capability)) {
        return new WP_Error('insufficient_permissions', __('You do not have permission to perform this action.', 'ws-image-alt-text-generator'));
    }

    return true;
}

/**
 * Initialize the plugin.
 *
 * Loads the required files and initializes the main plugin classes.
 */
function wsimgaltgen_init() {
    // Load required files.
    require_once WSIMGALTGEN_PATH . 'includes/class-settings.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-api.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-seo.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-image-processor.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-auto-upload.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-admin.php';
    require_once WSIMGALTGEN_PATH . 'includes/class-privacy.php';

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
add_action('plugins_loaded', 'wsimgaltgen_init');

/**
 * Add a settings link to the plugin on the plugin page.
 */
function wsimgaltgen_add_action_links($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=ws-image-alt-text-generator') . '">' . __('Settings', 'ws-image-alt-text-generator') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}

add_filter('plugin_action_links_' . plugin_basename(WSIMGALTGEN_FILE), 'wsimgaltgen_add_action_links');