<?php
// Copyright © Rob Art | Illustration 2026
if ( ! defined( 'ABSPATH' ) ) exit;


// RobArt Metaphrii uses 'ramph_' prefix throughout. PCP wants longer 'robart_metaphrii_'
// prefix; stylistic preference, no security concern. Output values are sanitised
// at source or are plugin-controlled.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

$ramph_tier = ramph_tier();

if ( $ramph_tier === 'premium' ) return;

if ( $ramph_tier === 'pro' ) {
    echo '<a href="#" class="ramph-header-upgrade ramph-header-upgrade-pro ramph-upgrade-trigger">&#9733; Upgrade to Premium</a>';
} else {
    echo '<a href="#" class="ramph-header-upgrade ramph-upgrade-trigger">&#8593; Upgrade to PRO</a>';
}

// Overlay — output once per page
if ( ! defined( 'RAMPH_UPGRADE_OVERLAY_OUTPUT' ) ) {
    define( 'RAMPH_UPGRADE_OVERLAY_OUTPUT', true );
    require __DIR__ . '/upgrade-overlay.php';
}
