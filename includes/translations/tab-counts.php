<?php
// Copyright © Rob Art | Illustration 2026
if ( ! defined( 'ABSPATH' ) ) exit;

// Counts plugin-controlled tables only ($wpdb->prefix + literal); no user input.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

/**
 * String counts for each Manage Translations tab.
 *
 * Used for the tab badges on page load, and returned by every translation AJAX
 * action so the badges stay current without a reload (a saved string moves from
 * Untranslated to Draft, an approved one from Draft to Complete, and so on).
 *
 * @return array<string,int> tab key => count
 */
function ramph_trans_tab_counts() {
    global $wpdb;
    $strings_table = esc_sql( ramph_table( 'strings' ) );

    $where = array(
        'untranslated' => "workflow_status IN ('untranslated','partial')",
        'draft'        => "workflow_status = 'draft'",
        'needs_review' => "workflow_status = 'needs_review'",
        'orphaned'     => 'confidence = 0',
        'complete'     => "workflow_status = 'complete'",
        'all'          => '1=1',
    );

    $counts = array();
    foreach ( $where as $tab => $cond ) {
        $counts[ $tab ] = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND {$cond}" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); $cond is from the fixed list above.
        );
    }
    return $counts;
}
