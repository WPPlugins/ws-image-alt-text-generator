<?php
/**
 * Admin UI functionality for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WSIMGALTGEN_Admin
 * Handles admin UI and media library integration
 */
class WSIMGALTGEN_Admin {
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_filter('attachment_fields_to_edit', array($this, 'add_generate_button'), 10, 2);
        add_filter('bulk_actions-upload', array($this, 'register_bulk_action'));
        // Add debug action for RankMath keywords
        add_action('wp_ajax_wsimgaltgen_debug_rankmath_keywords', array($this, 'debug_rankmath_keywords'));
        // Add server compatibility check
        add_action('admin_notices', array($this, 'display_compatibility_notice'));
    }

    /**
     * Check server compatibility for API requests.
     *
     * @return bool True if there's a compatibility issue, false otherwise.
     */
    public function check_server_compatibility() {
        // Check if cURL is enabled
        if (function_exists('curl_init')) {
            return false; // cURL is available, no issue
        }

        // cURL is not available, check for allow_url_fopen
        if (ini_get('allow_url_fopen')) {
            return false; // allow_url_fopen is enabled, no issue
        }

        // Neither cURL nor allow_url_fopen is available
        return true;
    }

    /**
     * Display a warning notice if the server configuration is not optimal.
     */
    public function display_compatibility_notice() {
        if ($this->check_server_compatibility()) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <strong><?php esc_html_e('WS Image Alt Text Generator Warning:', 'ws-image-alt-text-generator'); ?></strong>
                    <?php
                    echo wp_kses(
                        __('Your server does not have the <strong>cURL</strong> PHP extension enabled, and <code>allow_url_fopen</code> is disabled. The plugin relies on one of these to facilitate quick communication with the image processing service. Please contact your hosting provider to enable the cURL extension for best performance, or enable <code>allow_url_fopen</code> in your <code>php.ini</code> file. Note: If both are not available, the plugin will fall back to attempting a direct socket connection. This may fail, but it may also still work.', 'ws-image-alt-text-generator'),
                        array(
                            'strong' => array(),
                            'code' => array(),
                        )
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Enqueue admin scripts
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_scripts($hook) {
        if ('post.php' === $hook || 'upload.php' === $hook || 'settings_page_ws-image-alt-text-generator' === $hook) {
            wp_enqueue_style(
                'ws-image-alt-text-generator',
                plugin_dir_url(WSIMGALTGEN_FILE) . 'css/ws-image-alt-text-generator.css',
                array(),
                '1.0.0'
            );
            
            wp_enqueue_script(
                'ws-image-alt-text-generator',
                plugin_dir_url(WSIMGALTGEN_FILE) . 'js/ws-image-alt-text-generator.js',
                array('jquery'),
                '1.0.0',
                true
            );

            wp_localize_script('ws-image-alt-text-generator', 'wsAltTextGenerator', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wsimgaltgen-nonce'),
                'timeout' => 30000, // 30 seconds in milliseconds for JS
                'i18n' => array(
                    'processing' => __('Generating alt-text...', 'ws-image-alt-text-generator'),
                    'remaining' => __('Remaining: ', 'ws-image-alt-text-generator'),
                    'completed' => __('Completed: ', 'ws-image-alt-text-generator'),
                    'stop' => __('Stop Processing', 'ws-image-alt-text-generator'),
                    'stopped' => __('Processing stopped', 'ws-image-alt-text-generator'),
                    'finished' => __('All images processed successfully!', 'ws-image-alt-text-generator'),
                    'confirmDeactivate' => __('Are you sure you want to deactivate this API key? This action cannot be undone.', 'ws-image-alt-text-generator'),
                    'deactivating' => __('Deactivating...', 'ws-image-alt-text-generator'),
                    'deactivateError' => __('Error deactivating API key', 'ws-image-alt-text-generator'),
                    'selectOneImage' => __('Please select at least one image.', 'ws-image-alt-text-generator'),
                    'bulkGenerating' => __('Generating images... please wait', 'ws-image-alt-text-generator'),
                    'generatingButton' => __('Generating...', 'ws-image-alt-text-generator'),
                    'generatingSingle' => __('Please do not close this page while generating...', 'ws-image-alt-text-generator'),
                    'generateSuccess' => __('Successfully generated and updated alt text and title!<br>PLEASE RELOAD THE PAGE', 'ws-image-alt-text-generator'),
                    'keywordsUsed' => __('✓ Keywords have been used to enhance the alt text', 'ws-image-alt-text-generator'),
                    'keywordsNotFound' => __('ℹ️ No keywords were found to enhance the alt text', 'ws-image-alt-text-generator'),
                    'errorPrefix' => __('Error: ', 'ws-image-alt-text-generator'),
                    'generateError' => __('Failed to generate alt text. Please try again.', 'ws-image-alt-text-generator'),
                    'generateButton' => __('Generate Alt Text', 'ws-image-alt-text-generator'),
                    'clearQueueConfirm' => __('Are you sure you want to clear the upload queue? This will remove all pending images from automatic processing.', 'ws-image-alt-text-generator'),
                    'clearing' => __('Clearing...', 'ws-image-alt-text-generator'),
                )
            ));
        }
    }

	/**
     * Add generate button to attachment fields
     *
     * @param array  $form_fields Form fields array.
     * @param object $post Post object.
     * @return array Modified form fields.
     */
    public function add_generate_button($form_fields, $post) {
        if (strpos($post->post_mime_type, 'image') === 0) {
            // Check if SEO keywords feature is enabled.
            $use_seo_keywords = (bool) get_option('wsimgaltgen_use_seo_keywords', true);
            
            $keywords_html = '';
            if ($use_seo_keywords) {
                // Get the keywords for this image.
                $seo = new WSIMGALTGEN_SEO();
                $keywords = $seo->get_keywords($post->ID);
                $keywords_text = !empty($keywords) ? implode(', ', $keywords) : __('No keywords found', 'ws-image-alt-text-generator');
                $keywords_class = !empty($keywords) ? 'has-keywords' : 'no-keywords';
                
                // Get the parent post info if available.
                $parent_title = '';
                $parent_id = wp_get_post_parent_id($post->ID);
                if ($parent_id) {
                    $parent_post = get_post($parent_id);
                    if ($parent_post) {
                        $parent_title = sprintf(
                            /* translators: 1: Link to parent post, 2: Title of parent post */
                            __(' <span class="parent-info">(from: <a href="%1$s">%2$s</a>)</span>', 'ws-image-alt-text-generator'),
                            get_edit_post_link($parent_id),
                            esc_html($parent_post->post_title)
                        );
                    }
                }
                
                $keywords_html = '<div class="ws-keywords-info ' . esc_attr($keywords_class) . '" style="margin-top: 5px; font-size: 12px;">
                    <strong>' . __('Keywords:', 'ws-image-alt-text-generator') . '</strong> <span class="ws-keywords-text">' . esc_html($keywords_text) . '</span>' . $parent_title . '
                </div>';
            }
            
            $form_fields['ws_generate_alt_text'] = array(
                'label' => '',
                'input' => 'html',
                'html' => '
                    <div class="ws-alt-text-container">
                        <button type="button" class="button ws-generate-alt-text" data-attachment-id="' . esc_attr($post->ID) . '">
                            <span class="button-text">' . __('Generate Alt Text', 'ws-image-alt-text-generator') . '</span>
                            <span class="spinner" style="float: none; margin: 0 0 0 5px;"></span>
                        </button>
                        <div class="ws-status-message" style="margin-top: 5px; display: none;"></div>
                        ' . $keywords_html . '
                    </div>',
            );
        }
        return $form_fields;
    }

    /**
     * Register bulk action
     *
     * @param array $bulk_actions Array of bulk actions
     * @return array Modified bulk actions
     */
    public function register_bulk_action($bulk_actions) {
        // Remove the default "Edit" action if it exists
        if (isset($bulk_actions['edit'])) {
            unset($bulk_actions['edit']);
        }
        $bulk_actions['generate_alt_text'] = __('Generate Alt Text', 'ws-image-alt-text-generator');
        return $bulk_actions;
    }

    /**
     * Debug RankMath keywords
     */
    public function debug_rankmath_keywords() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wsimgaltgen-nonce')) {
            wp_send_json_error(__('Security check failed', 'ws-image-alt-text-generator'));
            return;
        }
        
        // Verify user has appropriate capabilities
        if (!current_user_can('upload_files') || !current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access', 'ws-image-alt-text-generator'));
            return;
        }
        
        // Validate and sanitize parameters
        $attachment_id = isset($_POST['attachment_id']) ? absint($_POST['attachment_id']) : 0;
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : null;
        
        if (!$attachment_id) {
            wp_send_json_error(__('Invalid attachment ID', 'ws-image-alt-text-generator'));
            return;
        }
        
        // Verify attachment exists and is an image
        if (!wp_attachment_is_image($attachment_id)) {
            wp_send_json_error(__('Not a valid image attachment', 'ws-image-alt-text-generator'));
            return; 
        }
        
        // If post ID is provided, verify it exists and user can edit it
        if ($post_id && !get_post($post_id)) {
            wp_send_json_error(__('Invalid post ID', 'ws-image-alt-text-generator'));
            return;
        }
        
        if ($post_id && !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('You do not have permission to access this post', 'ws-image-alt-text-generator'));
            return;
        }
        
        $seo = new WSIMGALTGEN_SEO();
        $debug_info = $seo->debug_rankmath_keywords($attachment_id, $post_id);
        
        // Remove any sensitive information from debug output
        if (isset($debug_info['post_content'])) {
            $debug_info['post_content'] = __('[CONTENT HIDDEN FOR SECURITY]', 'ws-image-alt-text-generator');
        }
        
        wp_send_json_success($debug_info);
    }
    
}