<?php
// Copyright © Rob Art | Illustration 2026
/**
 * The free/Pro seam.
 *
 * The free build ships ONLY this always-Free stub: no licence key entry, no licence-server
 * calls. The real check lives in the Pro package (pro/licence/licence.php), which
 * robart-metaphrii.php loads first when present, so this guarded stub then never loads.
 * Free code asks ramph_tier() and nothing else.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'ramph_tier' ) ) {
    function ramph_tier() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- ramph_ is the plugin prefix.
        return 'free';
    }
}
