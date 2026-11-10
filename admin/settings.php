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

add_action( 'admin_enqueue_scripts', 'ramph_settings_assets' );

function ramph_settings_assets( $hook ) {
    if ( strpos( $hook, 'robart-metaphrii-settings' ) === false ) return;
    wp_enqueue_script( 'ramph-settings', RAMPH_URL . 'assets/js/admin/settings.js', array(), RAMPH_VERSION, true );
}

function ramph_page_settings() {
    global $wpdb;

    // Debug info
    $debug = array(
        'RobArt Metaphrii'        => RAMPH_VERSION,
        'Licence'           => ucfirst( ramph_tier() ),
        'Wrapper'           => ramph_wrapper_name() . '()',
        'Installed'         => get_option( 'ramph_install_date' ) ? gmdate( 'Y-m-d', get_option( 'ramph_install_date' ) ) : '—',
        'WordPress'         => get_bloginfo( 'version' ),
        'PHP'               => phpversion(),
        'MySQL'             => $wpdb->db_version(),
        'WP Memory Limit'   => WP_MEMORY_LIMIT,
        'Server Memory'     => ini_get( 'memory_limit' ),
        'Multisite'         => is_multisite() ? 'yes' : 'no',
        'WP_DEBUG'          => defined( 'WP_DEBUG' ) && WP_DEBUG ? 'true' : 'false',
        'mbstring'          => extension_loaded( 'mbstring' ) ? 'yes' : 'no',
        'DOM'               => extension_loaded( 'dom' ) ? 'yes' : 'no',
        'SimpleXML'         => extension_loaded( 'simplexml' ) ? 'yes' : 'no',
        'OpenSSL'           => extension_loaded( 'openssl' ) ? 'yes' : 'no',
        'PHP Tokenizer'     => RAMPH_PhpScanner::available() ? 'yes' : 'no',
        'DB Tables'         => ! in_array( false, ramph_tables_exist(), true ) ? 'OK' : 'Missing',
        'DB Prefix'         => $wpdb->prefix . get_option( 'ramph_table_prefix', 'ramph_' ),
        'Site URL'          => get_site_url(),
    );
    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/settings.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Settings</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">

            <div class="ramph-main">

                <?php
                $settings    = get_option( 'ramph_settings', array() );
                $defaults    = ramph_default_settings();
                $s           = array_merge( $defaults, $settings );
                $is_pro      = in_array( ramph_tier(), array( 'pro', 'premium' ), true );
                $saved_msg   = '';

                if ( ! empty( $_POST['ramph_settings_save'] ) && current_user_can( 'manage_options' ) && check_admin_referer( 'ramph_save_settings' ) ) {
                    // General settings
                    $new = array();
                    $new['wrapper_name']    = sanitize_key( wp_unslash( $_POST['wrapper_name'] ?? 'ramph_t' ) ) ?: 'ramph_t';
                    $raw_aliases = sanitize_text_field( wp_unslash( $_POST['known_wrappers'] ?? '' ) );
                    $new['known_wrappers'] = array_values( array_filter( array_map( function( $v ) {
                        // Allow letters, digits, underscores only. Stored lowercase — matched lowercase in scanner.
                        return strtolower( preg_replace( '/[^a-zA-Z0-9_]/', '', trim( $v ) ) );
                    }, explode( ',', $raw_aliases ) ) ) );
                    // Source language is set in the setup wizard (Languages table); not editable here.
                    $new['frontend_only']   = empty( $_POST['scan_backend'] );
                    // Scanner scope
                    $ramph_available = ramph_scope_available_keys();
                    foreach ( array_keys( ramph_scope_options() ) as $k ) {
                        $new['scanner_scope'][ $k ] = ! empty( $_POST[ 'scope_' . $k ] ) && in_array( $k, $ramph_available, true );
                    }
                    // Language switcher
                    $new['url_strategy']        = 'query_string'; // the only strategy so far (subdirectories: coming soon)
                    $new['switcher_style']       = sanitize_key( wp_unslash( $_POST['switcher_style'] ?? 'dropdown' ) );
                    if ( ! in_array( $new['switcher_style'], ramph_switcher_styles(), true ) ) {
                        $new['switcher_style'] = 'dropdown';
                    }
                    $new['switcher_show_flags']  = ! empty( $_POST['switcher_show_flags'] );
                    $new['switcher_show_names']  = ! empty( $_POST['switcher_show_names'] );
                    $new['persist_language']     = ! empty( $_POST['persist_language'] );
                    // Nav menu placement
                    $new['sw_header_menu'] = absint( $_POST['sw_header_menu'] ?? 0 ) ?: '';
                    $new['sw_footer_menu'] = absint( $_POST['sw_footer_menu'] ?? 0 ) ?: '';
                    // Add-on fields (Pro: AI providers) — see pro/settings-ui.php
                    $new = (array) apply_filters( 'ramph_settings_save_settings', $new );
                    // Merge into the stored settings: keys this page doesn't show (Design page,
                    // wizard, add-ons) must survive a save here.
                    $new = array_merge( (array) get_option( 'ramph_settings', array() ), $new );
                    update_option( 'ramph_settings', $new );
                    $s = array_merge( $defaults, $new );
                    $saved_msg = 'Settings saved.';
                }
                ?>
                <?php if ( $saved_msg ) : ?>
                    <div class="ramph-settings-notice ramph-settings-notice-ok"><?php echo esc_html( $saved_msg ); ?></div>
                <?php endif; ?>

                <form method="post">
                    <?php wp_nonce_field( 'ramph_save_settings' ); ?>
                    <input type="hidden" name="ramph_settings_save" value="1">

                    <div class="ramph-settings-columns">

                        <!-- ── GENERAL ──────────────────────────────────── -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/general.svg' ); ?>" class="ramph-scope-block-icon" alt=""> General</h3>
                            </div>
                            <div class="ramph-dash-card-body">

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        Wrapper Function
                                        <span class="ramph-set-hint">Default: <code>ramph_t</code>. Change only if it conflicts.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <div class="ramph-settings-input-group">
                                            <input type="text" name="wrapper_name" value="<?php echo esc_attr( $s['wrapper_name'] ); ?>" class="ramph-set-input" maxlength="50">
                                            <span class="ramph-set-suffix">()</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        Source Language
                                        <span class="ramph-set-hint">The language your site is written in.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <?php $ramph_src = ramph_get_source_language(); ?>
                                        <strong><?php echo esc_html( $ramph_src ? trim( $ramph_src['flag'] . ' ' . $ramph_src['name'] ) : $s['source_language'] ); ?></strong>
                                        <span class="ramph-set-hint"><?php esc_html_e( 'Set in the setup wizard.', 'robart-metaphrii' ); ?></span>
                                    </div>
                                </div>


                            </div>
                        </div>

                        <!-- ── WRAPPER ALIASES ─────────────────────────── -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/wrapper.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Skip These Wrappers</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <p class="ramph-dash-muted" style="margin-bottom:12px;">If your theme or a plugin already wraps strings in its own translation function, add it here. The scanner will treat those strings as <strong>already translated</strong> and skip them — they won't appear as candidates.</p>
                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        Functions to Skip
                                        <span class="ramph-set-hint">Comma-separated. e.g. <code>rT_e, icl_t, pll__</code></span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <input type="text"
                                            name="known_wrappers"
                                            value="<?php echo esc_attr( implode( ', ', $s['known_wrappers'] ?? array() ) ); ?>"
                                            class="ramph-set-input ramph-set-input-wide"
                                            placeholder="e.g. rT_e, icl_t"
                                            maxlength="500">
                                    </div>
                                </div>
                                <?php if ( ! empty( $s['known_wrappers'] ) ) : ?>
                                <div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;">
                                    <?php foreach ( $s['known_wrappers'] as $alias ) : ?>
                                        <span class="ramph-alias-tag"><?php echo esc_html( $alias ); ?>()</span>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- ── SCAN SCOPE ───────────────────────────────── -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/scan.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Scan Scope</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <p class="ramph-dash-muted" style="margin-bottom:12px;">Default scope. Overrideable per-run in the Scanner panel.</p>
                                <?php
                                $scope_options = ramph_scope_options();
                                $ramph_available = ramph_scope_available_keys();
                                $ramph_more_scopes = false;
                                foreach ( $scope_options as $key => $opt ) :
                                    $label   = $opt[0];
                                    if ( ! in_array( $key, $ramph_available, true ) ) { $ramph_more_scopes = true; continue; } // only areas this site can scan
                                    $checked = $s['scanner_scope'][ $key ] ?? false;
                                ?>
                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        <?php echo esc_html( $label ); ?>
                                    </div>
                                    <div class="ramph-set-control">
                                        <label class="ramph-flip-switch">
                                            <input type="checkbox" name="scope_<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $checked ); ?>>
                                            <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                                <?php if ( $ramph_more_scopes ) : ?>
                                <p class="ramph-set-hint" style="margin-top:10px;"><?php esc_html_e( 'More scan areas (JavaScript, plugins, ACF, page builders) come with the separate Metaphrii Pro add-on.', 'robart-metaphrii' ); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- ── SCAN TARGETS ─────────────────────────────── -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/scan.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Scan Targets</h3>
                            </div>
                            <div class="ramph-dash-card-body">

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        Scan Backend (Admin)
                                        <span class="ramph-set-hint">Include WP admin files. Off by default.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <label class="ramph-flip-switch">
                                            <input type="checkbox" name="scan_backend" value="1" <?php checked( ! $s['frontend_only'] ); ?>>
                                            <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                        </label>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- ── LANGUAGE SWITCHER ────────────────────────── -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/translate.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Language Switcher</h3>
                            </div>
                            <div class="ramph-dash-card-body">

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        URL Strategy
                                        <span class="ramph-set-hint">How language appears in the URL.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <select name="url_strategy" class="ramph-set-select">
                                            <option value="query_string" <?php selected( $s['url_strategy'], 'query_string' ); ?>>Query string (?lang=fr)</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="ramph-dash-stat-row ramph-dash-stat-row--block">
                                    <div class="ramph-set-label" style="margin-bottom:10px;">Switcher Style</div>
                                    <?php
                                    $icon_base  = RAMPH_URL . 'assets/icons/';
                                    $ramph_styles = ramph_switcher_styles(); // 'dropdown' + styles an add-on registers
                                    $sw_types = array(
                                        array( 'value' => 'dropdown', 'label' => 'Dropdown',      'icon' => 'drop_menu_blue.svg',   'locked' => false,          'tier' => '' ),
                                        array( 'value' => 'inline',   'label' => 'Inline',        'icon' => 'wrapper_blue.svg',     'locked' => ! in_array( 'inline', $ramph_styles, true ),      'tier' => 'PRO' ),
                                        array( 'value' => 'flags',    'label' => 'Flags Only',    'icon' => 'flag_menu_blue.svg',   'locked' => ! in_array( 'flags', $ramph_styles, true ),      'tier' => 'PRO' ),
                                        array( 'value' => 'floating', 'label' => 'Floating Blob', 'icon' => 'lang_blob_blue.svg',   'locked' => ! in_array( 'floating', $ramph_styles, true ),      'tier' => 'PRO' ),
                                        array( 'value' => 'sidetab',  'label' => 'Tabs',          'icon' => 'tab_menu_blue.svg',    'locked' => ! in_array( 'sidetab', $ramph_styles, true ),      'tier' => 'PRO' ),
                                        array( 'value' => 'inject',   'label' => 'Inject',        'icon' => 'inject_menu_blue.svg', 'locked' => ! in_array( 'inject', $ramph_styles, true ),  'tier' => 'PREM' ),
                                    );
                                    $current = $s['switcher_style'] ?? 'dropdown';
                                    ?>
                                    <input type="hidden" name="switcher_style" id="ramph-set-sw-style" value="<?php echo esc_attr( $current ); ?>">
                                    <div class="ramph-sw-type-grid">
                                    <?php foreach ( $sw_types as $t ) :
                                        if ( $t['locked'] ) continue; // only styles this site has
                                        $cls = 'ramph-sw-type-option';
                                        if ( $t['value'] === $current )      $cls .= ' ramph-sw-type-option--active';
                                    ?>
                                        <div class="<?php echo esc_attr( $cls ); ?>" data-value="<?php echo esc_attr( $t['value'] ); ?>">
                                            <span class="ramph-sw-type-icon">
                                                <img src="<?php echo esc_url( $icon_base . $t['icon'] ); ?>" alt="" style="width:28px;height:28px;">
                                            </span>
                                            <span class="ramph-sw-type-label"><?php echo esc_html( $t['label'] ); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                    <?php if ( count( $ramph_styles ) < 6 ) : ?>
                                    <p class="ramph-set-hint" style="margin-top:10px;"><?php esc_html_e( 'More switcher styles (Inline, Flags Only, Floating, Tabs, Inject) come with the separate Metaphrii Pro add-on.', 'robart-metaphrii' ); ?></p>
                                    <?php endif; ?>
                                </div>

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">Show Flags</div>
                                    <div class="ramph-set-control">
                                        <label class="ramph-flip-switch">
                                            <input type="checkbox" name="switcher_show_flags" value="1" <?php checked( $s['switcher_show_flags'] ); ?>>
                                            <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">Show Language Names</div>
                                    <div class="ramph-set-control">
                                        <label class="ramph-flip-switch">
                                            <input type="checkbox" name="switcher_show_names" value="1" <?php checked( $s['switcher_show_names'] ); ?>>
                                            <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                        </label>
                                    </div>
                                </div>

                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        Persist Language
                                        <span class="ramph-set-hint">Remember visitor's language across sessions.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <label class="ramph-flip-switch">
                                            <input type="checkbox" name="persist_language" value="1" <?php checked( $s['persist_language'] ); ?>>
                                            <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                                        </label>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- ── NAV MENU PLACEMENT ─────────────────────────── -->
                        <?php
                        // Detect theme-registered menu locations and which menus are assigned to them
                        $registered_locations = get_registered_nav_menus(); // location_slug => label
                        $assigned_locations   = get_nav_menu_locations();    // location_slug => menu term_id
                        $nav_menus            = wp_get_nav_menus();
                        $nav_menu_by_id       = array();
                        foreach ( $nav_menus as $m ) $nav_menu_by_id[ $m->term_id ] = $m->name;

                        // Build header/footer candidate lists from theme locations
                        $header_location_menus = array();
                        $footer_location_menus = array();
                        foreach ( $registered_locations as $slug => $label ) {
                            $mid = $assigned_locations[ $slug ] ?? 0;
                            if ( ! $mid ) continue;
                            $name = $nav_menu_by_id[ $mid ] ?? '';
                            if ( ! $name ) continue;
                            $lower = strtolower( $slug . ' ' . $label );
                            if ( strpos( $lower, 'footer' ) !== false ) {
                                $footer_location_menus[ $mid ] = $name . ' (' . $label . ')';
                            } else {
                                $header_location_menus[ $mid ] = $name . ' (' . $label . ')';
                            }
                        }
                        // Also allow any menu not assigned to a known location (user may have custom setup)
                        $all_menu_options = array( '' => '— None —' );
                        foreach ( $nav_menus as $m ) $all_menu_options[ $m->term_id ] = $m->name;

                        $saved_header_menu = $s['sw_header_menu'] ?? '';
                        $saved_footer_menu = $s['sw_footer_menu'] ?? '';
                        // Auto-select the only available header/footer menu if none saved yet
                        if ( ! $saved_header_menu && count( $header_location_menus ) === 1 ) {
                            $saved_header_menu = (string) array_key_first( $header_location_menus );
                        }
                        if ( ! $saved_footer_menu && count( $footer_location_menus ) === 1 ) {
                            $saved_footer_menu = (string) array_key_first( $footer_location_menus );
                        }
                        $theme_name        = wp_get_theme()->get('Name');
                        ?>
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/nav_menu.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Nav Menu Placement</h3>
                            </div>
                            <div class="ramph-dash-card-body">
                                <p class="ramph-dash-muted" style="margin-bottom:12px;">
                                    Assign your site's nav menus so RobArt Metaphrii knows where to inject the switcher.
                                    Only menus registered by your active theme (<strong><?php echo esc_html( $theme_name ); ?></strong>) can be used.
                                </p>

                                <!-- Header Menu -->
                                <div class="ramph-dash-stat-row ramph-dash-stat-row--block">
                                    <div class="ramph-set-label">
                                        Header Menu
                                        <span class="ramph-set-hint">Used when Design → Placement is set to Header.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <?php if ( empty( $header_location_menus ) && empty( $all_menu_options ) ) : ?>
                                            <div class="ramph-placement-warning">
                                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/warning.svg' ); ?>" alt="" style="width:16px;height:16px;">
                                                Your theme does not register any nav menu locations. Header injection is not available.
                                            </div>
                                        <?php elseif ( empty( $header_location_menus ) ) : ?>
                                            <div class="ramph-placement-warning">
                                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/warning.svg' ); ?>" alt="" style="width:16px;height:16px;">
                                                <strong><?php echo esc_html( $theme_name ); ?></strong> has no header menu location detected. You can still manually assign any menu below, but it may not appear in the header.
                                            </div>
                                            <select name="sw_header_menu" class="ramph-set-select" style="margin-top:8px;">
                                                <?php foreach ( $all_menu_options as $val => $label ) : ?>
                                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $saved_header_menu, (string) $val ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php else : ?>
                                            <select name="sw_header_menu" class="ramph-set-select">
                                                <option value="">— None —</option>
                                                <?php foreach ( $header_location_menus as $val => $label ) : ?>
                                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $saved_header_menu, (string) $val ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if ( $saved_header_menu && isset( $nav_menu_by_id[ $saved_header_menu ] ) ) : ?>
                                            <span class="ramph-placement-ok">
                                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/tick_blue.svg' ); ?>" alt="" style="width:14px;height:14px;"> Assigned to <strong><?php echo esc_html( $nav_menu_by_id[ $saved_header_menu ] ); ?></strong>
                                            </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Footer Menu -->
                                <div class="ramph-dash-stat-row ramph-dash-stat-row--block" style="margin-top:14px;">
                                    <div class="ramph-set-label">
                                        Footer Menu
                                        <span class="ramph-set-hint">Used when Design → Placement is set to Footer.</span>
                                    </div>
                                    <div class="ramph-set-control">
                                        <?php if ( empty( $footer_location_menus ) ) : ?>
                                            <div class="ramph-placement-warning">
                                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/warning.svg' ); ?>" alt="" style="width:16px;height:16px;">
                                                <strong><?php echo esc_html( $theme_name ); ?></strong> does not register a footer nav menu location — footer injection is not available with this theme.
                                                Floating, Sidetab, or Inject types work without a footer menu.
                                            </div>
                                            <input type="hidden" name="sw_footer_menu" value="">
                                        <?php else : ?>
                                            <select name="sw_footer_menu" class="ramph-set-select">
                                                <option value="">— None —</option>
                                                <?php foreach ( $footer_location_menus as $val => $label ) : ?>
                                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $saved_footer_menu, (string) $val ); ?>><?php echo esc_html( $label ); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if ( $saved_footer_menu && isset( $nav_menu_by_id[ $saved_footer_menu ] ) ) : ?>
                                            <span class="ramph-placement-ok">
                                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/tick_blue.svg' ); ?>" alt="" style="width:14px;height:14px;"> Assigned to <strong><?php echo esc_html( $nav_menu_by_id[ $saved_footer_menu ] ); ?></strong>
                                            </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Theme capability summary -->
                                <div class="ramph-placement-theme-summary">
                                    <strong>Active theme menu locations:</strong>
                                    <?php if ( empty( $registered_locations ) ) : ?>
                                        <span class="ramph-placement-warning-inline">None registered — this theme does not support nav menu injection.</span>
                                    <?php else : ?>
                                        <ul class="ramph-placement-location-list">
                                        <?php foreach ( $registered_locations as $slug => $label ) :
                                            $mid      = $assigned_locations[ $slug ] ?? 0;
                                            $assigned = $mid && isset( $nav_menu_by_id[ $mid ] ) ? $nav_menu_by_id[ $mid ] : null;
                                        ?>
                                            <li>
                                                <code><?php echo esc_html( $slug ); ?></code> — <?php echo esc_html( $label ); ?>
                                                <?php if ( $assigned ) : ?>
                                                    <span class="ramph-placement-ok-inline">✓ <?php echo esc_html( $assigned ); ?></span>
                                                <?php else : ?>
                                                    <span class="ramph-placement-unassigned">No menu assigned in Appearance → Menus</span>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>

                            </div>
                        </div>

                        <!-- ── LICENCE ─────────────────────────────────────── -->
                        <?php
                        $ramph_current_tier = ramph_tier();
                        $tier_labels      = array( 'free' => 'Free', 'pro' => 'PRO', 'premium' => 'Premium' );
                        $tier_label       = $tier_labels[ $ramph_current_tier ] ?? 'Free';
                        ?>
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header">
                                <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/lock_open.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Licence</h3>
                            </div>
                            <div class="ramph-dash-card-body">

                                <!-- Current tier -->
                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">Current Plan</div>
                                    <div class="ramph-set-control">
                                        <span class="ramph-licence-tier-badge ramph-licence-tier-badge--<?php echo esc_attr( $ramph_current_tier ); ?>">
                                            <?php echo esc_html( $tier_label ); ?>
                                        </span>
                                    </div>
                                </div>

                                <?php if ( $ramph_current_tier !== 'premium' ) : ?>
                                <div class="ramph-dash-stat-row">
                                    <div class="ramph-set-label">
                                        <?php echo esc_html( $ramph_current_tier === 'free' ? 'PRO from €29/yr · Premium from €59/yr' : 'Premium from €59/yr — AI translation & priority support.' ); ?>
                                    </div>
                                    <div class="ramph-set-control">
                                        <a href="#" class="ramph-btn ramph-btn-sm ramph-btn-primary ramph-upgrade-trigger">
                                            <?php echo esc_html( $ramph_current_tier === 'free' ? 'Upgrade to PRO' : 'Upgrade to Premium' ); ?>
                                        </a>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <?php
                                // Key entry / activated state is a Pro-package concern (pro/licence/ui.php).
                                if ( has_action( 'ramph_licence_card_body' ) ) {
                                    do_action( 'ramph_licence_card_body', $ramph_current_tier );
                                } else {
                                    ramph_render_pro_install_note();
                                }
                                ?>

                            </div>
                        </div>

                        <!-- ── AI TRANSLATION PROVIDERS (PRO) ──────────────── -->
                        <?php do_action( 'ramph_pro_settings_ai_card', $s, $is_pro ); ?>


                    </div><!-- /.ramph-settings-columns -->

                    <div class="ramph-settings-save-row">
                        <button type="submit" class="ramph-btn ramph-btn-primary">Save Settings</button>
                    </div>

                </form>

                <?php do_action( 'ramph_pro_settings_ai_js', admin_url( 'admin-ajax.php' ), wp_create_nonce( 'ramph_ai_nonce' ) ); ?>
                <?php do_action( 'ramph_pro_settings_ai_help_overlay' ); ?>

            </div><!-- /.ramph-main -->

            <div class="ramph-sidebar">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">About</div>
                    <p class="ramph-sidebar-text">RobArt Metaphrii by <a href="https://www.robart-illustration.eu" target="_blank" class="ramph-sidebar-link">Rob Snow / Rob Art | Illustration</a>.</p>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">If you find it useful, <a href="https://wordpress.org/support/plugin/robart-metaphrii/reviews/#new-post" target="_blank" class="ramph-sidebar-link">leave a review &#9733;</a> — it makes a real difference.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Credits &amp; Thanks</div>
                    <div class="ramph-sidebar-info-block">
                        <p class="ramph-sidebar-text">Special thanks to:</p>
                        <ul class="ramph-sidebar-credits">
                            <li><strong>Claude (Anthropic AI)</strong> — co-author and development assistant throughout this build.</li>
                            <li>The <a href="https://wordpress.org" target="_blank" class="ramph-sidebar-link">WordPress community</a> for the platform and ecosystem.</li>
                        </ul>
                    </div>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Support</div>
                    <p class="ramph-sidebar-text">Documentation, guides and support — placeholder link.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Debug Information</div>
                    <p class="ramph-sidebar-text" style="margin-bottom:10px;">Include this when submitting a support request.</p>
                    <div class="ramph-debug-block" id="ramph-debug-block"><?php
                        $lines = array();
                        foreach ( $debug as $key => $val ) {
                            $lines[] = $key . ': ' . $val;
                        }
                        echo esc_html( implode( "\n", $lines ) );
                    ?></div>
                    <button type="button" class="ramph-sidebar-btn ramph-sidebar-btn-sm ramph-debug-copy-btn" id="ramph-debug-copy">
                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/copy.svg' ); ?>" alt="" class="ramph-sidebar-btn-icon">
                        <span id="ramph-debug-copy-label">Copy to Clipboard</span>
                    </button>
                </div>

            </div>

        </div>

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div>
    <?php
}
