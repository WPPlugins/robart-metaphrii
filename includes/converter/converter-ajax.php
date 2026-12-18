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

// ── Export ─────────────────────────────────────────────────────────────────

// A CSV exported as a ZIP is split into blocks of this many rows, one CSV file
// per block (robart-metaphrii-export-<date>-001.csv …). A whole-site export of a
// large site makes a CSV too big to re-import on a default host (post_max_size /
// max_input_vars / max_execution_time), so the ZIP path hands back bite-size
// files the user can edit and feed back one at a time. Tune here if needed.
if ( ! defined( 'RAMPH_EXPORT_BLOCK_ROWS' ) ) {
    define( 'RAMPH_EXPORT_BLOCK_ROWS', 500 );
}

add_action( 'wp_ajax_ramph_export', 'ramph_ajax_export' );

function ramph_ajax_export() {
    check_ajax_referer( 'ramph_converter_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden', 403 );

    // A whole-site export can be large: give the build room on default hosts.
    if ( function_exists( 'wp_raise_memory_limit' ) ) wp_raise_memory_limit( 'admin' );
    if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- feature-detected and silenced; a whole-site export can exceed the default max_execution_time, and set_time_limit may be disabled on the host (failure is harmless).

    $format  = sanitize_key( wp_unslash( $_POST['format'] ?? '' ) );
    $format  = in_array( $format, array( 'csv', 'pot', 'json' ), true ) ? $format : 'csv';
    $package = sanitize_key( wp_unslash( $_POST['package'] ?? '' ) );
    $package = in_array( $package, array( 'raw', 'zip', 'gzip' ), true ) ? $package : 'raw';
    // Export scope. Only meaningful after a paint run; otherwise everything is exported regardless.
    //   job   → confirmed-render set (paint_bucket = 1), the real translation job (default)
    //   maybe → the uncertain set too (buckets 1 + 2)
    //   all   → every active string
    $scope   = sanitize_key( wp_unslash( $_POST['scope'] ?? 'all' ) );
    $scope   = in_array( $scope, array( 'job', 'maybe', 'all' ), true ) ? $scope : 'all';

    global $wpdb;
    $t_languages = esc_sql( ramph_table( 'languages' ) );
    $t_strings = esc_sql( ramph_table( 'strings' ) );
    $t_translations = esc_sql( ramph_table( 'translations' ) );

    // Fetch all active languages (excluding source)
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $langs = $wpdb->get_results(
        "SELECT id, code, name FROM {$t_languages} WHERE is_active = 1 ORDER BY is_source DESC, sort_order ASC",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ( empty( $langs ) ) wp_die( 'No languages configured.', 400 );

    // Separate source language from targets
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $source_lang = $wpdb->get_row(
        "SELECT id, code, name FROM {$t_languages} WHERE is_source = 1 LIMIT 1",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Fetch the active strings in the chosen scope. The scope clause only bites after a paint run
    // (otherwise every string is bucket 0, so 'job'/'maybe' would export nothing — guard against
    // that by applying the clause only when a paint run exists).
    // Pick the export scope. After a paint run 'job' is the confirmed-render bucket and 'maybe' adds
    // the uncertain one; otherwise everything active is exported. Each branch is a complete fixed
    // query literal — the paint-bucket numbers are hard-coded, nothing variable touches the SQL — and
    // the table name comes from ramph_table().
    $paint_ran = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); each query below is a fixed literal, no user input.
    if ( $paint_ran && 'job' === $scope ) {
        $strings = $wpdb->get_results(
            "SELECT id, string_key, source_text, type, context, origin_file, origin_line FROM {$t_strings} WHERE status = 'active' AND paint_bucket = 1 ORDER BY id ASC",
            ARRAY_A
        );
    } elseif ( $paint_ran && 'maybe' === $scope ) {
        $strings = $wpdb->get_results(
            "SELECT id, string_key, source_text, type, context, origin_file, origin_line FROM {$t_strings} WHERE status = 'active' AND paint_bucket IN (1, 2) ORDER BY id ASC",
            ARRAY_A
        );
    } else {
        $strings = $wpdb->get_results(
            "SELECT id, string_key, source_text, type, context, origin_file, origin_line FROM {$t_strings} WHERE status = 'active' ORDER BY id ASC",
            ARRAY_A
        );
    }
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    if ( empty( $strings ) ) wp_die( 'No strings to export.', 400 );

    // Fetch all translations indexed by [string_id][language_id]
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $trans_rows = $wpdb->get_results(
        "SELECT string_id, language_id, translated_text, status
         FROM {$t_translations}",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $trans = array();
    foreach ( $trans_rows as $r ) {
        $trans[ $r['string_id'] ][ $r['language_id'] ] = $r['translated_text'];
    }

    // Build file content
    $ext_map  = array( 'csv' => '.csv', 'pot' => '.pot', 'json' => '.json' );
    $date     = gmdate( 'Y-m-d' );
    $basename = 'robart-metaphrii-export-' . $date;
    $filename = $basename . ( $ext_map[ $format ] ?? '.csv' );

    // A CSV + ZIP export of many rows is split into ~500-row CSV blocks, each a
    // complete, independently re-importable file (its own header row). This keeps
    // every file small enough to re-import on a default host.
    if ( $format === 'csv' && $package === 'zip' && count( $strings ) > RAMPH_EXPORT_BLOCK_ROWS ) {
        ramph_export_csv_blocks_zip( $basename, $strings, $langs, $source_lang, $trans );
        // ramph_export_csv_blocks_zip() streams and exits.
    }

    if ( $format === 'csv' ) {
        $content = ramph_build_csv( $strings, $langs, $source_lang, $trans );
    } elseif ( $format === 'json' ) {
        $content = ramph_build_json( $strings, $langs, $source_lang, $trans );
    } else {
        $content = ramph_build_pot( $strings, $source_lang );
    }

    // Package
    if ( $package === 'zip' ) {
        if ( ! class_exists( 'ZipArchive' ) ) wp_die( 'ZipArchive not available on this server.', 500 );
        $tmp = wp_tempnam( $filename );
        file_put_contents( $tmp, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own temp file from wp_tempnam(), deleted below.
        $zip_tmp = wp_tempnam( 'ramph-export.zip' );
        $zip = new ZipArchive();
        $zip->open( $zip_tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        $zip->addFile( $tmp, $filename );
        $zip->close();
        wp_delete_file( $tmp );
        $out_content = file_get_contents( $zip_tmp );
        wp_delete_file( $zip_tmp );
        ramph_stream_download( $filename . '.zip', $out_content, 'application/zip' );
    } elseif ( $package === 'gzip' ) {
        $out_content = gzencode( $content, 6 );
        ramph_stream_download( $filename . '.gz', $out_content, 'application/gzip' );
    } else {
        $mime = $format === 'csv' ? 'text/csv' : 'text/plain';
        ramph_stream_download( $filename, $content, $mime );
    }
}

function ramph_build_csv( array $strings, array $langs, ?array $source_lang, array $trans ): string {
    $out = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream for fputcsv(); no file on disk.

    // Header row
    $header = array( 'string_key', 'context', 'type' );
    if ( $source_lang ) $header[] = $source_lang['code']; // source text column
    foreach ( $langs as $lang ) {
        if ( $source_lang && $lang['id'] === $source_lang['id'] ) continue;
        $header[] = $lang['code'];
    }
    fputcsv( $out, $header );

    // Data rows
    foreach ( $strings as $s ) {
        $row = array( $s['string_key'], $s['context'] ?? '', $s['type'] );
        // Source text
        $row[] = $s['source_text'];
        // Translation columns
        foreach ( $langs as $lang ) {
            if ( $source_lang && $lang['id'] === $source_lang['id'] ) continue;
            $row[] = $trans[ $s['id'] ][ $lang['id'] ] ?? '';
        }
        fputcsv( $out, $row );
    }

    rewind( $out );
    $content = stream_get_contents( $out );
    fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the in-memory stream above.
    return $content;
}

/**
 * Stream a ZIP of CSV blocks, one file per RAMPH_EXPORT_BLOCK_ROWS rows.
 * Each block is a complete CSV (its own header), so any one can be edited and
 * re-imported on its own. Streams the archive and exits.
 */
function ramph_export_csv_blocks_zip( string $basename, array $strings, array $langs, ?array $source_lang, array $trans ): void {
    if ( ! class_exists( 'ZipArchive' ) ) wp_die( 'ZipArchive not available on this server.', 500 );

    $blocks = array_chunk( $strings, RAMPH_EXPORT_BLOCK_ROWS );
    $total  = count( $blocks );
    $pad    = max( 3, strlen( (string) $total ) ); // 001, 002 … (wider if > 999 blocks)

    $zip_tmp = wp_tempnam( 'ramph-export-blocks.zip' );
    $zip     = new ZipArchive();
    if ( $zip->open( $zip_tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
        wp_delete_file( $zip_tmp );
        wp_die( 'Could not create the export archive.', 500 );
    }

    foreach ( $blocks as $i => $block ) {
        $num   = str_pad( (string) ( $i + 1 ), $pad, '0', STR_PAD_LEFT );
        $name  = $basename . '-' . $num . '.csv';
        $zip->addFromString( $name, ramph_build_csv( $block, $langs, $source_lang, $trans ) );
    }
    $zip->close();

    $out_content = file_get_contents( $zip_tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- own temp file from wp_tempnam(), deleted below.
    wp_delete_file( $zip_tmp );
    ramph_stream_download( $basename . '-csv-blocks.zip', $out_content, 'application/zip' );
}

function ramph_build_json( array $strings, array $langs, ?array $source_lang, array $trans ): string {
    $rows = array();
    foreach ( $strings as $s ) {
        $row = array(
            'string_key' => $s['string_key'],
            'context'    => $s['context'] ?? '',
            'type'       => $s['type'],
        );
        // Source text under its language code
        if ( $source_lang ) {
            $row[ strtolower( $source_lang['code'] ) ] = $s['source_text'];
        }
        // Translation columns
        foreach ( $langs as $lang ) {
            if ( $source_lang && $lang['id'] === $source_lang['id'] ) continue;
            $row[ strtolower( $lang['code'] ) ] = $trans[ $s['id'] ][ $lang['id'] ] ?? '';
        }
        $rows[] = $row;
    }
    return wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
}

function ramph_build_pot( array $strings, ?array $source_lang ): string {
    $site    = get_bloginfo( 'name' );
    $date    = gmdate( 'Y-m-d H:iO' );
    $version = RAMPH_VERSION;

    $pot  = "# Translation template for {$site}\n";
    $pot .= "# Generated by RobArt Metaphrii v{$version} on {$date}\n";
    $pot .= "#\n";
    $pot .= "msgid \"\"\n";
    $pot .= "msgstr \"\"\n";
    $pot .= "\"Project-Id-Version: {$site}\\n\"\n";
    $pot .= "\"POT-Creation-Date: {$date}\\n\"\n";
    $pot .= "\"MIME-Version: 1.0\\n\"\n";
    $pot .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
    $pot .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
    $pot .= "\"X-Generator: RobArt Metaphrii v{$version}\\n\"\n";
    $pot .= "\n";

    foreach ( $strings as $s ) {
        if ( ! empty( $s['origin_file'] ) ) {
            $pot .= "#: " . $s['origin_file'] . ( ! empty( $s['origin_line'] ) ? ':' . $s['origin_line'] : '' ) . "\n";
        }
        if ( ! empty( $s['context'] ) ) {
            $pot .= "msgctxt " . ramph_pot_quote( $s['context'] ) . "\n";
        }
        $pot .= "msgid "  . ramph_pot_quote( $s['source_text'] ) . "\n";
        $pot .= "msgstr \"\"\n\n";
    }

    return $pot;
}

function ramph_pot_quote( string $str ): string {
    $str = str_replace( '\\', '\\\\', $str );
    $str = str_replace( '"',  '\\"',  $str );
    $str = str_replace( "\n", '\\n',  $str );
    $str = str_replace( "\r", '\\r',  $str );
    $str = str_replace( "\t", '\\t',  $str );
    return '"' . $str . '"';
}

function ramph_stream_download( string $filename, string $content, string $mime ): void {
    // Clean any output buffers
    while ( ob_get_level() ) ob_end_clean();

    header( 'Content-Type: ' . $mime );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    header( 'Content-Length: ' . strlen( $content ) );
    header( 'Cache-Control: no-cache, must-revalidate' );
    header( 'Pragma: no-cache' );
    // Write the file body straight to the response stream: it is a CSV/JSON/PO/ZIP
    // attachment, not HTML, and any esc_*() / wp_kses() would corrupt the file.
    // php://output is the PHP response stream, NOT a filesystem file; WP_Filesystem cannot
    // write the HTTP response body.
    $out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- response stream, see above.
    if ( false !== $out ) {
        fwrite( $out, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- response stream, see above.
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- response stream, see above.
    }
    exit;
}

// ── Import ─────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_import', 'ramph_ajax_import' );

function ramph_ajax_import() {
    check_ajax_referer( 'ramph_converter_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );

    // A large CSV holds thousands of rows: give the parse+insert room on default hosts.
    if ( function_exists( 'wp_raise_memory_limit' ) ) wp_raise_memory_limit( 'admin' );
    if ( function_exists( 'set_time_limit' ) ) @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- feature-detected and silenced; a large CSV import can exceed the default max_execution_time, and set_time_limit may be disabled on the host (failure is harmless).

    if ( ! isset( $_FILES['import_file']['error'], $_FILES['import_file']['tmp_name'], $_FILES['import_file']['name'] )
        || UPLOAD_ERR_OK !== (int) $_FILES['import_file']['error'] ) {
        wp_send_json_error( array( 'message' => 'Upload failed or no file received.' ) );
    }

    $file     = $_FILES['import_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- upload array: the name is sanitised below and the file is only read from its checked tmp_name.
    $tmp      = (string) $file['tmp_name'];
    if ( ! is_uploaded_file( $tmp ) ) {
        wp_send_json_error( array( 'message' => 'Upload failed or no file received.' ) );
    }
    $origname = sanitize_file_name( $file['name'] );
    $ext      = strtolower( pathinfo( $origname, PATHINFO_EXTENSION ) );

    // Unpack ZIP or GZIP first (into a temp file, deleted after parsing)
    $inner_tmp = null;
    if ( $ext === 'zip' ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            wp_send_json_error( array( 'message' => 'ZipArchive not available on this server.' ) );
        }
        $zip = new ZipArchive();
        if ( $zip->open( $tmp ) !== true ) {
            wp_send_json_error( array( 'message' => 'Could not open ZIP file.' ) );
        }
        // Find the first CSV, PO/POT or JSON file inside
        $inner_ext = '';
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $name = $zip->getNameIndex( $i );
            $ie   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
            if ( in_array( $ie, array( 'csv', 'po', 'pot', 'json' ), true ) ) {
                $inner_tmp = wp_tempnam( $name );
                file_put_contents( $inner_tmp, $zip->getFromIndex( $i ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own temp file from wp_tempnam(), deleted after parsing.
                $inner_ext = $ie;
                break;
            }
        }
        $zip->close();
        if ( ! $inner_tmp ) {
            wp_send_json_error( array( 'message' => 'No CSV, PO/POT or JSON file found inside the ZIP.' ) );
        }
        $tmp = $inner_tmp;
        $ext = $inner_ext;

    } elseif ( $ext === 'gz' ) {
        $gz_content = file_get_contents( 'compress.zlib://' . $tmp );
        if ( $gz_content === false ) {
            wp_send_json_error( array( 'message' => 'Could not decompress GZIP file.' ) );
        }
        $inner_name = preg_replace( '/\.gz$/i', '', $origname );
        $inner_ext  = strtolower( pathinfo( $inner_name, PATHINFO_EXTENSION ) );
        $inner_tmp  = wp_tempnam( $inner_name );
        file_put_contents( $inner_tmp, $gz_content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- own temp file from wp_tempnam(), deleted after parsing.
        $tmp = $inner_tmp;
        $ext = $inner_ext;
    }

    // Parse
    if ( $ext === 'csv' ) {
        $parsed = ramph_parse_csv( $tmp );
    } elseif ( in_array( $ext, array( 'po', 'pot' ), true ) ) {
        $parsed = ramph_parse_po( $tmp );
    } elseif ( $ext === 'json' ) {
        $parsed = ramph_parse_json( $tmp );
    } else {
        if ( $inner_tmp ) wp_delete_file( $inner_tmp );
        wp_send_json_error( array( 'message' => 'Unsupported file type: .' . $ext . '. Use CSV, JSON, PO, or POT.' ) );
    }
    if ( $inner_tmp ) wp_delete_file( $inner_tmp );

    if ( is_wp_error( $parsed ) ) {
        wp_send_json_error( array( 'message' => $parsed->get_error_message() ) );
    }

    $result = ramph_save_imported_translations( $parsed );

    wp_send_json_success( array(
        'message' => sprintf(
            'Import complete. %d translations saved, %d skipped (no matching string key), %d duplicates updated.',
            $result['saved'], $result['skipped'], $result['updated']
        ),
        'stats' => $result,
    ) );
}

/**
 * Parse a CSV export file.
 * Expected columns: string_key, context, type, [source_lang_code], [lang_code...]
 * Returns: array of [ 'string_key' => string, 'translations' => [ lang_code => text ] ]
 */
function ramph_parse_csv( string $filepath ): array|WP_Error {
    $handle = fopen( $filepath, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads the uploaded file line by line with fgetcsv().
    if ( ! $handle ) return new WP_Error( 'parse_fail', 'Could not read CSV file.' );

    $header = fgetcsv( $handle );
    if ( ! $header || count( $header ) < 4 ) {
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the upload handle above.
        return new WP_Error( 'parse_fail', 'CSV header row invalid or missing. Expected: string_key, context, type, [lang columns...]' );
    }

    // Columns 0=string_key, 1=context, 2=type, 3+=lang codes
    $lang_cols = array_slice( $header, 3 );
    $rows = array();

    while ( ( $row = fgetcsv( $handle ) ) !== false ) {
        if ( empty( $row[0] ) ) continue;
        $entry = array( 'string_key' => trim( $row[0] ), 'translations' => array() );
        foreach ( $lang_cols as $i => $code ) {
            $val = $row[ 3 + $i ] ?? '';
            if ( $val !== '' ) {
                $entry['translations'][ strtolower( trim( $code ) ) ] = $val;
            }
        }
        $rows[] = $entry;
    }
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the upload handle above.
    return $rows;
}

/**
 * Parse a PO/POT file.
 * Returns: array of [ 'string_key' => msgid, 'translations' => [ '' => msgstr ] ]
 * For POT files msgstr will be empty — that's fine, they'll be skipped on save.
 */
function ramph_parse_po( string $filepath ): array|WP_Error {
    $content = file_get_contents( $filepath );
    if ( $content === false ) return new WP_Error( 'parse_fail', 'Could not read PO file.' );

    $rows   = array();
    $blocks = preg_split( '/\n(?=msgid)/', $content );

    foreach ( $blocks as $block ) {
        if ( ! preg_match( '/^msgid\s+"(.*)"/ms', $block, $id_match ) ) continue;
        $msgid = ramph_po_unescape( $id_match[1] );
        if ( $msgid === '' ) continue; // skip header block

        if ( ! preg_match( '/^msgstr\s+"(.*)"/ms', $block, $str_match ) ) continue;
        $msgstr = ramph_po_unescape( $str_match[1] );
        if ( $msgstr === '' ) continue; // nothing to import

        $rows[] = array(
            'string_key'   => $msgid, // PO files use msgid as key — matched against source_text
            'translations' => array( '__po__' => $msgstr ),
            'is_po'        => true,
        );
    }
    return $rows;
}

/**
 * Parse a JSON export file.
 * Expected: array of objects with string_key, context, type, and lang_code keys.
 */
function ramph_parse_json( string $filepath ): array|WP_Error {
    $content = file_get_contents( $filepath );
    if ( $content === false ) return new WP_Error( 'parse_fail', 'Could not read JSON file.' );

    $data = json_decode( $content, true );
    if ( ! is_array( $data ) || json_last_error() !== JSON_ERROR_NONE ) {
        return new WP_Error( 'parse_fail', 'Invalid JSON: ' . json_last_error_msg() );
    }

    $reserved = array( 'string_key', 'context', 'type' );
    $rows = array();

    foreach ( $data as $item ) {
        if ( ! is_array( $item ) || empty( $item['string_key'] ) ) continue;
        $entry = array( 'string_key' => trim( $item['string_key'] ), 'translations' => array() );
        foreach ( $item as $key => $val ) {
            if ( in_array( $key, $reserved, true ) || $val === '' ) continue;
            $entry['translations'][ strtolower( $key ) ] = $val;
        }
        $rows[] = $entry;
    }
    return $rows;
}

function ramph_po_unescape( string $str ): string {
    $str = preg_replace( '/"\s*\n\s*"/', '', $str ); // join multi-line strings
    $str = str_replace( array( '\\"', '\\n', '\\r', '\\t', '\\\\' ), array( '"', "\n", "\r", "\t", '\\' ), $str );
    return $str;
}

/**
 * Save parsed rows into ramph_translations as 'draft'.
 */
function ramph_save_imported_translations( array $rows ): array {
    global $wpdb;
    $t_languages = esc_sql( ramph_table( 'languages' ) );
    $t_strings = esc_sql( ramph_table( 'strings' ) );
    $t_translations = esc_sql( ramph_table( 'translations' ) );

    $saved   = 0;
    $updated = 0;
    $skipped = 0;

    // Every string that receives an imported value, so we can recompute its
    // workflow_status once at the end (keyed by id to de-duplicate).
    $touched_string_ids = array();

    // Build lookup maps
    $strings_by_key  = array();
    $strings_by_text = array();
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $all_strings = $wpdb->get_results(
        "SELECT id, string_key, source_text FROM {$t_strings} WHERE status = 'active'",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ( $all_strings as $s ) {
        $strings_by_key[ $s['string_key'] ]   = $s['id'];
        $strings_by_text[ $s['source_text'] ]  = $s['id'];
    }

    $langs_by_code = array();
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $all_langs = $wpdb->get_results(
        "SELECT id, code FROM {$t_languages} WHERE is_active = 1",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ( $all_langs as $l ) {
        $langs_by_code[ strtolower( $l['code'] ) ] = $l['id'];
    }

    // Preload every existing translation's status once, keyed [string_id][language_id].
    // A big import otherwise ran two SELECTs per translation (thousands of round-trips);
    // one scan here lets the loop below decide insert / update / skip from memory.
    $existing_status = array();
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $existing_rows = $wpdb->get_results(
        "SELECT string_id, language_id, status FROM {$t_translations}",
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    foreach ( $existing_rows as $er ) {
        $existing_status[ $er['string_id'] ][ $er['language_id'] ] = $er['status'];
    }
    unset( $existing_rows );

    foreach ( $rows as $row ) {
        // Resolve string_id
        $string_id = null;
        if ( ! empty( $row['is_po'] ) ) {
            // PO: match by source_text
            $string_id = $strings_by_text[ $row['string_key'] ] ?? null;
        } else {
            // CSV: match by string_key
            $string_id = $strings_by_key[ $row['string_key'] ] ?? null;
        }

        if ( ! $string_id ) { $skipped++; continue; }

        foreach ( $row['translations'] as $lang_code => $text ) {
            // Imported text is filtered the same way as text typed in the editor: only the
            // HTML allowed in post content survives, so no script or style can be imported.
            $text = wp_kses_post( (string) $text );
            if ( $text === '' ) continue;
            if ( $lang_code === '__po__' ) {
                // PO import without language context — skip, needs language mapping UI (future)
                continue;
            }
            $lang_id = $langs_by_code[ strtolower( $lang_code ) ] ?? null;
            if ( ! $lang_id ) { $skipped++; continue; }

            // Existing translation? Decide from the preloaded status map, not a query.
            $current_status = $existing_status[ $string_id ][ $lang_id ] ?? null;

            if ( $current_status !== null ) {
                // Never overwrite a complete translation.
                if ( $current_status === 'complete' ) { $skipped++; continue; }

                $wpdb->update(
                    ramph_table('translations'),
                    array( 'translated_text' => $text, 'status' => 'draft', 'updated_at' => current_time('mysql') ),
                    array( 'string_id' => $string_id, 'language_id' => $lang_id ),
                    array( '%s', '%s', '%s' ),
                    array( '%d', '%d' )
                );
                $existing_status[ $string_id ][ $lang_id ] = 'draft';
                $touched_string_ids[ $string_id ] = true;
                $updated++;
            } else {
                $wpdb->insert(
                    ramph_table('translations'),
                    array( 'string_id' => $string_id, 'language_id' => $lang_id, 'translated_text' => $text, 'status' => 'draft' ),
                    array( '%d', '%d', '%s', '%s' )
                );
                // Keep the map current so a duplicate key later in the SAME import
                // updates the row just inserted instead of inserting it twice.
                $existing_status[ $string_id ][ $lang_id ] = 'draft';
                $touched_string_ids[ $string_id ] = true;
                $saved++;
            }
        }
    }

    // Import writes translations.status='draft' but leaves strings.workflow_status as it
    // was (usually 'untranslated'). The review panel's tabs key off workflow_status, and
    // the bulk-approve bar only renders on the Draft / Needs-review tabs — so without this
    // the imported rows land in the Untranslated tab with no way to bulk-approve them.
    // Recompute each touched string once (idempotent; never promotes to complete, and a
    // string left with no filled value recalculates back to 'untranslated').
    if ( $touched_string_ids && function_exists( 'ramph_recalc_workflow_status' ) ) {
        foreach ( array_keys( $touched_string_ids ) as $sid ) {
            ramph_recalc_workflow_status( $sid );
        }
    }

    return array( 'saved' => $saved, 'updated' => $updated, 'skipped' => $skipped );
}
