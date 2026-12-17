<?php
/**
 * Auto upload processing functionality for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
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
	 * Post meta key that marks a new upload as waiting for its image sizes.
	 *
	 * The value is the Unix time of the upload.
	 *
	 * @var string
	 */
	const PENDING_META_KEY = '_wsimgaltgen_auto_pending';

	/**
	 * Seconds after which the fallback event queues a pending upload.
	 *
	 * @var int
	 */
	const PENDING_TIMEOUT = 300;

	/**
	 * Whether the current request is a REST upload for which the browser creates the sub-sizes.
	 *
	 * @var bool
	 */
	private $client_side_upload = false;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Only initialize if auto-generation is enabled.
		if ( get_option( 'wsimgaltgen_auto_generate_on_upload', false ) ) {
			$this->init_hooks();
		}
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks() {
		// Mark new image uploads. Generation starts when the image sizes exist.
		add_action( 'add_attachment', array( $this, 'handle_attachment_upload' ), 10, 1 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'detect_client_side_upload' ), 10, 3 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'handle_generated_metadata' ), 20, 3 );

		// Hook into WordPress cron for background processing.
		add_action( 'wsimgaltgen_process_upload_queue', array( $this, 'process_upload_queue' ) );
		add_action( 'wsimgaltgen_process_pending', array( $this, 'process_pending_fallback' ) );

		// Clean up old queue items.
		add_action( 'wp_scheduled_delete', array( $this, 'cleanup_old_queue_items' ) );
	}

	/**
	 * Handle attachment upload
	 *
	 * @param int $attachment_id The attachment ID.
	 */
	public function handle_attachment_upload( $attachment_id ) {
		// Only process images.
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}

		// Check if API key is configured.
		$api_key = get_option( 'wsimgaltgen_api_key', '' );
		if ( empty( $api_key ) ) {
			return;
		}

		// Check if image already has alt text (skip if it does).
		$existing_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $existing_alt ) ) {
			return;
		}

		// Wait for the image sizes. See handle_generated_metadata().
		update_post_meta( $attachment_id, self::PENDING_META_KEY, time() );

		if ( ! wp_next_scheduled( 'wsimgaltgen_process_pending' ) ) {
			wp_schedule_single_event( time() + self::PENDING_TIMEOUT, 'wsimgaltgen_process_pending' );
		}
	}

	/**
	 * Detect a REST upload for which the browser creates the image sizes.
	 *
	 * In WordPress 7.1 client-side media processing, the editor sends
	 * POST /wp/v2/media with generate_sub_sizes set to false. The sub-sizes
	 * follow as separate requests, and the finalize request applies
	 * wp_generate_attachment_metadata again with the context 'update'.
	 *
	 * @param mixed           $response Response to replace the requested version with.
	 * @param array           $handler  Route handler used for the request.
	 * @param WP_REST_Request $request  Request used to generate the response.
	 * @return mixed Unchanged response.
	 */
	public function detect_client_side_upload( $response, $handler, $request ) {
		if ( $request instanceof WP_REST_Request
			&& 'POST' === $request->get_method()
			&& 1 === preg_match( '#^/wp/v2/media/?$#', $request->get_route() )
			&& false === $request['generate_sub_sizes'] ) {
			$this->client_side_upload = true;
		}

		return $response;
	}

	/**
	 * Generate alt text for a pending upload when its image sizes exist.
	 *
	 * WordPress may save this metadata only after the filter, so the image URL
	 * comes from $metadata and not from the database. The metadata is
	 * returned unchanged.
	 *
	 * @param array  $metadata      Attachment metadata.
	 * @param int    $attachment_id Attachment ID.
	 * @param string $context       'create' for a new upload, 'update' for a later pass.
	 * @return array Unchanged metadata.
	 */
	public function handle_generated_metadata( $metadata, $attachment_id, $context = 'create' ) {
		$attachment_id = (int) $attachment_id;

		if ( ! get_post_meta( $attachment_id, self::PENDING_META_KEY, true ) ) {
			return $metadata;
		}

		// The browser uploads the sub-sizes later. The 'update' pass follows after finalize.
		if ( 'create' === $context && $this->client_side_upload ) {
			return $metadata;
		}

		$this->process_pending_attachment( $attachment_id, $this->get_image_url_from_metadata( $attachment_id, $metadata ) );

		return $metadata;
	}

	/**
	 * Get the URL of the medium size, the large size, or the original, from metadata.
	 *
	 * This uses the same order as get_optimized_image_url().
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param mixed $metadata      Attachment metadata.
	 * @return string Image URL, or an empty string.
	 */
	private function get_image_url_from_metadata( $attachment_id, $metadata ) {
		$original_url = wp_get_attachment_url( $attachment_id );
		if ( ! $original_url ) {
			return '';
		}

		foreach ( array( 'medium', 'large' ) as $size ) {
			if ( is_array( $metadata ) && ! empty( $metadata['sizes'][ $size ]['file'] ) ) {
				return str_replace( wp_basename( $original_url ), $metadata['sizes'][ $size ]['file'], $original_url );
			}
		}

		return $original_url;
	}

	/**
	 * Generate or queue alt text for one pending upload.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $image_url     Optional. Image URL to send to the API.
	 */
	private function process_pending_attachment( $attachment_id, $image_url = '' ) {
		delete_post_meta( $attachment_id, self::PENDING_META_KEY );

		$existing_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $existing_alt ) ) {
			return;
		}

		// Determine processing method based on upload pattern.
		if ( 'direct' === $this->determine_processing_method() ) {
			// Process immediately for single images.
			$this->process_single_image( $attachment_id, $image_url );
		} else {
			// Add to queue for bulk processing.
			$this->add_to_upload_queue( $attachment_id );
		}
	}

	/**
	 * Queue uploads that stayed pending, for example after a failed finalize request.
	 */
	public function process_pending_fallback() {
		$pending_ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 20,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs at most every 5 minutes, only while uploads are pending.
				'meta_query'     => array(
					array(
						'key'     => self::PENDING_META_KEY,
						'value'   => time() - self::PENDING_TIMEOUT,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $pending_ids as $attachment_id ) {
			delete_post_meta( $attachment_id, self::PENDING_META_KEY );

			$existing_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( empty( $existing_alt ) ) {
				$this->add_to_upload_queue( $attachment_id );
			}
		}

		$remaining = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Same schedule as above.
				'meta_key'       => self::PENDING_META_KEY,
			)
		);

		if ( ! empty( $remaining ) && ! wp_next_scheduled( 'wsimgaltgen_process_pending' ) ) {
			wp_schedule_single_event( time() + self::PENDING_TIMEOUT, 'wsimgaltgen_process_pending' );
		}
	}

	/**
	 * Determine processing method based on upload pattern
	 *
	 * @return string 'direct' or 'queue'
	 */
	private function determine_processing_method() {
		$current_time   = time();
		$recent_uploads = get_transient( 'wsimgaltgen_recent_uploads' );

		if ( ! $recent_uploads ) {
			$recent_uploads = array();
		}

		// Add current upload to recent uploads.
		$recent_uploads[] = $current_time;

		// Filter uploads within the threshold.
		$recent_uploads = array_filter(
			$recent_uploads,
			function ( $timestamp ) use ( $current_time ) {
				return ( $current_time - $timestamp ) <= $this->bulk_threshold;
			}
		);

		// Store updated recent uploads.
		set_transient( 'wsimgaltgen_recent_uploads', $recent_uploads, $this->bulk_threshold + 10 );

		// If we have more than max_direct_processing recent uploads, use queue.
		if ( count( $recent_uploads ) > $this->max_direct_processing ) {
			return 'queue';
		}

		return 'direct';
	}

	/**
	 * Process single image immediately
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $image_url     Optional. Image URL to send to the API.
	 */
	private function process_single_image( $attachment_id, $image_url = '' ) {
		$result = $this->call_image_generation( $attachment_id, $image_url );

		if ( is_wp_error( $result ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// Log the error but do not fail the upload.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'WS Image Alt Generator: Failed to generate alt text for attachment ' . $attachment_id . ': ' . $result->get_error_message() );
		}
	}

	/**
	 * Add image to upload queue for background processing
	 *
	 * @param int $attachment_id The attachment ID.
	 */
	private function add_to_upload_queue( $attachment_id ) {
		$queue = get_transient( $this->queue_transient_key );

		if ( ! $queue ) {
			$queue = array();
		}

		// Add to queue with timestamp.
		$queue[] = array(
			'attachment_id' => $attachment_id,
			'timestamp'     => time(),
			'retry_count'   => 0,
		);

		// Store queue.
		set_transient( $this->queue_transient_key, $queue, DAY_IN_SECONDS );

		// Schedule background processing if not already scheduled.
		if ( ! wp_next_scheduled( 'wsimgaltgen_process_upload_queue' ) ) {
			wp_schedule_single_event( time() + 30, 'wsimgaltgen_process_upload_queue' );
		}
	}

	/**
	 * Process upload queue in background
	 */
	public function process_upload_queue() {
		$queue = get_transient( $this->queue_transient_key );

		if ( ! $queue || empty( $queue ) ) {
			return;
		}

		$processed     = 0;
		$max_per_run   = 5; // Process max 5 images per cron run.
		$updated_queue = array();

		foreach ( $queue as $item ) {
			if ( $processed >= $max_per_run ) {
				// Add remaining items back to queue.
				$updated_queue[] = $item;
				continue;
			}

			$attachment_id = $item['attachment_id'];
			$retry_count   = $item['retry_count'];

			// Skip if attachment no longer exists.
			if ( ! get_post( $attachment_id ) ) {
				continue;
			}

			// Skip if image already has alt text.
			$existing_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( ! empty( $existing_alt ) ) {
				continue;
			}

			// Process the image.
			$result = $this->call_image_generation( $attachment_id );

			if ( is_wp_error( $result ) ) {
				// Retry logic.
				if ( $retry_count < 3 ) {
					$item['retry_count'] = $retry_count + 1;
					$updated_queue[]     = $item;
				} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// Log final failure.
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'WS Image Alt Generator: Final failure for attachment ' . $attachment_id . ': ' . $result->get_error_message() );
				}
			}

			++$processed;
		}

		// Update queue.
		if ( ! empty( $updated_queue ) ) {
			set_transient( $this->queue_transient_key, $updated_queue, DAY_IN_SECONDS );
			// Schedule next processing run.
			wp_schedule_single_event( time() + 60, 'wsimgaltgen_process_upload_queue' );
		} else {
			// Clear empty queue.
			delete_transient( $this->queue_transient_key );
		}
	}

	/**
	 * Get optimized image URL for API processing
	 * Tries to get medium size first, then large, then original as fallback
	 *
	 * @param int $attachment_id The attachment ID.
	 * @return string|false The optimized image URL or false on failure
	 */
	private function get_optimized_image_url( $attachment_id ) {
		// Try to get medium size first.
		$medium_image = wp_get_attachment_image_src( $attachment_id, 'medium' );
		if ( $medium_image && ! empty( $medium_image[0] ) ) {
			return $medium_image[0];
		}

		// Fallback to large size.
		$large_image = wp_get_attachment_image_src( $attachment_id, 'large' );
		if ( $large_image && ! empty( $large_image[0] ) ) {
			return $large_image[0];
		}

		// Final fallback to original size.
		$original_url = wp_get_attachment_url( $attachment_id );
		if ( $original_url ) {
			return $original_url;
		}

		return false;
	}

	/**
	 * Call image generation using the existing processor
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $image_url     Optional. Image URL to send. Default: the URL from get_optimized_image_url().
	 * @return array|WP_Error
	 */
	private function call_image_generation( $attachment_id, $image_url = '' ) {
		$api_key = get_option( 'wsimgaltgen_api_key', '' );
		if ( empty( $api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'API key not configured', 'ws-image-alt-text-generator' ) );
		}

		$attachment_url = '' !== $image_url ? $image_url : $this->get_optimized_image_url( $attachment_id );
		if ( ! $attachment_url ) {
			return new WP_Error( 'no_url', __( 'Could not get attachment URL', 'ws-image-alt-text-generator' ) );
		}

		// Get and validate settings.
		$language_code = sanitize_text_field( get_option( 'wsimgaltgen_language', 'en' ) );
		$settings      = new WSIMGALTGEN_Settings();
		$languages     = $settings->get_available_languages();
		if ( ! array_key_exists( $language_code, $languages ) ) {
			$language_code = 'en'; // Fallback to English.
		}

		$use_seo_keywords = (bool) get_option( 'wsimgaltgen_use_seo_keywords', true );
		$keywords         = array();
		if ( $use_seo_keywords ) {
			$seo          = new WSIMGALTGEN_SEO();
			$raw_keywords = $seo->get_keywords( $attachment_id );
			if ( ! empty( $raw_keywords ) && is_array( $raw_keywords ) ) {
				$keywords = array_map( 'sanitize_text_field', $raw_keywords );
			}
		}

		// Prepare and make API request.
		$api_params = array(
			'apiKey'              => $api_key,
			'imageUrl'            => esc_url_raw( $attachment_url ),
			'lang'                => $language_code,
			'generateTitle'       => (bool) get_option( 'wsimgaltgen_generate_title', false ),
			'generateAlt'         => (bool) get_option( 'wsimgaltgen_generate_alt', true ),
			'generateDescription' => (bool) get_option( 'wsimgaltgen_generate_description', false ),
			'keywords'            => implode( ', ', $keywords ),
		);

		$api      = new WSIMGALTGEN_API();
		$response = $api->generate_alt_text( $api_params );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Sanitize the response before updating the database.
		$sanitized_response = $response;
		if ( isset( $sanitized_response['alt_text'] ) ) {
			$sanitized_response['alt_text'] = sanitize_text_field( $response['alt_text'] );
		}
		if ( isset( $sanitized_response['title'] ) ) {
			$sanitized_response['title'] = sanitize_text_field( $response['title'] );
		}
		if ( isset( $sanitized_response['description'] ) ) {
			$sanitized_response['description'] = wp_kses_post( $response['description'] );
		}

		// Process the API response and update the image meta.
		$processor     = new WSIMGALTGEN_Image_Processor();
		$update_result = $processor->process_image_update( $attachment_id, $sanitized_response );

		if ( is_wp_error( $update_result ) ) {
			/* translators: %s: error message. */
			return new WP_Error( 'update_failed', sprintf( __( 'Failed to update image: %s', 'ws-image-alt-text-generator' ), $update_result->get_error_message() ) );
		}

		$api->invalidate_credits_cache();

		return $sanitized_response;
	}

	/**
	 * Clean up old queue items
	 */
	public function cleanup_old_queue_items() {
		$queue = get_transient( $this->queue_transient_key );

		if ( ! $queue ) {
			return;
		}

		$current_time  = time();
		$cleaned_queue = array();

		foreach ( $queue as $item ) {
			// Keep items that are less than 24 hours old.
			if ( ( $current_time - $item['timestamp'] ) < DAY_IN_SECONDS ) {
				$cleaned_queue[] = $item;
			}
		}

		if ( count( $cleaned_queue ) !== count( $queue ) ) {
			if ( ! empty( $cleaned_queue ) ) {
				set_transient( $this->queue_transient_key, $cleaned_queue, DAY_IN_SECONDS );
			} else {
				delete_transient( $this->queue_transient_key );
			}
		}
	}
}
