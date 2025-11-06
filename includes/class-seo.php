<?php
/**
 * SEO integration for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class WSIMGALTGEN_SEO
 * Handles extraction of SEO keywords from various plugins
 */
class WSIMGALTGEN_SEO {
    /**
     * Check if Yoast SEO is active
     *
     * @return boolean
     */
    private function is_yoast_active() {
        if (!function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active('wordpress-seo/wp-seo.php') || is_plugin_active('wordpress-seo-premium/wp-seo-premium.php');
    }
    
    /**
     * Check if RankMath is active
     *
     * @return boolean
     */
    private function is_rankmath_active() {
        if (!function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active('seo-by-rank-math/rank-math.php');
    }
    
    /**
     * Check if All in One SEO is active
     *
     * @return boolean
     */
    private function is_aioseo_active() {
        if (!function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active('all-in-one-seo-pack/all_in_one_seo_pack.php') || is_plugin_active('all-in-one-seo-pack-pro/all_in_one_seo_pack.php');
    }
    
    /**
     * Check if SEOPress is active
     *
     * @return boolean
     */
    private function is_seopress_active() {
        if (!function_exists('is_plugin_active')) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return is_plugin_active('wp-seopress/seopress.php') || is_plugin_active('wp-seopress-pro/seopress-pro.php');
    }

    /**
     * Get SEO keywords for an attachment
     *
     * @param int $attachment_id The ID of the attachment
     * @param int $explicit_post_id Optional post ID to check for keywords
     * @return array Array of keywords
     */
    public function get_keywords($attachment_id, $explicit_post_id = null) {
        // Use standard WordPress option function with default value (true)
        $use_seo_keywords = get_option('wsimgaltgen_use_seo_keywords', true);
        
        // Simple boolean check - if option is empty, it's disabled
        $is_disabled = empty($use_seo_keywords);
                
        if ($is_disabled) {
            return array();
        }
        
        // First, add direct WP core method to check if a post uses Gutenberg
        global $wpdb;
        
        // Set to true if the explicit post ID is provided - in that case we know which post to check
        $found_related_post = !empty($explicit_post_id);
        
        // First check if the attachment itself has keywords (some plugins might add them directly)
        $direct_keywords = array();
        
        // Check if RankMath keywords exist directly on the attachment
        $direct_rankmath = get_post_meta($attachment_id, 'rank_math_focus_keyword', true);
        if (!empty($direct_rankmath)) {
            
            // If we found direct keywords, process and return them
            $rankmath_keywords = explode(',', $direct_rankmath);
            foreach ($rankmath_keywords as $rankmath_keyword) {
                $rankmath_keyword = trim($rankmath_keyword);
                if (!empty($rankmath_keyword)) {
                    $direct_keywords[] = $rankmath_keyword;
                }
            }
            
            if (!empty($direct_keywords)) {
                return $direct_keywords;
            }
        }
        
        // If explicit post ID is provided, use it directly
        $post_id = $explicit_post_id;
        
        // If no explicit post ID, try to find the parent post
        if (empty($post_id)) {
            // Method 1: Try to get the parent post ID for the attachment
            $cache_key = 'wsatm_parent_post_' . $attachment_id;
            $post_id = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
            if ($post_id === false) {
                $fetch_post_sql = "SELECT post_parent FROM {$wpdb->posts} WHERE ID = %d";
                $post_results = $wpdb->get_results($wpdb->prepare($fetch_post_sql, $attachment_id));
                $post_id = (!empty($post_results) && !empty($post_results[0]->post_parent)) ? $post_results[0]->post_parent : 0;
                wp_cache_set($cache_key, $post_id, 'ws-image-alt-text-generator', 3600);
            }
        }
        
        // NEW: If we found a post, check if it uses Gutenberg
        if (!empty($post_id)) {
            $found_related_post = true;
            $post_content = get_post_field('post_content', $post_id);
            $uses_blocks = has_blocks($post_content);
            
            if ($uses_blocks) {
                
                // Try to get Yoast SEO data directly via REST API approach for newest Yoast versions
                if ($this->is_yoast_active()) {
                    // First try direct meta methods
                    $rest_keywords = $this->get_yoast_rest_api_keywords($post_id);
                    if (!empty($rest_keywords)) {
                        return $rest_keywords;
                    }
                }
            }
        }
        
        // Try each SEO plugin in sequence to find keywords
        $all_keywords = array();
        
        // Only continue if we have a valid post ID or for plugins that can find related posts
        if (!empty($post_id) || $this->is_yoast_active()) {
            // Try RankMath first (requires post ID)
            if (!empty($post_id) && $this->is_rankmath_active()) {
                $all_keywords = $this->rankmath_seo_keywords($attachment_id, $post_id);
                if (!empty($all_keywords)) {
                    return $all_keywords;
                }
            }
            
            // Try Yoast SEO (can find related posts through link table)
            if ($this->is_yoast_active()) {
                $all_keywords = $this->yoast_seo_keywords($attachment_id, $post_id);
                if (!empty($all_keywords)) {
                    return $all_keywords;
                }
            }
            
            // Try All in One SEO (requires post ID)
            if (!empty($post_id) && $this->is_aioseo_active()) {
                $all_keywords = $this->aio_seo_keywords($attachment_id, $post_id);
                if (!empty($all_keywords)) {
                    return $all_keywords;
                }
            }
            
            // Try SEOPress (requires post ID)
            if (!empty($post_id) && $this->is_seopress_active()) {
                $all_keywords = $this->seopress_seo_keywords($attachment_id, $post_id);
                if (!empty($all_keywords)) {
                    return $all_keywords;
                }
            }
        }
        
        // Allow filtering of keywords
        $all_keywords = apply_filters('ws-image-alt-text-generator-seo-keywords', $all_keywords, $attachment_id, $post_id);
        
        if (empty($all_keywords)) {
            return $all_keywords;
        }
        
        return $all_keywords;
    }
    
    /**
     * Get keywords from Yoast SEO
     *
     * @param int $attachment_id The ID of the attachment
     * @param int $post_id The ID of the parent post
     * @return array Array of keywords
     */
    private function yoast_seo_keywords($attachment_id, $post_id) {
        global $wpdb;
        $keywords = array();
        
        // Check if Yoast SEO is actually active
        if (!$this->is_yoast_active()) {
            return $keywords;
        }

        // If no post ID is provided, try to find a related post through Yoast's link table
        if (empty($post_id)) {
            $table_name = $wpdb->prefix . 'yoast_seo_links';
            $cache_key = 'wsatm_yoast_links_table_exists_' . $table_name;
            $table_exists = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
            if ($table_exists === false) {
                $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
                wp_cache_set($cache_key, $table_exists, 'ws-image-alt-text-generator', 3600);
            }
            if ($table_exists) {
                $yoast_post_sql = "SELECT post_id FROM {$table_name} WHERE target_post_id = %d";
                $cache_key = 'wsatm_yoast_link_post_' . $attachment_id;
                $results = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
                if ($results === false) {
                    $results = $wpdb->get_results($wpdb->prepare($yoast_post_sql, $attachment_id));
                    wp_cache_set($cache_key, $results, 'ws-image-alt-text-generator', 3600);
                }
                if (!empty($results)) {
                    $post_id = $results[0]->post_id;
                }
            }
        }
        
        // If we still don't have a valid post ID, we can't proceed
        if (empty($post_id)) {
            return $keywords;
        }

        // NEW METHOD: Dump all post meta keys for this post to see where Yoast might be storing data
        $like_pattern = '%yoast%';
        $cache_key = 'wsatm_yoast_meta_keys_' . $post_id;
        $all_meta_keys = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
        if ($all_meta_keys === false) {
            $all_meta_keys = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT meta_key FROM $wpdb->postmeta WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                $like_pattern
            ));
            wp_cache_set($cache_key, $all_meta_keys, 'ws-image-alt-text-generator', 3600);
        }
        
        // Check for the specific Gutenberg schema approach Yoast uses in newer versions
        $yoast_schema = get_post_meta($post_id, '_yoast_wpseo_schema_article_type', true);

        // Try direct approach for Gutenberg block metadata
        $blocks_meta = get_post_meta($post_id, '_yoast_wpseo_structured_data_blocks', true);
        
        // Check for Yoast SEO focus keyphrase
        $yoast_focus_keyphrase = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
        
        if (!empty($yoast_focus_keyphrase)) {
            $keywords[] = $yoast_focus_keyphrase;
        } else {
            // Try alternative method for getting Yoast data
            if (class_exists('WPSEO_Meta')) {
                $alt_focus_kw = \WPSEO_Meta::get_value('focuskw', $post_id);
                if (!empty($alt_focus_kw)) {
                    $keywords[] = $alt_focus_kw;
                }
            }
            
            // Try Gutenberg/Block Editor data
            $gutenberg_data = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
            if (!empty($gutenberg_data)) {
                
                // For Gutenberg posts, Yoast often stores data in the wp_yoast_indexable table
                global $wpdb;
                $indexable_table = $wpdb->prefix . 'yoast_indexable';
                $cache_key = 'wsatm_yoast_indexable_table_exists_' . $indexable_table;
                $table_exists = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
                if ($table_exists === false) {
                    $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $indexable_table)) === $indexable_table;
                    wp_cache_set($cache_key, $table_exists, 'ws-image-alt-text-generator', 3600);
                }
                if ($table_exists) {
                    $cache_key = 'wsatm_yoast_indexable_data_' . $post_id;
                    $indexable_data = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
                    if ($indexable_data === false) {
                        $query = $wpdb->prepare(
                            "SELECT primary_focus_keyword, keywords_json FROM {$indexable_table} WHERE object_id = %d AND object_type = 'post'",
                            $post_id
                        );
                        $indexable_data = $wpdb->get_row($query);
                        wp_cache_set($cache_key, $indexable_data, 'ws-image-alt-text-generator', 3600);
                    }
                    if ($indexable_data) {
                        if (!empty($indexable_data->primary_focus_keyword)) {
                            $keywords[] = $indexable_data->primary_focus_keyword;
                        }
                        
                        if (!empty($indexable_data->keywords_json)) {
                            $additional_keywords = json_decode($indexable_data->keywords_json, true);
                            if (is_array($additional_keywords)) {
                                foreach ($additional_keywords as $kw) {
                                    if (!in_array($kw, $keywords)) {
                                        $keywords[] = $kw;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        
        // Check for Yoast SEO additional keyphrases (Premium)
        $yoast_keyword_metadata = get_post_meta($post_id, '_yoast_wpseo_keywordresults', true);
        if (!empty($yoast_keyword_metadata)) {
            $yoast_keywords_json = json_decode($yoast_keyword_metadata, true);
            if (is_array($yoast_keywords_json) && !empty($yoast_keywords_json)) {
                foreach ($yoast_keywords_json as $yoast_keyword_result) {
                    if (isset($yoast_keyword_result['keyword']) && !in_array($yoast_keyword_result['keyword'], $keywords)) {
                        $keywords[] = $yoast_keyword_result['keyword'];
                    }
                }
            }
        } else {
            
            // Try Yoast Premium storage format
            $premium_keywords = get_post_meta($post_id, '_yoast_wpseo_focuskeywords', true);
            if (!empty($premium_keywords)) {
                $premium_kw_decoded = json_decode($premium_keywords, true);
                if (is_array($premium_kw_decoded)) {
                    foreach ($premium_kw_decoded as $premium_kw) {
                        if (!empty($premium_kw) && !in_array($premium_kw, $keywords)) {
                            $keywords[] = $premium_kw;
                        }
                    }
                }
            }
        }
        
        // Try alternative Gutenberg storage
        $yoast_json_meta = get_post_meta($post_id, '_yoast_wpseo_focuskw_text_input', true);
        if (!empty($yoast_json_meta)) {
            $keywords[] = $yoast_json_meta;
        }
        
        // Try Gutenberg REST API storage approach
        $json_data = get_post_meta($post_id, '_yoast_wpseo_saved_data', true);
        if (!empty($json_data) && is_string($json_data)) {
            $decoded_data = json_decode($json_data, true);
            
            if (is_array($decoded_data) && isset($decoded_data['keywords'])) {
                foreach ($decoded_data['keywords'] as $key => $kw_data) {
                    if (isset($kw_data['name']) && !empty($kw_data['name'])) {
                        $keywords[] = $kw_data['name'];
                    }
                }
            }
        }
        
        // Try the direct Block Editor storage method
        $post_content = get_post_field('post_content', $post_id);
        if (strpos($post_content, 'wp:yoast-seo') !== false || strpos($post_content, 'yoast-seo') !== false) {
            
            // Parse blocks to find Yoast SEO data
            if (function_exists('parse_blocks')) {
                $blocks = parse_blocks($post_content);
                foreach ($blocks as $block) {
                    if (isset($block['blockName']) && 
                        (strpos($block['blockName'], 'yoast-seo') !== false || 
                         (isset($block['attrs']['seo']) && !empty($block['attrs']['seo'])))) {
                        
                        // Check for keywords in block attributes
                        if (isset($block['attrs']['seo']['focusKeyphrase'])) {
                            $keywords[] = $block['attrs']['seo']['focusKeyphrase'];
                        }
                    }
                }
            }
        }

        // If still no keywords, check directly in the wp_options table
        if (empty($keywords)) {
            // Some Yoast versions store global data in options table
            $search_pattern = $wpdb->esc_like('wpseo_taxonomy_meta') . '%';
            $options_query = $wpdb->prepare(
                "SELECT option_value FROM $wpdb->options WHERE option_name LIKE %s LIMIT 1",
                $search_pattern
            );
            
            $options_data = $wpdb->get_var($options_query);
            if ($options_data) {
                $tax_data = maybe_unserialize($options_data);
                
                // Get post terms
                $post_terms = wp_get_post_terms($post_id, array('category', 'post_tag'));
                if (!empty($post_terms) && !is_wp_error($post_terms)) {
                    foreach ($post_terms as $term) {
                        if (isset($tax_data[$term->taxonomy][$term->term_id]['wpseo_focuskw'])) {
                            $keywords[] = sanitize_text_field($tax_data[$term->taxonomy][$term->term_id]['wpseo_focuskw']);
                        }
                    }
                }
            }
        }

        return $keywords;
    }
    
    /**
     * Get keywords from All in One SEO
     *
     * @param int $attachment_id The ID of the attachment
     * @param int $post_id The ID of the parent post
     * @return array Array of keywords
     */
    private function aio_seo_keywords($attachment_id, $post_id) {
        global $wpdb;
        $keywords = array();
        
        // First try the custom AIOSEO table (new version 4.x+)
        $aioseo_table = $wpdb->prefix . 'aioseo_posts';
        $cache_key = 'wsatm_aioseo_table_exists_' . $aioseo_table;
        $table_exists = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
        if ($table_exists === false) {
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $aioseo_table));
            wp_cache_set($cache_key, $table_exists, 'ws-image-alt-text-generator', 3600);
        }
        if ($table_exists) {
            $cache_key = 'wsatm_aioseo_data_' . $post_id;
            $aioseo_data = wp_cache_get($cache_key, 'ws-image-alt-text-generator');
            if ($aioseo_data === false) {
                $aioseo_data = $wpdb->get_row($wpdb->prepare(
                    "SELECT keyphrases FROM {$aioseo_table} WHERE post_id = %d",
                    $post_id
                ));
                wp_cache_set($cache_key, $aioseo_data, 'ws-image-alt-text-generator', 3600);
            }
            if ($aioseo_data && !empty($aioseo_data->keyphrases)) {
                
                $keyphrases = json_decode($aioseo_data->keyphrases, true);
                
                // Add focus keyphrase
                if (isset($keyphrases['focus']['keyphrase']) && !empty($keyphrases['focus']['keyphrase'])) {
                    $keywords[] = $keyphrases['focus']['keyphrase'];
                }
                
                // Add additional keyphrases
                if (isset($keyphrases['additional']) && is_array($keyphrases['additional'])) {
                    foreach ($keyphrases['additional'] as $additional) {
                        if (isset($additional['keyphrase']) && !empty($additional['keyphrase'])) {
                            $keywords[] = $additional['keyphrase'];
                        }
                    }
                }
                
                if (!empty($keywords)) {
                    return $keywords;
                }
            }
        }
        
        // Fallback to post meta (older versions or alternative storage)
        
        // Check for All in One SEO focus keyphrase
        $aioseo_keyphrases = get_post_meta($post_id, '_aioseo_keyphrases', true);
        if (!empty($aioseo_keyphrases) && is_array($aioseo_keyphrases)) {
            if (isset($aioseo_keyphrases['focus']) && isset($aioseo_keyphrases['focus']['keyphrase'])) {
                $keywords[] = $aioseo_keyphrases['focus']['keyphrase'];
            }
            
            // Check for additional keyphrases
            if (isset($aioseo_keyphrases['additional']) && is_array($aioseo_keyphrases['additional'])) {
                foreach ($aioseo_keyphrases['additional'] as $additional_keyphrase) {
                    if (isset($additional_keyphrase['keyphrase']) && !empty($additional_keyphrase['keyphrase'])) {
                        $keywords[] = $additional_keyphrase['keyphrase'];
                    }
                }
            }
        }
        
        // Legacy AIOSEO keywords
        $legacy_keywords = get_post_meta($post_id, '_aioseop_keywords', true);
        if (!empty($legacy_keywords)) {
            $legacy_keywords_array = explode(',', $legacy_keywords);
            foreach ($legacy_keywords_array as $legacy_keyword) {
                $legacy_keyword = trim($legacy_keyword);
                if (!empty($legacy_keyword) && !in_array($legacy_keyword, $keywords)) {
                    $keywords[] = $legacy_keyword;
                }
            }
        }
        
        return $keywords;
    }
    
    /**
     * Get keywords from RankMath SEO
     *
     * @param int $attachment_id The ID of the attachment
     * @param int $post_id The ID of the parent post
     * @return array Array of keywords
     */
    private function rankmath_seo_keywords($attachment_id, $post_id) {
        global $wpdb;
        $keywords = array();
        
        // Method 1: Direct check on the provided post ID
        if (!empty($post_id)) {
            // Check for RankMath focus keyword
            $rankmath_focus_keyword = get_post_meta($post_id, 'rank_math_focus_keyword', true);
            
            if (!empty($rankmath_focus_keyword)) {
                $rankmath_keywords = explode(',', $rankmath_focus_keyword);
                foreach ($rankmath_keywords as $rankmath_keyword) {
                    $rankmath_keyword = trim($rankmath_keyword);
                    if (!empty($rankmath_keyword)) {
                        $keywords[] = $rankmath_keyword;
                    }
                }
                
                if (!empty($keywords)) {
                    return $keywords;
                }
            }
        }
        
        // Method 2: Check directly on the attachment itself
        $direct_rankmath = get_post_meta($attachment_id, 'rank_math_focus_keyword', true);
        if (!empty($direct_rankmath)) {
            $direct_keywords = explode(',', $direct_rankmath);
            foreach ($direct_keywords as $direct_keyword) {
                $direct_keyword = trim($direct_keyword);
                if (!empty($direct_keyword)) {
                    $keywords[] = $direct_keyword;
                }
            }
            
            if (!empty($keywords)) {
                return $keywords;
            }
        }
        
        // Method 3: Check if attachment is featured image for any post
        $featured_query = $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d LIMIT 1",
            $attachment_id
        );
        $featured_post_id = $wpdb->get_var($featured_query);
        
        if ($featured_post_id) {
            $featured_keywords = get_post_meta($featured_post_id, 'rank_math_focus_keyword', true);
            if (!empty($featured_keywords)) {
                $featured_keywords_array = explode(',', $featured_keywords);
                foreach ($featured_keywords_array as $featured_keyword) {
                    $featured_keyword = trim($featured_keyword);
                    if (!empty($featured_keyword)) {
                        $keywords[] = $featured_keyword;
                    }
                }
                
                if (!empty($keywords)) {
                    return $keywords;
                }
            }
        }
        
        // Method 4: Search for the image in post content
        if (empty($keywords)) {
            // Get image URL and filename
            $image_url = wp_get_attachment_url($attachment_id);
            if ($image_url) {
                $filename = basename($image_url);
                
                // Search for posts containing this image
                $content_query = $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} 
                    WHERE post_type NOT IN ('attachment', 'revision', 'nav_menu_item') 
                    AND post_status = 'publish' 
                    AND post_content LIKE %s 
                    LIMIT 1",
                    '%' . $wpdb->esc_like($filename) . '%'
                );
                
                $content_post_id = $wpdb->get_var($content_query);
                
                if ($content_post_id) {
                    $content_keywords = get_post_meta($content_post_id, 'rank_math_focus_keyword', true);
                    if (!empty($content_keywords)) {
                        $content_keywords_array = explode(',', $content_keywords);
                        foreach ($content_keywords_array as $content_keyword) {
                            $content_keyword = trim($content_keyword);
                            if (!empty($content_keyword)) {
                                $keywords[] = $content_keyword;
                            }
                        }
                        
                        if (!empty($keywords)) {
                            return $keywords;
                        }
                    }
                }
            }
        }
        
        // Method 5: Fall back to any post with RankMath keywords if all else fails
        if (empty($keywords)) {
            $any_keyword_query = $wpdb->prepare(
                "SELECT post_id, meta_value FROM {$wpdb->postmeta} 
                WHERE meta_key = %s AND meta_value != '' 
                ORDER BY post_id DESC LIMIT 1",
                'rank_math_focus_keyword'
            );
            
            $any_keyword = $wpdb->get_row($any_keyword_query);
            
            if ($any_keyword) {
                $any_keywords_array = explode(',', $any_keyword->meta_value);
                foreach ($any_keywords_array as $any_keyword_item) {
                    $any_keyword_item = trim($any_keyword_item);
                    if (!empty($any_keyword_item)) {
                        $keywords[] = $any_keyword_item;
                    }
                }
                
                if (!empty($keywords)) {
                    return $keywords;
                }
            }
        }
        
        return $keywords;
    }
    
    /**
     * Get keywords from SEOPress
     *
     * @param int $attachment_id The ID of the attachment
     * @param int $post_id The ID of the parent post
     * @return array Array of keywords
     */
    private function seopress_seo_keywords($attachment_id, $post_id) {
        $keywords = array();
        
        // Check for SEOPress target keywords
        $seopress_kw = get_post_meta($post_id, '_seopress_analysis_target_kw', true);
        if (!empty($seopress_kw)) {
            $seopress_keywords = explode(',', $seopress_kw);
            foreach ($seopress_keywords as $seopress_keyword) {
                $seopress_keyword = trim($seopress_keyword);
                if (!empty($seopress_keyword)) {
                    $keywords[] = $seopress_keyword;
                }
            }
        }
        
        return $keywords;
    }
    
    /**
     * Get Yoast SEO keywords from REST API structure in newer versions
     *
     * @param int $post_id Post ID to check
     * @return array Array of keywords
     */
    private function get_yoast_rest_api_keywords($post_id) {
        $keywords = array();
        
        // Path 1: Check the post meta _yoast_wpseo_metadesc to see if Yoast SEO is active on this post
        $has_yoast_meta = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
        if (empty($has_yoast_meta)) {
            return $keywords;
        }
        
        // Path 2: Try the newest storage method first (14.x+)
        $focus_keyphrase = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
        if (!empty($focus_keyphrase)) {
            $keywords[] = $focus_keyphrase;
        }
        
        // Path 3: Direct REST data access via wp-json prefix in newer versions
        if (class_exists('WPSEO_Meta')) {
            if (method_exists('WPSEO_Meta', 'get_value')) {
                $rest_keyphrase = \WPSEO_Meta::get_value('focuskw', $post_id);
                if (!empty($rest_keyphrase) && !in_array($rest_keyphrase, $keywords)) {
                    $keywords[] = $rest_keyphrase;
                }
            }
        }
        
        // Path 4: Check for the JSON-encoded related keyphrases (Premium)
        $related_keyphrases = get_post_meta($post_id, '_yoast_wpseo_focuskeywords', true);
        if (!empty($related_keyphrases)) {
            $decoded = json_decode($related_keyphrases, true);
            if (is_array($decoded)) {
                foreach ($decoded as $kw_data) {
                    if (is_array($kw_data) && isset($kw_data['keyword'])) {
                        $keyword = $kw_data['keyword'];
                    } else if (is_string($kw_data)) {
                        $keyword = $kw_data;
                    }
                    
                    if (!empty($keyword) && !in_array($keyword, $keywords)) {
                        $keywords[] = $keyword;
                    }
                }
            } else if (is_string($decoded)) {
                // Sometimes it's double-encoded
                $doubly_decoded = json_decode($decoded, true);
                if (is_array($doubly_decoded)) {
                    foreach ($doubly_decoded as $kw) {
                        if (!empty($kw) && !in_array($kw, $keywords)) {
                            $keywords[] = $kw;
                        }
                    }
                }
            }
        }
        
        // Path 5: Try new Yoast 14+ structure with direct keyphrases in post_content
        $post_content = get_post_field('post_content', $post_id);
        
		// Look for Yoast SEO block data encoded in HTML comments
        if (strpos($post_content, '<!-- wp:yoast-seo') !== false) {
            preg_match_all('/<!-- wp:yoast-seo\/([a-z-]+) (.*?) -->/', $post_content, $matches);
            
            if (!empty($matches[2])) {
                foreach ($matches[2] as $json_attrs) {
                    $block_data = json_decode($json_attrs, true);
                    if (isset($block_data['attributes']['keyphrase'])) {
                        $keywords[] = $block_data['attributes']['keyphrase'];
                    }
                }
            }
        }
        
        return $keywords;
    }

    /**
     * Directly check RankMath keywords for debugging purposes
     * 
     * @param int $attachment_id The attachment ID
     * @param int $post_id Optional post ID to check
     * @return array Debug information about RankMath keywords
     *
     * Commented out the entire debugging function to prevent it from being used
     * in a production environment.
	 */
    /*
    public function debug_rankmath_keywords($attachment_id, $post_id = null) {
        global $wpdb;
        $debug = array();
        
        // Get attachment details
        $attachment = get_post($attachment_id);
        $debug['attachment'] = array(
            'id' => $attachment_id,
            'title' => $attachment ? $attachment->post_title : 'Not found',
            'parent_post_id' => $attachment ? $attachment->post_parent : 'None'
        );
        
        // Check direct keywords on attachment
        $direct_keywords = get_post_meta($attachment_id, 'rank_math_focus_keyword', true);
        $debug['direct_keywords'] = !empty($direct_keywords) ? $direct_keywords : 'None found';
        
        // If post ID is provided, check that post
        if ($post_id) {
            $post_keywords = get_post_meta($post_id, 'rank_math_focus_keyword', true);
            $debug['provided_post'] = array(
                'id' => $post_id,
                'title' => get_the_title($post_id),
                'keywords' => !empty($post_keywords) ? $post_keywords : 'None found'
            );
        }
        
        // Find parent post if not provided
        if (!$post_id && $attachment && $attachment->post_parent) {
            $parent_id = $attachment->post_parent;
            $parent_keywords = get_post_meta($parent_id, 'rank_math_focus_keyword', true);
            $debug['parent_post'] = array(
                'id' => $parent_id,
                'title' => get_the_title($parent_id),
                'keywords' => !empty($parent_keywords) ? $parent_keywords : 'None found'
            );
        }
        
        // Check if featured image for any post
        $featured_query = $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d LIMIT 5",
            $attachment_id
        );
        $featured_posts = $wpdb->get_results($featured_query);
        
        if (!empty($featured_posts)) {
            $debug['featured_posts'] = array();
            foreach ($featured_posts as $post) {
                $featured_keywords = get_post_meta($post->post_id, 'rank_math_focus_keyword', true);
                $debug['featured_posts'][] = array(
                    'id' => $post->post_id,
                    'title' => get_the_title($post->post_id),
                    'keywords' => !empty($featured_keywords) ? $featured_keywords : 'None found'
                );
            }
        }
        
        // Get all posts with RankMath keywords
        $all_keywords_query = $wpdb->prepare(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} 
            WHERE meta_key = %s AND meta_value != '' LIMIT 10",
            'rank_math_focus_keyword'
        );
        $all_keywords = $wpdb->get_results($all_keywords_query);
        
        if (!empty($all_keywords)) {
            $debug['all_rankmath_posts'] = array();
            foreach ($all_keywords as $row) {
                $debug['all_rankmath_posts'][] = array(
                    'id' => $row->post_id,
                    'title' => get_the_title($row->post_id),
                    'keywords' => $row->meta_value
                );
            }
        } else {
            $debug['all_rankmath_posts'] = 'No posts with RankMath keywords found';
        }
        
        return $debug;
    }
    */
}