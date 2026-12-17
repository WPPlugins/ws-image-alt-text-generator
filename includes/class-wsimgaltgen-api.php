<?php
/**
 * API communication for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSIMGALTGEN_API
 * Handles API communication with the Supabase functions
 */
class WSIMGALTGEN_API {
	/**
	 * Credits transient key
	 *
	 * @var string
	 */
	private $credits_transient_key = 'wsimgaltgen_credits';

	/**
	 * Default time to live of the shared credits cache, in seconds.
	 *
	 * @var int
	 */
	private $credits_interval = 60;

	/**
	 * Lock transient key. It stops parallel requests from fetching credits at the same time.
	 *
	 * @var string
	 */
	private $credits_lock_key = 'wsimgaltgen_credits_lock';

	/**
	 * Option key for the last credits value that the API returned.
	 *
	 * @var string
	 */
	private $credits_last_option = 'wsimgaltgen_credits_last';

	/**
	 * API base URL
	 *
	 * @var string
	 */
	private $api_base_url = 'https://lpsigsfofcsgnwkrasvn.supabase.co/functions/v1/';

	/**
	 * Default timeout for API requests in seconds
	 *
	 * @var int
	 */
	private $api_timeout = 30;

	/**
	 * Invalidate cached credits.
	 */
	public function invalidate_credits_cache() {
		delete_transient( $this->credits_transient_key );
	}

	/**
	 * Format WP_Error for AJAX JSON responses.
	 *
	 * @param WP_Error $error Error object.
	 * @return array{code: string, message: string}
	 */
	public static function format_ajax_error( WP_Error $error ) {
		$code = $error->get_error_code();
		$data = $error->get_error_data();

		if ( is_array( $data ) && ! empty( $data['ajax_code'] ) ) {
			$code = $data['ajax_code'];
		}

		return array(
			'code'    => $code,
			'message' => wsimgaltgen_sanitize_error_message( $error->get_error_message() ),
		);
	}

	/**
	 * Get API base URL (filterable for staging).
	 *
	 * @return string
	 */
	private function get_api_base_url() {
		return trailingslashit(
			apply_filters( 'wsimgaltgen_api_base_url', $this->api_base_url )
		);
	}

	/**
	 * Make an API request
	 *
	 * @param string $endpoint The API endpoint.
	 * @param array  $data     Request JSON body.
	 * @param string $api_key  Customer API key for the apikey header.
	 * @return array|WP_Error Parsed response body or error.
	 */
	private function make_api_request( $endpoint, $data, $api_key = '' ) {
		$url = $this->get_api_base_url() . ltrim( $endpoint, '/' );

		$headers = array(
			'Content-Type' => 'application/json',
		);

		if ( empty( $api_key ) && ! empty( $data['apiKey'] ) ) {
			$api_key = $data['apiKey'];
		} elseif ( empty( $api_key ) && ! empty( $data['api_key'] ) ) {
			$api_key = $data['api_key'];
		}

		if ( ! empty( $api_key ) ) {
			$headers['apikey'] = $api_key;
		}

		$response = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => wp_json_encode( $data ),
				'timeout' => $this->api_timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code  = wp_remote_retrieve_response_code( $response );
		$raw_body     = wp_remote_retrieve_body( $response );
		$decoded_body = json_decode( $raw_body, true );
		$body         = is_array( $decoded_body ) ? $decoded_body : array();

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $status_code >= 400 ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log(
				sprintf(
					'WSIMGALTGEN API %s HTTP %d: %s',
					$endpoint,
					$status_code,
					wp_json_encode( $body )
				)
			);
		}

		if ( 200 !== (int) $status_code ) {
			return $this->map_http_error( $status_code, $body, $raw_body );
		}

		return $body;
	}

	/**
	 * Map non-200 HTTP responses to WP_Error.
	 *
	 * @param int    $status_code HTTP status.
	 * @param array  $body        Decoded JSON body.
	 * @param string $raw_body    Raw response body.
	 * @return WP_Error
	 */
	private function map_http_error( $status_code, $body, $raw_body ) {
		$message = $this->extract_api_error_message( $status_code, $body, $raw_body );
		$code    = $this->get_error_code_from_body( $status_code, $body );

		return new WP_Error(
			'api_http_error',
			$message,
			array(
				'status'    => $status_code,
				'body'      => $body,
				'ajax_code' => $code,
			)
		);
	}

	/**
	 * Determine AJAX-facing error code from response.
	 *
	 * @param int   $status_code HTTP status.
	 * @param array $body        Decoded body.
	 * @return string
	 */
	private function get_error_code_from_body( $status_code, $body ) {
		if ( $this->is_insufficient_credits_body( $body ) ) {
			return 'insufficient_credits';
		}

		if ( isset( $body['code'] ) && 'INSUFFICIENT_CREDITS' === $body['code'] ) {
			return 'insufficient_credits';
		}

		if ( isset( $body['code'] ) && 'INVALID_API_KEY' === $body['code'] ) {
			return 'invalid_api_key';
		}

		return 'api_error';
	}

	/**
	 * Whether the API body indicates insufficient credits.
	 *
	 * @param array $body Decoded JSON.
	 * @return bool
	 */
	private function is_insufficient_credits_body( $body ) {
		$parts = array();

		if ( isset( $body['error'] ) ) {
			$parts[] = (string) $body['error'];
		}
		if ( isset( $body['message'] ) ) {
			$parts[] = (string) $body['message'];
		}
		if ( isset( $body['detail'] ) ) {
			$parts[] = (string) $body['detail'];
		}

		$combined = strtolower( implode( ' ', $parts ) );

		if ( '' === $combined ) {
			return false;
		}

		if ( false !== strpos( $combined, 'insufficient credit' ) ) {
			return true;
		}

		if ( false !== strpos( $combined, 'not enough credit' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the API body indicates an invalid API key.
	 *
	 * @param array $body Decoded JSON.
	 * @return bool
	 */
	private function is_invalid_api_key_body( $body ) {
		if ( isset( $body['code'] ) && 'INVALID_API_KEY' === $body['code'] ) {
			return true;
		}

		$parts = array();

		if ( isset( $body['error'] ) ) {
			$parts[] = (string) $body['error'];
		}
		if ( isset( $body['message'] ) ) {
			$parts[] = (string) $body['message'];
		}
		if ( isset( $body['detail'] ) ) {
			$parts[] = (string) $body['detail'];
		}

		$combined = strtolower( implode( ' ', $parts ) );

		if ( '' === $combined ) {
			return false;
		}

		return false !== strpos( $combined, 'invalid api key' );
	}

	/**
	 * Localized message for invalid API key responses.
	 *
	 * @return string
	 */
	private function get_invalid_api_key_user_message() {
		return __( 'Invalid API key. Please check your API key and try again.', 'ws-image-alt-text-generator' );
	}

	/**
	 * Build a user-facing error message from API response data.
	 *
	 * @param int    $status_code HTTP status.
	 * @param array  $body        Decoded JSON.
	 * @param string $raw_body    Raw body fallback.
	 * @return string
	 */
	private function extract_api_error_message( $status_code, $body, $raw_body ) {
		if ( $this->is_insufficient_credits_body( $body ) ) {
			return __( 'Not enough credits available to generate alt text. Please add credits or try again later.', 'ws-image-alt-text-generator' );
		}

		if ( $this->is_invalid_api_key_body( $body ) ) {
			return $this->get_invalid_api_key_user_message();
		}

		if ( isset( $body['error'] ) && is_string( $body['error'] ) ) {
			$message = $body['error'];
			if ( ! empty( $body['detail'] ) && is_string( $body['detail'] ) ) {
				$message .= ' - ' . $body['detail'];
			}
			return wsimgaltgen_sanitize_error_message( $message );
		}

		if ( isset( $body['message'] ) && is_string( $body['message'] ) ) {
			return wsimgaltgen_sanitize_error_message( $body['message'] );
		}

		if ( 500 === (int) $status_code ) {
			return __( 'The image service encountered an error while processing your image. Please try again later.', 'ws-image-alt-text-generator' );
		}

		if ( in_array( (int) $status_code, array( 401, 403 ), true ) ) {
			return __( 'Could not authenticate with the image service. Please check your API key and try again.', 'ws-image-alt-text-generator' );
		}

		if ( is_string( $raw_body ) && '' !== trim( $raw_body ) ) {
			return wsimgaltgen_sanitize_error_message( $raw_body );
		}

		return sprintf(
			/* translators: %s: HTTP status code */
			__( 'API returned status code: %s', 'ws-image-alt-text-generator' ),
			$status_code
		);
	}

	/**
	 * Unwrap success payloads that nest fields under data.
	 *
	 * @param array $body Response body.
	 * @return array|WP_Error
	 */
	public function normalize_generation_response( $body ) {
		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'invalid_response',
				__( 'API error: Invalid response format from server.', 'ws-image-alt-text-generator' ),
				array( 'ajax_code' => 'invalid_response' )
			);
		}

		if ( isset( $body['success'] ) && $body['success'] && isset( $body['data'] ) && is_array( $body['data'] ) ) {
			$body = $body['data'];
		} elseif ( isset( $body['data'] ) && is_array( $body['data'] ) && isset( $body['data']['alt_text'] ) ) {
			$body = $body['data'];
		}

		return $body;
	}

	/**
	 * Map a 200-level body that contains an error field.
	 *
	 * @param array $body Response body.
	 * @return WP_Error
	 */
	private function map_response_body_error( $body ) {
		$message = $this->extract_api_error_message( 400, $body, '' );
		$code    = $this->get_error_code_from_body( 400, $body );

		return new WP_Error(
			'api_response_error',
			$message,
			array(
				'body'      => $body,
				'ajax_code' => $code,
			)
		);
	}

	/**
	 * Validate an API key
	 *
	 * @param string $api_key The API key to validate.
	 * @return array Result with is_valid and message.
	 */
	public function validate_key( $api_key ) {
		$response = $this->make_api_request(
			'validate-api-key',
			array(
				'api_key' => $api_key,
			),
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'is_valid' => false,
				'message'  => wsimgaltgen_sanitize_error_message( $response->get_error_message() ),
			);
		}

		$is_valid = isset( $response['valid'] ) ? $response['valid'] : false;
		$message  = isset( $response['message'] ) ? $response['message'] : __( 'Unknown error', 'ws-image-alt-text-generator' );

		if ( ! $is_valid && $this->is_invalid_api_key_body( array( 'message' => $message ) ) ) {
			$message = $this->get_invalid_api_key_user_message();
		}

		return array(
			'is_valid' => $is_valid,
			'message'  => wsimgaltgen_sanitize_error_message( $message ),
		);
	}

	/**
	 * Deactivate an API key
	 *
	 * @param string $api_key The API key to deactivate.
	 * @return array|WP_Error Result of deactivation.
	 */
	public function deactivate_key( $api_key ) {
		return $this->make_api_request(
			'validate-api-key',
			array(
				'api_key' => $api_key,
				'action'  => 'deactivate',
			),
			$api_key
		);
	}

	/**
	 * Get credits information for an API key.
	 *
	 * All callers share one cache with a short time to live (60 s by default,
	 * filterable with wsimgaltgen_credits_cache_ttl). A lock lets only one
	 * request at a time fetch from the API. While the lock exists, or when the
	 * API cannot be reached, the last value that the API returned for the same
	 * key is used. HTTP 4xx responses, for example an invalid key, are never
	 * replaced by the last value. The cache is deleted after each generation,
	 * so the next read returns the new balance.
	 *
	 * @param string $api_key       Customer API key.
	 * @param bool   $force_refresh Skip the cache and the lock.
	 * @return array|false Credits information or false on failure.
	 */
	public function get_credits( $api_key, $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$credits_info = get_transient( $this->credits_transient_key );
			if ( false !== $credits_info ) {
				return $credits_info;
			}

			if ( false !== get_transient( $this->credits_lock_key ) ) {
				return $this->get_last_credits( $api_key );
			}
		}

		set_transient( $this->credits_lock_key, 1, 15 );

		$response = $this->make_api_request(
			'get-credits',
			array(
				'apiKey' => $api_key,
			),
			$api_key
		);

		delete_transient( $this->credits_lock_key );

		if ( is_wp_error( $response ) ) {
			return $this->is_client_error( $response ) ? false : $this->get_last_credits( $api_key );
		}

		if ( ! isset( $response['success'] ) || ! $response['success'] ) {
			return false;
		}

		$credits_info = isset( $response['data'] ) ? $response['data'] : array();

		set_transient( $this->credits_transient_key, $credits_info, $this->get_credits_cache_ttl() );
		update_option(
			$this->credits_last_option,
			array(
				'key_hash' => md5( (string) $api_key ),
				'data'     => $credits_info,
			),
			false
		);

		return $credits_info;
	}

	/**
	 * Time to live of the shared credits cache, in seconds.
	 *
	 * @return int
	 */
	private function get_credits_cache_ttl() {
		/**
		 * Filters how long a credits value stays cached, in seconds.
		 *
		 * @param int $ttl Time to live in seconds. Default 60. Minimum 10.
		 */
		return max( 10, (int) apply_filters( 'wsimgaltgen_credits_cache_ttl', $this->credits_interval ) );
	}

	/**
	 * Last credits value that the API returned for this key.
	 *
	 * @param string $api_key Customer API key.
	 * @return array|false
	 */
	private function get_last_credits( $api_key ) {
		$last = get_option( $this->credits_last_option, array() );

		if ( is_array( $last ) && isset( $last['key_hash'], $last['data'] ) && md5( (string) $api_key ) === $last['key_hash'] ) {
			return $last['data'];
		}

		return false;
	}

	/**
	 * Whether an error is an HTTP 4xx response from the API.
	 *
	 * @param WP_Error $error Error from make_api_request().
	 * @return bool
	 */
	private function is_client_error( WP_Error $error ) {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) && (int) $data['status'] >= 400 && (int) $data['status'] < 500;
	}

	/**
	 * Generate alt text for an image
	 *
	 * @param array $params Parameters for alt text generation.
	 * @return array|WP_Error Normalized response data or error.
	 */
	public function generate_alt_text( $params ) {
		$customer_key = isset( $params['apiKey'] ) ? $params['apiKey'] : '';
		$response     = $this->make_api_request( 'process-image', $params, $customer_key );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( isset( $response['error'] ) ) {
			return $this->map_response_body_error( $response );
		}

		$normalized = $this->normalize_generation_response( $response );

		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		if ( ! isset( $normalized['alt_text'] ) ) {
			return new WP_Error(
				'invalid_response',
				__( 'API error: Invalid response format from server.', 'ws-image-alt-text-generator' ),
				array( 'ajax_code' => 'invalid_response' )
			);
		}

		return $normalized;
	}
}
