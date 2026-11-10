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
// ── REORDER ───────────────────────────────────────────────────────────────────
add_action( 'wp_ajax_ramph_reorder_languages', 'ramph_ajax_reorder_languages' );

function ramph_ajax_reorder_languages(): void {
    check_ajax_referer( 'ramph_languages_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    // ordered_ids: array of language IDs in the new order (target languages only)
    $ordered_ids = isset( $_POST['ordered_ids'] ) && is_array( $_POST['ordered_ids'] )
        ? array_map( 'absint', (array) wp_unslash( $_POST['ordered_ids'] ) )
        : array();

    if ( empty( $ordered_ids ) ) {
        wp_send_json_error( array( 'message' => 'No IDs supplied.' ) );
    }

    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );

    // Source language always stays at sort_order 0; target languages start at 1
    foreach ( $ordered_ids as $i => $id ) {
        $wpdb->update(
            $table,
            array( 'sort_order' => $i + 1 ),
            array( 'id' => $id, 'is_source' => 0 ),
            array( '%d' ),
            array( '%d', '%d' )
        );
    }

    wp_send_json_success();
}

// ── TOGGLE ACTIVE ─────────────────────────────────────────────────────────────
add_action( 'wp_ajax_ramph_toggle_language', 'ramph_ajax_toggle_language' );

function ramph_ajax_toggle_language(): void {
    check_ajax_referer( 'ramph_languages_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    $id     = absint( wp_unslash( $_POST['id'] ?? 0 ) );
    $active = intval( (bool) ( $_POST['active'] ?? false ) );

    if ( ! $id ) {
        wp_send_json_error( array( 'message' => 'Invalid ID.' ) );
    }

    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );

    // Cannot deactivate source language
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT is_source FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    if ( $row && $row->is_source ) {
        wp_send_json_error( array( 'message' => 'Cannot deactivate source language.' ) );
    }

    $wpdb->update(
        $table,
        array( 'is_active' => $active ),
        array( 'id' => $id ),
        array( '%d' ),
        array( '%d' )
    );

    wp_send_json_success( array( 'active' => $active ) );
}

// ── REMOVE ────────────────────────────────────────────────────────────────────
add_action( 'wp_ajax_ramph_remove_language', 'ramph_ajax_remove_language' );

function ramph_ajax_remove_language(): void {
    check_ajax_referer( 'ramph_languages_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    $id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
    if ( ! $id ) {
        wp_send_json_error( array( 'message' => 'Invalid ID.' ) );
    }

    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );

    $row = $wpdb->get_row( $wpdb->prepare( "SELECT is_source FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    if ( $row && $row->is_source ) {
        wp_send_json_error( array( 'message' => 'Cannot remove source language.' ) );
    }

    $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

    wp_send_json_success();
}

// ── ADD LANGUAGE ──────────────────────────────────────────────────────────────
add_action( 'wp_ajax_ramph_add_language', 'ramph_ajax_add_language' );

function ramph_ajax_add_language(): void {
    check_ajax_referer( 'ramph_languages_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    $code = sanitize_key( wp_unslash( $_POST['code'] ?? '' ) );
    if ( ! $code ) {
        wp_send_json_error( array( 'message' => 'Invalid code.' ) );
    }

    // Validate against known list
    $available = ramph_available_languages();
    if ( ! isset( $available[ $code ] ) ) {
        wp_send_json_error( array( 'message' => 'Unknown language code.' ) );
    }

    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );

    // Check not already added
    $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    if ( $exists ) {
        wp_send_json_error( array( 'message' => 'Language already added.' ) );
    }

    $lang = $available[ $code ];

    // Next sort_order
    $max = (int) $wpdb->get_var( "SELECT MAX(sort_order) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().

    $wpdb->insert(
        $table,
        array(
            'code'        => $code,
            'name'        => $lang['name'],
            'native_name' => $lang['native'],
            'flag'        => $lang['flag'],
            'is_source'   => 0,
            'is_active'   => 1,
            'sort_order'  => $max + 1,
        ),
        array( '%s', '%s', '%s', '%s', '%d', '%d', '%d' )
    );

    $id = $wpdb->insert_id;

    wp_send_json_success( array(
        'id'          => $id,
        'code'        => $code,
        'name'        => $lang['name'],
        'native_name' => $lang['native'],
        'flag'        => $lang['flag'],
        'is_active'   => 1,
        'sort_order'  => $max + 1,
    ) );
}
