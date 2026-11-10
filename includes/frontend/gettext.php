<?php
// Copyright © Rob Art | Illustration 2026
if ( ! defined( 'ABSPATH' ) ) exit;


// RobArt Metaphrii uses 'ramph_' prefix throughout. PCP wants longer 'robart_metaphrii_'
// prefix; stylistic preference, no security concern. All DB queries run against
// plugin-controlled tables and use $wpdb->prepare() for visitor-derived values.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * Runtime translation of text written with WordPress i18n functions —
 * __(), _e(), esc_html__(), _x(), _n() … in any theme or plugin.
 *
 * The scanner stores those strings as type 'gettext' with their text domain and
 * context. Here, for a visitor whose language isn't the source language, every
 * completed translation for that language is loaded once (one query per request)
 * and WordPress's gettext filters return it in place of the original.
 * Metaphrii's translation wins over any .mo file for the same string.
 */

/**
 * Translations for the current visitor's language:
 * [ text_domain => [ msgctxt . "\x04" . source_text => translated_text ] ].
 * Empty when the visitor is on the source language, or nothing is translated yet.
 */
function ramph_gettext_map(): array {
    static $map     = null;
    static $loading = false;

    if ( null !== $map ) {
        return $map;
    }
    if ( $loading ) {
        // Re-entered while building (a lookup below triggered __()). Translate nothing yet.
        return array();
    }
    $loading = true;
    $built   = array();

    if ( ramph_tables_ready() && (int) get_option( 'ramph_db_schema', 1 ) >= 2 ) {
        $lang   = ramph_current_language();
        $source = ramph_get_source_language();

        if ( ! $source || strtolower( $source['code'] ) !== $lang ) {
            global $wpdb;
            $strings      = esc_sql( ramph_table( 'strings' ) );
            $translations = esc_sql( ramph_table( 'translations' ) );
            $languages    = esc_sql( ramph_table( 'languages' ) );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT s.text_domain, s.msgctxt, s.source_text, t.translated_text
                 FROM {$strings} s
                 INNER JOIN {$translations} t ON t.string_id = s.id
                 INNER JOIN {$languages} l ON l.id = t.language_id
                 WHERE s.type = 'gettext'
                   AND s.status = 'active'
                   AND t.status = 'complete'
                   AND l.is_active = 1
                   AND LOWER(l.code) = %s",
                $lang
            ), ARRAY_A );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            foreach ( (array) $rows as $row ) {
                if ( '' === (string) $row['translated_text'] ) {
                    continue;
                }
                // Filtered once here, so every gettext lookup returns safe text.
                $built[ (string) $row['text_domain'] ][ (string) $row['msgctxt'] . "\x04" . $row['source_text'] ] = ramph_kses_translation( $row['translated_text'] );
            }
        }
    }

    $map     = $built;
    $loading = false;
    return $map;
}

/** The visitor-language translation of one message, or null to keep WordPress's. */
function ramph_gettext_lookup( string $domain, string $context, string $text ): ?string {
    $map = ramph_gettext_map();
    if ( ! isset( $map[ $domain ] ) ) {
        return null;
    }
    return $map[ $domain ][ $context . "\x04" . $text ] ?? null;
}

/** Hook only where translations should apply (front end unless "frontend only" is off). */
function ramph_gettext_should_hook(): bool {
    $frontend_only = ramph_get_setting( 'frontend_only' );
    if ( null === $frontend_only || $frontend_only ) {
        return ! is_admin();
    }
    return true;
}

if ( ramph_gettext_should_hook() ) {
    add_filter( 'gettext', 'ramph_filter_gettext', 20, 3 );
    add_filter( 'gettext_with_context', 'ramph_filter_gettext_with_context', 20, 4 );
    add_filter( 'ngettext', 'ramph_filter_ngettext', 20, 5 );
    add_filter( 'ngettext_with_context', 'ramph_filter_ngettext_with_context', 20, 6 );
}

function ramph_filter_gettext( $translation, $text, $domain ) {
    return ramph_gettext_lookup( (string) $domain, '', (string) $text ) ?? $translation;
}

function ramph_filter_gettext_with_context( $translation, $text, $context, $domain ) {
    return ramph_gettext_lookup( (string) $domain, (string) $context, (string) $text ) ?? $translation;
}

/**
 * Plurals: the scanner stores the singular and plural forms as separate strings,
 * so pick the form WordPress would use for this number and look that up.
 * (Covers languages with one/other plural forms, which includes Greek.)
 */
function ramph_filter_ngettext( $translation, $single, $plural, $number, $domain ) {
    $form = ( 1 === (int) $number ) ? $single : $plural;
    return ramph_gettext_lookup( (string) $domain, '', (string) $form ) ?? $translation;
}

function ramph_filter_ngettext_with_context( $translation, $single, $plural, $number, $context, $domain ) {
    $form = ( 1 === (int) $number ) ? $single : $plural;
    return ramph_gettext_lookup( (string) $domain, (string) $context, (string) $form ) ?? $translation;
}
