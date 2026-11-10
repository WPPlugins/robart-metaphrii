<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — which language-switcher styles a site can use.
 *
 * Metaphrii's built-in switcher is the Dropdown. Other styles are added by an add-on,
 * which registers them here and renders them through the 'ramph_switcher_markup' and
 * 'ramph_nav_switcher_markup' filters:
 *     add_filter( 'ramph_switcher_styles', fn( $styles ) => array_merge( $styles, array( 'inline' ) ) );
 *
 * A saved style that is not registered is shown as the Dropdown (the setting itself is kept).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Registered switcher styles; always includes 'dropdown'. */
function ramph_switcher_styles(): array {
    $styles = array_map( 'sanitize_key', (array) apply_filters( 'ramph_switcher_styles', array( 'dropdown' ) ) );
    return array_values( array_unique( array_merge( array( 'dropdown' ), $styles ) ) );
}

/** The style to show: the saved one if registered, otherwise the Dropdown. */
function ramph_switcher_style(): string {
    $style = sanitize_key( (string) ( ramph_get_setting( 'switcher_style' ) ?: 'dropdown' ) );
    return in_array( $style, ramph_switcher_styles(), true ) ? $style : 'dropdown';
}

/**
 * Where the switcher goes: 'shortcode', or a fixed-position style ('floating', 'sidetab')
 * when that style is registered.
 */
function ramph_switcher_placement(): string {
    $placement = sanitize_key( (string) ( ramph_get_setting( 'sw_placement' ) ?: 'shortcode' ) );
    return ( 'shortcode' === $placement || in_array( $placement, ramph_switcher_styles(), true ) ) ? $placement : 'shortcode';
}
