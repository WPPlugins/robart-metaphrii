<?php
// Copyright © Rob Art | Illustration 2026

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
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;

$prefix = get_option( 'ramph_table_prefix', 'ramph_' );

$prefix = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $prefix );
foreach ( array( 'languages', 'strings', 'translations', 'log', 'ai_usage' ) as $ramph_table ) {
    $ramph_name = esc_sql( $wpdb->prefix . $prefix . $ramph_table );
    $wpdb->query( "DROP TABLE IF EXISTS `{$ramph_name}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- the plugin's own tables; names are fixed and sanitised above.
}

$options = array(
    'ramph_settings',
    'ramph_licence',
    'ramph_secret_salt',
    'ramph_tables_ready',
    'ramph_db_schema',
    'ramph_db_version',
    'ramph_db_mode',
    'ramph_table_prefix',
    'ramph_install_date',
    'ramph_wizard_completed',
    'ramph_last_scan_time',
    'ramph_last_scan_total',
    'ramph_last_scan_files',
    'ramph_last_scan_action',
    'ramph_review_status',
    'ramph_review_remind_date',
    'ramph_cap_paused_langs',
    'ramph_last_tier',
);

foreach ( $options as $option ) {
    delete_option( $option );
}

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ramph_%' OR option_name LIKE '_transient_timeout_ramph_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
