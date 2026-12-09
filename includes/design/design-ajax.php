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
// ── Save design settings ───────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_save_design', 'ramph_ajax_save_design' );

function ramph_ajax_save_design() {
    check_ajax_referer( 'ramph_design_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );

    $allowed_placements = array( 'shortcode', 'floating', 'sidetab', 'menu' );
    $allowed_positions  = array( 'bottom-right', 'bottom-left', 'top-right', 'top-left', 'middle-right', 'middle-left' );
    $allowed_formats    = array( 'english', 'native', 'both', 'code' );
    $allowed_flag_sizes = array( 'small', 'medium', 'large' );
    $allowed_styles     = ramph_switcher_styles(); // 'dropdown' + any an add-on registers

    $settings = get_option( 'ramph_settings', array() );

    // Switcher style
    $style = isset( $_POST['switcher_style'] ) ? sanitize_text_field( wp_unslash( $_POST['switcher_style'] ) ) : 'dropdown';
    if ( ! in_array( $style, $allowed_styles, true ) ) $style = 'dropdown';
    $settings['switcher_style'] = $style;

    // Placement — the shortcode, or a fixed-position style that is registered
    $placement = isset( $_POST['sw_placement'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_placement'] ) ) : 'shortcode';
    if ( ! in_array( $placement, $allowed_placements, true ) ) $placement = 'shortcode';
    if ( 'shortcode' !== $placement && ! in_array( $placement, $allowed_styles, true ) ) $placement = 'shortcode';
    $settings['sw_placement'] = $placement;

    // Position (used by the fixed-position styles)
    $position = isset( $_POST['sw_position'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_position'] ) ) : 'bottom-right';
    if ( ! in_array( $position, $allowed_positions, true ) ) $position = 'bottom-right';
    $settings['sw_position'] = $position;

    // Pop-out direction for the floating blob's language menu.
    $popout = isset( $_POST['sw_popout'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_popout'] ) ) : 'auto';
    if ( ! in_array( $popout, array( 'auto', 'up', 'down' ), true ) ) $popout = 'auto';
    $settings['sw_popout'] = $popout;

    // Add-on fields (Pro: inject selector, offsets, custom CSS) — see pro/design.php
    $settings = (array) apply_filters( 'ramph_design_save_settings', $settings );

    // Name format
    $name_format = isset( $_POST['sw_name_format'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_name_format'] ) ) : 'english';
    $settings['sw_name_format'] = in_array( $name_format, $allowed_formats, true ) ? $name_format : 'english';

    // Separator
    $allowed_separators = array( 'pipe', 'slash', 'dot', 'dash', 'space' );
    $separator = sanitize_text_field( wp_unslash( $_POST['sw_separator'] ?? 'pipe' ) );
    $settings['sw_separator'] = in_array( $separator, $allowed_separators, true ) ? $separator : 'pipe';

    // Flag size
    $flag_size = isset( $_POST['sw_flag_size'] ) ? sanitize_text_field( wp_unslash( $_POST['sw_flag_size'] ) ) : 'medium';
    $settings['sw_flag_size'] = in_array( $flag_size, $allowed_flag_sizes, true ) ? $flag_size : 'medium';

    // Colours — sanitize hex
    foreach ( array( 'sw_bg', 'sw_text', 'sw_border', 'sw_active_bg', 'sw_active_text' ) as $key ) {
        if ( isset( $_POST[ $key ] ) ) {
            $val = sanitize_hex_color( wp_unslash( $_POST[ $key ] ) );
            if ( $val ) $settings[ $key ] = $val;
        }
    }

    // Border radius & width
    $settings['sw_radius']       = max( 0, min( 50, intval( wp_unslash( $_POST['sw_radius'] ?? 6 ) ) ) );
    $settings['sw_border_width'] = max( 0, min( 5,  intval( wp_unslash( $_POST['sw_border_width'] ?? 1 ) ) ) );

    // Sidetab sizing
    $settings['sw_tab_width']     = max( 20, min( 60, intval( wp_unslash( $_POST['sw_tab_width'] ?? 32 ) ) ) );
    $settings['sw_tab_icon_size'] = max( 10, min( 28, intval( wp_unslash( $_POST['sw_tab_icon_size'] ?? 14 ) ) ) );

    // Flags mode
    $flags_mode = sanitize_text_field( wp_unslash( $_POST['sw_flags_mode'] ?? 'row' ) );
    $settings['sw_flags_mode'] = in_array( $flags_mode, array( 'row', 'expand' ), true ) ? $flags_mode : 'row';

    // Spacing (inline placement)
    $settings['sw_margin_top']    = max( 0, min( 60, intval( wp_unslash( $_POST['sw_margin_top'] ?? 0 ) ) ) );
    $settings['sw_margin_bottom'] = max( 0, min( 60, intval( wp_unslash( $_POST['sw_margin_bottom'] ?? 0 ) ) ) );
    $settings['sw_padding']       = max( 0, min( 40, intval( wp_unslash( $_POST['sw_padding'] ?? 4 ) ) ) );
    $settings['sw_gap']           = max( 0, min( 40, intval( wp_unslash( $_POST['sw_gap'] ?? 6 ) ) ) );
    $settings['sw_menu_gap']      = max( 0, min( 30, intval( wp_unslash( $_POST['sw_menu_gap'] ?? 4 ) ) ) );
    $allowed_aligns = array( 'left', 'center', 'right' );
    $align = sanitize_text_field( wp_unslash( $_POST['sw_align'] ?? 'right' ) );
    $settings['sw_align'] = in_array( $align, $allowed_aligns, true ) ? $align : 'right';

    // Show flags / show names — JS sends '1' or '0'
    $settings['switcher_show_flags'] = ( '1' === sanitize_key( wp_unslash( $_POST['switcher_show_flags'] ?? '0' ) ) );
    $settings['switcher_show_names'] = ( '1' === sanitize_key( wp_unslash( $_POST['switcher_show_names'] ?? '0' ) ) );

    // Location + side (for dropdown/inline/flags/inject)
    $location = sanitize_text_field( wp_unslash( $_POST['sw_location'] ?? 'header' ) );
    $settings['sw_location'] = in_array( $location, array( 'header', 'footer' ), true ) ? $location : 'header';
    $side = sanitize_text_field( wp_unslash( $_POST['sw_side'] ?? 'right' ) );
    $settings['sw_side'] = in_array( $side, array( 'left', 'right' ), true ) ? $side : 'right';

    update_option( 'ramph_settings', $settings );

    wp_send_json_success( array( 'message' => 'Design saved.' ) );
}

// ── Live preview ───────────────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_design_preview', 'ramph_ajax_design_preview' );

function ramph_ajax_design_preview() {
    check_ajax_referer( 'ramph_design_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );

    // Build a settings array from POST for preview (not saved)
    $d = array(
        'switcher_style'      => sanitize_text_field( wp_unslash( $_POST['switcher_style'] ?? 'dropdown' ) ),
        'sw_placement'        => sanitize_text_field( wp_unslash( $_POST['sw_placement'] ?? 'shortcode' ) ),
        'sw_position'         => sanitize_text_field( wp_unslash( $_POST['sw_position'] ?? 'bottom-right' ) ),
        'sw_popout'           => sanitize_text_field( wp_unslash( $_POST['sw_popout'] ?? 'auto' ) ),
        'sw_offset_x'         => max( 0,   intval( wp_unslash( $_POST['sw_offset_x'] ?? 20 ) ) ),
        'sw_offset_y'         => max( -35, min( 200, intval( wp_unslash( $_POST['sw_offset_y'] ?? 0 ) ) ) ),
        'sw_name_format'      => sanitize_text_field( wp_unslash( $_POST['sw_name_format'] ?? 'english' ) ),
        'sw_separator'        => sanitize_text_field( wp_unslash( $_POST['sw_separator'] ?? 'pipe' ) ),
        'sw_flag_size'        => sanitize_text_field( wp_unslash( $_POST['sw_flag_size'] ?? 'medium' ) ),
        'sw_bg'               => sanitize_hex_color( wp_unslash( $_POST['sw_bg'] ?? '#ffffff' ) ) ?: '#ffffff',
        'sw_text'             => sanitize_hex_color( wp_unslash( $_POST['sw_text'] ?? '#333333' ) ) ?: '#333333',
        'sw_border'           => sanitize_hex_color( wp_unslash( $_POST['sw_border'] ?? '#dddddd' ) ) ?: '#dddddd',
        'sw_active_bg'        => sanitize_hex_color( wp_unslash( $_POST['sw_active_bg'] ?? '#5184b3' ) ) ?: '#5184b3',
        'sw_active_text'      => sanitize_hex_color( wp_unslash( $_POST['sw_active_text'] ?? '#ffffff' ) ) ?: '#ffffff',
        'sw_radius'           => max( 0, min( 50, intval( wp_unslash( $_POST['sw_radius'] ?? 6 ) ) ) ),
        'sw_border_width'     => max( 0, min( 5,  intval( wp_unslash( $_POST['sw_border_width'] ?? 1 ) ) ) ),
        'sw_tab_width'        => max( 20, min( 60, intval( wp_unslash( $_POST['sw_tab_width'] ?? 32 ) ) ) ),
        'sw_tab_icon_size'    => max( 10, min( 28, intval( wp_unslash( $_POST['sw_tab_icon_size'] ?? 14 ) ) ) ),
        'sw_flags_mode'       => in_array( sanitize_text_field( wp_unslash( $_POST['sw_flags_mode'] ?? 'row' ) ), array( 'row', 'expand' ), true ) ? sanitize_text_field( wp_unslash( $_POST['sw_flags_mode'] ?? 'row' ) ) : 'row',
        'switcher_show_flags' => ( '1' === sanitize_key( wp_unslash( $_POST['switcher_show_flags'] ?? '0' ) ) ),
        'switcher_show_names' => ( '1' === sanitize_key( wp_unslash( $_POST['switcher_show_names'] ?? '0' ) ) ),
    );

    $langs = ramph_get_active_languages();

    ob_start();
    ramph_design_render_preview( $d, $langs );
    $html = ob_get_clean();

    wp_send_json_success( array( 'html' => $html ) );
}
