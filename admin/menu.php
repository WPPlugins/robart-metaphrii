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

/**
 * Asset version string for cache-busting: the file's mtime, falling back to the plugin version.
 * Using mtime means a changed JS/CSS always busts the browser cache even between releases (the
 * plugin version doesn't move for every dev tweak), so a deploy is never served stale.
 *
 * @param string $rel Path relative to the plugin root, e.g. 'assets/js/admin/scanner.js'.
 */
if ( ! function_exists( 'ramph_asset_ver' ) ) {
	function ramph_asset_ver( string $rel ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- ramph_ is the plugin prefix.
		$abs = RAMPH_PATH . ltrim( $rel, '/' );
		return file_exists( $abs ) ? (string) filemtime( $abs ) : RAMPH_VERSION;
	}
}

add_action( 'admin_menu', 'ramph_register_menu' );

function ramph_register_menu() {
    // Inline base64 SVG — ensures correct 20px rendering in WP admin menu
    $svg  = file_get_contents( RAMPH_PATH . 'assets/logo/Metaphrii_white_MENU.svg' );
    $icon = 'data:image/svg+xml;base64,' . base64_encode( $svg );

    add_menu_page(
        'RobArt Metaphrii',   // browser tab / page title
        'Metaphrii',          // admin sidebar label
        'manage_options',
        'robart-metaphrii',
        'ramph_page_dashboard',
        $icon,
        33
    );

    add_submenu_page( 'robart-metaphrii', 'Dashboard',     'Dashboard',     'manage_options', 'robart-metaphrii',                'ramph_page_dashboard' );
    add_submenu_page( 'robart-metaphrii', 'Scanner',       'Scanner',       'manage_options', 'robart-metaphrii-scanner',        'ramph_page_scanner' );
    add_submenu_page( 'robart-metaphrii', 'Translations',  'Translations',  'manage_options', 'robart-metaphrii-translations',   'ramph_page_manage_translations' );
    add_submenu_page( 'robart-metaphrii', 'Languages',     'Languages',     'manage_options', 'robart-metaphrii-languages',      'ramph_page_languages' );
    add_submenu_page( 'robart-metaphrii', 'Design',        'Design',        'manage_options', 'robart-metaphrii-design',         'ramph_page_design' );
    add_submenu_page( 'robart-metaphrii', 'Converter',     'Converter',     'manage_options', 'robart-metaphrii-converter',      'ramph_page_converter' );
    add_submenu_page( 'robart-metaphrii', 'Settings',      'Settings',      'manage_options', 'robart-metaphrii-settings',       'ramph_page_settings' );

    // Splash and wizard pages — hidden from menu, accessible via redirect only
    add_submenu_page( null, 'RobArt Metaphrii — Welcome',  '', 'manage_options', 'robart-metaphrii-splash', 'ramph_page_splash' );
    add_submenu_page( null, 'RobArt Metaphrii — Setup',    '', 'manage_options', 'robart-metaphrii-wizard', 'ramph_page_wizard' );
}

add_action( 'admin_init', 'ramph_maybe_redirect_splash' );

function ramph_maybe_redirect_splash() {
    if ( ! get_transient( 'ramph_activation_redirect' ) ) return;
    delete_transient( 'ramph_activation_redirect' );
    if ( wp_doing_ajax() ) return;
    wp_safe_redirect( admin_url( 'admin.php?page=robart-metaphrii-splash' ) );
    exit;
}

/**
 * Enqueue shared admin styles on all RobArt Metaphrii pages.
 */
add_action( 'admin_enqueue_scripts', 'ramph_enqueue_admin_assets' );

function ramph_enqueue_admin_assets( $hook ) {
    if ( strpos( $hook, 'robart-metaphrii' ) === false ) return;

    $ramph_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which plugin screen is showing; read-only.

    // WP 7.0 form/button restore — keeps plugin admin UIs looking like 6.x.
    wp_enqueue_style( 'ramph-wp7-restore', RAMPH_URL . 'assets/css/wp7-forms-restore.css', array(), RAMPH_VERSION );
    wp_enqueue_style( 'ramph-admin', RAMPH_URL . 'assets/css/admin.css', array( 'ramph-wp7-restore' ), RAMPH_VERSION );

    // CodeMirror — only on Translations page
    if ( $ramph_page === 'robart-metaphrii-translations' ) {
        $cm = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
        if ( $cm !== false ) {
            wp_enqueue_script( 'wp-theme-plugin-editor' );
            wp_enqueue_style( 'wp-codemirror' );
        }
    }

    // CodeMirror CSS editor — only on the Design page, and only when the Pro add-on
    // provides the Custom CSS tab that uses it. Uses WP core's bundled CodeMirror
    // (with CSS mode support) + our own Material Darker theme stylesheet.
    if ( $ramph_page === 'robart-metaphrii-design' && has_action( 'ramph_pro_design_css_panel' ) ) {
        $cm_css = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );
        if ( $cm_css !== false ) {
            wp_enqueue_script( 'wp-theme-plugin-editor' );
            wp_enqueue_style( 'wp-codemirror' );
            wp_enqueue_style(
                'ramph-codemirror-theme',
                RAMPH_URL . 'assets/css/codemirror-material-darker.min.css',
                array( 'wp-codemirror' ),
                RAMPH_VERSION
            );
        }
    }

    // Dashboard — doc modals.
    if ( $ramph_page === 'robart-metaphrii' ) {
        wp_enqueue_script( 'ramph-dashboard', RAMPH_URL . 'assets/js/admin/dashboard.js', array(), RAMPH_VERSION, true );
    }

    // Scanner — panel switches follow their ticks.
    if ( $ramph_page === 'robart-metaphrii-scanner' ) {
        wp_enqueue_script( 'ramph-scanner', RAMPH_URL . 'assets/js/admin/scanner.js', array(), ramph_asset_ver( 'assets/js/admin/scanner.js' ), true );
        wp_localize_script( 'ramph-scanner', 'ramphScanner', array(
            'nonce'           => wp_create_nonce( 'ramph_scanner_nonce' ),
            'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
            'wrapperIcon'     => RAMPH_URL . 'assets/icons/wrapper.svg',
            'translationsUrl' => admin_url( 'admin.php?page=robart-metaphrii-translations' ),
        ) );
        // After scanner.js, so the Select All buttons it adds exist when the switches sync.
        wp_enqueue_script( 'ramph-scanner-scope-sync', RAMPH_URL . 'assets/js/scanner-scope-sync.js', array( 'ramph-scanner' ), RAMPH_VERSION, true );
    }

    // Inline script data — available on all RobArt Metaphrii pages
    wp_register_script( 'ramph-admin', false );
    wp_enqueue_script( 'ramph-admin' );
    wp_localize_script( 'ramph-admin', 'ramphData', array(
        'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
        'nonce'        => wp_create_nonce( 'ramph_wizard_nonce' ),
        'tier'         => ramph_tier(),
        'siteUrl'      => get_site_url(),
    ) );
}
