<?php
/**
 * Resolve report URLs to posts on this site, and a live content audit.
 *
 * Report URLs point at the production host (e.g. https://aptrubber.com/…); they are
 * mapped onto this site's home URL before lookup so staging works too.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Site content helpers.
 */
class MME_SEO_Site_Content {

	/**
	 * Post types the dashboard looks at.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array( 'page', 'post' );
		if ( post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		return (array) apply_filters( 'mme_seo_post_types', $types );
	}

	/**
	 * Find the post behind a URL (any status). Returns null when not found.
	 *
	 * @param string|null $url  URL from the report.
	 * @param string      $slug Optional slug fallback.
	 * @return WP_Post|null
	 */
	public static function resolve( $url, $slug = '' ) {
		static $cache = array();
		$key = (string) $url . '|' . $slug;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}

		$post = null;
		if ( $url ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			$path = '' === $path ? '/' : $path;
			$home = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

			if ( '/' === $path || $home === trailingslashit( $path ) ) {
				$front = (int) get_option( 'page_on_front' );
				$post  = $front ? get_post( $front ) : null;
			}
			if ( ! $post ) {
				$id   = url_to_postid( home_url( $path ) );
				$post = $id ? get_post( $id ) : null;
			}
			if ( ! $post ) {
				// Language home (e.g. /vi/) with Polylang: translated front page.
				$segments = array_values( array_filter( explode( '/', trim( $path, '/' ) ) ) );
				if ( 1 === count( $segments ) && function_exists( 'pll_get_post' ) && function_exists( 'pll_languages_list' )
					&& in_array( $segments[0], (array) pll_languages_list( array( 'fields' => 'slug' ) ), true ) ) {
					$front = (int) get_option( 'page_on_front' );
					$tid   = $front ? pll_get_post( $front, $segments[0] ) : 0;
					$post  = $tid ? get_post( $tid ) : null;
				}
				if ( ! $post && $segments && '' === $slug ) {
					$slug = sanitize_title( end( $segments ) );
				}
			}
		}
		if ( ! $post && $slug ) {
			$found = get_posts(
				array(
					'name'             => $slug,
					'post_type'        => self::post_types(),
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page'   => 1,
					'suppress_filters' => true,
					'lang'             => '',
				)
			);
			$post  = $found ? $found[0] : null;
		}

		$cache[ $key ] = $post;
		return $post;
	}

	/**
	 * Live status of a post: published | writing | planned (not found).
	 *
	 * @param WP_Post|null $post Post.
	 * @return string
	 */
	public static function status_of( $post ) {
		if ( ! $post ) {
			return 'planned';
		}
		return 'publish' === $post->post_status ? 'published' : 'writing';
	}

	/**
	 * "New post" URL with a prefilled title (and Polylang language when available).
	 *
	 * @param string $title Title.
	 * @param string $lang  Language slug.
	 * @return string
	 */
	public static function new_post_url( $title, $lang = '' ) {
		$args = array( 'post_title' => $title );
		if ( $lang && function_exists( 'pll_languages_list' ) && in_array( $lang, (array) pll_languages_list( array( 'fields' => 'slug' ) ), true ) ) {
			$args['new_lang'] = $lang;
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'post-new.php' ) );
	}

	/**
	 * Live content audit of published/draft content. Computed when viewed – not part of the report.
	 *
	 * @param int $limit Max items.
	 * @return array[]
	 */
	public static function audit( $limit = 400 ) {
		$posts = get_posts(
			array(
				'post_type'        => self::post_types(),
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => $limit,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'lang'             => '',
			)
		);
		$rows  = array();
		foreach ( $posts as $p ) {
			$text   = wp_strip_all_tags( strip_shortcodes( (string) $p->post_content ) );
			$words  = count( preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY ) );
			$lang   = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $p->ID ) : '';
			$rows[] = array(
				'id'       => $p->ID,
				'title'    => get_the_title( $p ) ? get_the_title( $p ) : '#' . $p->ID,
				'type'     => $p->post_type,
				'status'   => $p->post_status,
				'lang'     => $lang,
				'words'    => $words,
				'meta'     => '' !== trim( (string) get_post_meta( $p->ID, 'rank_math_description', true ) ),
				'focus'    => (string) get_post_meta( $p->ID, 'rank_math_focus_keyword', true ),
				'thumb'    => has_post_thumbnail( $p ),
				'url'      => get_permalink( $p ),
				'edit'     => get_edit_post_link( $p->ID, 'raw' ),
				'modified' => $p->post_modified,
			);
		}
		return $rows;
	}
}
