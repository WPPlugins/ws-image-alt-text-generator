<?php
/**
 * Settings management for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WSIMGALTGEN_Settings
 * Handles settings page and options management
 */
class WSIMGALTGEN_Settings {
    /**
     * Validation transient key
     *
     * @var string
     */
    private $validation_transient_key = 'wsimgaltgen_api_validation';
    
    /**
     * Credits transient key
     *
     * @var string
     */
    private $credits_transient_key = 'wsimgaltgen_credits';
    
    /**
     * Validation interval in seconds
     *
     * @var int
     */
    private $validation_interval = 3600; // Check every hour
    
    /**
     * Credits interval in seconds
     *
     * @var int
     */
    private $credits_interval = 3600; // Check credits every hour

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        
        // Add API validation check on admin init
        add_action('admin_init', array($this, 'check_api_key_validity'));
        
        // Add admin notice if API key is invalid
        add_action('admin_notices', array($this, 'show_api_validation_notice'));
        
        // Handle API key deactivation
        add_action('wp_ajax_wsimgaltgen_deactivate_api_key', array($this, 'deactivate_api_key'));
    }

    /**
     * Add settings page
     */
    public function add_settings_page() {
        add_options_page(
            __('WS Image Alt Text Generator', 'ws-image-alt-text-generator'),
            __('WS Image Alt Text Generator', 'ws-image-alt-text-generator'),
            'manage_options',
            'ws-image-alt-text-generator',
            array($this, 'render_settings_page')
        );
    }

	/**
     * Register settings
     */
    public function register_settings() {
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_api_key', array(
            'type' => 'string',
            'sanitize_callback' => array($this, 'validate_api_key')
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_language', array(
            'type' => 'string',
            'default' => 'en',
            'sanitize_callback' => 'sanitize_text_field',
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_generate_title', array(
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting'),
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_generate_alt', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting'),
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_generate_description', array(
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting'),
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_generate_caption', array(
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting'),
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_use_seo_keywords', array(
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting')
        ));
        
        register_setting('wsimgaltgen_settings', 'wsimgaltgen_auto_generate_on_upload', array(
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => array($this, 'sanitize_boolean_setting')
        ));
    }

    /**
     * Sanitize boolean setting to ensure consistent storage
     * * @param mixed $value The value to sanitize
     * @return boolean Sanitized boolean value
     */
    public function sanitize_boolean_setting($value) {
        // Convert various "truthy/falsy" values to actual booleans
        if ($value === '1' || $value === 1 || $value === 'true' || $value === 'yes' || $value === 'on' || $value === true) {
            return true; // Store as actual boolean true
        }
        
        return false; // Store as actual boolean false
    }

    /**
     * Check API key validity
     */
    public function check_api_key_validity() {
        // Only check in admin area
        if (!is_admin()) {
            return;
        }

        $api_key = get_option('wsimgaltgen_api_key', '');
        if (empty($api_key)) {
            return;
        }

        // Check if we need to validate (transient expired)
        if (false === get_transient($this->validation_transient_key)) {
            $api = new WSIMGALTGEN_API();
            $result = $api->validate_key($api_key);
            
            if (!$result['is_valid']) {
                // Delete the invalid API key
                delete_option('wsimgaltgen_api_key');
                // Store the error message
                update_option('wsimgaltgen_api_error', $result['message']);
            } else {
                // Clear any existing error message
                delete_option('wsimgaltgen_api_error');
            }

            // Set transient to prevent checking too frequently
            set_transient($this->validation_transient_key, true, $this->validation_interval);
        }
    }

    /**
     * Show API validation notice
     */
    public function show_api_validation_notice() {
        $error_message = get_option('wsimgaltgen_api_error');
        
        if (!empty($error_message)) {
            ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <strong><?php esc_html_e('Image Alt Text Generator:', 'ws-image-alt-text-generator'); ?></strong> 
                    <?php echo esc_html($error_message); ?>
                    <a href="<?php echo esc_url(admin_url('options-general.php?page=ws-image-alt-text-generator')); ?>">
                        <?php esc_html_e('Update API Key', 'ws-image-alt-text-generator'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Validate API key
     *
     * @param string $api_key The API key to validate
     * @return string The validated API key or the old one if validation fails
     */
    public function validate_api_key($api_key) {
        // Delete the transient to force immediate recheck
        delete_transient($this->validation_transient_key);
        delete_transient($this->credits_transient_key);
        
        if (empty($api_key)) {
            add_settings_error(
                'wsimgaltgen_api_key',
                'invalid_api_key',
                __('API key cannot be empty.', 'ws-image-alt-text-generator'),
                'error'
            );
            return '';
        }

        // Check if this is the same key as before
        $current_key = get_option('wsimgaltgen_api_key', '');
        if ($api_key === $current_key) {
            // Don't show success message for unchanged key
            return $api_key;
        }

        $api = new WSIMGALTGEN_API();
        $result = $api->validate_key($api_key);

        if (!$result['is_valid']) {
            add_settings_error(
                'wsimgaltgen_api_key',
                'invalid_api_key',
                sprintf(__('Invalid API key: %s', 'ws-image-alt-text-generator'), $result['message']),
                'error'
            );
            update_option('wsimgaltgen_api_error', $result['message']);
            return get_option('wsimgaltgen_api_key', ''); // Keep old value
        }

        // Clear any existing error message on successful validation
        delete_option('wsimgaltgen_api_error');
        
        // Fetch credits information
        $credits_info = $api->get_credits($api_key);
        
        // Success message with credits if available
        $success_message = __('API key validated successfully!', 'ws-image-alt-text-generator');
        if ($credits_info && isset($credits_info['credits'])) {
            $success_message .= sprintf(__(' Available credits: %s', 'ws-image-alt-text-generator'), $credits_info['credits']);
        }
        
        add_settings_error(
                'wsimgaltgen_api_key',
            'valid_api_key',
            $success_message,
            'success'
        );

        return $api_key;
    }

    /**
     * Get current credits
     *
     * @return int|null The number of credits or null if unavailable
     */
    public function get_current_credits() {
        $api_key = get_option('wsimgaltgen_api_key', '');
        if (empty($api_key)) {
            return null;
        }
        
        $api = new WSIMGALTGEN_API();
        $credits_info = $api->get_credits($api_key);
        
        if (!$credits_info || !isset($credits_info['credits'])) {
            return null;
        }
        
        return $credits_info['credits'];
    }

    /**
     * Deactivate API key
     */
    public function deactivate_api_key() {
        // Verify nonce with sanitization
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'wsimgaltgen-nonce')) {
            wp_send_json_error(__('Security check failed', 'ws-image-alt-text-generator'));
            return;
        }

        // Verify user has appropriate capability
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized access', 'ws-image-alt-text-generator'));
            return;
        }

        $api_key = get_option('wsimgaltgen_api_key', '');
        if (empty($api_key)) {
            wp_send_json_error(__('No API key found to deactivate', 'ws-image-alt-text-generator'));
            return;
        }

        // Call the API to deactivate the key
        $api = new WSIMGALTGEN_API();
        $result = $api->deactivate_key($api_key);
        
        // Delete the API key and related options regardless of the API response
        delete_option('wsimgaltgen_api_key');
        delete_option('wsimgaltgen_api_error');
        delete_transient($this->validation_transient_key);
        delete_transient($this->credits_transient_key);

        wp_send_json_success(__('API key deactivated successfully', 'ws-image-alt-text-generator'));
    }

    /**
     * Get available languages for alt text generation
     *
     * @return array Array of languages with code => name
     */
    public function get_available_languages() {
        return array(
            'en' => __('English', 'ws-image-alt-text-generator'),
            'de' => __('German', 'ws-image-alt-text-generator'),
            'es' => __('Spanish', 'ws-image-alt-text-generator'),
            'fr' => __('French', 'ws-image-alt-text-generator'),
            'it' => __('Italian', 'ws-image-alt-text-generator'),
            'pt' => __('Portuguese', 'ws-image-alt-text-generator'),
            'nl' => __('Dutch', 'ws-image-alt-text-generator'),
            'pl' => __('Polish', 'ws-image-alt-text-generator'),
            'ru' => __('Russian', 'ws-image-alt-text-generator'),
            'ja' => __('Japanese', 'ws-image-alt-text-generator'),
            'zh' => __('Chinese', 'ws-image-alt-text-generator'),
            'ko' => __('Korean', 'ws-image-alt-text-generator'),
            'ar' => __('Arabic', 'ws-image-alt-text-generator'),
            'tr' => __('Turkish', 'ws-image-alt-text-generator'),
            'hi' => __('Hindi', 'ws-image-alt-text-generator'),
            'sv' => __('Swedish', 'ws-image-alt-text-generator'),
            'da' => __('Danish', 'ws-image-alt-text-generator'),
            'fi' => __('Finnish', 'ws-image-alt-text-generator'),
            'no' => __('Norwegian', 'ws-image-alt-text-generator'),
            'cs' => __('Czech', 'ws-image-alt-text-generator'),
            'hu' => __('Hungarian', 'ws-image-alt-text-generator'),
            'ro' => __('Romanian', 'ws-image-alt-text-generator'),
            'el' => __('Greek', 'ws-image-alt-text-generator'),
            'th' => __('Thai', 'ws-image-alt-text-generator'),
            'vi' => __('Vietnamese', 'ws-image-alt-text-generator'),
            'uk' => __('Ukrainian', 'ws-image-alt-text-generator'),
            'id' => __('Indonesian', 'ws-image-alt-text-generator'),
            'ms' => __('Malay', 'ws-image-alt-text-generator'),
            'he' => __('Hebrew', 'ws-image-alt-text-generator'),
            'bg' => __('Bulgarian', 'ws-image-alt-text-generator')
        );
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        // Only show settings errors once
        settings_errors('wsimgaltgen_api_key', false, true);
        
        $current_language = get_option('wsimgaltgen_language', 'en');
        $api_key = get_option('wsimgaltgen_api_key', '');
        $generate_title = get_option('wsimgaltgen_generate_title', false);
        $generate_alt = get_option('wsimgaltgen_generate_alt', true);
        $generate_description = get_option('wsimgaltgen_generate_description', false);
        $generate_caption = get_option('wsimgaltgen_generate_caption', false);
        $auto_generate_on_upload = get_option('wsimgaltgen_auto_generate_on_upload', false);
        $credits = $this->get_current_credits();
        $languages = $this->get_available_languages();
        
        ?>
        <div class="wrap ws-settings-page">
            <h1><?php esc_html_e('Image Alt Text Generator by Winning Solutions', 'ws-image-alt-text-generator'); ?></h1>
            
            <div class="ws-image-alt-text-generator-container">
                <div class="ws-settings-section">
                    <form method="post" action="options.php">
                        <?php settings_fields('wsimgaltgen_settings'); ?>
                        
                        <div class="ws-settings-card">
                            <div class="ws-settings-card-header">
                                <h2><?php esc_html_e('API Settings', 'ws-image-alt-text-generator'); ?></h2>
                                <p class="ws-settings-description"><?php esc_html_e('Enter your API key to activate the service', 'ws-image-alt-text-generator'); ?></p>
                            </div>
                            <div class="ws-settings-card-content">
                                <div class="ws-settings-field">
                                    <label class="ws-settings-label" for="wsimgaltgen_api_key"><?php esc_html_e('API Key', 'ws-image-alt-text-generator'); ?></label>
                                    <div class="ws-api-key-container">
                                        <div class="ws-api-key-input-wrapper">
                                            <input 
                                                type="password" 
                                                id="wsimgaltgen_api_key"
                                                name="wsimgaltgen_api_key" 
                                                value="<?php echo esc_attr($api_key); ?>"
                                                class="regular-text"
                                                placeholder="<?php esc_attr_e('Enter your API key', 'ws-image-alt-text-generator'); ?>"
                                            >
                                            <button type="button" class="ws-save-api-key-button" style="display: none;">
                                                <?php esc_html_e('Save Settings', 'ws-image-alt-text-generator'); ?>
                                            </button>
                                        </div>
                                        <?php if (!empty($api_key)) : ?>
                                            <button type="button" class="button button-secondary ws-deactivate-api-key">
                                                <?php esc_html_e('Deactivate API Key', 'ws-image-alt-text-generator'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <p class="ws-setting-help"><?php esc_html_e('Enter the API key provided by Image Alt Text Generator', 'ws-image-alt-text-generator'); ?></p>
                                    
                                    <?php if (!empty($api_key) && $credits !== null) : ?>
                                        <div class="ws-credits-info">
                                            <p><strong><?php esc_html_e('Available Credits:', 'ws-image-alt-text-generator'); ?></strong> <?php echo esc_html($credits); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="ws-settings-card">
                            <div class="ws-settings-card-header">
                                <h2><?php esc_html_e('Language Settings', 'ws-image-alt-text-generator'); ?></h2>
                                <p class="ws-settings-description"><?php esc_html_e('Choose the language for generated text', 'ws-image-alt-text-generator'); ?></p>
                            </div>
                            <div class="ws-settings-card-content">
                                <div class="ws-settings-field">
                                    <label class="ws-settings-label" for="wsimgaltgen_language"><?php esc_html_e('Language', 'ws-image-alt-text-generator'); ?></label>
                                    <select 
                                        id="wsimgaltgen_language" 
                                        name="wsimgaltgen_language" 
                                        class="ws-settings-select"
                                    >
                                        <?php foreach ($languages as $code => $name) : ?>
                                            <option value="<?php echo esc_attr($code); ?>" <?php selected($current_language, $code); ?>>
                                                <?php echo esc_html($name); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="ws-settings-card">
                            <div class="ws-settings-card-header">
                                <h2><?php esc_html_e('Generation Settings', 'ws-image-alt-text-generator'); ?></h2>
                                <p class="ws-settings-description"><?php esc_html_e('Choose which fields should be generated', 'ws-image-alt-text-generator'); ?></p>
                            </div>
                            <div class="ws-settings-card-content">
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_generate_title" name="wsimgaltgen_generate_title" value="1" <?php checked($generate_title, true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Generate Title', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                        <p class="ws-setting-help"><?php esc_html_e('Generate image titles automatically', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_generate_alt" name="wsimgaltgen_generate_alt" value="1" <?php checked($generate_alt, true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Generate Alt Text', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                        <p class="ws-setting-help"><?php esc_html_e('Generate alt text for better accessibility and SEO', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_generate_description" name="wsimgaltgen_generate_description" value="1" <?php checked($generate_description, true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Generate Description', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                <p class="ws-setting-help"><?php esc_html_e('Generate image descriptions', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_generate_caption" name="wsimgaltgen_generate_caption" value="1" <?php checked($generate_caption, true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Generate Caption', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                        <p class="ws-setting-help"><?php esc_html_e('Generate short image captions (one sentence that appears below the image)', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_use_seo_keywords" name="wsimgaltgen_use_seo_keywords" value="1" <?php checked(get_option('wsimgaltgen_use_seo_keywords', true), true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Use SEO Keywords', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                        <p class="ws-setting-help"><?php esc_html_e('Include focus keywords from SEO plugins when generating alt text', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                                
                                <div class="ws-settings-field">
                                    <div class="ws-toggle-wrapper">
                                        <div class="ws-settings-field-group">
                                            <label class="ws-alt-toggle-label">
                                                <div class="ws-alt-toggle-container">
                                                    <label class="ws-alt-toggle-switch">
                                                        <input type="checkbox" id="wsimgaltgen_auto_generate_on_upload" name="wsimgaltgen_auto_generate_on_upload" value="1" <?php checked($auto_generate_on_upload, true); ?>>
                                                        <span class="ws-alt-toggle-slider"></span>
                                                    </label>
                                                </div>
                                                <span class="ws-alt-toggle-text"><?php esc_html_e('Auto-generate on Upload', 'ws-image-alt-text-generator'); ?></span>
                                            </label>
                                        </div>
                                        <p class="ws-setting-help"><?php esc_html_e('Automatically generate alt text when images are uploaded to the media library', 'ws-image-alt-text-generator'); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>


                        <?php submit_button(__('Save Settings', 'ws-image-alt-text-generator'), 'ws-primary'); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
}