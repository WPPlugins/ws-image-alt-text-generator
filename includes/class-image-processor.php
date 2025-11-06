<?php
/**
 * Image processing functionality for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WSIMGALTGEN_Image_Processor
 * Handles image processing and alt text generation
 */
class WSIMGALTGEN_Image_Processor {
    /**
     * Constructor
     */
    public function __construct() {
        add_action('wp_ajax_wsimgaltgen_generate_alt_text', array($this, 'generate_alt_text'));
        add_action('wp_ajax_wsimgaltgen_generate_bulk_alt_text', array($this, 'generate_bulk_alt_text'));
    }

    /**
     * Process image update
     *
     * @param int $attachment_id The attachment ID
     * @param array $api_response The API response data
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function process_image_update($attachment_id, $api_response) {
        // Verify input parameters
        $attachment_id = absint($attachment_id);
        if (!$attachment_id || !wp_attachment_is_image($attachment_id)) {
            return new WP_Error('invalid_attachment', __('Invalid attachment ID or not an image', 'ws-image-alt-text-generator'));
        }
        
        if (!is_array($api_response)) {
            return new WP_Error('invalid_response', __('API response must be an array', 'ws-image-alt-text-generator'));
        }
        
        // Get plugin settings
        $generate_title = (bool) get_option('wsimgaltgen_generate_title', false);
        $generate_alt = (bool) get_option('wsimgaltgen_generate_alt', true);
        $generate_description = (bool) get_option('wsimgaltgen_generate_description', false);
        $generate_caption = (bool) get_option('wsimgaltgen_generate_caption', false);

        // Validate API response has required fields
        if (!isset($api_response['alt_text'])) {
            return new WP_Error('invalid_response', __('API response missing required fields', 'ws-image-alt-text-generator'));
        }

        // Sanitize API response data
        $update_data = array('ID' => $attachment_id);

        if ($generate_title && isset($api_response['title'])) {
            $update_data['post_title'] = sanitize_text_field($api_response['title']);
        }
        
        if ($generate_description && isset($api_response['description'])) {
            $update_data['post_content'] = wp_kses_post($api_response['description']);
        }

        if ($generate_caption && isset($api_response['alt_text'])) {
            // Re-using alt_text for caption is the intended logic here
            $update_data['post_excerpt'] = sanitize_text_field($api_response['alt_text']);
        }

        // Only update post if we have title, description, or caption changes
        if (count($update_data) > 1) {
            $update_result = wp_update_post($update_data, true); // Return WP_Error on failure
            if (is_wp_error($update_result)) {
                return $update_result;
            }
        }

        // Update alt text separately if enabled
        if ($generate_alt) {
            $sanitized_alt_text = sanitize_text_field($api_response['alt_text']);
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $sanitized_alt_text);
        }

        return true;
    }

    /**
     * Get optimized image URL for API processing
     * Tries to get medium size first, then large, then original as fallback
     *
     * @param int $attachment_id The attachment ID
     * @return string|false The optimized image URL or false on failure
     */
    private function get_optimized_image_url($attachment_id) {
        // Try to get medium size first
        $medium_image = wp_get_attachment_image_src($attachment_id, 'medium');
        if ($medium_image && !empty($medium_image[0])) {
            return $medium_image[0];
        }
        
        // Fallback to large size
        $large_image = wp_get_attachment_image_src($attachment_id, 'large');
        if ($large_image && !empty($large_image[0])) {
            return $large_image[0];
        }
        
        // Final fallback to original size
        $original_url = wp_get_attachment_url($attachment_id);
        if ($original_url) {
            return $original_url;
        }
        
        return false;
    }

    /**
     * Handles the core logic for generating text for a single image.
     *
     * @param int $attachment_id The ID of the attachment to process.
     * @return array|WP_Error The API response data on success, or a WP_Error object on failure.
     */
    private function handle_image_generation_request($attachment_id) {
        $api_key = get_option('wsimgaltgen_api_key', '');
        if (empty($api_key)) {
            return new WP_Error('no_api_key', __('API key not configured', 'ws-image-alt-text-generator'));
        }

        $attachment_url = $this->get_optimized_image_url($attachment_id);
        if (!$attachment_url) {
            return new WP_Error('no_url', __('Could not get attachment URL', 'ws-image-alt-text-generator'));
        }

        // Get and validate settings
        $language_code = sanitize_text_field(get_option('wsimgaltgen_language', 'en'));
        $settings = new WSIMGALTGEN_Settings();
        $languages = $settings->get_available_languages();
        if (!array_key_exists($language_code, $languages)) {
            $language_code = 'en'; // Fallback to English
        }

        $use_seo_keywords = (bool) get_option('wsimgaltgen_use_seo_keywords', true);
        $keywords = array();
        if ($use_seo_keywords) {
            $seo = new WSIMGALTGEN_SEO();
            $raw_keywords = $seo->get_keywords($attachment_id);
            if (!empty($raw_keywords) && is_array($raw_keywords)) {
                $keywords = array_map('sanitize_text_field', $raw_keywords);
            }
        }

        // Prepare and make API request
        $api_params = [
            'apiKey' => $api_key,
            'imageUrl' => esc_url_raw($attachment_url),
            'lang' => $language_code,
            'generateTitle' => (bool) get_option('wsimgaltgen_generate_title', false),
            'generateAlt' => (bool) get_option('wsimgaltgen_generate_alt', true),
            'generateDescription' => (bool) get_option('wsimgaltgen_generate_description', false),
            'keywords' => implode(', ', $keywords),
        ];

        $api = new WSIMGALTGEN_API();
        $response = $api->generate_alt_text($api_params);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', sprintf(__('API request failed: %s', 'ws-image-alt-text-generator'), $response->get_error_message()));
        }

        if (isset($response['error'])) {
            $error_message = sprintf(__('API error: %s', 'ws-image-alt-text-generator'), $response['error']);
            if (isset($response['detail'])) {
                $error_message .= ' - ' . $response['detail'];
            }
            return new WP_Error('api_response_error', $error_message);
        }

        if (!isset($response['alt_text'])) {
            return new WP_Error('invalid_response', __('API error: Invalid response format from server.', 'ws-image-alt-text-generator'));
        }
        
        // Sanitize the response before updating the database
        $sanitized_response = $response;
        if (isset($sanitized_response['alt_text'])) {
            $sanitized_response['alt_text'] = sanitize_text_field($response['alt_text']);
        }
        if (isset($sanitized_response['title'])) {
            $sanitized_response['title'] = sanitize_text_field($response['title']);
        }
        if (isset($sanitized_response['description'])) {
            $sanitized_response['description'] = wp_kses_post($response['description']);
        }

        // Process the API response and update the image meta
        $update_result = $this->process_image_update($attachment_id, $sanitized_response);

        if (is_wp_error($update_result)) {
            return new WP_Error('update_failed', sprintf(__('Failed to update image: %s', 'ws-image-alt-text-generator'), $update_result->get_error_message()));
        }
        
        if ($use_seo_keywords) {
            $sanitized_response['keywords_used'] = !empty($keywords) ? implode(', ', $keywords) : __('No keywords found', 'ws-image-alt-text-generator');
        }

        return $sanitized_response;
    }

    /**
     * AJAX handler for generating alt text for a single image.
     */
    public function generate_alt_text() {
        if (!check_ajax_referer('wsimgaltgen-nonce', 'nonce', false)) {
            wp_send_json_error(__('Security check failed', 'ws-image-alt-text-generator'));
            return;
        }

        if (!current_user_can('upload_files')) {
            wp_send_json_error(__('Unauthorized access', 'ws-image-alt-text-generator'));
            return;
        }

        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;

        if (!$attachment_id || !wp_attachment_is_image($attachment_id)) {
            wp_send_json_error(__('Invalid attachment ID or not an image', 'ws-image-alt-text-generator'));
            return;
        }

        if (!current_user_can('edit_post', $attachment_id)) {
            wp_send_json_error(__('You do not have permission to edit this image', 'ws-image-alt-text-generator'));
            return;
        }

        $result = $this->handle_image_generation_request($attachment_id);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success($result);
        }
    }

    /**
     * AJAX handler for generating alt text for an image as part of a bulk process.
     */
    public function generate_bulk_alt_text() {
        if (!check_ajax_referer('wsimgaltgen-nonce', 'nonce', false)) {
            wp_send_json_error(__('Security check failed', 'ws-image-alt-text-generator'));
            return;
        }

        if (!current_user_can('upload_files')) {
            wp_send_json_error(__('Unauthorized access', 'ws-image-alt-text-generator'));
            return;
        }

        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;

        if (!$attachment_id || !wp_attachment_is_image($attachment_id)) {
            wp_send_json_error(__('Invalid attachment ID or not an image', 'ws-image-alt-text-generator'));
            return;
        }

        if (!current_user_can('edit_post', $attachment_id)) {
            wp_send_json_error(__('You do not have permission to edit this image', 'ws-image-alt-text-generator'));
            return;
        }

        $result = $this->handle_image_generation_request($attachment_id);

        if (is_wp_error($result)) {
            // In bulk mode, we can choose to log the error and continue, 
            // but for now, sending an error is fine.
            wp_send_json_error($result->get_error_message());
        } else {
            // Bulk process only needs to know it succeeded, no data payload needed.
            wp_send_json_success();
        }
    }
}