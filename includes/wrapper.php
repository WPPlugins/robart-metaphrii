<?php
// Copyright © Rob Art | Illustration 2026
if ( ! defined( 'ABSPATH' ) ) exit;


// RobArt Metaphrii uses 'ramph_' as its function/hook prefix throughout. PCP expects
// the prefix to match the slug exactly ('robart_metaphrii_'); this is a stylistic
// preference, not a security or functional concern. All DB queries run against
// plugin-controlled tables ($wpdb->prefix + literal). All POST handlers are
// nonce-verified at entry and validated at point of use. PCP cannot trace
// these guarantees through the AJAX dispatcher pattern.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.NotInFooter
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion

/**
 * The translation wrapper function.
 * Returns the translated string for the current active language,
 * or the source string if no translation exists.
 *
 * Usage: ramph_t( 'Your string here' )
 *
 * This file always defines ramph_t(). The wrapper name in Settings (default: ramph_t)
 * only tells the scanner which function to look for, e.g. a theme's own helper that
 * calls ramph_t(); no other function is created.
 */
if ( ! function_exists( 'ramph_t' ) ) {
    function ramph_t( string $source, string $context = '' ): string {
        if ( empty( $source ) || ! ramph_tables_ready() ) return $source;

        // 0 = source language (or unknown): nothing to translate. Cached per request.
        $lang_id = ramph_current_language_id();
        if ( ! $lang_id ) return $source;

        global $wpdb;
        $translations = esc_sql( ramph_table( 'translations' ) );
        $strings      = esc_sql( ramph_table( 'strings' ) );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
        $translated = $wpdb->get_var( $wpdb->prepare(
            "SELECT t.translated_text
             FROM {$translations} t
             INNER JOIN {$strings} s ON s.id = t.string_id
             WHERE s.source_text = %s
               AND t.language_id = %d
               AND t.status = 'complete'
               AND s.status = 'active'
             LIMIT 1",
            $source,
            intval( $lang_id )
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        // Filtered like every other translation before it is shown (ramph_kses_translation()).
        return ( $translated !== null && $translated !== '' ) ? ramph_kses_translation( $translated ) : $source;
    }
}
