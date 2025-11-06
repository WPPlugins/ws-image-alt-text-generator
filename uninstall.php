<?php
/**
 * Uninstall routine for Image Alt Text Generator by Winning Solutions
 *
 * This file runs when the plugin is uninstalled.
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete all plugin options
delete_option('wsimgaltgen_api_key');
delete_option('wsimgaltgen_api_error');
delete_option('wsimgaltgen_language');
delete_option('wsimgaltgen_generate_title');
delete_option('wsimgaltgen_generate_alt');
delete_option('wsimgaltgen_generate_description');
delete_option('wsimgaltgen_generate_caption');
delete_option('wsimgaltgen_use_seo_keywords');

// Delete transients
delete_transient('wsimgaltgen_api_validation');
delete_transient('wsimgaltgen_credits');

// Clean up any other data
// Note: We do not delete generated alt text from images as that would affect content 