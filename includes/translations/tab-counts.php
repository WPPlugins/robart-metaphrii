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

    // After a paint run the strings are triaged into buckets (1 render / 2 maybe / 3 backend) and the
    // Untranslated tab narrows to the confirmed-render set; before any run every bucket is 0 and the
    // tabs behave exactly as before (the extra bucket clause is a no-op). Pure refile — `status` is
    // untouched, so a string in Maybe or Backend still exists and is still translatable from any tab.
    $paint_ran = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();

    // Untranslated = the real translation job. With a paint run that's the confirmed-render bucket
    // only (paint_bucket = 1); without one it's every untranslated/partial string, as before. Every
    // condition below is a fixed internal literal — no user input — and the table name comes from
    // ramph_table(); the only variable, the paint-run flag, just selects which literal query runs.
    $counts = array();

    if ( $paint_ran ) {
        $counts['untranslated'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND workflow_status IN ('untranslated','partial') AND paint_bucket = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    } else {
        $counts['untranslated'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND workflow_status IN ('untranslated','partial')" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    }
    $counts['draft']        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND workflow_status = 'draft'" );        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['needs_review'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND workflow_status = 'needs_review'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['maybe']        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND paint_bucket = 2" );                  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['backend']      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND paint_bucket = 3" );                  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['orphaned']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND confidence = 0" );                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['complete']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND workflow_status = 'complete'" );      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    $counts['all']          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active'" );                                       // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.

    // Flag so the UI can hide the two paint-only tabs until a run exists.
    $counts['_paint_ran'] = $paint_ran ? 1 : 0;
    return $counts;
}
