<?php
/**
 * Admin UI functionality for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSIMGALTGEN_Admin
 * Handles admin UI and media library integration
 */
class WSIMGALTGEN_Admin {

	/**
	 * Transient key prefix for bulk processing queue.
	 *
	 * @var string
	 */
	private $bulk_queue_transient_prefix = 'wsimgaltgen_bulk_queue_';

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_generate_button' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_generate_alt_text' ), 10, 3 );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			add_action( 'wp_ajax_wsimgaltgen_debug_rankmath_keywords', array( $this, 'debug_rankmath_keywords' ) );
		}

		add_action( 'admin_notices', array( $this, 'display_compatibility_notice' ) );
	}

	/**
	 * Get transient key for the current user's bulk queue.
	 *
	 * @return string
	 */
	private function get_bulk_queue_transient_key() {
		return $this->bulk_queue_transient_prefix . get_current_user_id();
	}

	/**
	 * Check server compatibility for API requests.
	 *
	 * @return bool True if there's a compatibility issue, false otherwise.
	 */
	public function check_server_compatibility() {
		if ( function_exists( 'curl_init' ) ) {
			return false;
		}

		if ( ini_get( 'allow_url_fopen' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Display a warning notice if the server configuration is not optimal.
	 */
	public function display_compatibility_notice() {
		if ( $this->check_server_compatibility() ) {
			?>
			<div class="notice notice-warning is-dismissible">
				<p>
					<strong><?php esc_html_e( 'WS Image Alt Text Generator Warning:', 'ws-image-alt-text-generator' ); ?></strong>
					<?php
					echo wp_kses(
						__( 'Your server does not have the <strong>cURL</strong> PHP extension enabled, and <code>allow_url_fopen</code> is disabled. The plugin relies on one of these to facilitate quick communication with the image processing service. Please contact your hosting provider to enable the cURL extension for best performance, or enable <code>allow_url_fopen</code> in your <code>php.ini</code> file. Note: If both are not available, the plugin will fall back to attempting a direct socket connection. This may fail, but it may also still work.', 'ws-image-alt-text-generator' ),
						array(
							'strong' => array(),
							'code'   => array(),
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
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'post.php' !== $hook && 'upload.php' !== $hook && 'settings_page_ws-image-alt-text-generator' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'ws-image-alt-text-generator',
			plugin_dir_url( WSIMGALTGEN_FILE ) . 'assets/css/ws-image-alt-text-generator.css',
			array(),
			WSIMGALTGEN_VERSION
		);

		wp_enqueue_script(
			'ws-image-alt-text-generator',
			plugin_dir_url( WSIMGALTGEN_FILE ) . 'assets/js/ws-image-alt-text-generator.js',
			array( 'jquery', 'wp-a11y', 'wp-i18n' ),
			WSIMGALTGEN_VERSION,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'ws-image-alt-text-generator', 'ws-image-alt-text-generator' );
		}

		$bulk_queue = array();
		if ( 'upload.php' === $hook && isset( $_GET['wsimgaltgen_bulk'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['wsimgaltgen_bulk'] ) ) ) {
			$stored_queue = get_transient( $this->get_bulk_queue_transient_key() );
			if ( is_array( $stored_queue ) ) {
				$bulk_queue = array_map( 'absint', $stored_queue );
				delete_transient( $this->get_bulk_queue_transient_key() );
			}
		}

		wp_localize_script(
			'ws-image-alt-text-generator',
			'wsAltTextGenerator',
			array(
				'ajaxurl'             => admin_url( 'admin-ajax.php' ),
				'nonce'               => wp_create_nonce( 'wsimgaltgen-nonce' ),
				'timeout'             => 30000,
				'isUploadPage'        => ( 'upload.php' === $hook ),
				'isSettingsPage'      => ( 'settings_page_ws-image-alt-text-generator' === $hook ),
				'creditsPollInterval' => 20000,
				'creditsUnavailable'  => __( 'Unavailable', 'ws-image-alt-text-generator' ),
				'bulkJsReady'         => false,
				'bulkQueue'           => $bulk_queue,
				'bulkResume'          => ! empty( $bulk_queue ),
				'hasSavedApiKey'      => ! empty( get_option( 'wsimgaltgen_api_key', '' ) ),
				'i18n'                => array(
					'processing'           => __( 'Generating alt-text...', 'ws-image-alt-text-generator' ),
					'remaining'            => __( 'Remaining: ', 'ws-image-alt-text-generator' ),
					'completed'            => __( 'Completed: ', 'ws-image-alt-text-generator' ),
					'stop'                 => __( 'Stop Processing', 'ws-image-alt-text-generator' ),
					'stopped'              => __( 'Processing stopped', 'ws-image-alt-text-generator' ),
					'finished'             => __( 'All images processed successfully!', 'ws-image-alt-text-generator' ),
					'confirmDeactivate'    => __( 'Are you sure you want to deactivate this API key? This action cannot be undone.', 'ws-image-alt-text-generator' ),
					'deactivating'         => __( 'Deactivating...', 'ws-image-alt-text-generator' ),
					'deactivateError'      => __( 'Error deactivating API key', 'ws-image-alt-text-generator' ),
					'selectOneImage'       => __( 'Please select at least one image.', 'ws-image-alt-text-generator' ),
					'bulkGenerating'       => __( 'Generating images... please wait', 'ws-image-alt-text-generator' ),
					'generatingButton'     => __( 'Generating...', 'ws-image-alt-text-generator' ),
					'generatingSingle'     => __( 'Please do not close this page while generating...', 'ws-image-alt-text-generator' ),
					'generateSuccess'      => __( 'Successfully generated and updated alt text and title!<br>PLEASE RELOAD THE PAGE', 'ws-image-alt-text-generator' ),
					'keywordsUsed'         => __( '✓ Keywords have been used to enhance the alt text', 'ws-image-alt-text-generator' ),
					'keywordsUsedSr'       => __( 'Keywords have been used to enhance the alt text', 'ws-image-alt-text-generator' ),
					'keywordsNotFound'     => __( 'ℹ️ No keywords were found to enhance the alt text', 'ws-image-alt-text-generator' ),
					'keywordsNotFoundSr'   => __( 'No keywords were found to enhance the alt text', 'ws-image-alt-text-generator' ),
					'keywordsFoundLabel'   => __( 'Keywords found', 'ws-image-alt-text-generator' ),
					'keywordsMissingLabel' => __( 'No keywords found', 'ws-image-alt-text-generator' ),
					'errorPrefix'          => __( 'Error: ', 'ws-image-alt-text-generator' ),
					'generateError'        => __( 'Failed to generate alt text. Please try again.', 'ws-image-alt-text-generator' ),
					'generateButton'       => __( 'Generate Alt Text', 'ws-image-alt-text-generator' ),
					'clearQueueConfirm'    => __( 'Are you sure you want to clear the upload queue? This will remove all pending images from automatic processing.', 'ws-image-alt-text-generator' ),
					'clearing'             => __( 'Clearing...', 'ws-image-alt-text-generator' ),
					'saveApiKey'           => __( 'Save API key', 'ws-image-alt-text-generator' ),
					'savingApiKey'         => __( 'Saving API key...', 'ws-image-alt-text-generator' ),
					'insufficientCredits'  => __( 'Not enough credits available to generate alt text. Please add credits or try again later.', 'ws-image-alt-text-generator' ),
					'invalidApiKey'        => __( 'Invalid API key. Please check your API key and try again.', 'ws-image-alt-text-generator' ),
					'bulkPartialSuccess'   => __( '%1$s of %2$s images succeeded; %3$s failed.', 'ws-image-alt-text-generator' ),
					'bulkStoppedCredits'   => __( 'Bulk processing stopped: not enough credits available.', 'ws-image-alt-text-generator' ),
					'bulkProgressLabel'    => __( 'Bulk alt text generation progress', 'ws-image-alt-text-generator' ),
				),
			)
		);
	}

	/**
	 * Allowed HTML for attachment field markup.
	 *
	 * @return array
	 */
	private function get_attachment_field_allowed_html() {
		return array(
			'div'    => array(
				'class'            => true,
				'role'             => true,
				'aria-live'        => true,
				'aria-atomic'      => true,
				'aria-hidden'      => true,
				'aria-label'       => true,
				'aria-busy'        => true,
				'aria-describedby' => true,
				'id'               => true,
			),
			'button' => array(
				'type'               => true,
				'class'              => true,
				'data-attachment-id' => true,
				'aria-busy'          => true,
				'aria-describedby'   => true,
			),
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'strong' => array(),
			'a'      => array(
				'href' => true,
			),
			'br'     => array(),
			'small'  => array(),
		);
	}

	/**
	 * Add generate button to attachment fields
	 *
	 * @param array  $form_fields Form fields array.
	 * @param object $post Post object.
	 * @return array Modified form fields.
	 */
	public function add_generate_button( $form_fields, $post ) {
		if ( 0 !== strpos( $post->post_mime_type, 'image' ) ) {
			return $form_fields;
		}

		$use_seo_keywords = (bool) get_option( 'wsimgaltgen_use_seo_keywords', true );
		$keywords_html    = '';
		$status_id        = 'ws-status-' . (int) $post->ID;

		if ( $use_seo_keywords ) {
			$seo            = new WSIMGALTGEN_SEO();
			$keywords       = $seo->get_keywords( $post->ID );
			$keywords_text  = ! empty( $keywords ) ? implode( ', ', $keywords ) : __( 'No keywords found', 'ws-image-alt-text-generator' );
			$keywords_class = ! empty( $keywords ) ? 'has-keywords' : 'no-keywords';
			$keywords_label = ! empty( $keywords )
				? __( 'Keywords found', 'ws-image-alt-text-generator' )
				: __( 'No keywords found', 'ws-image-alt-text-generator' );

			$parent_title = '';
			$parent_id    = wp_get_post_parent_id( $post->ID );
			if ( $parent_id ) {
				$parent_post = get_post( $parent_id );
				if ( $parent_post ) {
					$parent_title = sprintf(
						' <span class="parent-info">(from: <a href="%1$s">%2$s</a>)</span>',
						esc_url( get_edit_post_link( $parent_id ) ),
						esc_html( $parent_post->post_title )
					);
				}
			}

			$keywords_html = sprintf(
				'<div class="ws-keywords-info %1$s" aria-label="%2$s"><strong>%3$s</strong> <span class="ws-keywords-text">%4$s</span>%5$s</div>',
				esc_attr( $keywords_class ),
				esc_attr( $keywords_label ),
				esc_html__( 'Keywords:', 'ws-image-alt-text-generator' ),
				esc_html( $keywords_text ),
				$parent_title
			);
		}

		$html = sprintf(
			'<div class="ws-alt-text-container">
				<button type="button" class="button ws-generate-alt-text" data-attachment-id="%1$d" aria-describedby="%2$s">
					<span class="button-text">%3$s</span>
					<span class="spinner ws-generate-spinner" aria-hidden="true"></span>
				</button>
				<div id="%2$s" class="ws-status-message is-hidden" role="status" aria-live="polite" aria-atomic="true"></div>
				%4$s
			</div>',
			(int) $post->ID,
			esc_attr( $status_id ),
			esc_html__( 'Generate Alt Text', 'ws-image-alt-text-generator' ),
			$keywords_html
		);

		$form_fields['ws_generate_alt_text'] = array(
			'label' => __( 'Alt text generation', 'ws-image-alt-text-generator' ),
			'input' => 'html',
			'html'  => wp_kses( $html, $this->get_attachment_field_allowed_html() ),
		);

		return $form_fields;
	}

	/**
	 * Register bulk action
	 *
	 * @param array $bulk_actions Array of bulk actions.
	 * @return array Modified bulk actions.
	 */
	public function register_bulk_action( $bulk_actions ) {
		if ( isset( $bulk_actions['edit'] ) ) {
			unset( $bulk_actions['edit'] );
		}
		$bulk_actions['generate_alt_text'] = __( 'Generate Alt Text', 'ws-image-alt-text-generator' );
		return $bulk_actions;
	}

	/**
	 * Handle bulk generate alt text when JS interception did not run (fallback).
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Selected bulk action.
	 * @param array  $post_ids    Attachment IDs.
	 * @return string Redirect URL.
	 */
	public function handle_bulk_generate_alt_text( $redirect_to, $doaction, $post_ids ) {
		if ( 'generate_alt_text' !== $doaction ) {
			return $redirect_to;
		}

		check_admin_referer( 'bulk-media' );

		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect_to;
		}

		$allowed_ids = array();
		foreach ( (array) $post_ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || ! wp_attachment_is_image( $post_id ) ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$allowed_ids[] = $post_id;
		}

		if ( empty( $allowed_ids ) ) {
			return $redirect_to;
		}

		set_transient( $this->get_bulk_queue_transient_key(), $allowed_ids, HOUR_IN_SECONDS );

		return add_query_arg(
			array(
				'wsimgaltgen_bulk' => '1',
				'count'            => count( $allowed_ids ),
			),
			admin_url( 'upload.php' )
		);
	}

	/**
	 * Debug RankMath keywords
	 */
	public function debug_rankmath_keywords() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wsimgaltgen-nonce' ) ) {
			wp_send_json_error( __( 'Security check failed', 'ws-image-alt-text-generator' ) );
		}

		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Unauthorized access', 'ws-image-alt-text-generator' ) );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$post_id       = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		if ( ! $attachment_id ) {
			wp_send_json_error( __( 'Invalid attachment ID', 'ws-image-alt-text-generator' ) );
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			wp_send_json_error( __( 'Not a valid image attachment', 'ws-image-alt-text-generator' ) );
		}

		if ( $post_id && ! get_post( $post_id ) ) {
			wp_send_json_error( __( 'Invalid post ID', 'ws-image-alt-text-generator' ) );
		}

		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to access this post', 'ws-image-alt-text-generator' ) );
		}

		$seo        = new WSIMGALTGEN_SEO();
		$debug_info = $seo->debug_rankmath_keywords( $attachment_id, $post_id ? $post_id : null );

		if ( isset( $debug_info['post_content'] ) ) {
			$debug_info['post_content'] = __( '[CONTENT HIDDEN FOR SECURITY]', 'ws-image-alt-text-generator' );
		}

		wp_send_json_success( $debug_info );
	}
}
