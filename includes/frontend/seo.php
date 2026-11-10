<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — search engines and translated pages.
 *
 * Translated pages live at the same address plus ?lang=<code>. So that search engines
 * index each language and show visitors the right one:
 * - every page lists its language versions with <link rel="alternate" hreflang>, plus
 *   x-default (the source language);
 * - a translated page's canonical URL keeps its ?lang (otherwise it would point at the
 *   source page and be treated as a duplicate) — WordPress core, Yoast and Rank Math;
 * - the WordPress sitemap gets one extra sitemap per translation language.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Locale-style code to an hreflang value: en_gb → en-GB, zh_hans → zh-Hans, de → de. */
function ramph_hreflang_code( string $code ): string {
    $parts = explode( '_', str_replace( '-', '_', strtolower( $code ) ) );
    $out   = array( $parts[0] );
    foreach ( array_slice( $parts, 1 ) as $part ) {
        $out[] = 2 === strlen( $part ) ? strtoupper( $part ) : ucfirst( $part );
    }
    return implode( '-', $out );
}

/** A URL in a given language: the source language has no ?lang, others ?lang=<code>. */
function ramph_url_in_language( string $url, string $code ): string {
    $url    = remove_query_arg( 'lang', $url );
    $source = ramph_get_source_language();
    if ( $source && strtolower( $source['code'] ) === strtolower( $code ) ) {
        return $url;
    }
    return add_query_arg( 'lang', strtolower( $code ), $url );
}

/**
 * The address of what is being viewed, without ?lang: the canonical URL for single
 * posts and pages, otherwise the requested address (so archives and plain permalinks
 * such as ?page_id=12 keep their own query).
 */
function ramph_current_base_url(): string {
    if ( is_singular() ) {
        $canonical = wp_get_canonical_url();
        if ( $canonical ) return remove_query_arg( 'lang', $canonical );
    }
    if ( is_front_page() ) {
        return home_url( '/' );
    }
    $uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
    $home = wp_parse_url( home_url() );
    $host = ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
    $url  = set_url_scheme( '//' . $host . $uri );
    return remove_query_arg( array( 'lang', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid' ), $url );
}

/** hreflang links for the current page. */
function ramph_output_hreflang(): void {
    if ( is_admin() || is_404() || is_search() || is_preview() || ! apply_filters( 'ramph_output_hreflang', true ) ) return;
    $languages = ramph_get_active_languages();
    $source    = ramph_get_source_language();
    if ( count( $languages ) < 2 || ! $source ) return;

    $base = ramph_current_base_url();
    foreach ( $languages as $lang ) {
        printf(
            '<link rel="alternate" hreflang="%s" href="%s" />' . "\n",
            esc_attr( ramph_hreflang_code( $lang['code'] ) ),
            esc_url( ramph_url_in_language( $base, $lang['code'] ) )
        );
    }
    printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( ramph_url_in_language( $base, $source['code'] ) ) );
}
add_action( 'wp_head', 'ramph_output_hreflang', 2 );

/** A translated page's canonical URL keeps its language. */
function ramph_filter_canonical( $url ) {
    if ( is_admin() || ! is_string( $url ) || '' === $url || ! ramph_current_language_id() ) return $url;
    return ramph_url_in_language( $url, ramph_current_language() );
}
add_filter( 'get_canonical_url', 'ramph_filter_canonical', 20 );
add_filter( 'wpseo_canonical', 'ramph_filter_canonical', 20 );
add_filter( 'rank_math/frontend/canonical', 'ramph_filter_canonical', 20 );

// ── Sitemap ───────────────────────────────────────────────────────────────────

/**
 * WordPress sitemap provider: /wp-sitemap-ramphlang-<code>-<page>.xml — the home page
 * and every published post, page and public post type item, in each translation language.
 */
function ramph_register_sitemap(): void {
    if ( ! class_exists( 'WP_Sitemaps_Provider' ) || ! function_exists( 'wp_register_sitemap_provider' ) ) return;
    if ( ! class_exists( 'RAMPH_Sitemap_Provider' ) ) {
        class RAMPH_Sitemap_Provider extends WP_Sitemaps_Provider {
            public function __construct() {
                $this->name        = 'ramphlang';
                $this->object_type = 'ramphlang';
            }

            /** One "subtype" per translation language. */
            public function get_object_subtypes() {
                $out = array();
                foreach ( ramph_get_target_languages_for_sitemap() as $code ) {
                    $out[ $code ] = (object) array( 'name' => $code );
                }
                return $out;
            }

            public function get_url_list( $page_num, $object_subtype = '' ) {
                if ( ! in_array( $object_subtype, ramph_get_target_languages_for_sitemap(), true ) ) return array();
                $urls = array();
                if ( 1 === (int) $page_num ) {
                    $urls[] = array( 'loc' => ramph_url_in_language( home_url( '/' ), $object_subtype ) );
                }
                $query = new WP_Query( array(
                    'post_type'              => ramph_sitemap_post_types(),
                    'post_status'            => 'publish',
                    'posts_per_page'         => wp_sitemaps_get_max_urls( $this->object_type ),
                    'paged'                  => max( 1, (int) $page_num ),
                    'orderby'                => 'ID',
                    'order'                  => 'ASC',
                    'no_found_rows'          => true,
                    'update_post_term_cache' => false,
                    'has_password'           => false,
                ) );
                foreach ( $query->posts as $post ) {
                    $urls[] = array(
                        'loc'     => ramph_url_in_language( get_permalink( $post ), $object_subtype ),
                        'lastmod' => wp_date( DATE_W3C, strtotime( $post->post_modified_gmt ) ),
                    );
                }
                return $urls;
            }

            public function get_max_num_pages( $object_subtype = '' ) {
                $total = 0;
                foreach ( ramph_sitemap_post_types() as $type ) {
                    $counts = wp_count_posts( $type );
                    $total += isset( $counts->publish ) ? (int) $counts->publish : 0;
                }
                return max( 1, (int) ceil( $total / wp_sitemaps_get_max_urls( $this->object_type ) ) );
            }
        }
    }
    wp_register_sitemap_provider( 'ramphlang', new RAMPH_Sitemap_Provider() );
}
add_action( 'init', 'ramph_register_sitemap' );

/** Active translation-language codes (sitemap subtypes). */
function ramph_get_target_languages_for_sitemap(): array {
    $source = ramph_get_source_language();
    $codes  = array();
    foreach ( ramph_get_active_languages() as $lang ) {
        if ( $source && strtolower( $lang['code'] ) === strtolower( $source['code'] ) ) continue;
        $codes[] = strtolower( $lang['code'] );
    }
    return $codes;
}

/** Public post types that have their own pages (as in the core sitemap). */
function ramph_sitemap_post_types(): array {
    $types = get_post_types( array( 'public' => true ), 'names' );
    unset( $types['attachment'] );
    return array_values( (array) apply_filters( 'ramph_sitemap_post_types', $types ) );
}
