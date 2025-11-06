<?php
/**
 * API communication for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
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
     * Credits interval in seconds
     *
     * @var int
     */
    private $credits_interval = 3600; // Check credits every hour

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
     * Make an API request
     *
     * @param string $endpoint The API endpoint
     * @param array $data The data to send in the request
     * @param string $api_key The API key to send as header
     * @return array|WP_Error The API response or error
     */
    private function make_api_request($endpoint, $data, $api_key = '') {
        $url = $this->api_base_url . $endpoint;

        $headers = [
            'Content-Type' => 'application/json'
        ];

        // Add API key as header if provided
        if (!empty($api_key)) {
            $headers['apikey'] = $api_key;
        }

        $response = wp_remote_post($url, [
            'headers' => $headers,
            'body' => json_encode($data),
            'timeout' => $this->api_timeout
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($status_code !== 200) {
            return new WP_Error(
                'api_error',
                sprintf(
                    /* translators: %s: HTTP status code */
                    __('API returned status code: %s', 'ws-image-alt-text-generator'),
                    $status_code
                )
            );
        }

        return $body;
    }

    /**
     * Validate an API key
     *
     * @param string $api_key The API key to validate
     * @return array Result with is_valid and message
     */
    public function validate_key($api_key) {
        $response = $this->make_api_request('validate-api-key', [
            'api_key' => $api_key
        ], $api_key);

        if (is_wp_error($response)) {
            return [
                'is_valid' => false,
                'message' => $response->get_error_message()
            ];
        }

        $is_valid = isset($response['valid']) ? $response['valid'] : false;
        $message = isset($response['message']) ? $response['message'] : 'Unknown error';

        return [
            'is_valid' => $is_valid,
            'message' => $message
        ];
    }

    /**
     * Deactivate an API key
     *
     * @param string $api_key The API key to deactivate
     * @return array|WP_Error Result of deactivation
     */
    public function deactivate_key($api_key) {
        return $this->make_api_request('validate-api-key', [
            'api_key' => $api_key,
            'action' => 'deactivate'
        ], $api_key);
    }
    
    /**
     * Get credits information for an API key
     *
     * @param string $api_key The API key to check
     * @return array|false Credits information or false on failure
     */
    public function get_credits($api_key) {
        // Check if we have cached credits info
        $credits_info = get_transient($this->credits_transient_key);
        if (false !== $credits_info) {
            return $credits_info;
        }
        
        $response = $this->make_api_request('get-credits', [
            'apiKey' => $api_key
        ], $api_key);
        
        if (is_wp_error($response) || !isset($response['success']) || !$response['success']) {
            return false;
        }
        
        $credits_info = isset($response['data']) ? $response['data'] : [];
        
        // Cache the credits info
        set_transient($this->credits_transient_key, $credits_info, $this->credits_interval);
        
        return $credits_info;
    }

    /**
     * Generate alt text for an image
     *
     * @param array $params Parameters for alt text generation
     * @return array|WP_Error The API response or error
     */
    public function generate_alt_text($params) {
        // Extract API key from params for header
        $api_key = isset($params['apiKey']) ? $params['apiKey'] : '';
        
        return $this->make_api_request('process-image', $params, $api_key);
    }
} 