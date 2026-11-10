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
add_action( 'wp_ajax_ramph_save_translation', 'ramph_ajax_save_translation' );

function ramph_ajax_save_translation() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );

    global $wpdb;

    $string_id = intval( wp_unslash( $_POST['string_id'] ?? 0 ) );
    $lang_id   = intval( wp_unslash( $_POST['lang_id'] ?? 0 ) );
    $text      = wp_kses_post( html_entity_decode( wp_unslash( $_POST['text'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- entities decoded first, then sanitised by wp_kses_post() (decoding after kses would let tags back in).
    $status    = sanitize_key( wp_unslash( $_POST['status'] ?? 'draft' ) );

    if ( ! $string_id || ! $lang_id ) {
        wp_send_json_error( array( 'message' => 'Missing string or language ID.' ) );
    }

    // Post content: store pasted <br> line breaks as newlines, like the source.
    $strings_table = esc_sql( ramph_table( 'strings' ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name(s) from ramph_table().
    $source_row = $wpdb->get_row( $wpdb->prepare(
        "SELECT type, source_text FROM {$strings_table} WHERE id = %d",
        $string_id
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ( $source_row && 'post_content' === $source_row->type ) {
        $text = ramph_restore_line_breaks( $text, (string) $source_row->source_text );
    }

    $allowed_statuses = array( 'untranslated', 'draft', 'complete', 'needs_review' );
    if ( ! in_array( $status, $allowed_statuses, true ) ) {
        $status = 'draft';
    }

    // If text is empty and status is complete, downgrade to untranslated
    if ( $status === 'complete' && $text === '' ) {
        $status = 'untranslated';
    }

    $table = esc_sql( ramph_table( 'translations' ) );

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name(s) from ramph_table().
    $existing = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM {$table} WHERE string_id = %d AND language_id = %d",
        $string_id, $lang_id
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    $data = array(
        'translated_text' => $text,
        'status'          => $status,
        'translated_by'   => get_current_user_id(),
        'updated_at'      => current_time( 'mysql', true ),
    );

    if ( $existing ) {
        $wpdb->update( $table, $data, array( 'string_id' => $string_id, 'language_id' => $lang_id ), array( '%s', '%s', '%d', '%s' ), array( '%d', '%d' ) );
    } else {
        $data['string_id']   = $string_id;
        $data['language_id'] = $lang_id;
        $data['created_at']  = current_time( 'mysql', true );
        $wpdb->insert( $table, $data );
    }

    if ( $wpdb->last_error ) {
        wp_send_json_error( array( 'message' => 'Database error.' ) );
    }

    // Recalculate workflow_status for the string
    $workflow = ramph_recalc_workflow_status( $string_id );

    wp_send_json_success( array( 'status' => $status, 'workflow_status' => $workflow, 'tab_counts' => ramph_trans_tab_counts() ) );
}

/**
 * Recalculates and saves workflow_status on ramph_strings based on translation completeness.
 * Only transitions TO partial/draft — never overwrites needs_review or complete from here.
 */
function ramph_recalc_workflow_status( $string_id ) {
    global $wpdb;

    $strings_table      = esc_sql( ramph_table( 'strings' ) );
    $translations_table = esc_sql( ramph_table( 'translations' ) );
    $languages_table    = esc_sql( ramph_table( 'languages' ) );

    // Current workflow status
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name(s) from ramph_table().
    $current = $wpdb->get_var( $wpdb->prepare(
        "SELECT workflow_status FROM {$strings_table} WHERE id = %d",
        $string_id
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Don't auto-change if user has manually set needs_review or complete
    if ( in_array( $current, array( 'needs_review', 'complete' ), true ) ) {
        return $current;
    }

    // Count active target languages
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name(s) from ramph_table().
    $total_langs = intval( $wpdb->get_var(
        "SELECT COUNT(*) FROM {$languages_table} WHERE is_source = 0 AND is_active = 1"
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    if ( $total_langs === 0 ) return $current;

    // Count filled translations for this string
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name(s) from ramph_table().
    $filled = intval( $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$translations_table}
         WHERE string_id = %d
           AND language_id IN (SELECT id FROM {$languages_table} WHERE is_source = 0 AND is_active = 1)
           AND translated_text != ''
           AND status != 'untranslated'",
        $string_id
    ) ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    if ( $filled === 0 ) {
        $workflow = 'untranslated';
    } elseif ( $filled < $total_langs ) {
        $workflow = 'partial';
    } else {
        $workflow = 'draft';
    }

    $wpdb->update( $strings_table, array( 'workflow_status' => $workflow ), array( 'id' => $string_id ), array( '%s' ), array( '%d' ) );

    return $workflow;
}

add_action( 'wp_ajax_ramph_flag_string',    'ramph_ajax_flag_string' );
add_action( 'wp_ajax_ramph_approve_string', 'ramph_ajax_approve_string' );
add_action( 'wp_ajax_ramph_bulk_approve',   'ramph_ajax_bulk_approve' );

function ramph_ajax_flag_string() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );
    global $wpdb;
    $string_id = intval( wp_unslash( $_POST['string_id'] ?? 0 ) );
    if ( ! $string_id ) wp_send_json_error( array( 'message' => 'Missing string ID.' ) );
    $wpdb->update( ramph_table('strings'), array( 'workflow_status' => 'needs_review' ), array( 'id' => $string_id ), array('%s'), array('%d') );
    wp_send_json_success( array( 'workflow_status' => 'needs_review', 'tab_counts' => ramph_trans_tab_counts() ) );
}

function ramph_ajax_approve_string() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );
    global $wpdb;
    $string_id = intval( wp_unslash( $_POST['string_id'] ?? 0 ) );
    if ( ! $string_id ) wp_send_json_error( array( 'message' => 'Missing string ID.' ) );
    $wpdb->update( ramph_table('strings'), array( 'workflow_status' => 'complete' ), array( 'id' => $string_id ), array('%s'), array('%d') );
    // Mark all translations for this string as complete
    $wpdb->update( ramph_table('translations'), array( 'status' => 'complete' ), array( 'string_id' => $string_id ), array('%s'), array('%d') );
    wp_send_json_success( array( 'workflow_status' => 'complete', 'tab_counts' => ramph_trans_tab_counts() ) );
}

function ramph_ajax_bulk_approve() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );
    global $wpdb;
    $ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['string_ids'] ?? array() ) ) );
    if ( empty( $ids ) ) wp_send_json_error( array( 'message' => 'No strings selected.' ) );
    $placeholders = implode( ',', array_fill( 0, count($ids), '%d' ) );
    $strings_table      = esc_sql( ramph_table( 'strings' ) );
    $translations_table = esc_sql( ramph_table( 'translations' ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names from ramph_table(); the IN list is %d placeholders.
    $wpdb->query( $wpdb->prepare( "UPDATE {$strings_table} SET workflow_status = 'complete' WHERE id IN ({$placeholders})", ...$ids ) );
    $wpdb->query( $wpdb->prepare( "UPDATE {$translations_table} SET status = 'complete' WHERE string_id IN ({$placeholders})", ...$ids ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    wp_send_json_success( array( 'approved' => count($ids), 'tab_counts' => ramph_trans_tab_counts() ) );
}

add_action( 'wp_ajax_ramph_delete_string', 'ramph_ajax_delete_string' );

function ramph_ajax_delete_string() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );
    global $wpdb;
    $string_id = intval( wp_unslash( $_POST['string_id'] ?? 0 ) );
    if ( ! $string_id ) wp_send_json_error( array( 'message' => 'Missing string ID.' ) );
    $wpdb->update( ramph_table('strings'), array( 'status' => 'deleted' ), array( 'id' => $string_id ), array('%s'), array('%d') );
    wp_send_json_success( array( 'tab_counts' => ramph_trans_tab_counts() ) );
}

add_action( 'wp_ajax_ramph_recover_string', 'ramph_ajax_recover_string' );

function ramph_ajax_recover_string() {
    check_ajax_referer( 'ramph_trans_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Unauthorised' ), 403 );
    global $wpdb;
    $string_id = intval( wp_unslash( $_POST['string_id'] ?? 0 ) );
    if ( ! $string_id ) wp_send_json_error( array( 'message' => 'Missing string ID.' ) );
    $wpdb->update( ramph_table('strings'), array( 'status' => 'active' ), array( 'id' => $string_id ), array('%s'), array('%d') );
    $workflow = ramph_recalc_workflow_status( $string_id );
    wp_send_json_success( array( 'workflow_status' => $workflow, 'tab_counts' => ramph_trans_tab_counts() ) );
}
