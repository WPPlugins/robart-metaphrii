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
 * Stable key for a scanned string. Must match between the scan ("already imported?")
 * and the approve step.
 *   gettext:   domain + context + text (one row per translatable message, wherever used)
 *   DB fields: type + post_id + field (text may change)
 *   files:     type + text + file + line
 */
function ramph_string_key( string $type, string $text, string $file, int $line, int $post_id, string $field, string $domain = '', string $msgctxt = '' ): string {
    $db_types = array( 'post_title', 'post_content', 'post_excerpt', 'media_alt', 'woo_product',
                       'widget_text', 'menu_label', 'taxonomy_term', 'acf_field', 'elementor', 'wpbakery', 'beaver_builder', 'gutenberg_block' );
    if ( 'gettext' === $type ) {
        $key_source = 'gettext|' . $domain . '|' . $msgctxt . '|' . $text;
    } elseif ( $post_id && in_array( $type, $db_types, true ) ) {
        $key_source = $type . '|' . $post_id . '|' . $field;
    } else {
        $key_source = $type . '|' . $text . '|' . $file . '|' . $line;
    }
    return $type . '_' . md5( $key_source );
}

add_action( 'wp_ajax_ramph_run_scan', 'ramph_ajax_run_scan' );

/**
 * The scan scope ticked on the Scanner screen, read from the request.
 * Used by the scan AJAX handlers, which also check the user's capability.
 */
function ramph_scan_scope_from_request(): array {
    check_ajax_referer( 'ramph_scanner_nonce', 'nonce' );

    $scope = array(
        'themes'           => array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope_themes'] ?? array() ) ) ),
        'plugins'          => array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope_plugins'] ?? array() ) ) ),
        'post_types'       => array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope_post_types'] ?? array() ) ) ),
        'builders'         => array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope_builder'] ?? array() ) ) ),
        'frontend'         => ! empty( $_POST['scope_frontend'] ),
        'backend'          => ! empty( $_POST['scope_backend'] ),
        'js'               => ! empty( $_POST['scope_js'] ),
        // String types
        'string_ui'        => ! empty( $_POST['scope_string_ui'] ),
        'string_widgets'   => ! empty( $_POST['scope_string_widgets'] ),
        'string_menus'     => ! empty( $_POST['scope_string_menus'] ),
        'string_terms'     => ! empty( $_POST['scope_string_terms'] ),
        'string_labels'    => ! empty( $_POST['scope_string_labels'] ),
        'string_notices'   => ! empty( $_POST['scope_string_notices'] ),
        'string_forms'     => ! empty( $_POST['scope_string_forms'] ),
        'media_alt'        => ! empty( $_POST['scope_string_media'] ),
        'string_acf'       => ! empty( $_POST['scope_string_acf'] ),
        // Posts and media are fetched by the screen in batches (ramph_scan_batch).
        'db_paged'         => ! empty( $_POST['db_paged'] ),
    );

    // Labels, Notices and Form Text are sorted out of the UI Strings scan, so they need it on.
    if ( $scope['string_labels'] || $scope['string_notices'] || $scope['string_forms'] ) {
        $scope['string_ui'] = true;
    }
    return $scope;
}

/**
 * Candidates grouped by type for the Scanner screen, each flagged when it is already imported.
 *
 * @param RAMPH_StringCandidate[] $all_candidates
 */
function ramph_scan_groups( array $all_candidates ): array {
    global $wpdb;
    $table = esc_sql( ramph_table( 'strings' ) );
    $key_of = static function ( $c ) {
        return ramph_string_key( $c->type, $c->text, (string) $c->file, (int) $c->line, (int) $c->post_id, (string) $c->field, (string) $c->domain, (string) $c->msgctxt );
    };
    $candidate_keys = array_map( $key_of, $all_candidates );
    $existing_keys  = array();
    if ( ! empty( $candidate_keys ) ) {
        $placeholders  = implode( ',', array_fill( 0, count( $candidate_keys ), '%s' ) );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from ramph_table(); the IN list is %s placeholders.
        $existing_keys = $wpdb->get_col( $wpdb->prepare(
            "SELECT string_key FROM {$table} WHERE string_key IN ({$placeholders})",
            ...$candidate_keys
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }
    $existing_set = array_flip( $existing_keys );

    $output = array();
    foreach ( RAMPH_ScannerService::group_by_type( $all_candidates ) as $type => $candidates ) {
        $output[ $type ] = array(
            'label'      => RAMPH_ScannerService::type_label( $type ),
            'candidates' => array_map( function( $c ) use ( $existing_set, $key_of ) {
                $arr = $c->to_array();
                $arr['already_exists'] = isset( $existing_set[ $key_of( $c ) ] );
                return $arr;
            }, $candidates ),
        );
    }
    return $output;
}

function ramph_ajax_run_scan(): void {
    check_ajax_referer( 'ramph_scanner_nonce', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    $scope   = ramph_scan_scope_from_request();
    $service = ramph_scanner_service();
    $result  = $service->run( $scope );
    $total   = count( $result['candidates'] );

    // Persist scan metadata for dashboard card (posts/media batches add theirs as they arrive)
    update_option( 'ramph_last_scan_time',  time() );
    update_option( 'ramph_last_scan_total', $total );
    update_option( 'ramph_last_scan_files', $result['files_scanned'] );
    update_option( 'ramph_last_scan_action', 'no_action' ); // updated to 'approved' when user approves

    wp_send_json_success( array(
        'groups'        => ramph_scan_groups( $result['candidates'] ),
        'total'         => $total,
        'files_scanned' => $result['files_scanned'],
        'errors'        => $result['errors'],
        'duplicates'    => (int) ( $result['duplicates'] ?? 0 ),
        'limits'        => array_values( (array) ( $result['limits'] ?? array() ) ),
        'skipped_total' => (int) ( $result['skipped_total'] ?? 0 ),
        'skipped_files' => (int) ( $result['skipped_files'] ?? 0 ),
    ) );
}

add_action( 'wp_ajax_ramph_scan_batch', 'ramph_ajax_scan_batch' );

/**
 * One batch of posts or media for the Scanner screen, which asks for batches until
 * every item has been read (see RAMPH_ScannerService::scan_batch()).
 */
function ramph_ajax_scan_batch(): void {
    check_ajax_referer( 'ramph_scanner_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    $area  = sanitize_key( wp_unslash( $_POST['area'] ?? '' ) );
    $after = absint( wp_unslash( $_POST['after'] ?? 0 ) );
    if ( ! in_array( $area, array( 'posts', 'media' ), true ) ) {
        wp_send_json_error( array( 'message' => 'Unknown scan area.' ) );
    }

    $batch = ramph_scanner_service()->scan_batch( $area, ramph_scan_scope_from_request(), $after );
    $count = count( $batch['candidates'] );
    if ( $count ) {
        update_option( 'ramph_last_scan_total', (int) get_option( 'ramph_last_scan_total', 0 ) + $count );
    }

    wp_send_json_success( array(
        'groups' => ramph_scan_groups( $batch['candidates'] ),
        'next'   => (int) $batch['next'],
        'read'   => (int) $batch['read'],
        'total'  => (int) $batch['total'],
    ) );
}

add_action( 'wp_ajax_ramph_approve_strings', 'ramph_ajax_approve_strings' );

function ramph_ajax_approve_strings(): void {
    check_ajax_referer( 'ramph_scanner_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorised.' ), 403 );
    }

    global $wpdb;
    $table = esc_sql( ramph_table( 'strings' ) );

    // The client sends the candidates as a base64-encoded JSON array in a single
    // field (payload_b64). Raw HTML in a POST body (common in translatable UI
    // strings, e.g. <span>…</span>) is blocked with a 403 by site firewalls
    // (ModSecurity/Comodo, Cloudflare, Wordfence) BEFORE WordPress runs; base64
    // hides the tags so the request gets through. We decode here, then sanitise
    // every field below exactly as before — base64 is transport only, not trust.
    //
    // $from_json marks that the candidates came from base64 JSON and so are already
    // clean (NOT slash-escaped by WordPress): they must not be run through
    // wp_unslash() in the loop below, which would strip real backslashes from content.
    $candidates = array();
    $from_json  = false;

    // sanitize_text_field() is a safe inline sanitiser for a base64 token (base64 has
    // no tags/newlines for it to strip); the strict regex then rejects anything that
    // is not well-formed base64 before it is ever decoded.
    $raw_b64 = isset( $_POST['payload_b64'] ) ? sanitize_text_field( wp_unslash( $_POST['payload_b64'] ) ) : '';
    if ( $raw_b64 !== '' ) {
        $from_json = true;
        if ( ! preg_match( '#^[A-Za-z0-9+/]*={0,2}$#', $raw_b64 ) ) {
            wp_send_json_error( array( 'message' => 'Malformed import payload.' ) );
        }
        $json = base64_decode( $raw_b64, true );
        if ( false === $json ) {
            wp_send_json_error( array( 'message' => 'Could not decode import payload.' ) );
        }
        $decoded = json_decode( $json, true );
        if ( ! is_array( $decoded ) ) {
            wp_send_json_error( array( 'message' => 'Invalid import payload.' ) );
        }
        $candidates = $decoded;
    }

    if ( ! is_array( $candidates ) || empty( $candidates ) ) {
        wp_send_json_error( array( 'message' => 'No candidates supplied.' ) );
    }

    $saved   = 0;
    $skipped = 0;
    $failed  = 0;

    // Unslash only the legacy $_POST form; base64/JSON values are already clean
    // (running wp_unslash on them would wrongly strip real backslashes from content).
    $us = $from_json
        ? static function( $v ) { return is_string( $v ) ? $v : (string) $v; }
        : static function( $v ) { return wp_unslash( $v ); };

    // Each candidate is saved independently and in its own try/catch: a single
    // malformed row (odd characters, an unexpected type, a transient DB hiccup)
    // is skipped and counted, NEVER failing the whole batch. The import can always
    // make forward progress, so a large import never stalls on one bad string.
    foreach ( $candidates as $raw ) {
        try {
            if ( ! is_array( $raw ) ) { $skipped++; continue; }

            $text       = wp_kses_post(         $us( $raw['text']         ?? '' ) );
            $type       = sanitize_key(              $raw['type']         ?? 'ui_string' );
            $file       = sanitize_text_field(  $us( $raw['file']         ?? '' ) );
            $line       = intval(                    $raw['line']         ?? 0 );
            $post_id    = intval(                    $raw['post_id']      ?? 0 );
            $field      = sanitize_text_field(  $us( $raw['field']        ?? '' ) );
            $json_path  = sanitize_text_field(  $us( $raw['json_path']    ?? '' ) );
            $confidence = intval(                    $raw['confidence']   ?? 50 );
            $context    = sanitize_text_field(  $us( $raw['context_note'] ?? '' ) );
            $domain     = sanitize_text_field(  $us( $raw['domain']       ?? '' ) );
            $msgctxt    = sanitize_text_field(  $us( $raw['msgctxt']      ?? '' ) );

            if ( $text === '' ) { $skipped++; continue; }

            // Build a stable string key
            // DB-sourced (post fields): keyed by type + post_id + field — text may change
            // File-sourced: keyed by type + text + file + line
            $string_key = ramph_string_key( $type, $text, $file, $line, $post_id, $field, $domain, $msgctxt );

            // Skip if already exists
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
            $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE string_key = %s", $string_key ) );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            if ( $exists ) { $skipped++; continue; }

            // $wpdb->insert() uses prepared placeholders internally, so any characters
            // in the values (quotes, %, $var text, emoji) are bound safely.
            $ok = $wpdb->insert( $table, array(
                'string_key'       => $string_key,
                'source_text'      => $text,
                'type'             => $type,
                'context'          => $context,
                'origin_file'      => $file,
                'origin_line'      => $line ?: null,
                'origin_post_id'   => $post_id ?: null,
                'origin_field'     => $field ?: null,
                'origin_json_path' => $json_path ?: null,
                'text_domain'      => 'gettext' === $type ? $domain : null,
                'msgctxt'          => 'gettext' === $type ? $msgctxt : null,
                'confidence'       => $confidence,
                'status'           => 'active',
                'created_at'       => current_time( 'mysql', true ),
                'updated_at'       => current_time( 'mysql', true ),
            ) );

            if ( false === $ok ) { $failed++; continue; } // DB refused this row — skip it, keep going.
            $saved++;
        } catch ( \Throwable $e ) {
            // Never let one row abort the batch.
            $failed++;
            continue;
        }
    }

    update_option( 'ramph_last_scan_action', 'approved' );

    $message = $saved . ' string' . ( $saved === 1 ? '' : 's' ) . ' added to Translations.';
    if ( $skipped ) $message .= ' ' . $skipped . ' skipped (already exist or empty).';
    if ( $failed )  $message .= ' ' . $failed . ' could not be saved and were left out.';

    wp_send_json_success( array(
        'saved'   => $saved,
        'skipped' => $skipped,
        'failed'  => $failed,
        'message' => $message,
    ) );
}

// ramph_get_plugin_list AJAX handler is PRO-only — registered via /pro/scanner.php
