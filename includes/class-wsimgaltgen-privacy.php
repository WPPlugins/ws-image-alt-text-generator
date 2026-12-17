<?php
/**
 * Privacy policy content for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSIMGALTGEN_Privacy
 * Handles privacy policy content
 */
class WSIMGALTGEN_Privacy {
	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
	}

	/**
	 * Add privacy policy content for WordPress privacy policy page
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<h3>' . esc_html__( 'Image Alt Text Generator by Winning Solutions', 'ws-image-alt-text-generator' ) . '</h3>';
		$content .= '<p>' . esc_html__( 'When using this plugin, your image data is sent to the Winning Solutions API service for AI-powered alt text generation. This includes:', 'ws-image-alt-text-generator' ) . '</p>';
		$content .= '<ul>';
		$content .= '<li>' . esc_html__( 'Image URLs for processing', 'ws-image-alt-text-generator' ) . '</li>';
		$content .= '<li>' . esc_html__( 'Image content for analysis by AI models', 'ws-image-alt-text-generator' ) . '</li>';
		$content .= '<li>' . esc_html__( 'Your language setting and, if SEO keywords are enabled, the focus keywords of content that uses the image', 'ws-image-alt-text-generator' ) . '</li>';
		$content .= '</ul>';
		$content .= '<p>' . esc_html__( 'No personal user data is collected or stored. Your API key is used only to authenticate requests to the service.', 'ws-image-alt-text-generator' ) . '</p>';
		$content .= '<p>' . esc_html__( 'For more information about our privacy practices, please visit:', 'ws-image-alt-text-generator' ) . ' ';
		$content .= '<a href="' . esc_url( 'https://alt-text-generator.com/privacy' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( 'https://alt-text-generator.com/privacy' ) . '</a></p>';

		wp_add_privacy_policy_content(
			__( 'WS Image Alt Text Generator', 'ws-image-alt-text-generator' ),
			wp_kses_post( $content )
		);
	}
}
