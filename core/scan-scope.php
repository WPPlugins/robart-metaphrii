<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — default scan scope (setup wizard + Settings).
 *
 * The free scanner covers theme PHP files, menus, widgets, admin strings, post content and
 * custom post types. An add-on can make more areas available:
 *     add_filter( 'ramph_scope_addon_keys', fn( $keys ) => array_merge( $keys, array( 'acf_fields' ) ) );
 * Add-on areas are listed (with a badge) so people know they exist; they can only be
 * switched on once an add-on has made them available.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Every scope area: key => [ label, description, add-on badge ('' = built in) ].
 */
function ramph_scope_options(): array {
    return array(
        'theme_php'         => array( __( 'Active theme files (PHP)', 'robart-metaphrii' ), __( 'Template and function files in your theme', 'robart-metaphrii' ), '' ),
        'menus'             => array( __( 'Navigation menus', 'robart-metaphrii' ), __( 'Menu item labels', 'robart-metaphrii' ), '' ),
        'widgets'           => array( __( 'Widget titles', 'robart-metaphrii' ), __( 'Sidebar and block widget titles', 'robart-metaphrii' ), '' ),
        'post_content'      => array( __( 'Post content', 'robart-metaphrii' ), __( 'Body content of pages and posts', 'robart-metaphrii' ), '' ),
        'custom_post_types' => array( __( 'Custom post types', 'robart-metaphrii' ), __( 'Content from any registered post type', 'robart-metaphrii' ), '' ),
        'admin_strings'     => array( __( 'Admin UI strings', 'robart-metaphrii' ), __( 'Labels, buttons, notices in the WP admin', 'robart-metaphrii' ), '' ),
        'theme_js'          => array( __( 'Active theme files (JS)', 'robart-metaphrii' ), __( 'JavaScript files in your theme', 'robart-metaphrii' ), 'PRO' ),
        'plugin_files'      => array( __( 'Active plugin files', 'robart-metaphrii' ), __( 'PHP/JS files in other active plugins', 'robart-metaphrii' ), 'PRO' ),
        'acf_fields'        => array( __( 'ACF fields', 'robart-metaphrii' ), __( 'Advanced Custom Fields content', 'robart-metaphrii' ), 'PRO' ),
    );
}

/** Scope keys that can be switched on: the built-in ones plus any an add-on makes available. */
function ramph_scope_available_keys(): array {
    $built_in = array();
    foreach ( ramph_scope_options() as $key => $opt ) {
        if ( '' === $opt[2] ) $built_in[] = $key;
    }
    $extra = array_map( 'sanitize_key', (array) apply_filters( 'ramph_scope_addon_keys', array() ) );
    return array_values( array_unique( array_merge( $built_in, $extra, array( 'ramph_strings' ) ) ) );
}
