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
 * Returns the full table name for a given RobArt Metaphrii table.
 * e.g. ramph_table( 'strings' ) → '{$wpdb->prefix}ramph_strings' (wp_ramph_strings on a default install)
 */
function ramph_table( $name ) {
    global $wpdb;
    // Table names go straight into SQL, so allow only letters, digits and underscores
    // (the saved prefix comes from the setup wizard).
    $prefix = preg_replace( '/[^A-Za-z0-9_]/', '', (string) get_option( 'ramph_table_prefix', 'ramph_' ) );
    $name   = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $name );
    return $wpdb->prefix . $prefix . $name;
}

/**
 * Creates all four RobArt Metaphrii tables.
 * Called from the wizard DB setup step.
 * Returns array of results per table: [ 'table_name' => true|WP_Error ]
 */
/**
 * Creates or updates the plugin tables via dbDelta.
 * Format matters: PRIMARY KEY  (id) with two spaces, KEY (not INDEX), no inline
 * PRIMARY KEY/UNIQUE — otherwise dbDelta re-adds keys on every run.
 */
function ramph_create_tables() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $charset = $wpdb->get_charset_collate();
    $results = array();
    delete_option( 'ramph_tables_ready' ); // re-set below only if every table is created

    // Languages table
    $table = esc_sql( ramph_table( 'languages' ) );
    $sql = "CREATE TABLE {$table} (
        id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
        code        VARCHAR(10) NOT NULL,
        name        VARCHAR(100) NOT NULL,
        native_name VARCHAR(100) NOT NULL,
        flag        VARCHAR(10),
        is_source   TINYINT(1) DEFAULT 0,
        is_active   TINYINT(1) DEFAULT 1,
        sort_order  SMALLINT UNSIGNED DEFAULT 0,
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY code (code)
    ) {$charset};";
    dbDelta( $sql );
    $results[ $table ] = empty( $wpdb->last_error );

    // Strings table
    $table = esc_sql( ramph_table( 'strings' ) );
    $sql = "CREATE TABLE {$table} (
        id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
        string_key       VARCHAR(255) NOT NULL,
        source_text      TEXT NOT NULL,
        type             VARCHAR(50) NOT NULL,
        context          VARCHAR(255),
        origin_file      VARCHAR(500),
        origin_line      SMALLINT UNSIGNED,
        origin_post_id   BIGINT UNSIGNED,
        origin_field     VARCHAR(255),
        origin_json_path VARCHAR(1000),
        builder_type     VARCHAR(50),
        text_domain      VARCHAR(191),
        msgctxt          VARCHAR(255),
        wrapper_name     VARCHAR(100) DEFAULT 'ramph_t',
        status           ENUM('active','archived','deleted') DEFAULT 'active',
        workflow_status  ENUM('untranslated','partial','draft','needs_review','complete') DEFAULT 'untranslated',
        confidence       TINYINT UNSIGNED DEFAULT 100,
        seen_on_page     SMALLINT UNSIGNED DEFAULT 0,
        first_seen_url   VARCHAR(500),
        paint_bucket     TINYINT UNSIGNED DEFAULT 0,
        created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at       DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY string_key (string_key),
        KEY idx_type (type),
        KEY idx_status (status),
        KEY idx_origin_post (origin_post_id),
        KEY idx_seen (seen_on_page),
        KEY idx_paint_bucket (paint_bucket),
        KEY idx_gettext (type, text_domain)
    ) {$charset};";
    dbDelta( $sql );
    $results[ $table ] = empty( $wpdb->last_error );

    // Translations table
    $table = esc_sql( ramph_table( 'translations' ) );
    $sql = "CREATE TABLE {$table} (
        id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
        string_id       INT UNSIGNED NOT NULL,
        language_id     INT UNSIGNED NOT NULL,
        translated_text LONGTEXT,
        status          ENUM('untranslated','draft','complete','needs_review') DEFAULT 'untranslated',
        translated_by   BIGINT UNSIGNED,
        reviewed_by     BIGINT UNSIGNED,
        created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at      DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY unique_string_lang (string_id, language_id),
        KEY idx_status (status),
        KEY idx_language (language_id)
    ) {$charset};";
    dbDelta( $sql );
    $results[ $table ] = empty( $wpdb->last_error );

    // Log table
    $table = esc_sql( ramph_table( 'log' ) );
    $sql = "CREATE TABLE {$table} (
        id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
        action     VARCHAR(50) NOT NULL,
        string_id  INT UNSIGNED,
        language_id INT UNSIGNED,
        user_id    BIGINT UNSIGNED,
        old_value  LONGTEXT,
        new_value  LONGTEXT,
        note       VARCHAR(500),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_string (string_id),
        KEY idx_action (action),
        KEY idx_created (created_at)
    ) {$charset};";
    dbDelta( $sql );
    $results[ $table ] = empty( $wpdb->last_error );

    // AI usage table
    $table = esc_sql( ramph_table( 'ai_usage' ) );
    $sql = "CREATE TABLE {$table} (
        id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
        provider   VARCHAR(20) NOT NULL,
        characters INT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_provider (provider),
        KEY idx_created (created_at)
    ) {$charset};";
    dbDelta( $sql );
    $results[ $table ] = empty( $wpdb->last_error );

    // Store DB schema version
    update_option( 'ramph_db_version', RAMPH_VERSION );
    if ( ! in_array( false, $results, true ) ) {
        update_option( 'ramph_tables_ready', '1' );
        update_option( 'ramph_db_schema', RAMPH_DB_SCHEMA );
    }

    return $results;
}

/**
 * True once the plugin tables exist. Before the setup wizard has created them, every
 * front-end and admin lookup would otherwise hit a missing table and log a DB error on
 * each page load. One SHOW TABLES per request until they exist, then a stored flag.
 */
function ramph_tables_ready(): bool {
    static $ready = null;
    if ( null !== $ready ) {
        return $ready;
    }
    if ( '1' === get_option( 'ramph_tables_ready' ) ) {
        return $ready = true;
    }
    global $wpdb;
    $name  = esc_sql( ramph_table( 'languages' ) );
    $ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name );
    if ( $ready ) {
        update_option( 'ramph_tables_ready', '1' );
    }
    return $ready;
}

/**
 * Checks whether all four tables exist.
 * Returns array of [ 'table_name' => true|false ]
 */
function ramph_tables_exist() {
    global $wpdb;
    $tables  = array( 'languages', 'strings', 'translations', 'log' );
    $results = array();
    foreach ( $tables as $t ) {
        $name            = esc_sql( ramph_table( $t ) );
        $results[ $name ] = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name );
    }
    return $results;
}

/**
 * Runs any pending DB migrations based on stored vs current version.
 * Called on every admin load after wizard completion.
 */
function ramph_maybe_migrate() {
    if ( ! ramph_tables_ready() ) return;

    // Schema changes are applied by re-running the dbDelta definitions, which add any
    // missing columns/keys without touching data. Schema 2: gettext text_domain + msgctxt.
    if ( (int) get_option( 'ramph_db_schema', 1 ) < RAMPH_DB_SCHEMA ) {
        ramph_create_tables();
    }

    $stored = get_option( 'ramph_db_version', '0.0.0' );
    if ( version_compare( $stored, RAMPH_VERSION, '>=' ) ) return;

    global $wpdb;

    // v0.2.0 — add workflow_status to ramph_strings
    $table   = esc_sql( ramph_table( 'strings' ) );
    $col_exists = $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'workflow_status'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    if ( empty( $col_exists ) ) {
        $wpdb->query( "ALTER TABLE {$table} ADD COLUMN workflow_status ENUM('untranslated','partial','draft','needs_review','complete') DEFAULT 'untranslated' AFTER status" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    }

    // v1.3.x (schema 3) — paint-scan: record whether/where each string rendered on a real page.
    if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'seen_on_page'" ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        $wpdb->query( "ALTER TABLE {$table} ADD COLUMN seen_on_page SMALLINT UNSIGNED DEFAULT 0 AFTER confidence" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    }
    if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'first_seen_url'" ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        $wpdb->query( "ALTER TABLE {$table} ADD COLUMN first_seen_url VARCHAR(500) AFTER seen_on_page" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    }

    // v1.3.x (schema 4) — paint-scan triage: 0 pre-scan/unknown, 1 render, 2 maybe, 3 backend.
    // Written once when a paint run finalises; drives the Untranslated / Maybe / Backend tabs.
    if ( empty( $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'paint_bucket'" ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        $wpdb->query( "ALTER TABLE {$table} ADD COLUMN paint_bucket TINYINT UNSIGNED DEFAULT 0 AFTER first_seen_url" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    }

    // Bring every table up to the current definitions (adds the ai_usage table and any
    // missing columns/keys). Single source of truth: ramph_create_tables().
    ramph_create_tables();

    update_option( 'ramph_db_version', RAMPH_VERSION );
}
add_action( 'admin_init', 'ramph_maybe_migrate' );
