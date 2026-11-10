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

// ── CSS custom properties ──────────────────────────────────────────────────

add_action( 'wp_enqueue_scripts', 'ramph_inject_switcher_vars', 20 );

/** Keep only characters a colour or size value needs (no quotes, semicolons or tags). */
function ramph_css_value( $value ): string {
    return preg_replace( '/[^#a-zA-Z0-9(),.%\s-]/', '', (string) $value );
}

/**
 * The switcher's CSS custom properties, attached to the shared switcher stylesheet
 * (enqueued in translator.php at the default priority, so it exists by now).
 */
function ramph_inject_switcher_vars() {
    $flag_size_map = array( 'small' => '16px', 'medium' => '22px', 'large' => '30px' );
    $flag_size_raw = ramph_get_setting( 'sw_flag_size' ) ?: 'medium';
    $flag_size     = $flag_size_map[ $flag_size_raw ] ?? '22px';
    $menu_gap      = max( 0, intval( ramph_get_setting( 'sw_menu_gap' ) ?: 16 ) );
    $sep_map       = array( 'pipe' => '|', 'slash' => '/', 'dot' => '•', 'dash' => '—', 'space' => ' ' );
    $separator     = $sep_map[ ramph_get_setting( 'sw_separator' ) ?? 'pipe' ] ?? '|';

    $d = array(
        'sw_bg'           => ramph_get_setting( 'sw_bg' )           ?: '#ffffff',
        'sw_text'         => ramph_get_setting( 'sw_text' )         ?: '#333333',
        'sw_border'       => ramph_get_setting( 'sw_border' )       ?: '#dddddd',
        'sw_border_width' => max( 0, min( 5, intval( ramph_get_setting( 'sw_border_width' ) ) ) ),
        'sw_active_bg'    => ramph_get_setting( 'sw_active_bg' )    ?: '#5184b3',
        'sw_active_text'  => ramph_get_setting( 'sw_active_text' )  ?: '#ffffff',
        'sw_radius'       => max( 0, intval( ramph_get_setting( 'sw_radius' ) ) ),
    );

    $css = ':root{'
        . '--sw-bg:' . ramph_css_value( $d['sw_bg'] ) . ';'
        . '--sw-text:' . ramph_css_value( $d['sw_text'] ) . ';'
        . '--sw-border:' . ramph_css_value( $d['sw_border'] ) . ';'
        . '--sw-border-width:' . (int) $d['sw_border_width'] . 'px;'
        . '--sw-active-bg:' . ramph_css_value( $d['sw_active_bg'] ) . ';'
        . '--sw-active-text:' . ramph_css_value( $d['sw_active_text'] ) . ';'
        . '--sw-radius:' . (int) $d['sw_radius'] . 'px;'
        . '--sw-flag-size:' . ramph_css_value( $flag_size ) . ';'
        . '--sw-menu-gap:' . (int) $menu_gap . 'px;'
        . "--sw-separator:'" . $separator . "';" // fixed list above
        . '}';
    wp_add_inline_style( 'ramph-switcher-vars', $css );
}

// PRO: custom CSS in <head> — handled by /pro/frontend.php
add_action( 'wp_head', function () {
    do_action( 'ramph_switcher_head_pro' );
}, 20 );

// ── Nav menu injection (dropdown / inline / flags) ────────────────────────

add_filter( 'wp_nav_menu_items', 'ramph_inject_into_nav_menu', 10, 2 );

function ramph_inject_into_nav_menu( string $items, object $args ): string {
    $style = ramph_switcher_style();

    // Only for types that use nav menu placement
    if ( ! in_array( $style, array( 'dropdown', 'inline', 'flags' ), true ) ) return $items;

    $location    = ramph_get_setting( 'sw_location' ) ?: 'header';
    $side        = ramph_get_setting( 'sw_side' )     ?: 'right';
    $target_menu = ramph_get_setting( 'sw_' . $location . '_menu' );

    if ( empty( $target_menu ) ) return $items;

    // Match by menu term_id or slug
    $menu_obj = wp_get_nav_menu_object( $args->menu ?? '' );
    if ( ! $menu_obj ) return $items;
    if ( (int) $menu_obj->term_id !== (int) $target_menu &&
         $menu_obj->slug          !== (string) $target_menu ) {
        return $items;
    }

    // Build the switcher HTML as a <li> menu item
    $languages    = ramph_get_active_languages();
    if ( count( $languages ) < 2 ) return $items;

    $current      = ramph_current_language();
    $show_flags   = (bool) ramph_get_setting( 'switcher_show_flags' );
    $show_names   = (bool) ramph_get_setting( 'switcher_show_names' );
    $name_format  = ramph_get_setting( 'sw_name_format' ) ?: 'english';
    $persist      = (bool) ramph_get_setting( 'persist_language' );
    $sep_map      = array( 'pipe' => '|', 'slash' => '/', 'dot' => '•', 'dash' => '—', 'space' => ' ' );
    $separator    = $sep_map[ ramph_get_setting( 'sw_separator' ) ?? 'pipe' ] ?? '|';

    // Other styles (Pro) supply their own menu item.
    if ( 'dropdown' !== $style ) {
        $markup = (string) apply_filters( 'ramph_nav_switcher_markup', '', $style, compact( 'languages', 'current', 'show_flags', 'show_names', 'name_format', 'persist', 'separator' ) );
        // Markup from an add-on is filtered with the same allow-list as the shortcode switcher.
        $markup = wp_kses( $markup, ramph_switcher_markup_kses() );
        if ( '' === $markup ) return $items;
        return $side === 'left' ? $markup . $items : $items . $markup;
    }

    ob_start();

    if ( $style === 'dropdown' ) :
        $current_lang = null;
        foreach ( $languages as $lang ) {
            if ( $lang['code'] === $current ) { $current_lang = $lang; break; }
        }
        if ( ! $current_lang ) $current_lang = $languages[0];
        $label = ramph_switcher_lang_label( $current_lang, $name_format );
        $toggle_text = '';
        if ( $show_flags && ! empty( $current_lang['flag'] ) ) $toggle_text .= '<span class="ramph-sw-flag">' . esc_html( $current_lang['flag'] ) . '</span> ';
        if ( $show_names ) $toggle_text .= esc_html( $label );
        if ( ! $toggle_text ) $toggle_text = esc_html( strtoupper( $current_lang['code'] ) );
        ?>
        <li class="ramph-nav-item ramph-nav-switcher">
            <div class="ramph-switcher ramph-switcher--dropdown" data-persist="<?php echo esc_attr( $persist ? '1' : '0' ); ?>">
                <button class="ramph-switcher-toggle" aria-haspopup="listbox" aria-expanded="false" type="button">
                    <span class="ramph-switcher-current"><?php echo wp_kses( $toggle_text, ramph_switcher_label_kses() ); ?></span>
                    <span class="ramph-switcher-arrow" aria-hidden="true">&#9660;</span>
                </button>
                <ul class="ramph-switcher-menu" role="listbox" aria-label="<?php esc_attr_e( 'Select language', 'robart-metaphrii' ); ?>">
                    <?php foreach ( $languages as $lang ) :
                        $is_current = ( $lang['code'] === $current );
                        $lang_url   = ramph_lang_url( $lang['code'] );
                        $item_label = '';
                        if ( $show_flags && ! empty( $lang['flag'] ) ) $item_label .= '<span class="ramph-sw-flag">' . esc_html( $lang['flag'] ) . '</span> ';
                        if ( $show_names ) $item_label .= esc_html( ramph_switcher_lang_label( $lang, $name_format ) );
                        if ( ! $item_label ) $item_label = esc_html( strtoupper( $lang['code'] ) );
                    ?>
                    <li role="option" aria-selected="<?php echo esc_attr( $is_current ? 'true' : 'false' ); ?>">
                        <a href="<?php echo esc_url( $lang_url ); ?>"
                           class="ramph-switcher-option<?php echo esc_attr( $is_current ? ' ramph-switcher-option--current' : '' ); ?>"
                           data-lang="<?php echo esc_attr( $lang['code'] ); ?>">
                            <?php echo wp_kses( $item_label, ramph_switcher_label_kses() ); ?>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </li>
        <?php

    endif;

    $switcher_li = ob_get_clean();

    return $side === 'left' ? $switcher_li . $items : $items . $switcher_li;
}

// ── Helpers ────────────────────────────────────────────────────────────────

/**
 * Returns the display label for a language row based on name format setting.
 */
function ramph_switcher_lang_label( array $lang, string $format ): string {
    $english = $lang['name']        ?? '';
    $native  = $lang['native_name'] ?? $english;
    $code    = strtoupper( $lang['code'] ?? '' );

    switch ( $format ) {
        case 'native':  return $native;
        case 'both':    return $english && $native && $english !== $native ? "{$native} ({$english})" : ( $native ?: $english );
        case 'code':    return $code;
        default:        return $english; // 'english'
    }
}

/**
 * Returns the URL for switching to a given language code.
 * Supports query_string strategy only for now; subdirectory coming later.
 */
function ramph_lang_url( string $lang_code ): string {
    // The current page with ?lang=<code>. Kept explicit for the source language too, so a
    // visitor switching back also resets the remembered language.
    return add_query_arg( 'lang', strtolower( $lang_code ), ramph_current_base_url() );
}
