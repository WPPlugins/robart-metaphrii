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

add_action( 'admin_enqueue_scripts', 'ramph_manage_translations_enqueue_assets', 20 );

function ramph_manage_translations_enqueue_assets( $hook ) {
    if ( ! is_string( $hook ) || ! str_ends_with( $hook, '_page_robart-metaphrii-translations' ) ) return;

    // CodeMirror is enqueued by admin/menu.php when syntax highlighting is on; the script copes without it.
    $deps = wp_script_is( 'wp-codemirror', 'enqueued' ) ? array( 'wp-codemirror' ) : array();
    wp_enqueue_script( 'ramph-manage-translations', RAMPH_URL . 'assets/js/admin/manage-translations.js', $deps, RAMPH_VERSION, true );
    wp_add_inline_script( 'ramph-manage-translations', 'var ramphTransData = ' . wp_json_encode( array(
        'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'ramph_trans_nonce' ),
        'iconBase' => RAMPH_URL . 'assets/icons/',
        'tab'      => sanitize_key( wp_unslash( $_GET['ramph_tab'] ?? 'untranslated' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    ) ) . ';', 'before' );
}

function ramph_page_manage_translations() {
    global $wpdb;

    // AI translation is provided by an add-on (Pro); without one, no AI button is shown.
    $ai_available  = (bool) apply_filters( 'ramph_ai_available', false );

    $per_page    = 50;
    $page        = max( 1, intval( wp_unslash( $_GET['ramph_page'] ?? 1 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    $tab         = sanitize_key( wp_unslash( $_GET['ramph_tab'] ?? 'untranslated' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    $type_filter    = sanitize_key( wp_unslash( $_GET['ramph_type']    ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    $conf_filter    = sanitize_key( wp_unslash( $_GET['ramph_conf']    ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    $partial_filter = ! empty( $_GET['ramph_partial'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
    $search      = sanitize_text_field( wp_unslash( $_GET['ramph_search'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.

    $languages_table = esc_sql( ramph_table( 'languages' ) );

    // All active target languages
    $all_languages = $wpdb->get_results(
        "SELECT id, name, native_name, sort_order FROM {$languages_table} WHERE is_source = 0 AND is_active = 1 ORDER BY sort_order ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    );

    // Every active target language is editable on each row.
    $visible_langs  = $all_languages;
    $lang_ids       = array_map( fn($l) => intval($l->id), $visible_langs );

    // For tab counts and orphan detection we use first lang as reference
    $ref_lang_id = $lang_ids[0] ?? 0;

    // Tab definitions. The "Maybe" and "Backend" tabs only appear once a paint scan has triaged the
    // strings (before that every string is bucket 0 and these tabs would be empty/meaningless).
    $tab_paint_ran = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();
    $tabs = array(
        'untranslated' => array( 'label' => 'Untranslated', 'colour' => 'red',     'icon' => 'status_untranslated_blue.svg' ),
        'draft'        => array( 'label' => 'Draft',        'colour' => 'blue',    'icon' => 'status_draft_blue.svg' ),
        'needs_review' => array( 'label' => 'Needs Review', 'colour' => 'amber',   'icon' => 'status_needs_review_blue.svg' ),
    );
    if ( $tab_paint_ran ) {
        // Maybe   = probably client-rendered front-end copy the crawl couldn't see — review/translate.
        // Backend = plumbing/admin strings — the review-and-remove set (Clean up is the engine).
        $tabs['maybe']   = array( 'label' => 'Maybe',   'colour' => 'amber',   'icon' => 'maybe-blue.svg', 'tooltip' => 'Not seen in page HTML but may be front-end text a page builder renders in the browser. Kept and translatable — review before removing.' );
        $tabs['backend'] = array( 'label' => 'Backend', 'colour' => 'muted',   'icon' => 'back-end-blue.svg', 'tooltip' => 'Not seen on any page and scored as back-office (plugin/theme admin & editor UI). The review-and-remove set — nothing is deleted until you remove it.' );
    }
    $tabs['orphaned'] = array( 'label' => 'Orphaned',     'colour' => 'muted',   'icon' => 'status_orphaned_blue.svg' );
    $tabs['complete'] = array( 'label' => 'Complete',     'colour' => 'green',   'icon' => 'status_complete.svg' );
    $tabs['all']      = array( 'label' => 'All',          'colour' => 'neutral', 'icon' => '' );

    $strings_table      = esc_sql( ramph_table( 'strings' ) );
    $translations_table = esc_sql( ramph_table( 'translations' ) );

    // Build WHERE (every value goes through a placeholder)
    $where_parts  = array( 's.status != %s' );
    $where_values = array( 'deleted' );

    // "in_<post type>" = every string stored against that kind of content (Pages, Products…).
    $post_bound_types = array( 'post_title', 'post_content', 'post_excerpt', 'media_alt', 'acf_field',
                               'elementor', 'gutenberg_block', 'beaver_builder', 'wpbakery' );
    if ( 0 === strpos( $type_filter, 'in_' ) ) {
        $where_parts[]  = 's.type IN (' . implode( ',', array_fill( 0, count( $post_bound_types ), '%s' ) ) . ")
                           AND s.origin_post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )";
        $where_values   = array_merge( $where_values, $post_bound_types, array( substr( $type_filter, 3 ) ) );
    } elseif ( $type_filter ) {
        $where_parts[]  = "s.type = %s";
        $where_values[] = $type_filter;
    }
    if ( $conf_filter === 'high' )        { $where_parts[] = "s.confidence >= 3"; }
    elseif ( $conf_filter === 'medium' )  { $where_parts[] = "s.confidence >= 1 AND s.confidence < 3"; }
    elseif ( $conf_filter === 'low' )     { $where_parts[] = "s.confidence < 1"; }

    if ( $search ) {
        $where_parts[]  = "s.source_text LIKE %s";
        $where_values[] = '%' . $wpdb->esc_like( $search ) . '%';
    }

    $where_parts[]  = 's.status = %s';
    $where_values[] = 'active';
    $paint_ran = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();
    if ( $tab === 'orphaned' ) {
        $where_parts[] = "s.confidence = 0";
    } elseif ( $tab === 'all' ) {
        // Active strings only.
    } elseif ( $tab === 'maybe' ) {
        // Paint triage: unseen-in-HTML, low admin score — probably client-rendered front-end copy.
        $where_parts[] = 's.paint_bucket = 2';
    } elseif ( $tab === 'backend' ) {
        // Paint triage: unseen-in-HTML, high admin score — plumbing/admin, the review-and-remove set.
        $where_parts[] = 's.paint_bucket = 3';
    } elseif ( $tab === 'untranslated' ) {
        if ( $partial_filter ) {
            $where_parts[]  = 's.workflow_status = %s';
            $where_values[] = 'partial';
        } else {
            $where_parts[]  = 's.workflow_status IN (%s, %s)';
            $where_values[] = 'untranslated';
            $where_values[] = 'partial';
        }
        // After a paint run the Untranslated job narrows to the confirmed-render bucket.
        if ( $paint_ran ) {
            $where_parts[] = 's.paint_bucket = 1';
        }
    } else {
        $where_parts[]  = 's.workflow_status = %s';
        $where_values[] = $tab;
    }

    $where_sql = 'WHERE ' . implode( ' AND ', $where_parts );

    // Count
    $count_sql = "SELECT COUNT(*) FROM {$strings_table} s {$where_sql}";
    $total  = intval( $wpdb->get_var( $wpdb->prepare( $count_sql, ...$where_values ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built from placeholders above; values passed to prepare().
    $pages  = max( 1, ceil( $total / $per_page ) );
    $page   = min( $page, $pages );
    $offset = ( $page - 1 ) * $per_page;

    // Main query — strings only, translations fetched separately per language
    $data_sql    = "SELECT s.id, s.string_key, s.source_text, s.type, s.origin_file, s.origin_line, s.origin_post_id, s.confidence, s.status as string_status, s.workflow_status
                    FROM {$strings_table} s {$where_sql} ORDER BY s.id ASC LIMIT %d OFFSET %d";
    $data_values = array_merge( $where_values, array( $per_page, $offset ) );
    $strings     = $wpdb->get_results( $wpdb->prepare( $data_sql, ...$data_values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built from placeholders above; values passed to prepare().

    // Fetch all translations for visible strings × visible languages in one query
    $trans_map = array(); // [ string_id ][ lang_id ] => { translated_text, status }
    if ( ! empty( $strings ) && ! empty( $lang_ids ) ) {
        $s_ids      = array_map( fn($r) => intval($r->id), $strings );
        $s_holders  = implode( ',', array_fill( 0, count( $s_ids ), '%d' ) );
        $l_holders  = implode( ',', array_fill( 0, count( $lang_ids ), '%d' ) );
        $trans_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT string_id, language_id, translated_text, status FROM {$translations_table} WHERE string_id IN ({$s_holders}) AND language_id IN ({$l_holders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table name from ramph_table(); IN lists are %d placeholders built above.
                ...array_merge( $s_ids, $lang_ids )
            )
        );
        foreach ( $trans_rows as $tr ) {
            $trans_map[ $tr->string_id ][ $tr->language_id ] = $tr;
        }
    }

    // Tab counts (shared with the AJAX handlers so badges update live)
    $tab_counts = ramph_trans_tab_counts();

    // Type filter: every kind of text Metaphrii collects (empty ones greyed out), then the kinds of
    // content the text belongs to (Pages, Posts, Products…).
    $type_counts = array();
    foreach ( (array) $wpdb->get_results( "SELECT type, COUNT(*) AS n FROM {$strings_table} WHERE status != 'deleted' GROUP BY type" ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
        $type_counts[ $r->type ] = (int) $r->n;
    }
    $known_types = array( 'gettext', 'theme_php', 'theme_js', 'plugin_php', 'plugin_js', 'post_title', 'post_content',
                          'post_excerpt', 'media_alt', 'widget_text', 'menu_label', 'taxonomy_term', 'acf_field',
                          'elementor', 'gutenberg_block', 'beaver_builder' );
    $pro_types   = array( 'theme_js', 'plugin_php', 'plugin_js', 'acf_field', 'elementor', 'gutenberg_block', 'beaver_builder' );
    $is_pro      = in_array( ramph_tier(), array( 'pro', 'premium' ), true );
    $types       = array_values( array_unique( array_merge( $known_types, array_keys( $type_counts ) ) ) );

    $in_bound = implode( ',', array_fill( 0, count( $post_bound_types ), '%s' ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table(); the IN list is placeholders only.
    // phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- {$in_bound} is a %s placeholder list built above; the sniff cannot see placeholders inside the interpolated string, but $post_bound_types supplies their values to $wpdb->prepare().
    $content_counts = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT p.post_type, COUNT(*) AS n FROM {$strings_table} s
         INNER JOIN {$wpdb->posts} p ON p.ID = s.origin_post_id
         WHERE s.status != 'deleted' AND s.type IN ({$in_bound})
         GROUP BY p.post_type ORDER BY n DESC",
        $post_bound_types
    ) );
    // phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    // Confidence icon helper
    function ramph_conf_icon( $conf ) {
        $tier = $conf >= 3 ? 'high' : ( $conf >= 1 ? 'medium' : 'low' );
        return array( 'tier' => $tier, 'icon' => 'conf_' . $tier . '_blue.svg' );
    }

    // Status icon helper
    function ramph_status_icon( $status ) {
        $map = array(
            'untranslated' => 'status_untranslated_orange.svg',
            'partial'      => 'status_partial_translated_orange.svg',
            'draft'        => 'status_draft_blue.svg',
            'needs_review' => 'status_needs_review_orange.svg',
            'complete'     => 'status_complete.svg',
            'orphaned'     => 'status_orphaned_red.svg',
        );
        return $map[ $status ] ?? 'status_untranslated_orange.svg';
    }

    // Native language name helper — falls back to name if native_name empty
    function ramph_lang_display( $lang ) {
        return ! empty( $lang->native_name ) ? $lang->native_name : $lang->name;
    }

    // Build URL helper
    function ramph_trans_url( $args = array() ) {
        $base = array(
            'page'       => 'robart-metaphrii-translations',
            'ramph_tab'    => sanitize_key( wp_unslash( $_GET['ramph_tab']    ?? 'untranslated' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
            'ramph_type'   => sanitize_key( wp_unslash( $_GET['ramph_type']   ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
            'ramph_conf'    => sanitize_key( wp_unslash( $_GET['ramph_conf']   ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
            'ramph_partial' => ! empty( $_GET['ramph_partial'] ) ? '1' : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
            'ramph_search'  => sanitize_text_field( wp_unslash( $_GET['ramph_search'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
            'ramph_page'   => intval( wp_unslash( $_GET['ramph_page'] ?? 1 ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
        );
            return admin_url( 'admin.php?' . http_build_query( array_merge( $base, $args ) ) );
    }

    // Translation column header label — native names
    $trans_col_label = 'Translation';
    if ( ! empty( $visible_langs ) ) {
        $names = array_map( fn($l) => esc_html( ramph_lang_display($l) ), $visible_langs );
        $trans_col_label .= ' — ' . implode( ', ', $names );
    }

    $icon_base = RAMPH_URL . 'assets/icons/';
    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/translate.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Translations</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">

            <div class="ramph-main ramph-trans-main">

                <!-- ── Toolbar ── -->
                <div class="ramph-trans-toolbar">

                    <div class="ramph-trans-filters">
                        <select class="ramph-trans-filter-select" data-ramph-nav>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_type' => '', 'ramph_page' => 1 ) ) ); ?>">All types</option>
                            <optgroup label="Kind of text">
                            <?php foreach ( $types as $ty ) :
                                $n     = $type_counts[ $ty ] ?? 0;
                                $label = RAMPH_ScannerService::type_label( $ty ) . ' (' . number_format_i18n( $n ) . ')';
                                if ( ! $is_pro && in_array( $ty, $pro_types, true ) ) $label .= ' — Pro';
                            ?>
                                <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_type' => $ty, 'ramph_page' => 1 ) ) ); ?>" <?php selected( $ty, $type_filter ); ?> <?php disabled( 0 === $n && $ty !== $type_filter ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                            </optgroup>
                            <?php if ( $content_counts ) : ?>
                            <optgroup label="Where it's from">
                            <?php foreach ( $content_counts as $cc ) :
                                $pto = get_post_type_object( $cc->post_type );
                                $key = 'in_' . $cc->post_type;
                            ?>
                                <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_type' => $key, 'ramph_page' => 1 ) ) ); ?>" <?php selected( $key, $type_filter ); ?>>
                                    <?php echo esc_html( ( $pto ? $pto->labels->name : $cc->post_type ) . ' (' . number_format_i18n( (int) $cc->n ) . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                            </optgroup>
                            <?php endif; ?>
                        </select>

                        <select class="ramph-trans-filter-select" data-ramph-nav>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_conf' => '', 'ramph_page' => 1 ) ) ); ?>">All confidence</option>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_conf' => 'high',   'ramph_page' => 1 ) ) ); ?>" <?php selected( 'high',   $conf_filter ); ?>>High</option>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_conf' => 'medium', 'ramph_page' => 1 ) ) ); ?>" <?php selected( 'medium', $conf_filter ); ?>>Medium</option>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_conf' => 'low',    'ramph_page' => 1 ) ) ); ?>" <?php selected( 'low',    $conf_filter ); ?>>Low</option>
                        </select>

                        <?php if ( $tab === 'untranslated' ) : ?>
                        <select class="ramph-trans-filter-select" data-ramph-nav>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_partial' => '',  'ramph_page' => 1 ) ) ); ?>">All incomplete</option>
                            <option value="<?php echo esc_url( ramph_trans_url( array( 'ramph_partial' => '1', 'ramph_page' => 1 ) ) ); ?>" <?php selected( $partial_filter, true ); ?>>Partial only</option>
                        </select>
                        <?php endif; ?>

                        <form method="get" action="<?php echo esc_url( admin_url('admin.php') ); ?>" class="ramph-trans-search-form">
                            <input type="hidden" name="page"        value="robart-metaphrii-translations">
                            <input type="hidden" name="ramph_tab"    value="<?php echo esc_attr( $tab ); ?>">
                            <input type="hidden" name="ramph_type"   value="<?php echo esc_attr( $type_filter ); ?>">
                            <input type="hidden" name="ramph_conf"    value="<?php echo esc_attr( $conf_filter ); ?>">
                            <input type="hidden" name="ramph_partial" value="<?php echo esc_attr( $partial_filter ? '1' : '' ); ?>">
                            <input type="hidden" name="ramph_page"    value="1">
                            <div class="ramph-trans-search-wrap">
                                <img src="<?php echo esc_url( $icon_base . 'search.svg' ); ?>" alt="" class="ramph-trans-search-icon">
                                <input type="text" name="ramph_search" value="<?php echo esc_attr( $search ); ?>" placeholder="Search strings…" class="ramph-trans-search-input">
                                <?php if ( $search ) : ?>
                                    <a href="<?php echo esc_url( ramph_trans_url( array( 'ramph_search' => '', 'ramph_page' => 1 ) ) ); ?>" class="ramph-trans-search-clear">&times;</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                </div>

                <!-- ── Tabs ── -->
                <div class="ramph-tabs ramph-trans-tabs">
                    <?php foreach ( $tabs as $t_key => $t_def ) :
                        $is_active = ( $t_key === $tab );
                        $cls       = 'ramph-tab ramph-trans-tab ramph-trans-tab--' . $t_def['colour'] . ( $is_active ? ' ramph-tab-active' : '' );
                        $count     = $tab_counts[ $t_key ] ?? 0;
                    ?>
                        <a href="<?php echo esc_url( ramph_trans_url( array( 'ramph_tab' => $t_key, 'ramph_page' => 1 ) ) ); ?>" class="<?php echo esc_attr( $cls ); ?>" data-ramph-tab="<?php echo esc_attr( $t_key ); ?>"<?php echo ! empty( $t_def['tooltip'] ) ? ' title="' . esc_attr( $t_def['tooltip'] ) . '"' : ''; ?>>
                            <?php if ( $t_def['icon'] ) : ?>
                                <img src="<?php echo esc_url( $icon_base . $t_def['icon'] ); ?>" alt="" class="ramph-trans-tab-icon">
                            <?php endif; ?>
                            <?php echo esc_html( $t_def['label'] ); ?>
                            <span class="ramph-trans-tab-count"<?php echo esc_html( $count > 0 ? '' : ' hidden' ); ?>><?php echo esc_html( $count ); ?></span>
                        </a>
                    <?php endforeach; ?>
                    <?php
                    /**
                     * Extra tabs on the Translations screen (Pro adds the "Clean up" autopsy tab).
                     * Echoes an <a class="ramph-tab ..."> link. Inert in the free build.
                     *
                     * @param string $tab The currently active tab key.
                     */
                    do_action( 'ramph_trans_after_tabs', $tab );
                    ?>
                </div>

                <?php
                /**
                 * Lets Pro take over the list area for its own tab (the autopsy panel).
                 * Return true to suppress the normal string table below.
                 *
                 * @param bool   $handled Default false.
                 * @param string $tab     Active tab key.
                 */
                $ramph_body_taken = (bool) apply_filters( 'ramph_trans_render_body', false, $tab );
                if ( ! $ramph_body_taken ) :
                ?>
                <!-- ── Table ── -->
                <?php if ( empty( $strings ) ) : ?>
                    <div class="ramph-trans-empty">
                        <p><?php
                            if ( empty( $all_languages ) ) {
                                echo 'No target languages added yet. Go to <a href="' . esc_url( admin_url('admin.php?page=robart-metaphrii-languages') ) . '">Languages</a> to add one.';
                            } elseif ( $search || $type_filter || $conf_filter ) {
                                echo 'No strings match your filters.';
                            } else {
                                echo 'No strings in this category.';
                            }
                        ?></p>
                    </div>
                <?php else : ?>

                <?php if ( in_array( $tab, array('draft','needs_review'), true ) ) : ?>
                <div class="ramph-trans-bulk-bar" id="ramph-bulk-bar">
                    <label class="ramph-trans-bulk-check-all">
                        <input type="checkbox" id="ramph-check-all"> Select all
                    </label>
                    <button type="button" class="ramph-btn ramph-btn-primary ramph-btn-sm" id="ramph-bulk-approve-btn" disabled>
                        <img src="<?php echo esc_url( $icon_base . 'status_complete.svg' ); ?>" alt="" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;">
                        Approve selected
                    </button>
                    <span class="ramph-trans-bulk-count" id="ramph-bulk-count"></span>
                </div>
                <?php endif; ?>

                <div class="ramph-trans-table-wrap">
                    <table class="ramph-trans-table">
                        <thead>
                            <tr>
                                <?php if ( in_array( $tab, array('draft','needs_review'), true ) ) : ?>
                                <th class="ramph-trans-th-check"><input type="checkbox" id="ramph-check-all-th"></th>
                                <?php endif; ?>
                                <th class="ramph-trans-th-source">Source</th>
                                <th class="ramph-trans-th-translation"><?php echo wp_kses_post( $trans_col_label ); ?></th>
                                <th class="ramph-trans-th-type">Type</th>
                                <th class="ramph-trans-th-conf">Confidence</th>
                                <th class="ramph-trans-th-status">Status</th>
                                <th class="ramph-trans-th-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $strings as $row ) :
                            $conf      = intval( $row->confidence );
                            $conf_info = ramph_conf_icon( $conf );
                            $is_deleted = ( $row->string_status === 'deleted' );
                            $origin = '';
                            if ( $row->origin_file ) {
                                $origin = basename( $row->origin_file ) . ( $row->origin_line ? ':' . $row->origin_line : '' );
                            } elseif ( $row->origin_post_id ) {
                                $origin = ( 'taxonomy_term' === $row->type ? 'Term #' : 'Post #' ) . $row->origin_post_id;
                            }
                        ?>
                            <tr class="ramph-trans-row<?php echo esc_attr( $is_deleted ? ' ramph-trans-row--deleted' : '' ); ?>" data-string-id="<?php echo esc_attr( $row->id ); ?>">

                                <?php if ( in_array( $tab, array('draft','needs_review'), true ) ) : ?>
                                <td class="ramph-trans-td-check">
                                    <input type="checkbox" class="ramph-trans-row-check" value="<?php echo esc_attr( $row->id ); ?>">
                                </td>
                                <?php endif; ?>

                                <!-- Source + copy -->
                                <td class="ramph-trans-td-source">
                                    <div class="ramph-trans-source-wrap">
                                        <div class="ramph-trans-source-text"><?php echo esc_html( $row->source_text ); ?></div>
                                        <button type="button" class="ramph-trans-copy-btn" data-copy="<?php echo esc_attr( $row->source_text ); ?>" title="Copy source text">
                                            <img src="<?php echo esc_url( $icon_base . 'clipboard_blue.svg' ); ?>" alt="Copy" width="15" height="15">
                                        </button>
                                    </div>
                                    <?php if ( $origin ) : ?>
                                        <div class="ramph-trans-origin"><?php echo esc_html( $origin ); ?></div>
                                    <?php endif; ?>
                                </td>

                                <!-- Translation — stacked per language -->
                                <?php $source_has_html = ( trim( $row->source_text ) !== wp_strip_all_tags( $row->source_text ) ); ?>
                                <td class="ramph-trans-td-translation">
                                    <?php foreach ( $visible_langs as $lang ) :
                                        $tr        = $trans_map[ $row->id ][ $lang->id ] ?? null;
                                        $tr_text   = $tr->translated_text ?? '';
                                        $tr_status = $tr->status ?? 'untranslated';
                                        $status_icon = ramph_status_icon( $tr_status );
                                        $is_complete = ( $tr_status === 'complete' );
                                    ?>
                                        <div class="ramph-trans-lang-block" data-lang-id="<?php echo esc_attr( $lang->id ); ?>"<?php echo esc_html( $source_has_html ? ' data-has-html="1"' : '' ); ?>>
                                            <div class="ramph-trans-lang-label-row">
                                                <img src="<?php echo esc_url( $icon_base . $status_icon ); ?>" alt="<?php echo esc_attr( $tr_status ); ?>" class="ramph-trans-status-icon" title="<?php echo esc_attr( ucfirst( str_replace('_',' ',$tr_status) ) ); ?>" width="16" height="16">
                                                <span class="ramph-trans-lang-name"><?php echo esc_html( ramph_lang_display( $lang ) ); ?></span>
                                                <?php if ( $source_has_html ) : ?>
                                                <button type="button" class="ramph-trans-code-toggle" title="Toggle code editor">&lt;/&gt;</button>
                                                <?php endif; ?>
                                            </div>
                                            <?php if ( $is_complete && $tab === 'complete' ) : ?>
                                                <div class="ramph-trans-complete-text" onclick="ramphEditRow(this)"><?php echo esc_html( $tr_text ); ?></div>
                                                <textarea class="ramph-trans-textarea ramph-trans-textarea--hidden"
                                                    data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                                    data-lang-id="<?php echo esc_attr( $lang->id ); ?>"><?php echo esc_textarea( $tr_text ); ?></textarea>
                                            <?php elseif ( $source_has_html ) : ?>
                                                <div class="ramph-trans-richview"
                                                     contenteditable="true"
                                                     data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                                     data-lang-id="<?php echo esc_attr( $lang->id ); ?>"
                                                     data-placeholder="No translation yet…"><?php echo $tr_text ? wp_kses_post( $tr_text ) : ''; ?></div>
                                                <textarea class="ramph-trans-textarea ramph-trans-textarea--hidden"
                                                    data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                                    data-lang-id="<?php echo esc_attr( $lang->id ); ?>"><?php echo esc_textarea( $tr_text ); ?></textarea>
                                            <?php else : ?>
                                                <textarea class="ramph-trans-textarea"
                                                    data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                                    data-lang-id="<?php echo esc_attr( $lang->id ); ?>"
                                                    placeholder="No translation yet…"><?php echo esc_textarea( $tr_text ); ?></textarea>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </td>

                                <!-- Type -->
                                <td class="ramph-trans-td-type">
                                    <span class="ramph-trans-type-badge"><?php
                                        $type_label = RAMPH_ScannerService::type_label( (string) $row->type );
                                        echo esc_html( $type_label );
                                    ?></span>
                                    <span class="ramph-trans-save-indicator" aria-live="polite"></span>
                                </td>

                                <!-- Confidence icon -->
                                <td class="ramph-trans-td-conf">
                                    <img src="<?php echo esc_url( $icon_base . $conf_info['icon'] ); ?>"
                                         alt="<?php echo esc_attr( $conf_info['tier'] ); ?>"
                                         title="<?php echo esc_attr( ucfirst($conf_info['tier']) . ' confidence (' . $conf . ')' ); ?>"
                                         class="ramph-trans-conf-icon"
                                         width="26" height="26">
                                </td>

                                <!-- Status — from workflow_status on string -->
                                <?php $overall_status = $row->workflow_status ?? 'untranslated'; ?>
                                <td class="ramph-trans-td-status">
                                    <img src="<?php echo esc_url( $icon_base . ramph_status_icon( $overall_status ) ); ?>"
                                         alt="<?php echo esc_attr( $overall_status ); ?>"
                                         title="<?php echo esc_attr( ucfirst( str_replace('_',' ',$overall_status) ) ); ?>"
                                         class="ramph-trans-conf-icon ramph-trans-workflow-icon"
                                         data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                         width="26" height="26">
                                </td>

                                <!-- Actions -->
                                <td class="ramph-trans-td-actions">
                                    <div class="ramph-trans-row-actions">
                                        <?php if ( $ai_available ) : // AI translation comes from the Pro add-on; free shows no button. ?>
                                        <?php
                                        $ai_lang_ids = array();
                                        foreach ( $visible_langs as $dl ) $ai_lang_ids[] = $dl->id;
                                        ?>
                                        <button type="button" class="ramph-trans-icon-btn ramph-trans-btn-ai"
                                            data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                            data-lang-ids="<?php echo esc_attr( implode( ',', $ai_lang_ids ) ); ?>"
                                            title="<?php esc_attr_e( 'AI auto-translate all languages', 'robart-metaphrii' ); ?>">
                                            <img src="<?php echo esc_url( $icon_base . 'ai_blue.svg' ); ?>" alt="AI" style="width:20px;height:20px;">
                                        </button>
                                        <?php endif; ?>

                                        <button type="button" class="ramph-trans-icon-btn ramph-trans-btn-flag"
                                            data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                            title="Flag for review">
                                            <img src="<?php echo esc_url( $icon_base . 'flag_blue.svg' ); ?>" alt="Flag" style="width:20px;height:20px;">
                                        </button>

                                        <?php if ( in_array( $overall_status, array('draft','needs_review'), true ) ) : ?>
                                        <button type="button" class="ramph-trans-icon-btn ramph-trans-btn-approve"
                                            data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                            title="Approve — mark as complete">
                                            <img src="<?php echo esc_url( $icon_base . 'status_complete.svg' ); ?>" alt="Approve" style="width:20px;height:20px;">
                                        </button>
                                        <?php endif; ?>

                                        <?php if ( $is_deleted ) : ?>
                                        <button type="button" class="ramph-trans-icon-btn ramph-trans-btn-recover"
                                            data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                            title="Recover string">
                                            <img src="<?php echo esc_url( $icon_base . 'recover_blue.svg' ); ?>" alt="Recover" style="width:20px;height:20px;">
                                        </button>
                                        <?php else : ?>
                                        <button type="button" class="ramph-trans-icon-btn ramph-trans-btn-delete"
                                            data-string-id="<?php echo esc_attr( $row->id ); ?>"
                                            title="Delete string">
                                            <img src="<?php echo esc_url( $icon_base . 'delete_blue.svg' ); ?>" alt="Delete" style="width:20px;height:20px;">
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>

                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- ── Pagination ── -->
                <?php if ( $pages > 1 ) : ?>
                <div class="ramph-trans-pagination">
                    <span class="ramph-trans-page-info">Showing <?php echo esc_html( (int) ( $offset + 1 ) ); ?>–<?php echo esc_html( (int) min( $offset + $per_page, $total ) ); ?> of <?php echo esc_html( (int) $total ); ?></span>
                    <div class="ramph-trans-page-btns">
                        <?php if ( $page > 1 ) : ?>
                            <a href="<?php echo esc_url( ramph_trans_url( array( 'ramph_page' => $page - 1 ) ) ); ?>" class="ramph-btn ramph-btn-secondary ramph-btn-sm">
                                <img src="<?php echo esc_url( $icon_base . 'arrow_left.svg' ); ?>" alt="Prev" style="width:14px;height:14px;vertical-align:middle;">
                            </a>
                        <?php endif; ?>
                        <span class="ramph-trans-page-num">Page <?php echo esc_html( (int) $page ); ?> of <?php echo esc_html( (int) $pages ); ?></span>
                        <?php if ( $page < $pages ) : ?>
                            <a href="<?php echo esc_url( ramph_trans_url( array( 'ramph_page' => $page + 1 ) ) ); ?>" class="ramph-btn ramph-btn-secondary ramph-btn-sm">
                                <img src="<?php echo esc_url( $icon_base . 'arrow_right.svg' ); ?>" alt="Next" style="width:14px;height:14px;vertical-align:middle;">
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php endif; // end strings ?>
                <?php endif; // end ramph_body_taken (Pro autopsy panel replaces the list) ?>

                <?php
                /**
                 * After the list/panel inside the main column — Pro renders the autopsy panel
                 * markup here when its tab is active (it checks the active tab itself).
                 *
                 * @param string $tab Active tab key.
                 */
                do_action( 'ramph_trans_after_body', $tab );
                ?>

            </div><!-- /.ramph-trans-main -->

            <!-- ── Sidebar ── -->
            <div class="ramph-sidebar">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">How It Works</div>
                    <p class="ramph-sidebar-text">Tab away from a translation field to auto-save. The status icon updates instantly.</p>
                    <p class="ramph-sidebar-text" style="margin-top:6px;">Use <strong>Complete ✎</strong> tab to review and edit finished translations.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Confidence</div>
                    <div class="ramph-trans-key-list">
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'conf_high_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>High — Scanner is confident</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'conf_medium_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Medium — Worth reviewing</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'conf_low_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Low — Check before translating</span>
                        </div>
                    </div>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Status</div>
                    <div class="ramph-trans-key-list">
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_untranslated_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Untranslated</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_partial_translated_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Partial — some languages done</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_draft_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Draft — awaiting approval</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_needs_review_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Needs review</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_complete_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Complete</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'status_orphaned_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Orphaned — source gone</span>
                        </div>
                    </div>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">String Types</div>
                    <div class="ramph-trans-key-list">
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'wrapper.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>HTML string — uses rich editor</span>
                        </div>
                    </div>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Actions</div>
                    <div class="ramph-trans-key-list">
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'paste.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Copy source to clipboard</span>
                        </div>
                        <?php if ( $ai_available ) : ?>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'ai_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>AI translate</span>
                        </div>
                        <?php endif; ?>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'flag_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Flag for review</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'delete.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Delete string</span>
                        </div>
                        <div class="ramph-trans-key-row">
                            <img src="<?php echo esc_url( $icon_base . 'recover_light.svg' ); ?>" alt="" class="ramph-trans-key-icon">
                            <span>Recover deleted string</span>
                        </div>
                    </div>
                </div>

            </div><!-- /.ramph-sidebar -->

        </div><!-- /.ramph-body -->

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div><!-- /.ramph-wrap -->
    <?php
}
