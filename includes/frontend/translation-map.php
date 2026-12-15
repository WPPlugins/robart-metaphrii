<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — per-request translation map.
 *
 * Loads every finished translation for the visitor's language ONCE per page view (one
 * query), so titles, menus, widgets, image text and builder content cost no further
 * database lookups. Post bodies are left out (they can be large) and are fetched per
 * post by ramph_translate_post_field().
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own tables; cached per request below.

/** String types held in the map (everything stored against a post or by text, except post bodies). */
function ramph_map_types(): array {
    return array( 'post_title', 'post_excerpt', 'menu_label', 'taxonomy_term', 'widget_text', 'media_alt', 'acf_field',
                  'elementor', 'gutenberg_block', 'wpbakery', 'beaver_builder' );
}

/**
 * Database id of the visitor's language, or 0 when it is the source language (nothing to translate).
 */
function ramph_current_language_id(): int {
    static $id = null;
    if ( null !== $id ) return $id;
    $id = 0;
    if ( ! ramph_tables_ready() ) return $id;

    $lang   = ramph_current_language();
    $source = ramph_get_source_language();
    if ( $source && strtolower( $source['code'] ) === $lang ) return $id;

    foreach ( ramph_get_active_languages() as $l ) {
        if ( strtolower( $l['code'] ) === $lang ) {
            $id = (int) $l['id'];
            break;
        }
    }
    return $id;
}

/**
 * Compare text the way the scanner stored it: tags stripped, entities decoded, spaces collapsed.
 */
function ramph_norm_text( string $text ): string {
    $text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * The map for the visitor's language:
 *   'field' => [ type ][ post_id ][ field ]          => translation
 *   'text'  => [ type ][ post_id ][ normalised text ] => translation
 * Strings with no post (widgets) sit under post_id 0.
 */
/**
 * A stored translation made safe for output: only the HTML allowed in post content.
 * Every front-end filter returns translations through this (or filters the map with it).
 */
function ramph_kses_translation( $text ): string {
    return wp_kses_post( (string) $text );
}

function ramph_translation_map(): array {
    static $map = null;
    if ( null !== $map ) return $map;
    $map = array( 'field' => array(), 'text' => array() );

    $lang_id = ramph_current_language_id();
    if ( ! $lang_id ) return $map;

    global $wpdb;
    $strings      = esc_sql( ramph_table( 'strings' ) );
    $translations = esc_sql( ramph_table( 'translations' ) );
    $types        = ramph_map_types();
    $in           = implode( ',', array_fill( 0, count( $types ), '%s' ) );

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table(); the IN list is placeholders only.
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT s.type, s.origin_post_id, s.origin_field, s.source_text, t.translated_text
         FROM {$strings} s
         INNER JOIN {$translations} t ON t.string_id = s.id
         WHERE t.language_id = %d
           AND t.status = 'complete'
           AND s.status = 'active'
           AND s.type IN ({$in})",
        array_merge( array( $lang_id ), $types )
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    foreach ( (array) $rows as $r ) {
        $r->translated_text = ramph_kses_translation( $r->translated_text ); // filtered once per request; every map consumer gets safe text
        if ( '' === (string) $r->translated_text ) continue;
        $pid = (int) $r->origin_post_id;
        if ( '' !== (string) $r->origin_field ) {
            $map['field'][ $r->type ][ $pid ][ $r->origin_field ] = $r->translated_text;
        }
        $map['text'][ $r->type ][ $pid ][ ramph_norm_text( $r->source_text ) ] = $r->translated_text;
    }
    return $map;
}

/** Translation stored for a post's field, or null. */
function ramph_map_field( string $type, int $post_id, string $field ): ?string {
    $map = ramph_translation_map();
    return $map['field'][ $type ][ $post_id ][ $field ] ?? null;
}

/** Translation stored for this text (optionally tied to a post), or null. */
function ramph_map_text( string $type, string $text, int $post_id = 0 ): ?string {
    $map = ramph_translation_map();
    if ( empty( $map['text'][ $type ] ) ) return null;
    $key = ramph_norm_text( $text );
    if ( '' === $key ) return null;
    return $map['text'][ $type ][ $post_id ][ $key ] ?? null;
}

/** Does the map hold anything for this type? Lets filters bail out early. */
function ramph_map_has( string $type ): bool {
    $map = ramph_translation_map();
    return ! empty( $map['text'][ $type ] );
}

/**
 * Put a translation into a piece of rendered HTML.
 *
 * - The source text appears as-is (or HTML-escaped) in the markup: replace just that text,
 *   keeping all surrounding tags.
 * - The whole element's text equals the source but is split by inline tags (bold, links):
 *   keep the outer tag and put the translation inside it.
 * Otherwise the HTML is returned unchanged.
 */
function ramph_swap_text_in_html( string $html, string $source, string $translated ): string {
    $source = trim( $source );
    if ( '' === $source ) return $html;

    foreach ( array_unique( array( $source, esc_html( $source ), wptexturize( $source ) ) ) as $needle ) {
        if ( '' !== $needle && false !== strpos( $html, $needle ) ) {
            return str_replace( $needle, $translated, $html );
        }
    }

    if ( ramph_norm_text( $html ) === ramph_norm_text( $source )
        && preg_match( '~^(\s*<[a-z][^>]*>)(.*)(</[a-z0-9]+>\s*)$~is', $html, $m ) ) {
        return $m[1] . $translated . $m[3];
    }
    return $html;
}
