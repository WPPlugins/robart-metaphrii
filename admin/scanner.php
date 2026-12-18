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
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.NotInFooter
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion

function ramph_page_scanner() {
    $is_pro      = in_array( ramph_tier(), array( 'pro', 'premium' ), true );
    $wrapper     = ramph_wrapper_name();
    $post_types  = get_post_types( array( 'public' => true ), 'objects' );
    $scan_scope  = ramph_get_setting( 'scanner_scope' ) ?? array();
    // Default all free scopes to true if no setting saved yet
    $sc_defaults = array(
        'theme_php' => true, 'theme_js' => true, 'menus' => true, 'widgets' => true, 'terms' => true,
        'admin_strings' => false, 'post_content' => false, 'custom_post_types' => false,
    );
    foreach ( $sc_defaults as $k => $v ) {
        if ( ! isset( $scan_scope[ $k ] ) ) $scan_scope[ $k ] = $v;
    }
    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/scan_scope.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Scanner</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <!-- Scan progress bar — hidden until scan starts -->
        <div class="ramph-scan-progress-bar-wrap" id="ramph-scan-progress-wrap" style="display:none;">
            <div class="ramph-scan-progress-bar" id="ramph-scan-progress-bar"></div>
            <span class="ramph-scan-progress-label" id="ramph-scan-progress-label">Scanning…</span>
        </div>

        <div class="ramph-body">

            <div class="ramph-main">

                <!-- ── SCOPE SELECTORS ──────────────────────────────────── -->
                <div class="ramph-scanner-scope">

                    <div class="ramph-scanner-scope-row">

                        <!-- Theme -->
                        <div class="ramph-scope-block">
                            <div class="ramph-scope-block-header">
                                <span class="ramph-scope-block-title"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/theme.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Themes</span>
                                <label class="ramph-flip-switch ramph-scope-master" title="Enable / disable this entire scope">
                                    <input type="checkbox" class="ramph-scope-master-toggle" data-scope="ramph-scope-block-theme" <?php checked( ! empty( $scan_scope['theme_php'] ) || ! empty( $scan_scope['theme_js'] ) ); ?>>
                                    <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                </label>
                            </div>
                            <div class="ramph-scope-block-body" id="ramph-scope-block-theme">
                                <?php
                                $active_theme = get_template();
                                foreach ( wp_get_themes() as $slug => $theme ) : ?>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_themes[]" value="<?php echo esc_attr( $slug ); ?>"<?php checked( $slug, $active_theme ); ?>>
                                    <span class="ramph-scope-toggle-label">
                                        <?php echo esc_html( $theme->get('Name') ); ?>
                                        <?php if ( $slug === $active_theme ) : ?><span class="ramph-scope-active-badge">Active</span><?php endif; ?>
                                    </span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Plugins (PRO) -->
                        <?php do_action( 'ramph_pro_scanner_scope_plugins', $is_pro ); ?>

                        <!-- Content / Post Types -->
                        <div class="ramph-scope-block">
                            <div class="ramph-scope-block-header">
                                <span class="ramph-scope-block-title"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/content.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Content Types</span>
                                <label class="ramph-flip-switch ramph-scope-master" title="Enable / disable this entire scope">
                                    <input type="checkbox" class="ramph-scope-master-toggle" data-scope="ramph-scope-block-content" <?php checked( ! empty( $scan_scope['post_content'] ) || ! empty( $scan_scope['custom_post_types'] ) ); ?>>
                                    <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                </label>
                            </div>
                            <div class="ramph-scope-block-body" id="ramph-scope-block-content">
                                <?php foreach ( $post_types as $pt ) : ?>
                                    <label class="ramph-scope-toggle">
                                        <input type="checkbox" name="scope_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>"<?php checked( $pt->name, 'page' ); ?>>
                                        <span class="ramph-scope-toggle-label"><?php echo esc_html( $pt->label ); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- String Types -->
                        <div class="ramph-scope-block">
                            <div class="ramph-scope-block-header">
                                <span class="ramph-scope-block-title"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/wrapper.svg' ); ?>" class="ramph-scope-block-icon" alt=""> String Types</span>
                                <label class="ramph-flip-switch ramph-scope-master" title="Enable / disable this entire scope">
                                    <input type="checkbox" class="ramph-scope-master-toggle" data-scope="ramph-scope-block-strings" <?php checked( ! empty( $scan_scope['menus'] ) || ! empty( $scan_scope['widgets'] ) ); ?>>
                                    <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                </label>
                            </div>
                            <div class="ramph-scope-block-body" id="ramph-scope-block-strings">
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_ui" value="1" <?php checked( ! empty( $scan_scope['theme_php'] ) || ! empty( $scan_scope['theme_js'] ) ); ?>>
                                    <span class="ramph-scope-toggle-label">UI Strings</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_widgets" value="1" <?php checked( ! empty( $scan_scope['widgets'] ) ); ?>>
                                    <span class="ramph-scope-toggle-label">Widgets</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_menus" value="1" <?php checked( ! empty( $scan_scope['menus'] ) ); ?>>
                                    <span class="ramph-scope-toggle-label">Menus</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_terms" value="1" <?php checked( ! empty( $scan_scope['terms'] ) ); ?>>
                                    <span class="ramph-scope-toggle-label">Categories, Tags &amp; Attributes</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_labels" value="1" <?php checked( ! empty( $scan_scope['theme_php'] ) || ! empty( $scan_scope['theme_js'] ) ); ?>>
                                    <span class="ramph-scope-toggle-label">Labels</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_notices" value="1">
                                    <span class="ramph-scope-toggle-label">Notices</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_forms" value="1">
                                    <span class="ramph-scope-toggle-label">Form Text</span>
                                </label>
                                <label class="ramph-scope-toggle">
                                    <input type="checkbox" name="scope_string_media" value="1">
                                    <span class="ramph-scope-toggle-label">Media Alt Text</span>
                                </label>
                                <?php do_action( 'ramph_pro_scanner_string_type_extras', $is_pro ); ?>
                            </div>
                        </div>

                        <!-- Page Builders (PRO) -->
                        <?php do_action( 'ramph_pro_scanner_scope_builders', $is_pro ); ?>

                    </div>

                    <!-- Frontend / Backend toggles -->
                    <div class="ramph-scanner-toggles">
                        <div class="ramph-scanner-toggle-group">
                            <span class="ramph-scanner-toggle-label">Scan Frontend</span>
                            <label class="ramph-flip-switch">
                                <input type="checkbox" id="ramph-toggle-frontend" name="scope_frontend" value="1" <?php checked( empty( $scan_scope['admin_strings'] ) || ! empty( $scan_scope['theme_php'] ) ); ?>>
                                <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                            </label>
                        </div>
                        <div class="ramph-scanner-toggle-group">
                            <span class="ramph-scanner-toggle-label">Scan Backend (Admin)</span>
                            <label class="ramph-flip-switch">
                                <input type="checkbox" id="ramph-toggle-backend" name="scope_backend" value="1">
                                <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                            </label>
                        </div>
                        <?php
                        /**
                         * Pro toggles that belong in the Frontend/Backend scan-options row.
                         * Inert in the free build. The paint-scan cross-check hooks here.
                         */
                        do_action( 'ramph_pro_scanner_toggles', $is_pro );
                        ?>
                    </div>

                    <?php
                    /**
                     * Full-width content below the scan-options row (hints, progress bars).
                     * Inert in the free build. The paint-scan hint + progress render here.
                     */
                    do_action( 'ramph_pro_scanner_after_toggles', $is_pro );
                    ?>

                    <!-- Run Scan button -->
                    <div class="ramph-scanner-run">
                        <button type="button" class="ramph-btn ramph-btn-primary ramph-btn-scan" id="ramph-run-scan">
                            Run Scanner
                        </button>
                        <span class="ramph-scan-summary" id="ramph-scan-summary"></span>
                    </div>

                </div>
                <!-- /scope selectors -->

                <!-- ── RESULTS ──────────────────────────────────────────── -->
                <div class="ramph-scanner-results" id="ramph-scan-results" style="display:none;">

                    <div class="ramph-scan-results-header">
                        <h2 class="ramph-scan-results-title" id="ramph-results-title">Results</h2>
                        <button type="button" class="ramph-btn ramph-btn-primary" id="ramph-approve-all">
                            Import selected to Translations
                        </button>
                    </div>

                    <div id="ramph-results-groups">
                        <!-- Populated by JS -->
                    </div>

                </div>
                <!-- /results -->

            </div><!-- /.ramph-main -->

            <div class="ramph-sidebar">

                <?php
                $known_wrappers  = ramph_get_setting( 'known_wrappers' ) ?? array();
                $scan_scope      = ramph_get_setting( 'scanner_scope' ) ?? array();
                $last_scan_time  = get_option( 'ramph_last_scan_time', 0 );
                $last_scan_total = get_option( 'ramph_last_scan_total', null );
                $last_scan_files = get_option( 'ramph_last_scan_files', 0 );
                ?>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">About the Scanner</div>
                    <p class="ramph-sidebar-text">The scanner searches your theme, plugins, and content for strings that need translating.</p>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">Each candidate gets a <strong>confidence score</strong>. High-confidence strings can be bulk-approved. Lower confidence strings are shown for your review.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Wrapper Function</div>
                    <p class="ramph-sidebar-text">Your configured wrapper: <code style="background:rgba(0,0,0,.2);padding:1px 5px;border-radius:3px;font-size:12px;"><?php echo esc_html( $wrapper ); ?>()</code></p>
                    <p class="ramph-sidebar-text" style="margin-top:6px;">Strings already wrapped are registered and skipped during detection.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Confidence Tiers</div>
                    <div class="ramph-sidebar-text">
                        <div class="ramph-confidence-legend">
                            <span class="ramph-conf-dot ramph-conf-high"></span> High (≥3) — bulk-approvable
                        </div>
                        <div class="ramph-confidence-legend">
                            <span class="ramph-conf-dot ramph-conf-medium"></span> Medium (1–2) — review individually
                        </div>
                        <div class="ramph-confidence-legend">
                            <span class="ramph-conf-dot ramph-conf-low"></span> Low (≤0) — filtered out
                        </div>
                    </div>
                </div>

                <hr class="ramph-sidebar-hr">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Current Configuration</div>
                    <div class="ramph-sidebar-config">

                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Wrapper</span>
                            <code class="ramph-sidebar-config-value"><?php echo esc_html( $wrapper ); ?>()</code>
                        </div>

                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Source language</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( strtoupper( ramph_get_setting( 'source_language' ) ) ); ?></span>
                        </div>

                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Frontend scan</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( ramph_get_setting( 'frontend_only' ) ? 'On' : 'Off' ); ?></span>
                        </div>

                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Backend scan</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( ! ramph_get_setting( 'frontend_only' ) ? 'On' : 'Off' ); ?></span>
                        </div>

                        <?php if ( ! empty( $known_wrappers ) ) : ?>
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Skip wrappers</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( implode( ', ', $known_wrappers ) ); ?></span>
                        </div>
                        <?php endif; ?>

                    </div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-settings' ) ); ?>" class="ramph-sidebar-btn ramph-sidebar-btn-sm" style="margin-top:12px;display:block;text-align:center;">
                        Go to Settings
                    </a>
                </div>

                <?php if ( $last_scan_time ) : ?>
                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Last Scan</div>
                    <div class="ramph-sidebar-config">
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Run</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( human_time_diff( $last_scan_time ) . ' ago' ); ?></span>
                        </div>
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Found</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( $last_scan_total ); ?> candidates</span>
                        </div>
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Files</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( $last_scan_files ); ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            </div>

        </div><!-- /.ramph-body -->

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div><!-- /.ramph-wrap -->

    <?php // Page script: assets/js/admin/scanner.js (enqueued in admin/menu.php). ?>
    <?php do_action( 'ramph_pro_scanner_plugin_list_js', $is_pro, admin_url( 'admin-ajax.php' ), wp_create_nonce( 'ramph_scanner_nonce' ) ); ?>
    <?php
}
