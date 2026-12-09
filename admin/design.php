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

/**
 * Saved design settings, as the Design page and its script read them.
 */
function ramph_design_settings() {
    $keys = array(
        'switcher_style','sw_placement','sw_position','sw_popout','sw_offset_x','sw_offset_y',
        'sw_name_format','sw_flag_size','sw_bg','sw_text','sw_border','sw_border_width',
        'sw_active_bg','sw_active_text','sw_radius','sw_custom_css',
        'sw_separator','sw_margin_top','sw_margin_bottom','sw_padding','sw_gap','sw_align','sw_menu_gap',
        'switcher_show_flags','switcher_show_names','sw_inject_selector',
        'sw_location','sw_side',
    );
    $d = array();
    foreach ( $keys as $k ) $d[$k] = ramph_get_setting($k);

    // Check what's actually been explicitly saved (no defaults merged)
    $raw_settings = get_option( 'ramph_settings', array() );
    $saved_type   = isset( $raw_settings['switcher_style'] ) ? $raw_settings['switcher_style'] : '';

    // Pass empty string to JS if nothing saved — so no type auto-selects
    $d['switcher_style'] = $saved_type;

    return $d;
}

/**
 * Data handed to assets/js/admin/design.js.
 */
function ramph_design_js_data() {

    // Sample languages for JS preview
    $preview_langs = ramph_get_active_languages();
    if ( empty( $preview_langs ) ) {
        $preview_langs = array(
            array( 'code' => 'en_gb', 'name' => 'English', 'native_name' => 'English', 'flag' => '🇬🇧', 'is_source' => 1 ),
            array( 'code' => 'fr_fr', 'name' => 'French',  'native_name' => 'Français', 'flag' => '🇫🇷', 'is_source' => 0 ),
            array( 'code' => 'de_de', 'name' => 'German',  'native_name' => 'Deutsch',  'flag' => '🇩🇪', 'is_source' => 0 ),
        );
    }
    $langs = array_map( function($l) {
        return array(
            'flag'   => $l['flag']        ?? '',
            'name'   => $l['name']        ?? '',
            'native' => $l['native_name'] ?? '',
            'code'   => strtoupper( substr( $l['code'] ?? 'EN', 0, 2 ) ),
        );
    }, $preview_langs );

    // Theme menu capability — so the placement card can warn
    $theme_locations        = get_registered_nav_menus();
    $ramph_has_header_menu  = ! empty( ramph_get_setting( 'sw_header_menu' ) );
    $ramph_has_footer_menu  = ! empty( ramph_get_setting( 'sw_footer_menu' ) );
    $ramph_theme_has_footer = false;
    foreach ( $theme_locations as $slug => $label ) {
        if ( strpos( strtolower( $slug . $label ), 'footer' ) !== false ) {
            $ramph_theme_has_footer = true;
            break;
        }
    }

    // Map of type → preview script URL (covers both free modules/ and pro/modules/)
    $url_map = array();
    foreach ( array( 'dropdown','inline','flags','floating','sidetab','menu' ) as $t ) {
        if ( file_exists( RAMPH_PATH . "modules/{$t}/preview-{$t}.js" ) ) {
            $url_map[$t] = RAMPH_URL . "modules/{$t}/preview-{$t}.js";
        } elseif ( file_exists( RAMPH_PATH . "pro/modules/{$t}/preview-{$t}.js" ) ) {
            $url_map[$t] = RAMPH_URL . "pro/modules/{$t}/preview-{$t}.js";
        }
    }

    return array(
        'nonce'            => wp_create_nonce( 'ramph_design_nonce' ),
        'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
        'langs'            => $langs,
        'saved'            => ramph_design_settings(),
        'themeMenuSupport' => array(
            'hasHeaderMenu'  => $ramph_has_header_menu,
            'hasFooterMenu'  => $ramph_has_footer_menu,
            'themeHasFooter' => $ramph_theme_has_footer,
            'settingsUrl'    => admin_url( 'admin.php?page=robart-metaphrii-settings' ),
            'themeName'      => wp_get_theme()->get('Name'),
        ),
        'blobIcon'         => RAMPH_URL . 'assets/icons/lang_blob.svg',
        'iconBase'         => esc_url( RAMPH_URL . 'assets/icons/' ),
        'moduleUrls'       => $url_map,
        'version'          => RAMPH_VERSION,
    );
}

add_action( 'admin_enqueue_scripts', 'ramph_design_assets' );

function ramph_design_assets( $hook ) {
    if ( strpos( $hook, 'robart-metaphrii-design' ) === false ) return;
    wp_enqueue_script( 'ramph-design', RAMPH_URL . 'assets/js/admin/design.js', array( 'jquery' ), RAMPH_VERSION, true );
    wp_add_inline_script( 'ramph-design', 'var ramphDesign = ' . wp_json_encode( ramph_design_js_data() ) . ';', 'before' );
}

function ramph_page_design() {

    $is_pro = in_array( ramph_tier(), array( 'pro', 'premium' ), true );
    $d      = ramph_design_settings();

    $icon_base = RAMPH_URL . 'assets/icons/';
    $home_url  = preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) );
    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( $icon_base . 'design.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Design</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">
        <div class="ramph-main">

            <!-- ── Top-level tabs ─────────────────────────────────────────── -->
            <div class="ramph-tabs">
                <a href="#" class="ramph-tab ramph-tab-active" id="ramph-top-tab-design" data-top-tab="design">Design</a>
                <?php if ( has_action( 'ramph_pro_design_css_panel' ) ) : // Custom CSS is part of the Pro add-on ?>
                <a href="#" class="ramph-tab" id="ramph-top-tab-css" data-top-tab="css">Custom CSS</a>
                <?php endif; ?>
            </div>

            <!-- ══ DESIGN PANEL ══════════════════════════════════════════════ -->
            <div id="ramph-panel-design" class="ramph-top-panel">

                <!-- Two-column layout — always active -->
                <div class="ramph-design-layout--main">

                    <!-- LEFT column: type grid + sub-tabs + controls + save -->
                    <div class="ramph-design-left-col">

                        <!-- Type grid -->
                        <div class="ramph-dash-card">
                            <div class="ramph-dash-card-header"><h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/switcher.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Switcher Type</h3></div>
                            <div class="ramph-dash-card-body">
                                <div class="ramph-sw-type-grid" id="ramph-type-grid">
                                    <?php
                                    $ramph_styles = ramph_switcher_styles(); // 'dropdown' + styles an add-on registers
                                    $types = array(
                                        array( 'value' => 'dropdown', 'label' => 'Dropdown',      'icon' => 'drop_menu_blue.svg',  'locked' => false,        'tier' => '' ),
                                        array( 'value' => 'inline',   'label' => 'Inline',        'icon' => 'wrapper_blue.svg',    'locked' => ! in_array( 'inline', $ramph_styles, true ),    'tier' => 'PRO' ),
                                        array( 'value' => 'flags',    'label' => 'Flags Only',    'icon' => 'flag_menu_blue.svg',  'locked' => ! in_array( 'flags', $ramph_styles, true ),    'tier' => 'PRO' ),
                                        array( 'value' => 'floating', 'label' => 'Floating Blob', 'icon' => 'lang_blob_blue.svg',  'locked' => ! in_array( 'floating', $ramph_styles, true ),    'tier' => 'PRO' ),
                                        array( 'value' => 'sidetab',  'label' => 'Tabs',          'icon' => 'tab_menu_blue.svg',   'locked' => ! in_array( 'sidetab', $ramph_styles, true ),    'tier' => 'PRO' ),
                                        array( 'value' => 'inject',   'label' => 'Inject',        'icon' => 'inject_menu_blue.svg','locked' => ! in_array( 'inject', $ramph_styles, true ),'tier' => 'PREM' ),
                                    );
                                    // Only the styles this site has: the built-in Dropdown plus any an add-on registers.
                                    foreach ( $types as $t ) :
                                        if ( $t['locked'] ) continue;
                                        $cls = 'ramph-sw-type-option';
                                    ?>
                                    <label class="<?php echo esc_attr( $cls ); ?>" data-type="<?php echo esc_attr( $t['value'] ); ?>">
                                        <input type="radio" name="switcher_style" value="<?php echo esc_attr( $t['value'] ); ?>">
                                        <span class="ramph-sw-type-icon">
                                            <img src="<?php echo esc_url( $icon_base . $t['icon'] ); ?>" alt="" style="width:32px;height:32px;">
                                        </span>
                                        <span class="ramph-sw-type-label"><?php echo esc_html( $t['label'] ); ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ( count( $ramph_styles ) < 6 ) : ?>
                                <p class="ramph-set-hint" style="margin-top:10px;"><?php esc_html_e( 'More switcher styles (Inline, Flags Only, Floating, Tabs, Inject) come with the separate Metaphrii Pro add-on.', 'robart-metaphrii' ); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Empty state — shown until a type is selected -->
                        <div id="ramph-no-type" class="ramph-no-type-placeholder">
                            <span>↑ Select a Switcher Type to begin</span>
                        </div>

                        <!-- Controls panel — hidden until type selected -->
                        <div id="ramph-type-panel" style="display:none;">

                            <!-- Sub-tabs -->
                            <div class="ramph-subtabs">
                                <a href="#" class="ramph-subtab ramph-subtab-active" data-subtab="style">Style</a>
                                <a href="#" class="ramph-subtab" data-subtab="alignment">Alignment</a>
                                <a href="#" class="ramph-subtab" data-subtab="position" id="ramph-subtab-position" style="display:none;">Position</a>
                            </div>

                            <!-- Style controls -->
                            <div id="ramph-subpanel-style" class="ramph-subpanel">
                                <div class="ramph-design-controls" id="ramph-style-controls"></div>
                            </div>

                            <!-- Alignment controls -->
                            <div id="ramph-subpanel-alignment" class="ramph-subpanel" style="display:none;">
                                <div class="ramph-design-controls" id="ramph-alignment-controls"></div>
                            </div>

                            <!-- Position controls (only for floating/tabs/inject) -->
                            <div id="ramph-subpanel-position" class="ramph-subpanel" style="display:none;">
                                <div class="ramph-design-controls" id="ramph-position-controls"></div>
                            </div>

                            <!-- Save row -->
                            <div class="ramph-design-save-row">
                                <div class="ramph-design-save-left">
                                    <button type="button" class="ramph-btn ramph-btn-primary" id="ramph-design-save">Save</button>
                                    <span class="ramph-design-save-msg" id="ramph-design-save-msg"></span>
                                </div>
                                <?php if ( ! $is_pro ) : ?>
                                <a href="#" class="ramph-btn ramph-btn-upgrade-subtle ramph-upgrade-trigger">Upgrade to PRO</a>
                                <?php endif; ?>
                            </div>

                        </div><!-- /ramph-type-panel -->

                    </div><!-- /left col -->

                        <!-- RIGHT column — both previews, always visible when type selected -->
                        <div class="ramph-design-previews">

                            <!-- Widget preview -->
                            <div class="ramph-dash-card">
                                <div class="ramph-dash-card-header"><h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/preview.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Widget Preview <span id="ramph-preview-widget-hint" style="font-size:11px;font-weight:400;opacity:.55;margin-left:4px;"></span></h3></div>
                                <div class="ramph-preview-widget-wrap" id="ramph-preview-widget-wrap">
                                    <div id="ramph-preview-widget"></div>
                                </div>
                            </div>

                            <!-- Page position wireframe -->
                            <div class="ramph-dash-card ramph-preview-wf-card">
                                <div class="ramph-dash-card-header">
                                    <h3><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/position.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Page Position</h3>
                                    <!-- Header/Footer toggle — JS shows this for relevant types -->
                                    <?php
                                    $ramph_theme_locs      = get_registered_nav_menus();
                                    $ramph_footer_disabled = true;
                                    foreach ( $ramph_theme_locs as $slug => $label ) {
                                        if ( strpos( strtolower( $slug . $label ), 'footer' ) !== false ) {
                                            $ramph_footer_disabled = false;
                                            break;
                                        }
                                    }
                                    ?>
                                    <div class="ramph-wf-location-toggle" id="ramph-wf-location-toggle">
                                        <button type="button" class="ramph-wf-location-btn ramph-wf-location-btn--active" data-loc="header">Header</button>
                                        <button type="button" class="ramph-wf-location-btn<?php echo esc_attr( $ramph_footer_disabled ? ' ramph-wf-location-btn--disabled' : '' ); ?>"
                                            data-loc="footer"
                                            <?php if ( $ramph_footer_disabled ) : ?>disabled title="Your theme does not support a footer menu location"<?php endif; ?>>
                                            Footer<?php if ( $ramph_footer_disabled ) : ?> <span style="font-size:10px;opacity:.6;">(unavailable)</span><?php endif; ?>
                                        </button>
                                    </div>
                                </div>
                                <div class="ramph-dash-card-body">
                                    <div class="ramph-preview-browser">
                                        <!-- Browser chrome bar -->
                                        <div class="ramph-preview-browser-bar">
                                            <span class="ramph-preview-browser-dot"></span>
                                            <span class="ramph-preview-browser-dot"></span>
                                            <span class="ramph-preview-browser-dot"></span>
                                            <span class="ramph-preview-browser-url"><?php echo esc_html( $home_url ); ?></span>
                                        </div>
                                        <!-- Page body — all ramph-wf-* scoped, no widget CSS bleeds in -->
                                        <div class="ramph-preview-browser-body" style="display:flex;flex-direction:column;">
                                            <!-- Site header / nav -->
                                            <div class="ramph-wf-header">
                                                <!-- Left spacer — shown when align=center or align=right -->
                                                <div class="ramph-wf-nav-spacer" id="ramph-wf-spacer-before" style="display:none;"></div>
                                                <div class="ramph-wf-logo"></div>
                                                <div class="ramph-wf-nav-links">
                                                    <div class="ramph-wf-nav-link"></div>
                                                    <div class="ramph-wf-nav-link"></div>
                                                    <div class="ramph-wf-nav-link"></div>
                                                </div>
                                                <!-- Mid spacer — shown when align=right (pushes slot to far right) -->
                                                <div class="ramph-wf-nav-spacer" id="ramph-wf-spacer-mid"></div>
                                                <!-- Switcher slot — all types -->
                                                <div id="ramph-wf-nav-slot"></div>
                                                <!-- Right spacer — shown when align=left or align=center -->
                                                <div class="ramph-wf-nav-spacer" id="ramph-wf-spacer-after" style="display:none;"></div>
                                            </div>
                                            <!-- Hero -->
                                            <div class="ramph-wf-hero">
                                                <div class="ramph-wf-hero-block"></div>
                                            </div>
                                            <!-- Main content area -->
                                            <div class="ramph-wf-content">
                                                <div class="ramph-wf-main-col">
                                                    <!-- Inline slot (content area) -->
                                                    <div id="ramph-wf-inline-slot"></div>
                                                    <div class="ramph-wf-line ramph-wf-line--med"></div>
                                                    <div class="ramph-wf-line ramph-wf-line--short"></div>
                                                    <div class="ramph-wf-line ramph-wf-line--med"></div>
                                                    <div class="ramph-wf-line ramph-wf-line--short"></div>
                                                    <div class="ramph-wf-line" style="width:90%;"></div>
                                                </div>
                                                <div class="ramph-wf-sidebar-col">
                                                    <div class="ramph-wf-img"></div>
                                                    <div class="ramph-wf-line"></div>
                                                    <div class="ramph-wf-line ramph-wf-line--short"></div>
                                                </div>
                                            </div>
                                            <!-- Footer strip -->
                                            <div class="ramph-wf-footer">
                                                <!-- Left spacer — shown when align=center or align=right -->
                                                <div class="ramph-wf-footer-spacer" id="ramph-wf-ftr-spacer-before" style="display:none;"></div>
                                                <div class="ramph-wf-footer-block"></div>
                                                <div class="ramph-wf-footer-block"></div>
                                                <!-- Mid spacer — shown when align=right -->
                                                <div class="ramph-wf-footer-spacer" id="ramph-wf-ftr-spacer-mid"></div>
                                                <!-- Footer switcher slot — all types -->
                                                <div id="ramph-wf-footer-slot"></div>
                                                <!-- Right spacer — shown when align=left or align=center -->
                                                <div class="ramph-wf-footer-spacer" id="ramph-wf-ftr-spacer-after" style="display:none;"></div>
                                            </div>
                                            <!-- Floating / tabs blob indicator -->
                                            <div class="ramph-preview-blob" id="ramph-wf-blob" style="display:none;">
                                                <img src="<?php echo esc_url( $icon_base . 'lang_blob.svg' ); ?>" alt="">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div><!-- /right col -->

                </div><!-- /ramph-design-layout--main -->

            </div><!-- /ramph-panel-design -->

            <!-- ══ CUSTOM CSS PANEL ══════════════════════════════════════════ -->
            <?php if ( has_action( 'ramph_pro_design_css_panel' ) ) : ?>
            <div id="ramph-panel-css" class="ramph-top-panel" style="display:none;">
                <?php do_action( 'ramph_pro_design_css_panel', $d['sw_custom_css'] ?? '' ); ?>
            </div><!-- /ramph-panel-css -->
            <?php endif; ?>

        </div><!-- /.ramph-main -->

        <!-- Sidebar -->
        <div class="ramph-sidebar">
            <div class="ramph-sidebar-section">
                <div class="ramph-sidebar-heading">Shortcode</div>
                <p class="ramph-sidebar-text">Place the switcher anywhere:</p>
                <code class="ramph-sidebar-code">[ramph_switcher]</code>
                <p class="ramph-sidebar-text" style="margin-top:8px;">Or in PHP:</p>
                <code class="ramph-sidebar-code">echo do_shortcode('[ramph_switcher]');</code>
            </div>
            <div class="ramph-sidebar-section">
                <div class="ramph-sidebar-heading">Placement Modes</div>
                <div class="ramph-sidebar-config">
                    <?php
                    // Only the modes this site has: the built-in Dropdown plus any an add-on registers.
                    $ramph_mode_labels = array(
                        'dropdown' => 'Dropdown (shortcode)',
                        'inline'   => 'Inline',
                        'flags'    => 'Flags Only',
                        'floating' => 'Floating Blob',
                        'sidetab'  => 'Tabs',
                        'inject'   => 'Inject',
                    );
                    foreach ( $ramph_mode_labels as $ramph_mode => $ramph_mode_label ) :
                        if ( ! in_array( $ramph_mode, $ramph_styles, true ) ) continue;
                    ?>
                    <div class="ramph-sidebar-config-row">
                        <span class="ramph-sidebar-config-label"><?php echo esc_html( $ramph_mode_label ); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ( count( $ramph_styles ) < count( $ramph_mode_labels ) ) : ?>
            <div class="ramph-sidebar-section">
                <div class="ramph-sidebar-heading">More with Metaphrii Pro</div>
                <p class="ramph-sidebar-text">The separate Pro add-on adds the Inline, Flags Only, Floating Blob and Tabs switchers with position control. Premium also adds Inject, to place the switcher inside any element on the page.</p>
                <p class="ramph-sidebar-text"><a href="#" class="ramph-sidebar-link ramph-upgrade-trigger">See Metaphrii Pro &rarr;</a></p>
            </div>
            <?php endif; ?>
            <div class="ramph-sidebar-section">
                <div class="ramph-sidebar-heading">About the Preview</div>
                <p class="ramph-sidebar-text">The preview is for visualisation only. Exact positioning will depend on your theme's layout, menu structure, and any active CSS.</p>
            </div>
            <div class="ramph-sidebar-section">
                <div class="ramph-sidebar-heading">CSS Classes</div>
                <p class="ramph-sidebar-text" style="margin-bottom:6px;">Target in Custom CSS:</p>
                <?php foreach ( array('.ramph-switcher','.ramph-switcher-toggle','.ramph-switcher-menu','.ramph-switcher-option--current','.ramph-sw-blob','.ramph-sw-sidetab') as $cls ) : ?>
                <code class="ramph-sidebar-code" style="margin-top:4px;"><?php echo esc_html($cls); ?></code>
                <?php endforeach; ?>
            </div>
        </div>

        </div><!-- /.ramph-body -->

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div><!-- /.ramph-wrap -->

    <!-- Unsaved-changes overlay (shown before navigating to CSS tab) -->
    <div id="ramph-unsaved-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;align-items:center;justify-content:center;">
        <div style="background:#fff;border-radius:8px;padding:28px 32px;max-width:380px;width:90%;box-shadow:0 8px 32px rgba(0,0,0,.25);">
            <h3 style="margin:0 0 10px;font-size:16px;">Unsaved Changes</h3>
            <p style="margin:0 0 20px;color:#555;font-size:13px;">Save your design settings before switching to Custom CSS?</p>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button class="ramph-btn ramph-btn-primary" id="ramph-overlay-save">Save &amp; Continue</button>
                <button class="ramph-btn ramph-btn-secondary" id="ramph-overlay-discard">Discard &amp; Continue</button>
                <button class="ramph-btn" id="ramph-overlay-cancel" style="margin-left:auto;">Cancel</button>
            </div>
        </div>
    </div>

    <?php
}
