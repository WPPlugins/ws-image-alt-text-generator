=== WS Image Alt Text Generator – AI Auto Alt Text for SEO & Accessibility ===
Contributors: winningsolutions
Donate link: https://www.winning-solutions.de
Tags: alt text, image alt text, media library, bulk, automatic
Requires at least: 6.3
Tested up to: 7.2
Stable tag: 1.1.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI image alt text generator for WordPress. Auto-generate and bulk-update alt text in the media library. Works with Yoast SEO and Rank Math.

== Description ==

WS Image Alt Text Generator is an AI image alt text generator for WordPress that automatically creates accurate, descriptive alt text for your media library images — improving accessibility for screen readers and image SEO for search engines.

= Key Features =

* **One-Click Generation**: Generate alt text directly from the media library with a single click
* **Bulk Alt Text Processing**: Bulk generate alt text for multiple images at once with the media library bulk action
* **Automatic Upload Processing**: Automatically generate alt text for images when they are uploaded to WordPress
* **Customizable Options**: Choose to generate alt text, titles, and descriptions
* **Language Support**: Support for multiple languages
* **WordPress Integration**: Seamlessly integrates with the WordPress media library

= SEO Plugin Integration =

Automatically pulls focus keyphrases from Yoast SEO, Rank Math, All in One SEO (AIOSEO), and SEOPress to generate keyword-rich image alt text for better image SEO.

= Benefits =

* **Improved Accessibility**: Make your website more accessible to visitors using screen readers
* **Better SEO**: Enhance your SEO with descriptive image alt text that search engines can understand
* **Time Saving**: Save hours of manual work with automatic generation
* **Accuracy**: Get high-quality descriptions using state-of-the-art AI technology

= How It Works =

1. Install and activate the plugin
2. Enter your API key in the settings page
3. Configure automatic upload processing (optional) to generate alt text for new images automatically
4. Select images in your media library
5. Click "Generate Alt Text" on single images or use the bulk action feature
6. Review and save the generated text

= API Key =

This plugin requires an API key to function. You can get a free API key with limited credits at [alt-text-generator.com](https://www.alt-text-generator.com). Premium plans with more credits are also available.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/ws-image-alt-text-generator` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to Settings > Image Alt Text Generator to configure the plugin
4. Enter your API key
5. Configure your preferences for alt text generation

== Frequently Asked Questions ==

= Do I need an API key to use this plugin? =

Yes, you need an API key to use this plugin. You can get a free API key with limited credits at [alt-text-generator.com](https://www.alt-text-generator.com).

= How do I get an API key? =

Visit [alt-text-generator.com](https://www.alt-text-generator.com) to sign up for an account and get your API key.

= How many images can I process? =

The number of images you can process depends on your API credits. Free accounts come with limited credits, while premium plans offer more credits.

= Does this plugin send my images to an external server? =

Yes, the plugin sends image URLs to our API service for processing. The image content is analyzed by our AI models to generate descriptive alt text. No personal user data is collected or stored.

= Is this plugin GDPR compliant? =

Yes, this plugin is designed to be GDPR compliant. We only process image data necessary for alt text generation and do not collect personal data. You can find more information in our [Privacy Policy](https://alt-text-generator.com/privacy).

= How accurate is the generated alt text? =

Our AI models are trained on diverse datasets to provide accurate and descriptive alt text for a wide range of images. However, we recommend reviewing the generated text before using it.

= Can I customize the generated alt text? =

Yes, the plugin generates alt text suggestions that you can edit before saving.

= Does the plugin automatically generate alt text when I upload images? =

Yes, the plugin includes an automatic upload processing feature that can generate alt text for images as soon as they are uploaded to WordPress. This feature can be enabled or disabled in the plugin settings.

= Can I bulk generate alt text for existing images in the media library? =

Yes. Select multiple images in the WordPress media library and use the bulk action to generate alt text for all selected images at once. You can also generate alt text for a single image with one click.

= Does this plugin work with Yoast SEO or Rank Math? =

Yes. When SEO keyword integration is enabled, the plugin reads focus keyphrases from Yoast SEO, Rank Math, All in One SEO (AIOSEO), and SEOPress to produce more relevant, keyword-rich image alt text.

= Is the generated alt text WCAG-friendly for screen readers? =

Yes. The AI generates concise, descriptive alt text designed for screen reader accessibility and WCAG-friendly image descriptions. We recommend reviewing generated text before publishing.

= Do I need my own OpenAI API key? =

No. This plugin uses your alt-text-generator.com API key and credits — you do not need a separate OpenAI account or API key. Sign up at [alt-text-generator.com](https://www.alt-text-generator.com) for a free API key with limited credits.

== Screenshots ==

1. Plugin settings: Manage your API key and view available credits, choose the language for generated text, and enable image title, alt text, description, and caption generation. Additional switches control SEO keyword usage and automatic generation when images are uploaded.
2. Generate alt text for a single image: Open an image's attachment details in the WordPress Media Library and use the "Generate Alt Text" button. The panel also reports whether SEO keywords were found for the image.
3. Bulk generation in the Media Library: In list view, select multiple images, choose "Generate Alt Text" from the Bulk actions menu, and click "Apply" to process the selected images.
4. Account and subscription plans: On the Image Alt Text Generator service website, review your current plan and credit balance, refresh account information, and compare the Starter, Business, and Pro monthly plans.

== Changelog ==

= 1.1.0 =
* WordPress 6.3–7.2 and PHP 7.4–8.5 compatibility
* Security hardening for AJAX error messages and admin output
* Accessibility improvements (ARIA, keyboard focus, screen reader announcements)
* Media bulk action PHP fallback when JavaScript bulk handling is unavailable
* Fixed a fatal error in a debug-only request handler
* Fixed a JavaScript error in the bulk action fallback
* Better color contrast and visible focus for buttons, toggles, and status messages
* Screen readers announce each result only once and can name the progress bar
* Fewer database queries and remote requests in the admin area
* The language setting and the API key are now checked before they are saved
* The plugin removes its scheduled task when you deactivate it
* Auto-generation on upload now waits for the image sizes, also with browser-side image processing in WordPress 7.1
* Rank Math keywords now come only from content that uses the image, also for images without a parent post
* The Generate Alt Text button now works in the media window on all admin screens
* The credit count updates at least once per minute and after each generation, with fewer requests to the service
* Code now follows the WordPress Coding Standards

= 1.0.3 =
* Initial release


== Privacy Policy ==

Image Alt Text Generator by Winning Solutions sends image URLs to our API service for processing. The image content is analyzed by our AI models to generate descriptive alt text. 

This plugin:
* Collects and processes image URLs and content for alt text generation
* Uses an API key to authenticate requests to our service
* Does not collect personal user data
* Includes a privacy policy statement that you can add to your site's privacy policy

For more details, visit our [Privacy Policy](https://alt-text-generator.com/privacy).

== External services ==

This plugin uses Supabase Edge Functions to connect to OpenAI's ChatGPT API for generating AI-powered alt text descriptions of images. This service is essential for the plugin's core functionality.

**What data is sent and when:**
* **Image URLs**: The plugin sends the public URL of images to our Supabase Edge Functions when you manually generate alt text or when automatic processing is enabled for new uploads
* **API Key**: Your API key is sent with each request for authentication
* **Language preference**: Your selected language code (e.g., 'en', 'de', 'fr') is sent to generate alt text in your preferred language
* **Generation preferences**: Settings indicating whether to generate title, alt text, description, and caption
* **SEO keywords**: If enabled, relevant keywords from your content are sent to help generate more SEO-friendly alt text

**When data is sent:**
* When you click "Generate Alt Text" on individual images in the media library
* When you use the bulk action to process multiple images
* When automatic processing is enabled and new images are uploaded to WordPress
* When validating your API key in the settings
* When checking your API credits (at most once per minute while the settings page is open, and once after each generation)

**Service provider information:**
* **Primary Service**: Supabase Edge Functions (infrastructure)
* **AI Service**: OpenAI ChatGPT API (image analysis and description generation)
* **Domain**: lpsigsfofcsgnwkrasvn.supabase.co
* **Purpose**: AI-powered image analysis and alt text generation using OpenAI's vision models
* **Supabase Terms of Service**: [Supabase Terms of Service](https://supabase.com/terms)
* **Supabase Privacy Policy**: [Supabase Privacy Policy](https://supabase.com/privacy)
* **OpenAI Terms of Service**: [OpenAI Terms of Service](https://openai.com/terms)
* **OpenAI Privacy Policy**: [OpenAI Privacy Policy](https://openai.com/privacy)

**Data handling and privacy:**
Our Supabase Edge Functions act as a secure intermediary that forwards your image URLs to OpenAI's ChatGPT API for analysis. OpenAI's ChatGPT processes the images to generate descriptive alt text but **does not use this data for training their models**. No personal user data beyond the API key and image URLs is transmitted. Images are processed temporarily for the purpose of generating alt text and are not stored permanently by either service. 
