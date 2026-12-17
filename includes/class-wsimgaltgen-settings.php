<?php
/**
 * Settings management for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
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
	private $validation_interval = 3600; // Check every hour.

	/**
	 * Credits interval in seconds
	 *
	 * @var int
	 */
	private $credits_interval = 3600; // Check credits every hour.

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		// Add API validation check on admin init.
		add_action( 'admin_init', array( $this, 'check_api_key_validity' ) );

		// Add admin notice if API key is invalid.
		add_action( 'admin_notices', array( $this, 'show_api_validation_notice' ) );

		// Handle API key deactivation.
		add_action( 'wp_ajax_wsimgaltgen_deactivate_api_key', array( $this, 'deactivate_api_key' ) );

		add_action( 'wp_ajax_wsimgaltgen_refresh_credits', array( $this, 'refresh_credits' ) );
	}

	/**
	 * Add settings page
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'WS Image Alt Text Generator', 'ws-image-alt-text-generator' ),
			__( 'WS Image Alt Text Generator', 'ws-image-alt-text-generator' ),
			'manage_options',
			'ws-image-alt-text-generator',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings
	 */
	public function register_settings() {
		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_api_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'validate_api_key' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_language',
			array(
				'type'              => 'string',
				'default'           => 'en',
				'sanitize_callback' => array( $this, 'sanitize_language' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_generate_title',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_generate_alt',
			array(
				'type'              => 'boolean',
				'default'           => true,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_generate_description',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_generate_caption',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_use_seo_keywords',
			array(
				'type'              => 'boolean',
				'default'           => true,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);

		register_setting(
			'wsimgaltgen_settings',
			'wsimgaltgen_auto_generate_on_upload',
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( $this, 'sanitize_boolean_setting' ),
			)
		);
	}

	/**
	 * Sanitize the language setting.
	 *
	 * Only language codes from get_available_languages() are stored. Any other
	 * value falls back to English, as the generation code already does.
	 *
	 * @param mixed $value The submitted language code.
	 * @return string A supported language code.
	 */
	public function sanitize_language( $value ) {
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';

		if ( array_key_exists( $value, $this->get_available_languages() ) ) {
			return $value;
		}

		return 'en';
	}

	/**
	 * Sanitize boolean setting to ensure consistent storage.
	 *
	 * @param mixed $value The value to sanitize.
	 * @return boolean Sanitized boolean value.
	 */
	public function sanitize_boolean_setting( $value ) {
		// Convert various "truthy/falsy" values to actual booleans.
		if ( '1' === $value || 1 === $value || 'true' === $value || 'yes' === $value || 'on' === $value || true === $value ) {
			return true; // Store as actual boolean true.
		}

		return false; // Store as actual boolean false.
	}

	/**
	 * Check API key validity
	 */
	public function check_api_key_validity() {
		// Only administrators on normal admin pages trigger the remote check.
		if ( ! is_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_key = get_option( 'wsimgaltgen_api_key', '' );
		if ( empty( $api_key ) ) {
			return;
		}

		// Check if we need to validate (transient expired).
		if ( false === get_transient( $this->validation_transient_key ) ) {
			$api    = new WSIMGALTGEN_API();
			$result = $api->validate_key( $api_key );

			if ( ! $result['is_valid'] ) {
				$stored_message = trim( preg_replace( '/\s+/', ' ', $this->winningsolutions_strip_service_urls( $result['message'] ) ) );
				update_option( 'wsimgaltgen_api_error', $stored_message );
			} else {
				// Clear any existing error message.
				delete_option( 'wsimgaltgen_api_error' );
			}

			// Set transient to prevent checking too frequently.
			set_transient( $this->validation_transient_key, true, $this->validation_interval );
		}
	}

	/**
	 * Strip service URLs from a message so they are not rendered in the UI.
	 *
	 * @param string $message Message that may contain URLs.
	 * @return string Message with service URLs removed.
	 */
	private function winningsolutions_strip_service_urls( $message ) {
		return preg_replace( '#https?://[^\s]+\.supabase\.co[^\s]*#', '', $message );
	}

	/**
	 * Show API validation notice
	 */
	public function show_api_validation_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$error_message = get_option( 'wsimgaltgen_api_error' );

		if ( ! empty( $error_message ) ) {
			$error_message = $this->winningsolutions_strip_service_urls( $error_message );
			$error_message = trim( preg_replace( '/\s+/', ' ', $error_message ) );
			?>
			<div class="notice notice-error is-dismissible">
				<p>
					<strong><?php esc_html_e( 'Image Alt Text Generator:', 'ws-image-alt-text-generator' ); ?></strong> 
					<?php echo esc_html( $error_message ); ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=ws-image-alt-text-generator' ) ); ?>">
						<?php esc_html_e( 'Update API Key', 'ws-image-alt-text-generator' ); ?>
					</a>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Validate API key
	 *
	 * @param string $api_key The API key to validate.
	 * @return string The validated API key or the old one if validation fails
	 */
	public function validate_api_key( $api_key ) {
		$api_key = is_string( $api_key ) ? trim( sanitize_text_field( $api_key ) ) : '';

		// Delete the transient to force immediate recheck.
		delete_transient( $this->validation_transient_key );
		delete_transient( $this->credits_transient_key );

		$current_key = get_option( 'wsimgaltgen_api_key', '' );

		if ( empty( $api_key ) ) {
			if ( ! empty( $current_key ) ) {
				return $current_key;
			}

			add_settings_error(
				'wsimgaltgen_api_key',
				'invalid_api_key',
				__( 'API key cannot be empty.', 'ws-image-alt-text-generator' ),
				'error'
			);
			return '';
		}

		// Check if this is the same key as before.
		if ( $api_key === $current_key ) {
			// Don't show success message for unchanged key.
			return $api_key;
		}

		$api    = new WSIMGALTGEN_API();
		$result = $api->validate_key( $api_key );

		if ( ! $result['is_valid'] ) {
			$display_message = $this->winningsolutions_strip_service_urls( $result['message'] );
			$display_message = trim( preg_replace( '/\s+/', ' ', $display_message ) );
			add_settings_error(
				'wsimgaltgen_api_key',
				'invalid_api_key',
				/* translators: %s: error message returned by the API. */
				sprintf( __( 'Invalid API key: %s', 'ws-image-alt-text-generator' ), $display_message ),
				'error'
			);
			$stored_message = trim( preg_replace( '/\s+/', ' ', $this->winningsolutions_strip_service_urls( $result['message'] ) ) );
			update_option( 'wsimgaltgen_api_error', $stored_message );
			return get_option( 'wsimgaltgen_api_key', '' ); // Keep old value.
		}

		// Clear any existing error message on successful validation.
		delete_option( 'wsimgaltgen_api_error' );

		// Fetch credits information.
		$credits_info = $api->get_credits( $api_key );

		// Success message with credits if available.
		$success_message = __( 'API key validated successfully!', 'ws-image-alt-text-generator' );
		if ( $credits_info && isset( $credits_info['credits'] ) ) {
			/* translators: %s: number of available credits. */
			$success_message .= sprintf( __( ' Available credits: %s', 'ws-image-alt-text-generator' ), $credits_info['credits'] );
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
	 * @param bool $force_refresh Skip transient cache.
	 * @return int|null The number of credits or null if unavailable.
	 */
	public function get_current_credits( $force_refresh = false ) {
		$api_key = get_option( 'wsimgaltgen_api_key', '' );
		if ( empty( $api_key ) ) {
			return null;
		}

		$api          = new WSIMGALTGEN_API();
		$credits_info = $api->get_credits( $api_key, $force_refresh );

		if ( ! $credits_info || ! isset( $credits_info['credits'] ) ) {
			return null;
		}

		return (int) $credits_info['credits'];
	}

	/**
	 * AJAX: refresh credits for settings page display.
	 */
	public function refresh_credits() {
		if ( ! check_ajax_referer( 'wsimgaltgen-nonce', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed', 'ws-image-alt-text-generator' ) );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized access', 'ws-image-alt-text-generator' ) );
			return;
		}

		// Read through the shared credits cache. See WSIMGALTGEN_API::get_credits().
		wp_send_json_success(
			array(
				'credits' => $this->get_current_credits(),
			)
		);
	}

	/**
	 * Deactivate API key
	 */
	public function deactivate_api_key() {
		// Verify nonce with sanitization.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wsimgaltgen-nonce' ) ) {
			wp_send_json_error( __( 'Security check failed', 'ws-image-alt-text-generator' ) );
			return;
		}

		// Verify user has appropriate capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized access', 'ws-image-alt-text-generator' ) );
			return;
		}

		$api_key = get_option( 'wsimgaltgen_api_key', '' );
		if ( empty( $api_key ) ) {
			wp_send_json_error( __( 'No API key found to deactivate', 'ws-image-alt-text-generator' ) );
			return;
		}

		// Call the API to deactivate the key.
		$api    = new WSIMGALTGEN_API();
		$result = $api->deactivate_key( $api_key );

		// Delete the API key and related options regardless of the API response.
		delete_option( 'wsimgaltgen_api_key' );
		delete_option( 'wsimgaltgen_api_error' );
		delete_transient( $this->validation_transient_key );
		delete_transient( $this->credits_transient_key );
		delete_transient( 'wsimgaltgen_credits_lock' );
		delete_option( 'wsimgaltgen_credits_last' );

		wp_send_json_success( __( 'API key deactivated successfully', 'ws-image-alt-text-generator' ) );
	}

	/**
	 * Get available languages for alt text generation
	 *
	 * @return array Array of languages with code => name
	 */
	public function get_available_languages() {
		return array(
			'en' => __( 'English', 'ws-image-alt-text-generator' ),
			'de' => __( 'German', 'ws-image-alt-text-generator' ),
			'es' => __( 'Spanish', 'ws-image-alt-text-generator' ),
			'fr' => __( 'French', 'ws-image-alt-text-generator' ),
			'it' => __( 'Italian', 'ws-image-alt-text-generator' ),
			'pt' => __( 'Portuguese', 'ws-image-alt-text-generator' ),
			'nl' => __( 'Dutch', 'ws-image-alt-text-generator' ),
			'pl' => __( 'Polish', 'ws-image-alt-text-generator' ),
			'ru' => __( 'Russian', 'ws-image-alt-text-generator' ),
			'ja' => __( 'Japanese', 'ws-image-alt-text-generator' ),
			'zh' => __( 'Chinese', 'ws-image-alt-text-generator' ),
			'ko' => __( 'Korean', 'ws-image-alt-text-generator' ),
			'ar' => __( 'Arabic', 'ws-image-alt-text-generator' ),
			'tr' => __( 'Turkish', 'ws-image-alt-text-generator' ),
			'hi' => __( 'Hindi', 'ws-image-alt-text-generator' ),
			'sv' => __( 'Swedish', 'ws-image-alt-text-generator' ),
			'da' => __( 'Danish', 'ws-image-alt-text-generator' ),
			'fi' => __( 'Finnish', 'ws-image-alt-text-generator' ),
			'no' => __( 'Norwegian', 'ws-image-alt-text-generator' ),
			'cs' => __( 'Czech', 'ws-image-alt-text-generator' ),
			'hu' => __( 'Hungarian', 'ws-image-alt-text-generator' ),
			'ro' => __( 'Romanian', 'ws-image-alt-text-generator' ),
			'el' => __( 'Greek', 'ws-image-alt-text-generator' ),
			'th' => __( 'Thai', 'ws-image-alt-text-generator' ),
			'vi' => __( 'Vietnamese', 'ws-image-alt-text-generator' ),
			'uk' => __( 'Ukrainian', 'ws-image-alt-text-generator' ),
			'id' => __( 'Indonesian', 'ws-image-alt-text-generator' ),
			'ms' => __( 'Malay', 'ws-image-alt-text-generator' ),
			'he' => __( 'Hebrew', 'ws-image-alt-text-generator' ),
			'bg' => __( 'Bulgarian', 'ws-image-alt-text-generator' ),
		);
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		// Only show settings errors once.
		settings_errors( 'wsimgaltgen_api_key', false, true );

		$current_language        = get_option( 'wsimgaltgen_language', 'en' );
		$api_key                 = get_option( 'wsimgaltgen_api_key', '' );
		$generate_title          = get_option( 'wsimgaltgen_generate_title', false );
		$generate_alt            = get_option( 'wsimgaltgen_generate_alt', true );
		$generate_description    = get_option( 'wsimgaltgen_generate_description', false );
		$generate_caption        = get_option( 'wsimgaltgen_generate_caption', false );
		$auto_generate_on_upload = get_option( 'wsimgaltgen_auto_generate_on_upload', false );
		$credits                 = ! empty( $api_key ) ? $this->get_current_credits() : null;
		$languages               = $this->get_available_languages();
		$has_saved_key           = ! empty( $api_key );

		?>
		<div class="wrap ws-settings-page">
			<h1 class="screen-reader-text"><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<hr class="wp-header-end">
			<div class="ws-image-alt-text-generator-container">
				<div class="ws-settings-section">
					<div class="ws-settings-brand">
						<a href="https://alt-text-generator.com/" target="_blank" rel="noopener noreferrer" class="ws-settings-brand-link">
							<img src="<?php echo esc_url( plugin_dir_url( WSIMGALTGEN_FILE ) . 'assets/images/AutoAlt-Text-Logo.svg' ); ?>" alt="<?php esc_attr_e( 'Auto Alt Text by Winning Solutions', 'ws-image-alt-text-generator' ); ?>" class="ws-settings-brand-logo" width="320" height="85" decoding="async">
							<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'ws-image-alt-text-generator' ); ?></span>
						</a>
					</div>
					<form method="post" action="options.php">
						<?php settings_fields( 'wsimgaltgen_settings' ); ?>
						
						<div class="ws-settings-card">
							<div class="ws-settings-card-header">
								<h2><?php esc_html_e( 'API Settings', 'ws-image-alt-text-generator' ); ?></h2>
								<p class="ws-settings-description"><?php esc_html_e( 'Enter your API key to activate the service', 'ws-image-alt-text-generator' ); ?></p>
							</div>
							<div class="ws-settings-card-content">
								<div class="ws-settings-field">
									<label class="ws-settings-label" for="wsimgaltgen_api_key"><?php esc_html_e( 'API Key', 'ws-image-alt-text-generator' ); ?></label>
									<div class="ws-api-key-container">
										<div class="ws-api-key-input-wrapper">
											<input
												type="password"
												id="wsimgaltgen_api_key"
												name="wsimgaltgen_api_key"
												value="<?php echo $has_saved_key ? '' : esc_attr( $api_key ); ?>"
												class="regular-text"
												<?php if ( $has_saved_key ) : ?>
													placeholder="&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;&#8226;"
												<?php else : ?>
													placeholder="<?php esc_attr_e( 'Enter your API key', 'ws-image-alt-text-generator' ); ?>"
												<?php endif; ?>
												aria-describedby="wsimgaltgen-api-key-help"
												<?php disabled( $has_saved_key ); ?>
											>
											<button type="button" class="ws-save-api-key-button ws-settings-btn ws-is-hidden">
												<?php esc_html_e( 'Save API key', 'ws-image-alt-text-generator' ); ?>
											</button>
											<button type="button" class="ws-deactivate-api-key ws-settings-btn <?php echo $has_saved_key ? 'ws-is-visible' : 'ws-is-hidden'; ?>">
												<?php esc_html_e( 'Deactivate API Key', 'ws-image-alt-text-generator' ); ?>
											</button>
										</div>
									</div>
									<p id="wsimgaltgen-api-key-help" class="ws-setting-help<?php echo $has_saved_key ? ' ws-is-hidden' : ''; ?>"><?php esc_html_e( 'Enter the API key provided by Image Alt Text Generator', 'ws-image-alt-text-generator' ); ?></p>
									
									<?php if ( ! empty( $api_key ) ) : ?>
										<div class="ws-credits-info">
											<p>
												<strong><?php esc_html_e( 'Available Credits:', 'ws-image-alt-text-generator' ); ?></strong>
												<span class="ws-credits-count"><?php echo null !== $credits ? esc_html( (string) $credits ) : esc_html( '—' ); ?></span>
											</p>
										</div>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<div class="ws-settings-card">
							<div class="ws-settings-card-header">
								<h2><?php esc_html_e( 'Language Settings', 'ws-image-alt-text-generator' ); ?></h2>
								<p class="ws-settings-description"><?php esc_html_e( 'Choose the language for generated text', 'ws-image-alt-text-generator' ); ?></p>
							</div>
							<div class="ws-settings-card-content">
								<div class="ws-settings-field">
									<label class="ws-settings-label" for="wsimgaltgen_language"><?php esc_html_e( 'Language', 'ws-image-alt-text-generator' ); ?></label>
									<select 
										id="wsimgaltgen_language" 
										name="wsimgaltgen_language" 
										class="ws-settings-select"
									>
										<?php foreach ( $languages as $code => $name ) : ?>
											<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $current_language, $code ); ?>>
												<?php echo esc_html( $name ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</div>
							</div>
						</div>

						<div class="ws-settings-card">
							<div class="ws-settings-card-header">
								<h2><?php esc_html_e( 'Generation Settings', 'ws-image-alt-text-generator' ); ?></h2>
								<p class="ws-settings-description"><?php esc_html_e( 'Choose which fields should be generated', 'ws-image-alt-text-generator' ); ?></p>
							</div>
							<div class="ws-settings-card-content">
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_generate_title">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_generate_title" name="wsimgaltgen_generate_title" value="1" <?php checked( $generate_title, true ); ?> aria-describedby="wsimgaltgen-generate-title-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Generate Title', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
										<p id="wsimgaltgen-generate-title-help" class="ws-setting-help"><?php esc_html_e( 'Generate image titles automatically', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
								
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_generate_alt">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_generate_alt" name="wsimgaltgen_generate_alt" value="1" <?php checked( $generate_alt, true ); ?> aria-describedby="wsimgaltgen-generate-alt-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Generate Alt Text', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
										<p id="wsimgaltgen-generate-alt-help" class="ws-setting-help"><?php esc_html_e( 'Generate alt text for better accessibility and SEO', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
								
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_generate_description">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_generate_description" name="wsimgaltgen_generate_description" value="1" <?php checked( $generate_description, true ); ?> aria-describedby="wsimgaltgen-generate-description-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Generate Description', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
								<p id="wsimgaltgen-generate-description-help" class="ws-setting-help"><?php esc_html_e( 'Generate image descriptions', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
								
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_generate_caption">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_generate_caption" name="wsimgaltgen_generate_caption" value="1" <?php checked( $generate_caption, true ); ?> aria-describedby="wsimgaltgen-generate-caption-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Generate Caption', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
										<p id="wsimgaltgen-generate-caption-help" class="ws-setting-help"><?php esc_html_e( 'Generate short image captions (one sentence that appears below the image)', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
								
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_use_seo_keywords">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_use_seo_keywords" name="wsimgaltgen_use_seo_keywords" value="1" <?php checked( get_option( 'wsimgaltgen_use_seo_keywords', true ), true ); ?> aria-describedby="wsimgaltgen-use-seo-keywords-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Use SEO Keywords', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
										<p id="wsimgaltgen-use-seo-keywords-help" class="ws-setting-help"><?php esc_html_e( 'Include focus keywords from SEO plugins when generating alt text', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
								
								<div class="ws-settings-field">
									<div class="ws-toggle-wrapper">
										<div class="ws-settings-field-group">
											<label class="ws-alt-toggle-label" for="wsimgaltgen_auto_generate_on_upload">
												<span class="ws-alt-toggle-container">
													<span class="ws-alt-toggle-switch">
														<input type="checkbox" id="wsimgaltgen_auto_generate_on_upload" name="wsimgaltgen_auto_generate_on_upload" value="1" <?php checked( $auto_generate_on_upload, true ); ?> aria-describedby="wsimgaltgen-auto-generate-help">
														<span class="ws-alt-toggle-slider" aria-hidden="true"></span>
													</span>
												</span>
												<span class="ws-alt-toggle-text"><?php esc_html_e( 'Auto-generate on Upload', 'ws-image-alt-text-generator' ); ?></span>
											</label>
										</div>
										<p id="wsimgaltgen-auto-generate-help" class="ws-setting-help"><?php esc_html_e( 'Automatically generate alt text when images are uploaded to the media library', 'ws-image-alt-text-generator' ); ?></p>
									</div>
								</div>
							</div>
						</div>


						<?php submit_button( __( 'Save Settings', 'ws-image-alt-text-generator' ), 'primary' ); ?>
						
						<div class="ws-powered-by-container">
							<a href="https://www.winning-solutions.de" target="_blank" rel="noopener noreferrer" class="ws-powered-by-link">
								<img src="<?php echo esc_url( plugin_dir_url( WSIMGALTGEN_FILE ) . 'assets/images/ws-icon.png' ); ?>" alt="" width="16" height="16" class="ws-logo">
								<span class="ws-powered-by-text"><?php esc_html_e( 'Powered by Winning Solutions', 'ws-image-alt-text-generator' ); ?></span>
								<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'ws-image-alt-text-generator' ); ?></span>
							</a>
						</div>						
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}
