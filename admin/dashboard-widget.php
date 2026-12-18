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

add_action( 'wp_dashboard_setup', function() {
    wp_add_dashboard_widget(
        'ramph_dashboard_widget',
        'RobArt Metaphrii — Translation Status',
        'ramph_render_dashboard_widget'
    );
} );

add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( 'index.php' !== $hook ) return;
    wp_enqueue_style( 'ramph-dashboard-widget', RAMPH_URL . 'assets/css/admin/dashboard-widget.css', array(), RAMPH_VERSION );
} );

function ramph_render_dashboard_widget(): void {
    global $wpdb;

    // Before the setup wizard has created the tables, there is nothing to count yet.
    if ( ! ramph_tables_ready() ) {
        echo '<p>' . esc_html__( 'Finish the Metaphrii setup to see your translation progress here.', 'robart-metaphrii' ) . '</p>';
        echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=robart-metaphrii' ) ) . '">' . esc_html__( 'Open Metaphrii', 'robart-metaphrii' ) . '</a></p>';
        return;
    }

    $source_lang    = ramph_get_source_language();
    $target_langs   = array_filter( ramph_get_active_languages(), function( $l ) use ( $source_lang ) {
        return ! $source_lang || $l['code'] !== $source_lang['code'];
    } );

    $strings_table      = esc_sql( ramph_table( 'strings' ) );
    $languages_table    = esc_sql( ramph_table( 'languages' ) );
    $translations_table = esc_sql( ramph_table( 'translations' ) );

    // After a paint scan the translation job is the confirmed-render set (paint_bucket = 1); before
    // one, every active string counts. Keeps the widget's Strings figure and coverage % in step with
    // the dashboard. The bucket number is a fixed literal; the table name comes from ramph_table().
    $paint_ran = ( function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run() );
    if ( $paint_ran ) {
        $total_strings = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND paint_bucket = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    } else {
        $total_strings = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
    }
    $last_scan_time = get_option( 'ramph_last_scan_time', 0 );
    $last_scan_total = get_option( 'ramph_last_scan_total', null );

    $trans_url   = admin_url( 'admin.php?page=robart-metaphrii-translations' );
    $scanner_url = admin_url( 'admin.php?page=robart-metaphrii-scanner' );
    $logo_url    = RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg';
    ?>
    <div class="ramph-dw-wrap">

        <div class="ramph-dw-header">
            <img src="<?php echo esc_url( $logo_url ); ?>" alt="RobArt Metaphrii">
            <span>Translation Status</span>
        </div>

        <div class="ramph-dw-body">

            <div class="ramph-dw-meta">
                <div class="ramph-dw-meta-item">
                    <div class="ramph-dw-meta-label">Strings</div>
                    <div class="ramph-dw-meta-value"><?php echo esc_html( $total_strings ); ?></div>
                </div>
                <div class="ramph-dw-meta-item">
                    <div class="ramph-dw-meta-label">Languages</div>
                    <div class="ramph-dw-meta-value"><?php echo esc_html( count( $target_langs ) ); ?></div>
                </div>
                <div class="ramph-dw-meta-item">
                    <div class="ramph-dw-meta-label">Source</div>
                    <div class="ramph-dw-meta-value" style="font-size:13px;padding-top:3px;"><?php echo esc_html( $source_lang ? $source_lang['flag'] . ' ' . strtoupper( $source_lang['code'] ) : '—' ); ?></div>
                </div>
            </div>

            <?php if ( ! empty( $target_langs ) && $total_strings > 0 ) : ?>

                <div class="ramph-dw-section-title">Coverage by Language</div>

                <?php foreach ( $target_langs as $lang ) :
                    $lang_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$languages_table} WHERE code = %s LIMIT 1", $lang['code'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
                    // paint_bucket is a fixed integer literal; lang id is bound with %d.
                    if ( $paint_ran ) {
                        $complete = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$translations_table} t JOIN {$strings_table} s ON s.id = t.string_id WHERE t.language_id = %d AND t.status = 'complete' AND s.status = 'active' AND s.paint_bucket = 1", $lang_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
                    } else {
                        $complete = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$translations_table} t JOIN {$strings_table} s ON s.id = t.string_id WHERE t.language_id = %d AND t.status = 'complete' AND s.status = 'active'", $lang_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
                    }
                    $pct = $total_strings > 0 ? min( 100, round( ( $complete / $total_strings ) * 100 ) ) : 0;
                    $fill_class = $pct >= 100 ? ' ramph-dw-bar-fill--complete' : '';
                ?>
                <div class="ramph-dw-lang-row">
                    <div class="ramph-dw-lang-top">
                        <span class="ramph-dw-lang-name"><?php echo esc_html( $lang['flag'] . ' ' . $lang['name'] ); ?></span>
                        <span class="ramph-dw-lang-pct"><?php echo esc_html( $complete . ' / ' . $total_strings . ' (' . $pct . '%)' ); ?></span>
                    </div>
                    <div class="ramph-dw-bar-bg">
                        <div class="ramph-dw-bar-fill<?php echo esc_attr( $fill_class ); ?>" style="width:<?php echo esc_attr( $pct ); ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php elseif ( $total_strings === 0 ) : ?>
                <p style="color:#999;font-size:12px;margin:0 0 10px;">No strings imported yet. Run the Scanner to get started.</p>
            <?php endif; ?>

            <hr class="ramph-dw-divider">

            <?php if ( $last_scan_time ) : ?>
                <p class="ramph-dw-scan-note">Last scan: <?php echo esc_html( human_time_diff( $last_scan_time ) . ' ago' ); ?> — <?php echo esc_html( $last_scan_total ); ?> candidates found.</p>
            <?php endif; ?>

            <div class="ramph-dw-footer">
                <a href="<?php echo esc_url( $trans_url ); ?>" class="ramph-dw-btn ramph-dw-btn--primary">Translations</a>
                <a href="<?php echo esc_url( $scanner_url ); ?>" class="ramph-dw-btn ramph-dw-btn--ghost">Scanner</a>
            </div>

        </div>

    </div>
    <?php
}
