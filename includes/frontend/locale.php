<?php
// Copyright © Rob Art | Illustration 2026
if ( ! defined( 'ABSPATH' ) ) exit;


// RobArt Metaphrii uses 'ramph_' prefix throughout. PCP wants longer 'robart_metaphrii_'
// prefix; stylistic preference, no security concern.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

/**
 * Switches WordPress's locale to the visitor's chosen language on the front end.
 *
 * Effects: installed language packs (.mo files) for WordPress, the theme and plugins
 * load in that language, and <html lang="…"> is correct for search engines and screen
 * readers. Metaphrii's own translations still take priority (includes/frontend/gettext.php).
 * The admin area is never switched. Turn off with the 'switch_locale' setting = false.
 */

/**
 * Metaphrii language code → WordPress locale.
 * 'en_gb' → 'en_GB'; 'el' → 'el'. If that exact locale has no language pack installed
 * but its base language does (el_GR → el), the base is used.
 */
function ramph_wp_locale_for( string $code ): string {
    $code = strtolower( $code );
    if ( str_contains( $code, '_' ) ) {
        list( $lang, $region ) = explode( '_', $code, 2 );
        $locale = $lang . '_' . strtoupper( $region );
    } else {
        $lang   = $code;
        $locale = $code;
    }

    $installed = get_available_languages();
    if ( ! in_array( $locale, $installed, true ) && in_array( $lang, $installed, true ) ) {
        return $lang;
    }
    return $locale;
}

function ramph_filter_locale( $locale ) {
    static $result = null;
    static $busy   = false;

    // Admin screens, and the login / register / password screens (WordPress has its own
    // language picker there), keep WordPress's language.
    if ( is_admin() || ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) ) {
        return $locale;
    }
    if ( null !== $result ) {
        return $result;
    }
    if ( $busy ) {
        // Re-entered while working it out — answer with WordPress's own locale.
        return $locale;
    }

    $enabled = ramph_get_setting( 'switch_locale' );
    if ( null !== $enabled && ! $enabled ) {
        return $locale;
    }
    if ( ! ramph_tables_ready() ) {
        return $locale;
    }

    $busy   = true;
    $lang   = ramph_current_language();
    $source = ramph_get_source_language();
    $result = ( $source && strtolower( $source['code'] ) === $lang ) ? $locale : ramph_wp_locale_for( $lang );
    $busy   = false;

    return $result;
}
add_filter( 'locale', 'ramph_filter_locale' );
