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

/**
 * Returns the currently active language code.
 * Priority: query string → cookie → source language.
 */
function ramph_current_language(): string {
    static $current = null;
    if ( $current !== null ) return $current;

    $source = ramph_get_setting( 'source_language' ) ?? 'en_gb';

    // Query string takes priority (?lang=fr_fr)
    if ( ! empty( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language choice from a link.
        $requested = sanitize_key( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
        // Validate against active languages
        $active_codes = array_column( ramph_get_active_languages(), 'code' );
        if ( in_array( $requested, $active_codes, true ) ) {
            $current = $requested;
            return $current;
        }
    }

    // Cookie fallback
    if ( ! empty( $_COOKIE['ramph_lang'] ) ) {
        $cookie_code  = sanitize_key( wp_unslash( $_COOKIE['ramph_lang'] ) );
        $active_codes = $active_codes ?? array_column( ramph_get_active_languages(), 'code' );
        if ( in_array( $cookie_code, $active_codes, true ) ) {
            $current = $cookie_code;
            return $current;
        }
    }

    $current = strtolower( $source );
    return $current;
}

/**
 * Remember a language chosen by URL. When a front-end page is requested with a valid
 * ?lang=, store it in the ramph_lang cookie, so the following pages (whose links carry no
 * ?lang) stay in that language. Server-side, so it works for any switcher — the plugin's
 * own, a theme's custom one, or a plain link — with or without JavaScript.
 */
function ramph_persist_lang_from_query(): void {
    if ( is_admin() || empty( $_GET['lang'] ) || headers_sent() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language choice from a link.
        return;
    }
    $persist = ramph_get_setting( 'persist_language' );
    if ( null !== $persist && ! $persist ) {
        return;
    }
    $code = sanitize_key( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language choice from a link.
    if ( ! in_array( $code, array_column( ramph_get_active_languages(), 'code' ), true ) ) {
        return;
    }
    if ( isset( $_COOKIE['ramph_lang'] ) && sanitize_key( wp_unslash( $_COOKIE['ramph_lang'] ) ) === $code ) {
        return;
    }
    setcookie( 'ramph_lang', $code, array(
        'expires'  => time() + YEAR_IN_SECONDS,
        'path'     => COOKIEPATH ? COOKIEPATH : '/',
        'secure'   => is_ssl(),
        'httponly' => false, // the switcher scripts also read/write it
        'samesite' => 'Lax',
    ) );
    // No need to touch $_COOKIE for this request: ramph_current_language() reads ?lang= first.
}
add_action( 'init', 'ramph_persist_lang_from_query' );

/**
 * Translate a post's content fields using DB lookup by post_id + field.
 * More efficient than text-matching for post content.
 */
function ramph_translate_post_field( string $source, int $post_id, string $field ): string {
    if ( ! ramph_tables_ready() ) return $source;
    if ( empty( $source ) ) return $source;

    $lang_id = ramph_current_language_id();
    if ( ! $lang_id ) return $source;

    $type = ( $field === 'post_title' ) ? 'post_title'
          : ( ( $field === 'post_excerpt' ) ? 'post_excerpt' : 'post_content' );

    // Menu items: the_title is applied with the nav_menu_item's ID, and the scanner
    // stores their labels as 'menu_label' against that same ID.
    if ( 'post_title' === $type && 'nav_menu_item' === get_post_type( $post_id ) ) {
        $type = 'menu_label';
    }

    // Titles, excerpts and menu labels come from the per-request map (no query each).
    if ( 'post_content' !== $type ) {
        // The scanner stores menu labels under the field 'title'; titles/excerpts under their type name.
        $translated = ramph_map_field( $type, $post_id, 'menu_label' === $type ? 'title' : $type );
        return ( null === $translated || '' === $translated ) ? $source : ramph_kses_translation( $translated );
    }

    global $wpdb;
    $translations = esc_sql( ramph_table( 'translations' ) );
    $strings      = esc_sql( ramph_table( 'strings' ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
    $translated = $wpdb->get_var( $wpdb->prepare(
        "SELECT t.translated_text
         FROM {$translations} t
         INNER JOIN {$strings} s ON s.id = t.string_id
         WHERE s.origin_post_id = %d
           AND s.type = %s
           AND t.language_id = %d
           AND t.status = 'complete'
           AND s.status = 'active'
         LIMIT 1",
        $post_id,
        $type,
        intval( $lang_id )
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    if ( $translated === null || $translated === '' ) {
        return $source;
    }
    $translated = ramph_kses_translation( $translated );
    return ( 'post_content' === $type ) ? ramph_restore_line_breaks( $translated, $source ) : $translated;
}

/**
 * The translation editor (a contenteditable box) stores pasted line breaks as <br>.
 * Post content keeps its paragraphs as plain newlines, which WordPress turns into
 * <p> on output — so when the source has no <br> of its own, put the newlines back.
 */
function ramph_restore_line_breaks( string $translated, string $source ): string {
    if ( false === stripos( $translated, '<br' ) || false !== stripos( $source, '<br' ) ) {
        return $translated;
    }
    return preg_replace( '~<br\s*/?>~i', "\n", $translated );
}

// ── Content filters ────────────────────────────────────────────────────────

add_filter( 'the_title', 'ramph_filter_title', 10, 2 );
function ramph_filter_title( string $title, $post_id = 0 ): string {
    if ( is_admin() ) return $title;
    if ( ! $post_id ) return $title;
    return ramph_translate_post_field( $title, intval( $post_id ), 'post_title' );
}

// Priority 8: swap in the translated raw content BEFORE do_blocks (9) and wpautop /
// wptexturize (10), so the translation gets the same paragraph formatting as the source.
add_filter( 'the_content', 'ramph_filter_content', 8 );
function ramph_filter_content( string $content ): string {
    if ( is_admin() ) return $content;
    $post_id = get_the_ID();
    if ( ! $post_id ) return $content;
    return ramph_translate_post_field( $content, intval( $post_id ), 'post_content' );
}

add_filter( 'the_excerpt', 'ramph_filter_excerpt', 10 );
function ramph_filter_excerpt( string $excerpt ): string {
    if ( is_admin() ) return $excerpt;
    $post_id = get_the_ID();
    if ( ! $post_id ) return $excerpt;
    return ramph_translate_post_field( $excerpt, intval( $post_id ), 'post_excerpt' );
}

// WooCommerce renders a product's short description through its own
// woocommerce_short_description filter, not the_excerpt — even though the short
// description is stored in post_excerpt. Without this, a translated product short
// description never swaps on the front end. Reuse the excerpt swap (same post_excerpt
// translation rows). Registering the filter is harmless when WooCommerce is inactive:
// the hook simply never fires.
add_filter( 'woocommerce_short_description', 'ramph_filter_excerpt', 10 );

/**
 * Tags allowed in a switcher label: the flag <span> wrapped around an escaped name.
 */
function ramph_switcher_label_kses(): array {
    return array( 'span' => array( 'class' => true, 'aria-hidden' => true ) );
}

/**
 * Tags and attributes a switcher style may print. Markup supplied through the
 * ramph_switcher_markup filter is passed through wp_kses() with this list, so
 * nothing outside it (scripts, event handlers) reaches the page.
 */
function ramph_switcher_markup_kses(): array {
    $common = array(
        'class' => true, 'id' => true, 'role' => true, 'title' => true, 'style' => true,
        'aria-label' => true, 'aria-hidden' => true, 'aria-expanded' => true, 'aria-haspopup' => true,
        'aria-controls' => true, 'aria-current' => true, 'aria-selected' => true,
        'data-lang' => true, 'data-persist' => true, 'data-selector' => true, 'data-side' => true,
    );
    return array(
        'div'      => $common,
        'nav'      => $common,
        'ul'       => $common,
        'li'       => $common,
        'span'     => $common,
        'template' => $common,
        'a'        => $common + array( 'href' => true, 'hreflang' => true, 'lang' => true ),
        'button'   => $common + array( 'type' => true ),
        'img'      => $common + array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true ),
    );
}

/**
 * Outputs the language switcher.
 * Registered as shortcode [ramph_switcher].
 */
function ramph_render_switcher( $atts = array() ): string {
    $languages = ramph_get_active_languages();
    if ( count( $languages ) < 2 ) return '';

    $style      = ramph_switcher_style();
    $show_flags = (bool) ( ramph_get_setting( 'switcher_show_flags' ) ?? true );
    $show_names = (bool) ( ramph_get_setting( 'switcher_show_names' ) ?? true );
    $persist    = (bool) ( ramph_get_setting( 'persist_language' )    ?? true );
    $current    = ramph_current_language();
    $sep_map    = array( 'pipe' => '|', 'slash' => '/', 'dot' => '•', 'dash' => '—', 'space' => ' ' );
    $separator  = $sep_map[ ramph_get_setting( 'sw_separator' ) ?? 'pipe' ] ?? '|';

    // Build the current page URL base (strip existing lang param)
    $page_url = remove_query_arg( 'lang' );

    // Other styles (Pro) supply their own markup; the built-in style is the dropdown.
    if ( 'dropdown' !== $style ) {
        $markup = (string) apply_filters( 'ramph_switcher_markup', '', $style, compact( 'languages', 'current', 'show_flags', 'show_names', 'persist', 'separator', 'page_url' ) );
        if ( '' !== $markup ) return wp_kses( $markup, ramph_switcher_markup_kses() );
    }

    ob_start();

    // Dropdown
        // Find current language display data
        $current_lang = null;
        foreach ( $languages as $lang ) {
            if ( $lang['code'] === $current ) {
                $current_lang = $lang;
                break;
            }
        }
        if ( ! $current_lang ) $current_lang = $languages[0];

        $current_label = '';
        if ( $show_flags ) $current_label .= '<span class="ramph-sw-flag">' . esc_html( $current_lang['flag'] ) . '</span> ';
        if ( $show_names ) $current_label .= esc_html( $current_lang['name'] );
        if ( ! $current_label ) $current_label = esc_html( strtoupper( $current_lang['code'] ) );
        ?>
        <div class="ramph-switcher ramph-switcher--dropdown" data-persist="<?php echo esc_attr( $persist ? '1' : '0' ); ?>">
            <button class="ramph-switcher-toggle" aria-haspopup="listbox" aria-expanded="false" type="button">
                <span class="ramph-switcher-current"><?php echo wp_kses( $current_label, ramph_switcher_label_kses() ); ?></span>
                <span class="ramph-switcher-arrow" aria-hidden="true">&#9660;</span>
            </button>
            <ul class="ramph-switcher-menu" role="listbox" aria-label="Select language">
                <?php foreach ( $languages as $lang ) :
                    $is_current = ( $lang['code'] === $current );
                    $lang_url   = add_query_arg( 'lang', $lang['code'], $page_url );
                    $label      = '';
                    if ( $show_flags ) $label .= '<span class="ramph-sw-flag">' . esc_html( $lang['flag'] ) . '</span> ';
                    if ( $show_names ) $label .= esc_html( $lang['name'] );
                    if ( ! $label )    $label  = esc_html( strtoupper( $lang['code'] ) );
                ?>
                <li role="option" aria-selected="<?php echo esc_attr( $is_current ? 'true' : 'false' ); ?>">
                    <a href="<?php echo esc_url( $lang_url ); ?>"
                       class="ramph-switcher-option<?php echo esc_attr( $is_current ? ' ramph-switcher-option--current' : '' ); ?>"
                       data-lang="<?php echo esc_attr( $lang['code'] ); ?>">
                        <?php echo wp_kses( $label, ramph_switcher_label_kses() ); ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

    <?php

    // Module JS is enqueued via wp_enqueue_scripts — nothing inline needed.

    return ob_get_clean();
}
add_shortcode( 'ramph_switcher', 'ramph_render_switcher' );

/** The dropdown's CSS and JS (also used by Pro styles built on the dropdown). */
function ramph_enqueue_dropdown_assets(): void {
    wp_enqueue_style( 'ramph-switcher', RAMPH_URL . 'assets/css/switcher-dropdown.css', array( 'ramph-switcher-vars' ), RAMPH_VERSION );
    wp_enqueue_script( 'ramph-switcher', RAMPH_URL . 'modules/dropdown/switcher-dropdown.js', array(), RAMPH_VERSION, true );
}

/**
 * Enqueue the frontend switcher assets.
 * The built-in Dropdown's CSS is assets/css/switcher-dropdown.css; other styles (Pro) enqueue their own.
 * Its JS is modules/dropdown/switcher-dropdown.js. The chosen language is remembered
 * server-side from ?lang (ramph_persist_lang_from_query), so no cookie script is needed.
 */
add_action( 'wp_enqueue_scripts', function() {
    // Always load shared CSS variables
    wp_enqueue_style( 'ramph-switcher-vars', RAMPH_URL . 'assets/css/switcher-vars.css', array(), RAMPH_VERSION );

    // The built-in dropdown. Other styles (Pro) enqueue their own assets.
    if ( 'dropdown' === ramph_switcher_style() ) {
        ramph_enqueue_dropdown_assets();
    }

    // PRO: custom CSS output — handled by /pro/frontend.php
    do_action( 'ramph_frontend_enqueue_pro' );
} );
