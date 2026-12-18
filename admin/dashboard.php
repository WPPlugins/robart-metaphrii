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
function ramph_page_dashboard() {
    global $wpdb;

    $tables_exist = ramph_tables_exist();
    $all_exist    = ! in_array( false, $tables_exist, true );

    // ── Stats (only if tables exist) ──────────────────────────────────────────
    $total_strings    = 0;
    $frontend_strings = 0;
    $backend_strings  = 0;
    $language_stats   = array();
    $type_stats       = array();
    $untranslated     = 0;
    $needs_review     = 0;
    $last_translation = null;
    $db_size          = '–';
    $db_writeable     = false;
    $db_prefix        = get_option( 'ramph_table_prefix', 'ramph_' );

    if ( $all_exist ) {
        $t_strings      = esc_sql( ramph_table( 'strings' ) );
        $t_translations = esc_sql( ramph_table( 'translations' ) );
        $t_languages    = esc_sql( ramph_table( 'languages' ) );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table(); the type lists are fixed strings and the ID list is intval()'d. Values go through prepare().
        // After a paint scan the real translation job is the confirmed-render set (paint_bucket = 1),
        // matching the Translations screen's Untranslated tab. Before any paint run, every string is
        // bucket 0 and the dashboard counts the whole active set as before. The paint-bucket clause
        // narrows the "how much is there to translate" figures (total, untranslated, per-language %);
        // it does NOT touch the string-types breakdown or the DB-size panels, which describe
        // everything collected.
        // $paint_ran decides whether to add the "AND paint_bucket = 1" clause to the job figures. The
        // bucket number is a fixed literal; the table name comes from ramph_table().
        $paint_ran  = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();
        if ( $paint_ran ) {
            $total_strings = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'active' AND paint_bucket = 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
        } else {
            $total_strings = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); fixed literal query.
        }

        // Frontend / backend split
        $frontend_types = array( 'post_content', 'post_title', 'post_excerpt', 'media_alt', 'theme_php', 'theme_js' );
        $backend_types  = array( 'plugin_php', 'plugin_js', 'ui_string', 'js_string' );
        $frontend_strings = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'active' AND type IN (" . implode( ',', array_fill( 0, count( $frontend_types ), '%s' ) ) . ')',
            $frontend_types
        ) );
        $backend_strings = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'active' AND type IN (" . implode( ',', array_fill( 0, count( $backend_types ), '%s' ) ) . ')',
            $backend_types
        ) );

        // DB writeable check
        $db_writeable = ramph_check_db_writeable();

        // DB size
        $db_name  = DB_NAME;
        $size_row = $wpdb->get_row( $wpdb->prepare(
            "SELECT ROUND( SUM( data_length + index_length ) / 1024 / 1024, 2 ) AS size
             FROM information_schema.TABLES
             WHERE table_schema = %s
             AND table_name IN (%s, %s, %s, %s)",
            $db_name,
            ramph_table( 'strings' ),
            ramph_table( 'translations' ),
            ramph_table( 'languages' ),
            ramph_table( 'log' )
        ) );
        $db_size = $size_row ? ( $size_row->size ?? '0.00' ) : '0.00';

        // Languages + per-language progress
        $languages = $wpdb->get_results(
            "SELECT * FROM {$t_languages} WHERE is_active = 1 ORDER BY sort_order ASC",
            ARRAY_A
        );

        foreach ( $languages as $lang ) {
            if ( $lang['is_source'] ) continue;

            $lang_id = (int) $lang['id'];

            // Complete count is scoped to the same job as the total, so the percentage is
            // complete-of-the-real-job (confirmed-render after a paint run), not of everything.
            $complete = (int) ( $paint_ran
                ? $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$t_translations} t
                     JOIN {$t_strings} s ON s.id = t.string_id
                     WHERE t.language_id = %d AND t.status = 'complete' AND s.status = 'active' AND s.paint_bucket = %d",
                    $lang_id, 1
                ) )
                : $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$t_translations} t
                     JOIN {$t_strings} s ON s.id = t.string_id
                     WHERE t.language_id = %d AND t.status = 'complete' AND s.status = 'active'",
                    $lang_id
                ) ) );

            $lang_needs_review = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$t_translations}
                 WHERE language_id = %d AND status = 'needs_review'",
                $lang_id
            ) );

            $percent = $total_strings > 0 ? round( ( $complete / $total_strings ) * 100 ) : 0;

            $language_stats[] = array(
                'name'         => $lang['name'],
                'flag'         => $lang['flag'],
                'complete'     => $complete,
                'total'        => $total_strings,
                'needs_review' => $lang_needs_review,
                'percent'      => $percent,
            );

            $needs_review += $lang_needs_review;
        }

        // String types breakdown
        $type_rows = $wpdb->get_results(
            "SELECT type, COUNT(*) as count FROM {$t_strings}
             WHERE status = 'active' GROUP BY type ORDER BY count DESC",
            ARRAY_A
        );
        foreach ( $type_rows as $row ) {
            $type_stats[ $row['type'] ] = (int) $row['count'];
        }

        // Untranslated count
        $lang_ids = array_column(
            array_filter( $languages, fn( $l ) => ! $l['is_source'] ),
            'id'
        );
        $lang_count = count( $lang_ids );
        if ( $lang_count > 0 && $total_strings > 0 ) {
            $in_ids = implode( ',', array_map( 'intval', $lang_ids ) );
            // Bucket clause and its %d bind arg are added only after a paint run; the value (1) is
            // always a bound placeholder, never interpolated.
            $bucket_sql  = $paint_ran ? ' AND s.paint_bucket = %d' : '';
            $bucket_args = $paint_ran ? array( 1 ) : array();
            $untranslated = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$t_strings} s
                 WHERE s.status = 'active'{$bucket_sql}
                 AND (
                     SELECT COUNT(*) FROM {$t_translations} t
                     WHERE t.string_id = s.id
                     AND t.status = 'complete'
                     AND t.language_id IN ({$in_ids})
                 ) < %d",
                array_merge( $bucket_args, array( $lang_count ) )
            ) );
        }

        // Last translation saved
        $last_translation = $wpdb->get_row(
            "SELECT t.updated_at, s.source_text, l.name AS lang_name, l.flag
             FROM {$t_translations} t
             JOIN {$t_strings} s ON s.id = t.string_id
             JOIN {$t_languages} l ON l.id = t.language_id
             WHERE t.status IN ('complete','draft')
             ORDER BY t.updated_at DESC
             LIMIT 1",
            ARRAY_A
        );

        // Orphaned strings — active in DB but status flagged as archived/orphan
        $orphan_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'archived'"
        );

        // Scanner status
        $last_scan_time   = get_option( 'ramph_last_scan_time', 0 );
        $last_scan_total  = get_option( 'ramph_last_scan_total', null );
        $last_scan_files  = get_option( 'ramph_last_scan_files', 0 );
        $last_scan_action = get_option( 'ramph_last_scan_action', '' );
        $scan_pending_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$t_strings} WHERE status = 'active' AND confidence < 100"
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    $active_lang_count = count( $language_stats );

    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/dashboard_2.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Dashboard</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">

            <div class="ramph-main">

                <?php if ( ! $all_exist ) : ?>
                    <div class="ramph-dash-empty">
                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/database.svg' ); ?>" alt="" class="ramph-dash-empty-icon">
                        <h2>Database not set up yet</h2>
                        <p>Run the setup wizard to create the database tables and configure your first language.</p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-wizard' ) ); ?>" class="ramph-btn ramph-btn-primary">
                            Run Setup Wizard
                        </a>
                    </div>

                <?php else : ?>
                    <div class="ramph-dash-grid">

                        <!-- Card: System Overview -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/info.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>System Overview</h3>
                            </div>
                            <div class="ramph-dash-card-body">

                                <div class="ramph-dash-stat-group-label">Database</div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Status</span>
                                    <span class="ramph-dash-stat-value ramph-dash-stat-ok">&#10003; Healthy</span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Write</span>
                                    <span class="ramph-dash-stat-value <?php echo esc_attr( $db_writeable ? 'ramph-dash-stat-ok' : 'ramph-dash-stat-error' ); ?>">
                                        <?php echo esc_html( $db_writeable ? '✓ OK' : '✗ Failed' ); ?>
                                    </span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Size</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( $db_size ); ?> MB</span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Prefix</span>
                                    <span class="ramph-dash-stat-value"><code><?php echo esc_html( $wpdb->prefix . $db_prefix ); ?></code></span>
                                </div>

                                <div class="ramph-dash-stat-group-label">Strings</div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Total</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( $total_strings ); ?></span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Frontend</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( $frontend_strings ); ?></span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Backend</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( $backend_strings ); ?></span>
                                </div>

                                <div class="ramph-dash-stat-group-label">General</div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Languages</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( $active_lang_count ); ?> active</span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Licence</span>
                                    <span class="ramph-dash-stat-value"><?php echo esc_html( ucfirst( ramph_tier() ) ); ?></span>
                                </div>

                            </div>
                        </div>

                        <!-- Card: Translation Progress -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/coverage.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Translation Progress</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <?php if ( empty( $language_stats ) ) : ?>
                                    <p class="ramph-dash-muted">No translation languages configured yet.</p>
                                <?php else : ?>
                                    <?php foreach ( $language_stats as $stat ) : ?>
                                        <div class="ramph-dash-progress-item">
                                            <div class="ramph-dash-progress-head">
                                                <span class="ramph-dash-progress-lang"><?php echo esc_html( $stat['flag'] . ' ' . $stat['name'] ); ?></span>
                                                <span class="ramph-dash-progress-pct"><?php echo esc_html( $stat['percent'] ); ?>%</span>
                                            </div>
                                            <div class="ramph-dash-progress-bar">
                                                <div class="ramph-dash-progress-fill" style="width:<?php echo esc_attr( $stat['percent'] ); ?>%"></div>
                                            </div>
                                            <div class="ramph-dash-progress-sub">
                                                <?php echo esc_html( $stat['complete'] ); ?> / <?php echo esc_html( $stat['total'] ); ?> translated
                                                <?php if ( $stat['needs_review'] > 0 ) : ?>
                                                    <span class="ramph-badge ramph-badge-warn"><?php echo esc_html( $stat['needs_review'] ); ?> need review</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="ramph-dash-totals">
                                        <div class="ramph-dash-total-item">
                                            <span class="ramph-dash-total-num"><?php echo esc_html( $total_strings ); ?></span>
                                            <span class="ramph-dash-total-label">Total Strings</span>
                                        </div>
                                        <div class="ramph-dash-total-div"></div>
                                        <div class="ramph-dash-total-item">
                                            <span class="ramph-dash-total-num <?php echo esc_attr( $untranslated > 0 ? 'ramph-dash-total-alert' : 'ramph-dash-total-muted' ); ?>">
                                                <?php echo esc_html( $untranslated ); ?>
                                            </span>
                                            <span class="ramph-dash-total-label">Untranslated</span>
                                        </div>
                                        <div class="ramph-dash-total-div"></div>
                                        <div class="ramph-dash-total-item">
                                            <span class="ramph-dash-total-num <?php echo esc_attr( $needs_review > 0 ? 'ramph-dash-total-warn' : 'ramph-dash-total-muted' ); ?>">
                                                <?php echo esc_html( $needs_review ); ?>
                                            </span>
                                            <span class="ramph-dash-total-label">Needs Review</span>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Card: String Types -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/string.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>String Types</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <?php if ( empty( $type_stats ) ) : ?>
                                    <p class="ramph-dash-muted">No strings registered yet.</p>
                                <?php else :
                                    $type_labels = array(
                                        'ui_string'    => 'UI Strings',
                                        'post_content' => 'Post Content',
                                        'post_title'   => 'Post Titles',
                                        'acf_field'    => 'ACF Fields',
                                        'menu_label'   => 'Menu Items',
                                        'taxonomy_term' => 'Categories, Tags & Attributes',
                                        'woo_product'  => 'WooCommerce',
                                        'widget'       => 'Widgets',
                                    );
                                    foreach ( $type_stats as $type => $count ) :
                                        $label = $type_labels[ $type ] ?? ucwords( str_replace( '_', ' ', $type ) );
                                ?>
                                    <div class="ramph-dash-stat-row">
                                        <span class="ramph-dash-stat-label"><?php echo esc_html( $label ); ?></span>
                                        <span class="ramph-dash-stat-value"><?php echo esc_html( $count ); ?></span>
                                    </div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>

                        <!-- Card: Translation Status -->
                        <div class="ramph-dash-card <?php echo esc_attr( $untranslated > 0 ? 'ramph-dash-card-alert' : '' ); ?>">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/translate.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Translation Status</h3>
                                <?php if ( $untranslated > 0 ) : ?>
                                    <span class="ramph-badge ramph-badge-alert" style="margin-left:auto"><?php echo esc_html( $untranslated ); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="ramph-dash-card-body">
                                <?php if ( $untranslated > 0 ) : ?>
                                    <div class="ramph-dash-stat-row">
                                        <span class="ramph-dash-stat-label">Untranslated</span>
                                        <span class="ramph-dash-stat-value">
                                            <span class="ramph-badge ramph-badge-alert"><?php echo esc_html( $untranslated ); ?> strings</span>
                                        </span>
                                    </div>
                                    <div class="ramph-dash-card-action">
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-translations' ) ); ?>" class="ramph-btn ramph-btn-primary ramph-btn-full">
                                            Start Translating
                                        </a>
                                    </div>
                                <?php else : ?>
                                    <div class="ramph-dash-stat-row">
                                        <span class="ramph-dash-stat-label">Status</span>
                                        <span class="ramph-dash-stat-value ramph-dash-stat-ok">&#10003; All strings translated</span>
                                    </div>
                                <?php endif; ?>
                                <?php if ( $needs_review > 0 ) : ?>
                                    <div class="ramph-dash-stat-row">
                                        <span class="ramph-dash-stat-label">Needs review</span>
                                        <span class="ramph-dash-stat-value">
                                            <span class="ramph-badge ramph-badge-warn"><?php echo esc_html( $needs_review ); ?> strings</span>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Card: Scanner Status -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/scan_scope.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Scanner Status</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Last Scan</span>
                                    <span class="ramph-dash-stat-value">
                                        <?php echo $last_scan_time ? esc_html( human_time_diff( $last_scan_time ) . ' ago' ) : '<span class="ramph-dash-muted">Never</span>'; ?>
                                    </span>
                                </div>
                                <?php if ( $last_scan_time ) : ?>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Candidates Found</span>
                                    <span class="ramph-dash-stat-value">
                                        <?php echo esc_html( $last_scan_total ); ?> across <?php echo esc_html( $last_scan_files ); ?> file<?php echo esc_html( $last_scan_files === 1 ? '' : 's' ); ?>
                                    </span>
                                </div>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Result</span>
                                    <span class="ramph-dash-stat-value">
                                        <?php if ( $last_scan_action === 'approved' ) : ?>
                                            <span class="ramph-dash-stat-ok">Strings approved</span>
                                        <?php else : ?>
                                            <span class="ramph-dash-muted">No action taken</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Pending Review</span>
                                    <span class="ramph-dash-stat-value">
                                        <?php if ( $scan_pending_count > 0 ) : ?>
                                            <span class="ramph-badge ramph-badge-info"><?php echo esc_html( $scan_pending_count ); ?> candidates</span>
                                        <?php else : ?>
                                            <span class="ramph-dash-muted">None</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="ramph-dash-card-action">
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-scanner' ) ); ?>" class="ramph-btn ramph-btn-secondary ramph-btn-full">
                                        Go to Scanner
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Languages -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/source_lang.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Languages</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <?php if ( empty( $language_stats ) ) : ?>
                                    <p class="ramph-dash-muted">No translation languages configured.</p>
                                <?php else :
                                    foreach ( $language_stats as $stat ) :
                                        $pct = $stat['percent'];
                                        $status_class = $pct >= 100 ? 'ramph-dash-stat-ok' : ( $pct > 0 ? '' : 'ramph-dash-stat-error' );
                                ?>
                                    <div class="ramph-dash-stat-row">
                                        <span class="ramph-dash-stat-label"><?php echo esc_html( $stat['flag'] . ' ' . $stat['name'] ); ?></span>
                                        <span class="ramph-dash-stat-value <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $pct ); ?>%</span>
                                    </div>
                                <?php endforeach; endif; ?>
                                <div class="ramph-dash-card-action">
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-languages' ) ); ?>" class="ramph-btn ramph-btn-secondary ramph-btn-full">
                                        Manage Languages
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Needs Review -->
                        <div class="ramph-dash-card <?php echo esc_attr( $needs_review > 0 ? 'ramph-dash-card-alert' : '' ); ?>">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/alert.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Needs Review</h3>
                                <?php if ( $needs_review > 0 ) : ?>
                                    <span class="ramph-badge ramph-badge-alert" style="margin-left:auto"><?php echo esc_html( $needs_review ); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="ramph-dash-card-body">
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Source text changed</span>
                                    <span class="ramph-dash-stat-value <?php echo esc_attr( $needs_review > 0 ? 'ramph-dash-stat-error' : 'ramph-dash-stat-ok' ); ?>">
                                        <?php echo $needs_review > 0 ? esc_html( $needs_review . ' string(s)' ) : '&#10003; All clear'; ?>
                                    </span>
                                </div>
                                <?php if ( $needs_review > 0 ) : ?>
                                    <div class="ramph-dash-card-action">
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-translations&status=needs_review' ) ); ?>" class="ramph-btn ramph-btn-primary ramph-btn-full">
                                            Review Now
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Card: Orphaned Strings -->
                        <div class="ramph-dash-card <?php echo esc_attr( $orphan_count > 0 ? 'ramph-dash-card-alert' : '' ); ?>">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/seed.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Orphaned Strings</h3>
                                <?php if ( $orphan_count > 0 ) : ?>
                                    <span class="ramph-badge ramph-badge-warn" style="margin-left:auto"><?php echo esc_html( $orphan_count ); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="ramph-dash-card-body">
                                <div class="ramph-dash-stat-row">
                                    <span class="ramph-dash-stat-label">Wrapper removed from code</span>
                                    <span class="ramph-dash-stat-value <?php echo esc_attr( $orphan_count > 0 ? '' : 'ramph-dash-stat-ok' ); ?>">
                                        <?php echo $orphan_count > 0 ? esc_html( $orphan_count . ' found' ) : '&#10003; All clear'; ?>
                                    </span>
                                </div>
                                <div class="ramph-dash-card-action">
                                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-converter' ) ); ?>" class="ramph-btn <?php echo esc_attr( $orphan_count > 0 ? 'ramph-btn-primary' : 'ramph-btn-secondary' ); ?> ramph-btn-full">
                                        <?php echo esc_html( $orphan_count > 0 ? 'Review Orphans' : 'View Converter' ); ?>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Card: Recent Activity -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/history.svg' ); ?>" alt="" class="ramph-dash-card-icon">
                                <h3>Recent Activity</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <?php if ( $last_translation ) : ?>
                                    <div class="ramph-dash-activity">
                                        <div class="ramph-dash-activity-label">Last Translation Saved</div>
                                        <div class="ramph-dash-activity-time"><?php echo esc_html( human_time_diff( strtotime( $last_translation['updated_at'] ) ) ); ?> ago</div>
                                        <div class="ramph-dash-activity-meta">
                                            <code><?php echo esc_html( mb_substr( $last_translation['source_text'], 0, 50 ) . ( mb_strlen( $last_translation['source_text'] ) > 50 ? '…' : '' ) ); ?></code>
                                            <span>Language: <strong><?php echo esc_html( $last_translation['flag'] . ' ' . $last_translation['lang_name'] ); ?></strong></span>
                                        </div>
                                    </div>
                                <?php else : ?>
                                    <p class="ramph-dash-muted">No translations saved yet.</p>
                                <?php endif; ?>
                            </div>
                        </div>


                    </div><!-- .ramph-dash-grid -->
                <?php endif; ?>

            </div><!-- .ramph-main -->

            <div class="ramph-sidebar">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Quick Actions</div>
                    <div class="ramph-sidebar-actions">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-scanner' ) ); ?>" class="ramph-sidebar-btn ramph-sidebar-btn-primary">
                            Scan for Strings
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-translations' ) ); ?>" class="ramph-sidebar-btn">
                            Manage Translations
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-languages' ) ); ?>" class="ramph-sidebar-btn">
                            Manage Languages
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-settings' ) ); ?>" class="ramph-sidebar-btn">
                            Settings
                        </a>
                        <?php if ( ! in_array( ramph_tier(), array( 'pro', 'premium' ), true ) ) : ?>
                        <a href="<?php echo esc_url( RAMPH_PURCHASE_URL ); ?>" target="_blank" class="ramph-sidebar-btn ramph-sidebar-btn-upgrade">
                            Upgrade to PRO
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">About</div>
                    <p class="ramph-sidebar-text">RobArt Metaphrii makes your WordPress site multilingual — scan strings, manage translations, and show a fully customisable language switcher to your visitors, all without touching your theme.</p>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">Built by <a href="https://robart-illustration.eu/plugins-wordpress-development/" target="_blank" class="ramph-sidebar-link">Rob Art &bull; WordPress Development</a></p>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">
                        <a href="#" id="ramph-open-manual" class="ramph-sidebar-link">User Manual</a>
                        &bull;
                        <a href="#" id="ramph-open-licence" class="ramph-sidebar-link">Licence</a>
                    </p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Support</div>
                    <p class="ramph-sidebar-text">
                        <a href="https://robart-illustration.eu/plugins-wordpress-development/" target="_blank" class="ramph-sidebar-link">Documentation &amp; Support</a>
                    </p>
                </div>

                <?php require RAMPH_PATH . 'admin/partials/sidebar-more-plugins.php'; ?>

            </div>

        </div><!-- .ramph-body -->

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div>

    <?php
    // ── Doc modals ────────────────────────────────────────────────────────────
    $ramph_md_to_html = function( $md ) {
        $html = htmlspecialchars( $md, ENT_QUOTES, 'UTF-8' );
        $slug = function( $text ) {
            $s = strtolower( $text );
            $s = preg_replace( '/[^a-z0-9\s-]/', '', $s );
            $s = preg_replace( '/[\s]+/', '-', trim( $s ) );
            return preg_replace( '/-+/', '-', $s );
        };
        $html = preg_replace_callback( '/^#### (.+)$/m', function($m) use ($slug) { $id = $slug(wp_strip_all_tags($m[1])); return "<h4 id=\"{$id}\">{$m[1]}</h4>"; }, $html );
        $html = preg_replace_callback( '/^### (.+)$/m',  function($m) use ($slug) { $id = $slug(wp_strip_all_tags($m[1])); return "<h3 id=\"{$id}\">{$m[1]}</h3>"; }, $html );
        $html = preg_replace_callback( '/^## (.+)$/m',   function($m) use ($slug) { $id = $slug(wp_strip_all_tags($m[1])); return "<h2 id=\"{$id}\">{$m[1]}</h2>"; }, $html );
        $html = preg_replace_callback( '/^# (.+)$/m',    function($m) use ($slug) { $id = $slug(wp_strip_all_tags($m[1])); return "<h1 id=\"{$id}\">{$m[1]}</h1>"; }, $html );
        $html = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html );
        $html = preg_replace( '/\*(.+?)\*/',     '<em>$1</em>',         $html );
        $html = preg_replace( '/`([^`]+)`/',     '<code>$1</code>',     $html );
        $html = preg_replace( '/^&gt; (.+)$/m', '<blockquote>$1</blockquote>', $html );
        $html = preg_replace_callback( '/(\|.+\|\n)+/', function( $m ) {
            $rows = array_filter( explode( "\n", trim( $m[0] ) ) );
            $out  = '<table>'; $head = true;
            foreach ( $rows as $row ) {
                if ( preg_match( '/^\|[-| :]+\|$/', $row ) ) { $head = false; continue; }
                $cells = array_map( 'trim', array_slice( explode( '|', $row ), 1, -1 ) );
                $tag   = $head ? 'th' : 'td';
                $out  .= '<tr><' . $tag . '>' . implode( '</' . $tag . '><' . $tag . '>', $cells ) . '</' . $tag . '></tr>';
                if ( $head ) $head = false;
            }
            return $out . '</table>';
        }, $html );
        $html = preg_replace( '/^\d+\. (.+)$/m', '<li>$1</li>', $html );
        $html = preg_replace( '/^[-*] (.+)$/m',  '<li>$1</li>', $html );
        $html = preg_replace( '/(<li>.*?<\/li>\n?)+/s', '<ul>$0</ul>', $html );
        $html = preg_replace( '/^---+$/m', '<hr>', $html );
        $html = preg_replace_callback( '/\[([^\]]+)\]\(([^)]+)\)/', function( $m ) {
            $target = ( strpos( $m[2], '#' ) === 0 ) ? '' : ' target="_blank" rel="noopener"';
            return '<a href="' . $m[2] . '"' . $target . '>' . $m[1] . '</a>';
        }, $html );
        $html = preg_replace( '/^(?!<)(.+)$/m', '<p>$1</p>', $html );
        $html = preg_replace( '/\n{2,}/', "\n", $html );
        return $html;
    };

    $ramph_manual_file  = RAMPH_PATH . 'docs/manual.md';
    $ramph_readme_file  = RAMPH_PATH . 'README.md';
    $ramph_licence_file = RAMPH_PATH . 'licence.txt';
    $ramph_logo_url     = esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_MENU.svg' ); // square mark for the 18px modal headers
    ?>

    <?php if ( file_exists( $ramph_manual_file ) ) : ?>
    <div class="ramph-modal-backdrop" id="ramph-manual-modal" style="display:none;">
        <div class="ramph-modal">
            <div class="ramph-modal-header">
                <img src="<?php echo esc_url( $ramph_logo_url ); ?>" alt="" style="width:18px;height:18px;flex-shrink:0;">
                <h3>RobArt Metaphrii User Manual</h3>
                <button type="button" class="ramph-modal-close" id="ramph-manual-modal-close">&times;</button>
            </div>
            <div class="ramph-modal-body ramph-guide-body"><?php echo wp_kses_post( $ramph_md_to_html( file_get_contents( $ramph_manual_file ) ) ); ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( file_exists( $ramph_readme_file ) ) : ?>
    <div class="ramph-modal-backdrop" id="ramph-readme-modal" style="display:none;">
        <div class="ramph-modal">
            <div class="ramph-modal-header">
                <img src="<?php echo esc_url( $ramph_logo_url ); ?>" alt="" style="width:18px;height:18px;flex-shrink:0;">
                <h3>RobArt Metaphrii README</h3>
                <button type="button" class="ramph-modal-close" id="ramph-readme-modal-close">&times;</button>
            </div>
            <div class="ramph-modal-body ramph-guide-body"><?php echo wp_kses_post( $ramph_md_to_html( file_get_contents( $ramph_readme_file ) ) ); ?></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ( file_exists( $ramph_licence_file ) ) : ?>
    <div class="ramph-modal-backdrop" id="ramph-licence-modal" style="display:none;">
        <div class="ramph-modal">
            <div class="ramph-modal-header">
                <img src="<?php echo esc_url( $ramph_logo_url ); ?>" alt="" style="width:18px;height:18px;flex-shrink:0;">
                <h3>RobArt Metaphrii Licence</h3>
                <button type="button" class="ramph-modal-close" id="ramph-licence-modal-close">&times;</button>
            </div>
            <div class="ramph-modal-body ramph-guide-body"><pre style="white-space:pre-wrap;word-wrap:break-word;font-family:inherit;font-size:12px;margin:0;line-height:1.7;"><?php echo esc_html( file_get_contents( $ramph_licence_file ) ); ?></pre></div>
        </div>
    </div>
    <?php endif; ?>

    <?php // Modal script: assets/js/admin/dashboard.js (enqueued in admin/menu.php). ?>

    <?php
}
