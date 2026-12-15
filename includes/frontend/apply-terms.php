<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — show translated category, tag and attribute names and descriptions.
 *
 * The scanner stores each term's name and description against the term ID. WordPress builds
 * every term a page uses through get_term() (single terms, term lists, product categories,
 * tags and attribute values alike), so swapping the text there reaches archive titles, term
 * links, breadcrumbs, product attributes and descriptions without hooking each one.
 * Front end only: admin screens and saves always see the original wording.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Translate a term's name and description for the visitor's language.
 *
 * @param WP_Term|mixed $term Term built by get_term().
 * @return WP_Term|mixed
 */
function ramph_filter_term( $term ) {
    if ( ! $term instanceof WP_Term || is_admin() || wp_is_json_request() || ! ramph_map_has( 'taxonomy_term' ) ) return $term;

    $name = ramph_map_field( 'taxonomy_term', (int) $term->term_id, 'name' );
    $desc = ramph_map_field( 'taxonomy_term', (int) $term->term_id, 'description' );
    if ( null === $name && null === $desc ) return $term;

    // A copy, so the cached original is never changed.
    $term = clone $term;
    if ( null !== $name ) $term->name = wp_strip_all_tags( $name );
    if ( null !== $desc ) $term->description = $desc;
    return $term;
}
add_filter( 'get_term', 'ramph_filter_term', 20 );

/**
 * WooCommerce keeps its own cache of each product's terms (persistent when Redis or
 * Memcached is used), filled with whatever language the first visitor saw. So its result is
 * rebuilt from the untouched originals on every read, then translated for this visitor.
 *
 * @param array  $terms      Terms (objects, names, ids or slugs, per $args['fields']).
 * @param int    $product_id Product ID.
 * @param string $taxonomy   Taxonomy.
 * @param array  $args       Arguments WooCommerce asked with.
 * @return array
 */
function ramph_filter_wc_product_terms( $terms, $product_id, $taxonomy, $args ) {
    if ( ! is_array( $terms ) || empty( $terms ) || is_admin() || wp_is_json_request() ) return $terms;
    $fields = $args['fields'] ?? 'all';

    if ( 'all' === $fields ) {
        foreach ( $terms as $i => $term ) {
            if ( ! $term instanceof WP_Term ) continue;
            $raw = WP_Term::get_instance( (int) $term->term_id, $term->taxonomy ); // original wording, no filters
            if ( $raw instanceof WP_Term ) $terms[ $i ] = ramph_filter_term( $raw );
        }
        return $terms;
    }

    if ( 'names' === $fields ) {
        // Same query as ids (same order), then each name from the original term.
        $ids = wp_get_post_terms( (int) $product_id, $taxonomy, array_merge( (array) $args, array( 'fields' => 'ids' ) ) );
        if ( is_wp_error( $ids ) || count( $ids ) !== count( $terms ) ) return $terms;
        $names = array();
        foreach ( $ids as $id ) {
            $raw = WP_Term::get_instance( (int) $id, $taxonomy );
            if ( ! $raw instanceof WP_Term ) return $terms;
            $names[] = ramph_filter_term( $raw )->name;
        }
        return $names;
    }
    return $terms;
}
add_filter( 'woocommerce_get_product_terms', 'ramph_filter_wc_product_terms', 20, 4 );
