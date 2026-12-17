<?php
/**
 * SEO integration for the Image Alt Text Generator
 *
 * @package ws_img_alt_generator
 */

if ( ! defined( 'ABSPATH' ) ) {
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
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'wordpress-seo/wp-seo.php' ) || is_plugin_active( 'wordpress-seo-premium/wp-seo-premium.php' );
	}

	/**
	 * Check if RankMath is active
	 *
	 * @return boolean
	 */
	private function is_rankmath_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		// The constant also finds Rank Math in a renamed plugin folder.
		return defined( 'RANK_MATH_VERSION' ) || is_plugin_active( 'seo-by-rank-math/rank-math.php' );
	}

	/**
	 * Check if All in One SEO is active
	 *
	 * @return boolean
	 */
	private function is_aioseo_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'all-in-one-seo-pack/all_in_one_seo_pack.php' ) || is_plugin_active( 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' );
	}

	/**
	 * Check if SEOPress is active
	 *
	 * @return boolean
	 */
	private function is_seopress_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'wp-seopress/seopress.php' ) || is_plugin_active( 'wp-seopress-pro/seopress-pro.php' );
	}

	/**
	 * Get SEO keywords for an attachment
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $explicit_post_id Optional post ID to check for keywords.
	 * @return array Array of keywords
	 */
	public function get_keywords( $attachment_id, $explicit_post_id = null ) {
		// Use standard WordPress option function with default value (true).
		$use_seo_keywords = get_option( 'wsimgaltgen_use_seo_keywords', true );

		// Simple boolean check - if option is empty, it's disabled.
		$is_disabled = empty( $use_seo_keywords );

		if ( $is_disabled ) {
			return array();
		}

		// First check if the attachment itself has keywords (some plugins might add them directly).
		$direct_keywords = array();

		// Check if RankMath keywords exist directly on the attachment.
		$direct_rankmath = get_post_meta( $attachment_id, 'rank_math_focus_keyword', true );
		if ( ! empty( $direct_rankmath ) ) {

			// If we found direct keywords, process and return them.
			$rankmath_keywords = explode( ',', $direct_rankmath );
			foreach ( $rankmath_keywords as $rankmath_keyword ) {
				$rankmath_keyword = trim( $rankmath_keyword );
				if ( ! empty( $rankmath_keyword ) ) {
					$direct_keywords[] = $rankmath_keyword;
				}
			}

			if ( ! empty( $direct_keywords ) ) {
				return $direct_keywords;
			}
		}

		// If explicit post ID is provided, use it directly.
		$post_id = $explicit_post_id;

		// If no explicit post ID, try to find the parent post.
		if ( empty( $post_id ) ) {
			// Method 1: Try to get the parent post ID for the attachment.
			$cache_key = 'wsatm_parent_post_' . $attachment_id;
			$post_id   = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
			if ( false === $post_id ) {
				$post_id = (int) wp_get_post_parent_id( $attachment_id );
				wp_cache_set( $cache_key, $post_id, 'ws-image-alt-text-generator', 3600 );
			}
		}

		// NEW: If we found a post, check if it uses Gutenberg.
		if ( ! empty( $post_id ) ) {
			$post_content = get_post_field( 'post_content', $post_id );
			$uses_blocks  = has_blocks( $post_content );

			if ( $uses_blocks ) {

				// Try to get Yoast SEO data directly via REST API approach for newest Yoast versions.
				if ( $this->is_yoast_active() ) {
					// First try direct meta methods.
					$rest_keywords = $this->get_yoast_rest_api_keywords( $post_id );
					if ( ! empty( $rest_keywords ) ) {
						return $rest_keywords;
					}
				}
			}
		}

		// Try each SEO plugin in sequence to find keywords.
		$all_keywords = array();

		// Only continue if we have a valid post ID or for plugins that can find related posts.
		if ( ! empty( $post_id ) || $this->is_yoast_active() || $this->is_rankmath_active() ) {
			// Try RankMath first. It also finds posts that use an image without a parent.
			if ( $this->is_rankmath_active() ) {
				$all_keywords = $this->rankmath_seo_keywords( $attachment_id, $post_id );
				if ( ! empty( $all_keywords ) ) {
					return $all_keywords;
				}
			}

			// Try Yoast SEO (can find related posts through link table).
			if ( $this->is_yoast_active() ) {
				$all_keywords = $this->yoast_seo_keywords( $attachment_id, $post_id );
				if ( ! empty( $all_keywords ) ) {
					return $all_keywords;
				}
			}

			// Try All in One SEO (requires post ID).
			if ( ! empty( $post_id ) && $this->is_aioseo_active() ) {
				$all_keywords = $this->aio_seo_keywords( $attachment_id, $post_id );
				if ( ! empty( $all_keywords ) ) {
					return $all_keywords;
				}
			}

			// Try SEOPress (requires post ID).
			if ( ! empty( $post_id ) && $this->is_seopress_active() ) {
				$all_keywords = $this->seopress_seo_keywords( $attachment_id, $post_id );
				if ( ! empty( $all_keywords ) ) {
					return $all_keywords;
				}
			}
		}

		// Allow filtering of keywords
		// The hook name is public API. Renaming it would break existing third-party filters.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores
		$all_keywords = apply_filters( 'ws-image-alt-text-generator-seo-keywords', $all_keywords, $attachment_id, $post_id );

		if ( empty( $all_keywords ) ) {
			return $all_keywords;
		}

		return $all_keywords;
	}

	/**
	 * Get keywords from Yoast SEO
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $post_id The ID of the parent post.
	 * @return array Array of keywords
	 */
	private function yoast_seo_keywords( $attachment_id, $post_id ) {
		global $wpdb;
		$keywords = array();

		// Check if Yoast SEO is actually active.
		if ( ! $this->is_yoast_active() ) {
			return $keywords;
		}

		// If no post ID is provided, try to find a related post through Yoast's link table.
		if ( empty( $post_id ) ) {
			$table_name   = $wpdb->prefix . 'yoast_seo_links';
			$cache_key    = 'wsatm_yoast_links_table_exists_' . $table_name;
			$table_exists = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
			if ( false === $table_exists ) {
				$table_exists = $this->table_exists( $table_name );
				wp_cache_set( $cache_key, $table_exists, 'ws-image-alt-text-generator', 3600 );
			}
			if ( $table_exists ) {
				$cache_key = 'wsatm_yoast_link_post_' . $attachment_id;
				$results   = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
				if ( false === $results ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Yoast link table has no API. The result is cached.
					$results = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id FROM %i WHERE target_post_id = %d', $table_name, $attachment_id ) );
					wp_cache_set( $cache_key, $results, 'ws-image-alt-text-generator', 3600 );
				}
				if ( ! empty( $results ) ) {
					$post_id = $results[0]->post_id;
				}
			}
		}

		// If we still don't have a valid post ID, we can't proceed.
		if ( empty( $post_id ) ) {
			return $keywords;
		}

		// Check for Yoast SEO focus keyphrase.
		$yoast_focus_keyphrase = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );

		if ( ! empty( $yoast_focus_keyphrase ) ) {
			$keywords[] = $yoast_focus_keyphrase;
		} else {
			// Try alternative method for getting Yoast data.
			if ( class_exists( 'WPSEO_Meta' ) ) {
				$alt_focus_kw = \WPSEO_Meta::get_value( 'focuskw', $post_id );
				if ( ! empty( $alt_focus_kw ) ) {
					$keywords[] = $alt_focus_kw;
				}
			}

			// Try Gutenberg/Block Editor data.
			$gutenberg_data = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
			if ( ! empty( $gutenberg_data ) ) {

				// For Gutenberg posts, Yoast often stores data in the wp_yoast_indexable table.
				global $wpdb;
				$indexable_table = $wpdb->prefix . 'yoast_indexable';
				$cache_key       = 'wsatm_yoast_indexable_table_exists_' . $indexable_table;
				$table_exists    = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
				if ( false === $table_exists ) {
					$table_exists = $this->table_exists( $indexable_table );
					wp_cache_set( $cache_key, $table_exists, 'ws-image-alt-text-generator', 3600 );
				}
				if ( $table_exists ) {
					$cache_key      = 'wsatm_yoast_indexable_data_' . $post_id;
					$indexable_data = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
					if ( false === $indexable_data ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Yoast indexable table has no stable API. The result is cached.
						$indexable_data = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT primary_focus_keyword, keywords_json FROM %i WHERE object_id = %d AND object_type = 'post'",
								$indexable_table,
								$post_id
							)
						);
						wp_cache_set( $cache_key, $indexable_data, 'ws-image-alt-text-generator', 3600 );
					}
					if ( $indexable_data ) {
						if ( ! empty( $indexable_data->primary_focus_keyword ) ) {
							$keywords[] = $indexable_data->primary_focus_keyword;
						}

						if ( ! empty( $indexable_data->keywords_json ) ) {
							$additional_keywords = json_decode( $indexable_data->keywords_json, true );
							if ( is_array( $additional_keywords ) ) {
								foreach ( $additional_keywords as $kw ) {
									if ( ! in_array( $kw, $keywords, true ) ) {
										$keywords[] = $kw;
									}
								}
							}
						}
					}
				}
			}
		}

		// Check for Yoast SEO additional keyphrases (Premium).
		$yoast_keyword_metadata = get_post_meta( $post_id, '_yoast_wpseo_keywordresults', true );
		if ( ! empty( $yoast_keyword_metadata ) ) {
			$yoast_keywords_json = json_decode( $yoast_keyword_metadata, true );
			if ( is_array( $yoast_keywords_json ) && ! empty( $yoast_keywords_json ) ) {
				foreach ( $yoast_keywords_json as $yoast_keyword_result ) {
					if ( isset( $yoast_keyword_result['keyword'] ) && ! in_array( $yoast_keyword_result['keyword'], $keywords, true ) ) {
						$keywords[] = $yoast_keyword_result['keyword'];
					}
				}
			}
		} else {

			// Try Yoast Premium storage format.
			$premium_keywords = get_post_meta( $post_id, '_yoast_wpseo_focuskeywords', true );
			if ( ! empty( $premium_keywords ) ) {
				$premium_kw_decoded = json_decode( $premium_keywords, true );
				if ( is_array( $premium_kw_decoded ) ) {
					foreach ( $premium_kw_decoded as $premium_kw ) {
						if ( ! empty( $premium_kw ) && ! in_array( $premium_kw, $keywords, true ) ) {
							$keywords[] = $premium_kw;
						}
					}
				}
			}
		}

		// Try alternative Gutenberg storage.
		$yoast_json_meta = get_post_meta( $post_id, '_yoast_wpseo_focuskw_text_input', true );
		if ( ! empty( $yoast_json_meta ) ) {
			$keywords[] = $yoast_json_meta;
		}

		// Try Gutenberg REST API storage approach.
		$json_data = get_post_meta( $post_id, '_yoast_wpseo_saved_data', true );
		if ( ! empty( $json_data ) && is_string( $json_data ) ) {
			$decoded_data = json_decode( $json_data, true );

			if ( is_array( $decoded_data ) && isset( $decoded_data['keywords'] ) ) {
				foreach ( $decoded_data['keywords'] as $key => $kw_data ) {
					if ( isset( $kw_data['name'] ) && ! empty( $kw_data['name'] ) ) {
						$keywords[] = $kw_data['name'];
					}
				}
			}
		}

		// Try the direct Block Editor storage method.
		$post_content = get_post_field( 'post_content', $post_id );
		if ( strpos( $post_content, 'wp:yoast-seo' ) !== false || strpos( $post_content, 'yoast-seo' ) !== false ) {

			// Parse blocks to find Yoast SEO data.
			if ( function_exists( 'parse_blocks' ) ) {
				$blocks = parse_blocks( $post_content );
				foreach ( $blocks as $block ) {
					if ( isset( $block['blockName'] ) &&
						( strpos( $block['blockName'], 'yoast-seo' ) !== false ||
						( isset( $block['attrs']['seo'] ) && ! empty( $block['attrs']['seo'] ) ) ) ) {

						// Check for keywords in block attributes.
						if ( isset( $block['attrs']['seo']['focusKeyphrase'] ) ) {
							$keywords[] = $block['attrs']['seo']['focusKeyphrase'];
						}
					}
				}
			}
		}

		// If still no keywords, check directly in the wp_options table.
		if ( empty( $keywords ) ) {
			// Yoast stores term SEO data in the wpseo_taxonomy_meta option.
			$tax_data = get_option( 'wpseo_taxonomy_meta' );
			if ( $tax_data ) {

				// Get post terms.
				$post_terms = wp_get_post_terms( $post_id, array( 'category', 'post_tag' ) );
				if ( ! empty( $post_terms ) && ! is_wp_error( $post_terms ) ) {
					foreach ( $post_terms as $term ) {
						if ( isset( $tax_data[ $term->taxonomy ][ $term->term_id ]['wpseo_focuskw'] ) ) {
							$keywords[] = sanitize_text_field( $tax_data[ $term->taxonomy ][ $term->term_id ]['wpseo_focuskw'] );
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
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $post_id The ID of the parent post.
	 * @return array Array of keywords
	 */
	private function aio_seo_keywords( $attachment_id, $post_id ) {
		global $wpdb;
		$keywords = array();

		// First try the custom AIOSEO table (new version 4.x+).
		$aioseo_table = $wpdb->prefix . 'aioseo_posts';
		$cache_key    = 'wsatm_aioseo_table_exists_' . $aioseo_table;
		$table_exists = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
		if ( false === $table_exists ) {
			$table_exists = $this->table_exists( $aioseo_table );
			wp_cache_set( $cache_key, $table_exists, 'ws-image-alt-text-generator', 3600 );
		}
		if ( $table_exists ) {
			$cache_key   = 'wsatm_aioseo_data_' . $post_id;
			$aioseo_data = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
			if ( false === $aioseo_data ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- AIOSEO post table has no stable API. The result is cached.
				$aioseo_data = $wpdb->get_row(
					$wpdb->prepare(
						'SELECT keyphrases FROM %i WHERE post_id = %d',
						$aioseo_table,
						$post_id
					)
				);
				wp_cache_set( $cache_key, $aioseo_data, 'ws-image-alt-text-generator', 3600 );
			}
			if ( $aioseo_data && ! empty( $aioseo_data->keyphrases ) ) {

				$keyphrases = json_decode( $aioseo_data->keyphrases, true );

				// Add focus keyphrase.
				if ( isset( $keyphrases['focus']['keyphrase'] ) && ! empty( $keyphrases['focus']['keyphrase'] ) ) {
					$keywords[] = $keyphrases['focus']['keyphrase'];
				}

				// Add additional keyphrases.
				if ( isset( $keyphrases['additional'] ) && is_array( $keyphrases['additional'] ) ) {
					foreach ( $keyphrases['additional'] as $additional ) {
						if ( isset( $additional['keyphrase'] ) && ! empty( $additional['keyphrase'] ) ) {
							$keywords[] = $additional['keyphrase'];
						}
					}
				}

				if ( ! empty( $keywords ) ) {
					return $keywords;
				}
			}
		}

		// Fallback to post meta (older versions or alternative storage).

		// Check for All in One SEO focus keyphrase.
		$aioseo_keyphrases = get_post_meta( $post_id, '_aioseo_keyphrases', true );
		if ( ! empty( $aioseo_keyphrases ) && is_array( $aioseo_keyphrases ) ) {
			if ( isset( $aioseo_keyphrases['focus'] ) && isset( $aioseo_keyphrases['focus']['keyphrase'] ) ) {
				$keywords[] = $aioseo_keyphrases['focus']['keyphrase'];
			}

			// Check for additional keyphrases.
			if ( isset( $aioseo_keyphrases['additional'] ) && is_array( $aioseo_keyphrases['additional'] ) ) {
				foreach ( $aioseo_keyphrases['additional'] as $additional_keyphrase ) {
					if ( isset( $additional_keyphrase['keyphrase'] ) && ! empty( $additional_keyphrase['keyphrase'] ) ) {
						$keywords[] = $additional_keyphrase['keyphrase'];
					}
				}
			}
		}

		// Legacy AIOSEO keywords.
		$legacy_keywords = get_post_meta( $post_id, '_aioseop_keywords', true );
		if ( ! empty( $legacy_keywords ) ) {
			$legacy_keywords_array = explode( ',', $legacy_keywords );
			foreach ( $legacy_keywords_array as $legacy_keyword ) {
				$legacy_keyword = trim( $legacy_keyword );
				if ( ! empty( $legacy_keyword ) && ! in_array( $legacy_keyword, $keywords, true ) ) {
					$keywords[] = $legacy_keyword;
				}
			}
		}

		return $keywords;
	}

	/**
	 * Get keywords from Rank Math SEO.
	 *
	 * Keywords come only from content that uses the image. The search order is:
	 * the parent or explicit post, the attachment itself, published posts that
	 * use the image (see get_related_post_ids()), and then the Rank Math primary
	 * category of those posts. If no related content has a keyword, the result
	 * is empty. Keywords from unrelated posts are never used.
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $post_id       The ID of the parent or explicit post, or 0.
	 * @return array Array of keywords, primary keyword first.
	 */
	private function rankmath_seo_keywords( $attachment_id, $post_id ) {
		$attachment_id = (int) $attachment_id;
		$post_id       = (int) $post_id;

		if ( $post_id ) {
			$keywords = $this->parse_keyword_list( get_post_meta( $post_id, 'rank_math_focus_keyword', true ) );
			if ( ! empty( $keywords ) ) {
				return $keywords;
			}
		}

		$keywords = $this->parse_keyword_list( get_post_meta( $attachment_id, 'rank_math_focus_keyword', true ) );
		if ( ! empty( $keywords ) ) {
			return $keywords;
		}

		$related_ids = $this->get_related_post_ids( $attachment_id );

		foreach ( $related_ids as $related_id ) {
			$keywords = $this->parse_keyword_list( get_post_meta( $related_id, 'rank_math_focus_keyword', true ) );
			if ( ! empty( $keywords ) ) {
				return $keywords;
			}
		}

		$candidate_ids = $post_id ? array_merge( array( $post_id ), $related_ids ) : $related_ids;

		foreach ( $candidate_ids as $candidate_id ) {
			$keywords = $this->get_rankmath_primary_term_keywords( $candidate_id );
			if ( ! empty( $keywords ) ) {
				return $keywords;
			}
		}

		return array();
	}

	/**
	 * Split a Rank Math keyword value into a list.
	 *
	 * Rank Math stores the keywords as one comma-separated string. The first
	 * keyword is the primary keyword.
	 *
	 * @param mixed $value Stored meta value.
	 * @return array Trimmed, non-empty keywords in stored order.
	 */
	private function parse_keyword_list( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return array();
		}

		$keywords = array();
		foreach ( explode( ',', $value ) as $keyword ) {
			$keyword = trim( $keyword );
			if ( '' !== $keyword ) {
				$keywords[] = $keyword;
			}
		}

		return $keywords;
	}

	/**
	 * Get the Rank Math keywords of the primary term of a post.
	 *
	 * Rank Math stores the primary term ID in rank_math_primary_{taxonomy}.
	 *
	 * @param int $post_id Post ID.
	 * @return array Array of keywords.
	 */
	private function get_rankmath_primary_term_keywords( $post_id ) {
		foreach ( array( 'category', 'product_cat' ) as $taxonomy ) {
			$term_id = (int) get_post_meta( $post_id, 'rank_math_primary_' . $taxonomy, true );
			if ( $term_id ) {
				$keywords = $this->parse_keyword_list( get_term_meta( $term_id, 'rank_math_focus_keyword', true ) );
				if ( ! empty( $keywords ) ) {
					return $keywords;
				}
			}
		}

		return array();
	}

	/**
	 * Get published posts that use an image, most specific relation first.
	 *
	 * The order is: posts with the image as featured image, posts with the
	 * image in a WooCommerce product gallery, posts that reference the image
	 * ID in their content, and posts that contain the file name. The result
	 * is cached for 1 hour in the object cache.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int[] Post IDs without duplicates.
	 */
	private function get_related_post_ids( $attachment_id ) {
		global $wpdb;

		$attachment_id = (int) $attachment_id;
		$cache_key     = 'wsatm_related_posts_' . $attachment_id;
		$cached        = wp_cache_get( $cache_key, 'ws-image-alt-text-generator' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$ids = array();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- No core API finds posts by meta value or content reference. The result is cached below.

		// Featured image.
		$ids = array_merge(
			$ids,
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = '_thumbnail_id' AND m.meta_value = %s AND p.post_status = 'publish' ORDER BY p.post_modified DESC LIMIT 5",
					(string) $attachment_id
				)
			)
		);

		// WooCommerce product gallery. The value is a comma-separated ID list.
		$ids = array_merge(
			$ids,
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = '_product_image_gallery' AND CONCAT( ',', m.meta_value, ',' ) LIKE %s AND p.post_status = 'publish' ORDER BY p.post_modified DESC LIMIT 5",
					'%,' . $attachment_id . ',%'
				)
			)
		);

		// Content that references the attachment ID (image class or block attribute).
		$ids = array_merge(
			$ids,
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'attachment', 'revision', 'nav_menu_item' ) AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_modified DESC LIMIT 5",
					'%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . '"' ) . '%',
					'%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . ' ' ) . '%',
					'%' . $wpdb->esc_like( '"id":' . $attachment_id . ',' ) . '%',
					'%' . $wpdb->esc_like( '"id":' . $attachment_id . '}' ) . '%'
				)
			)
		);

		// Content that contains the file name.
		$image_url = wp_get_attachment_url( $attachment_id );
		if ( $image_url ) {
			$ids = array_merge(
				$ids,
				$wpdb->get_col(
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'attachment', 'revision', 'nav_menu_item' ) AND post_status = 'publish' AND post_content LIKE %s ORDER BY post_modified DESC LIMIT 5",
						'%' . $wpdb->esc_like( basename( $image_url ) ) . '%'
					)
				)
			);
		}

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		wp_cache_set( $cache_key, $ids, 'ws-image-alt-text-generator', 3600 );

		return $ids;
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table_name Full table name.
	 * @return bool
	 */
	private function table_exists( $table_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Callers cache the result.
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ) === $table_name;
	}

	/**
	 * Get keywords from SEOPress
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $post_id The ID of the parent post.
	 * @return array Array of keywords
	 */
	private function seopress_seo_keywords( $attachment_id, $post_id ) {
		$keywords = array();

		// Check for SEOPress target keywords.
		$seopress_kw = get_post_meta( $post_id, '_seopress_analysis_target_kw', true );
		if ( ! empty( $seopress_kw ) ) {
			$seopress_keywords = explode( ',', $seopress_kw );
			foreach ( $seopress_keywords as $seopress_keyword ) {
				$seopress_keyword = trim( $seopress_keyword );
				if ( ! empty( $seopress_keyword ) ) {
					$keywords[] = $seopress_keyword;
				}
			}
		}

		return $keywords;
	}

	/**
	 * Get Yoast SEO keywords from REST API structure in newer versions
	 *
	 * @param int $post_id Post ID to check.
	 * @return array Array of keywords
	 */
	private function get_yoast_rest_api_keywords( $post_id ) {
		$keywords = array();

		// Path 1: Check the post meta _yoast_wpseo_metadesc to see if Yoast SEO is active on this post.
		$has_yoast_meta = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
		if ( empty( $has_yoast_meta ) ) {
			return $keywords;
		}

		// Path 2: Try the newest storage method first (14.x+).
		$focus_keyphrase = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
		if ( ! empty( $focus_keyphrase ) ) {
			$keywords[] = $focus_keyphrase;
		}

		// Path 3: Direct REST data access via wp-json prefix in newer versions.
		if ( class_exists( 'WPSEO_Meta' ) ) {
			if ( method_exists( 'WPSEO_Meta', 'get_value' ) ) {
				$rest_keyphrase = \WPSEO_Meta::get_value( 'focuskw', $post_id );
				if ( ! empty( $rest_keyphrase ) && ! in_array( $rest_keyphrase, $keywords, true ) ) {
					$keywords[] = $rest_keyphrase;
				}
			}
		}

		// Path 4: Check for the JSON-encoded related keyphrases (Premium).
		$related_keyphrases = get_post_meta( $post_id, '_yoast_wpseo_focuskeywords', true );
		if ( ! empty( $related_keyphrases ) ) {
			$decoded = json_decode( $related_keyphrases, true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $kw_data ) {
					if ( is_array( $kw_data ) && isset( $kw_data['keyword'] ) ) {
						$keyword = $kw_data['keyword'];
					} elseif ( is_string( $kw_data ) ) {
						$keyword = $kw_data;
					}

					if ( ! empty( $keyword ) && ! in_array( $keyword, $keywords, true ) ) {
						$keywords[] = $keyword;
					}
				}
			} elseif ( is_string( $decoded ) ) {
				// Sometimes it's double-encoded.
				$doubly_decoded = json_decode( $decoded, true );
				if ( is_array( $doubly_decoded ) ) {
					foreach ( $doubly_decoded as $kw ) {
						if ( ! empty( $kw ) && ! in_array( $kw, $keywords, true ) ) {
							$keywords[] = $kw;
						}
					}
				}
			}
		}

		// Path 5: Try new Yoast 14+ structure with direct keyphrases in post_content.
		$post_content = get_post_field( 'post_content', $post_id );

		// Look for Yoast SEO block data encoded in HTML comments.
		if ( strpos( $post_content, '<!-- wp:yoast-seo' ) !== false ) {
			preg_match_all( '/<!-- wp:yoast-seo\/([a-z-]+) (.*?) -->/', $post_content, $matches );

			if ( ! empty( $matches[2] ) ) {
				foreach ( $matches[2] as $json_attrs ) {
					$block_data = json_decode( $json_attrs, true );
					if ( isset( $block_data['attributes']['keyphrase'] ) ) {
						$keywords[] = $block_data['attributes']['keyphrase'];
					}
				}
			}
		}

		return $keywords;
	}
}
