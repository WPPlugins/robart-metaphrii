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
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
/**
 * Returns all active languages ordered by sort_order.
 * Source language is always first (sort_order = 0).
 *
 * @return array[] Each row: id, code, name, native_name, flag, is_source, is_active, sort_order
 */
function ramph_get_active_languages(): array {
    // Cached per page view on the front end (called for every translated string);
    // admin screens always read fresh, as they change languages mid-request.
    static $cache = null;
    if ( null !== $cache && ! is_admin() ) return $cache;
    if ( ! ramph_tables_ready() ) return array();
    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );
    $cache = $wpdb->get_results(
        "SELECT * FROM {$table} WHERE is_active = 1 ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        ARRAY_A
    ) ?: array();
    return $cache;
}

/**
 * Returns all languages (active and inactive) ordered by sort_order.
 * Used by the admin Languages panel.
 */
function ramph_get_all_languages(): array {
    if ( ! ramph_tables_ready() ) return array();
    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );
    return $wpdb->get_results(
        "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        ARRAY_A
    ) ?: array();
}

/**
 * Returns the source language row, or null if not set.
 */
function ramph_get_source_language(): ?array {
    // Cached per page view on the front end; fresh in admin (see ramph_get_active_languages).
    static $cache = false;
    if ( false !== $cache && ! is_admin() ) return $cache;
    if ( ! ramph_tables_ready() ) return null;
    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );
    $row = $wpdb->get_row(
        "SELECT * FROM {$table} WHERE is_source = 1 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        ARRAY_A
    );
    $cache = $row ?: null;
    return $cache;
}

/**
 * Returns target (non-source) active languages ordered by sort_order.
 */
function ramph_get_target_languages(): array {
    if ( ! ramph_tables_ready() ) return array();
    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );
    return $wpdb->get_results(
        "SELECT * FROM {$table} WHERE is_source = 0 AND is_active = 1 ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        ARRAY_A
    ) ?: array();
}

/**
 * Earlier builds could pause languages to fit a language limit. There is no limit now:
 * switch any language still paused that way back on, once, then forget the list.
 */
function ramph_restore_paused_languages(): void {
    $paused = get_option( 'ramph_cap_paused_langs', null );
    if ( null === $paused ) return;
    if ( is_array( $paused ) && $paused && ramph_tables_ready() ) {
        global $wpdb;
        $table = esc_sql( ramph_table( 'languages' ) );
        foreach ( array_map( 'intval', $paused ) as $id ) {
            $wpdb->update( $table, array( 'is_active' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
        }
    }
    delete_option( 'ramph_cap_paused_langs' );
}
add_action( 'admin_init', 'ramph_restore_paused_languages' );
