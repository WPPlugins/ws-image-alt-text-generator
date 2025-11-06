<?php
/**
 * Auto upload processing functionality for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WSIMGALTGEN_Auto_Upload
 * Handles automatic alt text generation on image upload
 */
class WSIMGALTGEN_Auto_Upload {
    
    /**
     * Bulk upload detection threshold (seconds)
     *
     * @var int
     */
    private $bulk_threshold = 5;
    
    /**
     * Maximum images for direct processing
     *
     * @var int
     */
    private $max_direct_processing = 3;
    
    /**
     * Upload queue transient key
     *
     * @var string
     */
    private $queue_transient_key = 'wsimgaltgen_upload_queue';
    
    /**
     * Constructor
     */
    public function __construct() {
        // Only initialize if auto-generation is enabled
        if (get_option('wsimgaltgen_auto_generate_on_upload', false)) {
            $this->init_hooks();
        }
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Hook into attachment creation
        add_action('add_attachment', array($this, 'handle_attachment_upload'), 10, 1);
        
        // Hook into WordPress cron for background processing
        add_action('wsimgaltgen_process_upload_queue', array($this, 'process_upload_queue'));
        
        // Add custom cron schedule if needed
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
        
        // Clean up old queue items
        add_action('wp_scheduled_delete', array($this, 'cleanup_old_queue_items'));
    }
    
    /**
     * Handle attachment upload
     *
     * @param int $attachment_id The attachment ID
     */
    public function handle_attachment_upload($attachment_id) {
        // Only process images
        if (!wp_attachment_is_image($attachment_id)) {
            return;
        }
        
        // Check if API key is configured
        $api_key = get_option('wsimgaltgen_api_key', '');
        if (empty($api_key)) {
            return;
        }
        
        // Check if image already has alt text (skip if it does)
        $existing_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if (!empty($existing_alt)) {
            return;
        }
        
        // Determine processing method based on upload pattern
        $processing_method = $this->determine_processing_method($attachment_id);
        
        if ($processing_method === 'direct') {
            // Process immediately for single images
            $this->process_single_image($attachment_id);
        } else {
            // Add to queue for bulk processing
            $this->add_to_upload_queue($attachment_id);
        }
    }
    
    /**
     * Determine processing method based on upload pattern
     *
     * @param int $attachment_id The attachment ID
     * @return string 'direct' or 'queue'
     */
    private function determine_processing_method($attachment_id) {
        $current_time = time();
        $recent_uploads = get_transient('wsimgaltgen_recent_uploads');
        
        if (!$recent_uploads) {
            $recent_uploads = array();
        }
        
        // Add current upload to recent uploads
        $recent_uploads[] = $current_time;
        
        // Filter uploads within the threshold
        $recent_uploads = array_filter($recent_uploads, function($timestamp) use ($current_time) {
            return ($current_time - $timestamp) <= $this->bulk_threshold;
        });
        
        // Store updated recent uploads
        set_transient('wsimgaltgen_recent_uploads', $recent_uploads, $this->bulk_threshold + 10);
        
        // If we have more than max_direct_processing recent uploads, use queue
        if (count($recent_uploads) > $this->max_direct_processing) {
            return 'queue';
        }
        
        return 'direct';
    }
    
    /**
     * Process single image immediately
     *
     * @param int $attachment_id The attachment ID
     */
    private function process_single_image($attachment_id) {
        // Use the existing image processor
        $processor = new WSIMGALTGEN_Image_Processor();
        
        // Call the private method via reflection or create a public wrapper
        $result = $this->call_image_generation($attachment_id);
        
        if (is_wp_error($result)) {
            // Log error but don't fail the upload
            error_log('WS Image Alt Generator: Failed to generate alt text for attachment ' . $attachment_id . ': ' . $result->get_error_message());
        }
    }
    
    /**
     * Add image to upload queue for background processing
     *
     * @param int $attachment_id The attachment ID
     */
    private function add_to_upload_queue($attachment_id) {
        $queue = get_transient($this->queue_transient_key);
        
        if (!$queue) {
            $queue = array();
        }
        
        // Add to queue with timestamp
        $queue[] = array(
            'attachment_id' => $attachment_id,
            'timestamp' => time(),
            'retry_count' => 0
        );
        
        // Store queue
        set_transient($this->queue_transient_key, $queue, DAY_IN_SECONDS);
        
        // Schedule background processing if not already scheduled
        if (!wp_next_scheduled('wsimgaltgen_process_upload_queue')) {
            wp_schedule_single_event(time() + 30, 'wsimgaltgen_process_upload_queue');
        }
    }
    
    /**
     * Process upload queue in background
     */
    public function process_upload_queue() {
        $queue = get_transient($this->queue_transient_key);
        
        if (!$queue || empty($queue)) {
            return;
        }
        
        $processed = 0;
        $max_per_run = 5; // Process max 5 images per cron run
        $updated_queue = array();
        
        foreach ($queue as $item) {
            if ($processed >= $max_per_run) {
                // Add remaining items back to queue
                $updated_queue[] = $item;
                continue;
            }
            
            $attachment_id = $item['attachment_id'];
            $retry_count = $item['retry_count'];
            
            // Skip if attachment no longer exists
            if (!get_post($attachment_id)) {
                continue;
            }
            
            // Skip if image already has alt text
            $existing_alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            if (!empty($existing_alt)) {
                continue;
            }
            
            // Process the image
            $result = $this->call_image_generation($attachment_id);
            
            if (is_wp_error($result)) {
                // Retry logic
                if ($retry_count < 3) {
                    $item['retry_count'] = $retry_count + 1;
                    $updated_queue[] = $item;
                } else {
                    // Log final failure
                    error_log('WS Image Alt Generator: Final failure for attachment ' . $attachment_id . ': ' . $result->get_error_message());
                }
            }
            
            $processed++;
        }
        
        // Update queue
        if (!empty($updated_queue)) {
            set_transient($this->queue_transient_key, $updated_queue, DAY_IN_SECONDS);
            // Schedule next processing run
            wp_schedule_single_event(time() + 60, 'wsimgaltgen_process_upload_queue');
        } else {
            // Clear empty queue
            delete_transient($this->queue_transient_key);
        }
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
     * Call image generation using the existing processor
     *
     * @param int $attachment_id The attachment ID
     * @return array|WP_Error
     */
    private function call_image_generation($attachment_id) {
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
        $processor = new WSIMGALTGEN_Image_Processor();
        $update_result = $processor->process_image_update($attachment_id, $sanitized_response);

        if (is_wp_error($update_result)) {
            return new WP_Error('update_failed', sprintf(__('Failed to update image: %s', 'ws-image-alt-text-generator'), $update_result->get_error_message()));
        }

        return $sanitized_response;
    }
    
    /**
     * Add custom cron schedules
     *
     * @param array $schedules Existing schedules
     * @return array Modified schedules
     */
    public function add_cron_schedules($schedules) {
        $schedules['wsimgaltgen_frequent'] = array(
            'interval' => 60, // 1 minute
            'display' => __('Every Minute (WS Image Alt Generator)', 'ws-image-alt-text-generator')
        );
        
        return $schedules;
    }
    
    /**
     * Clean up old queue items
     */
    public function cleanup_old_queue_items() {
        $queue = get_transient($this->queue_transient_key);
        
        if (!$queue) {
            return;
        }
        
        $current_time = time();
        $cleaned_queue = array();
        
        foreach ($queue as $item) {
            // Keep items that are less than 24 hours old
            if (($current_time - $item['timestamp']) < DAY_IN_SECONDS) {
                $cleaned_queue[] = $item;
            }
        }
        
        if (count($cleaned_queue) !== count($queue)) {
            if (!empty($cleaned_queue)) {
                set_transient($this->queue_transient_key, $cleaned_queue, DAY_IN_SECONDS);
            } else {
                delete_transient($this->queue_transient_key);
            }
        }
    }
    
}
