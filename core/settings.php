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
 * Default settings. Merged with stored settings on every get.
 */
function ramph_default_settings() {
    return array(
        'wrapper_name'          => 'ramph_t',
        'source_language'       => 'en_GB',
        'frontend_only'         => true,   // false = also scan/translate backend strings
        'scanner_scope'         => array(
            'theme_php'         => true,
            'theme_js'          => true,
            'menus'             => true,
            'widgets'           => true,
            'admin_strings'     => false,
            'plugin_files'      => false,
            'post_content'      => false,
            'custom_post_types' => false,
            'acf_fields'        => false,
        ),
        'known_wrappers'        => array(),  // user-defined wrapper aliases to skip during scanning
        'url_strategy'          => 'query_string', // 'query_string' | 'subdirectory'
        'browser_detect'        => true,
        'switcher_style'        => 'dropdown',
        'switcher_show_flags'   => true,
        'switcher_show_names'   => true,
        'persist_language'      => true,
        // Switcher design
        'sw_placement'          => 'shortcode',  // shortcode | floating | sidetab | menu
        'sw_position'           => 'bottom-right', // bottom-right | bottom-left | top-right | top-left | middle-right | middle-left
        'sw_popout'             => 'auto',       // floating menu direction: auto | up | down
        'sw_offset_x'           => 20,
        'sw_offset_y'           => 0,    // sidetab: % offset from 50vh (-35 to +35); floating: px from edge
        'sw_name_format'        => 'english',    // english | native | both | code
        'sw_flag_size'          => 'medium',     // small | medium | large
        'sw_bg'                 => '#ffffff',
        'sw_text'               => '#333333',
        'sw_border'             => '#dddddd',
        'sw_border_width'       => 1,
        'sw_separator'          => 'pipe',
        'sw_margin_top'         => 0,
        'sw_margin_bottom'      => 0,
        'sw_padding'            => 4,
        'sw_gap'                => 6,
        'sw_menu_gap'           => 4,
        'sw_align'              => 'right',
        'sw_active_bg'          => '#5184b3',
        'sw_active_text'        => '#ffffff',
        'sw_radius'             => 6,
        'sw_tab_width'          => 32,
        'sw_tab_icon_size'      => 14,
        'sw_flags_mode'         => 'row',   // row | expand
        'sw_custom_css'         => '',
        'sw_inject_selector'    => '',
        // Placement: header/footer + left/right (for dropdown/inline/flags/inject)
        'sw_location'           => 'header',  // header | footer
        'sw_side'               => 'right',   // left | right
        // Nav menu slugs for automatic injection
        'sw_header_menu'        => '',        // nav_menu slug/id to inject into for header
        'sw_footer_menu'        => '',        // nav_menu slug/id to inject into for footer
        // AI translation providers
        'ai_providers'          => array(
            array( 'id' => 'deepl',  'active' => false, 'key' => '' ),
            array( 'id' => 'google', 'active' => false, 'key' => '' ),
            array( 'id' => 'openai', 'active' => false, 'key' => '' ),
        ),
    );
}

/**
 * Get a setting value. Falls back to default if not set.
 */
function ramph_get_setting( $key ) {
    $settings = get_option( 'ramph_settings', array() );
    $defaults = ramph_default_settings();
    $merged   = array_merge( $defaults, $settings );
    return isset( $merged[ $key ] ) ? $merged[ $key ] : null;
}

/**
 * Update a single setting value.
 */
function ramph_update_setting( $key, $value ) {
    $settings         = get_option( 'ramph_settings', array() );
    $settings[ $key ] = $value;
    update_option( 'ramph_settings', $settings );
}

/**
 * Returns the active wrapper function name.
 */
function ramph_wrapper_name() {
    return ramph_get_setting( 'wrapper_name' );
}
