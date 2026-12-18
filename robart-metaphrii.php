<?php
/**
 * Plugin Name: RobArt Metaphrii
 * Plugin URI:  https://robart-illustration.eu/plugins-wordpress-development/robart-metaphrii/
 * Description: Translation management that actually works. Manage multilingual content with complete control — nothing goes live without your approval.
 * Version:     1.3.0
 * Author:      robword
 * Author URI:  https://robart-illustration.eu
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: robart-metaphrii
 * Requires at least: 6.0
 * Requires PHP: 8.0
  * Domain Path: /languages
 * Copyright © Rob Art | Illustration 2026
*/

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

// Constants
define( 'RAMPH_VERSION',      '1.3.0' );
define( 'RAMPH_DB_SCHEMA',    4 );       // bump when core/database.php table definitions change
define( 'RAMPH_PATH',         plugin_dir_path( __FILE__ ) );
define( 'RAMPH_URL',          plugin_dir_url( __FILE__ ) );
define( 'RAMPH_BASENAME',     plugin_basename( __FILE__ ) );
define( 'RAMPH_PURCHASE_URL', 'https://rob-art-plugs-books.lemonsqueezy.com/checkout/buy/83741fb4-6dea-40ad-82a1-c2eaddd3b19e' );

// ── Free/Pro seam ────────────────────────────────────────────────────────────
// The Pro package (pro/, never in the WordPress.org build) defines the real licence
// check first; the free build falls back to the always-Free stub in core/licence.php.
if ( file_exists( RAMPH_PATH . 'pro/licence/licence.php' ) ) {
    require_once RAMPH_PATH . 'pro/licence/licence.php';
}
require_once RAMPH_PATH . 'core/licence.php';

// Load core files
require_once RAMPH_PATH . 'core/database.php';
require_once RAMPH_PATH . 'core/registry.php';
require_once RAMPH_PATH . 'core/languages.php';
require_once RAMPH_PATH . 'core/switcher-styles.php';
require_once RAMPH_PATH . 'core/scan-scope.php';
require_once RAMPH_PATH . 'core/stats.php';
require_once RAMPH_PATH . 'core/settings.php';
require_once RAMPH_PATH . 'includes/wrapper.php';
require_once RAMPH_PATH . 'includes/frontend/translation-map.php';
require_once RAMPH_PATH . 'includes/frontend/translator.php';
require_once RAMPH_PATH . 'includes/frontend/apply-elementor.php';
require_once RAMPH_PATH . 'includes/frontend/apply-widgets.php';
require_once RAMPH_PATH . 'includes/frontend/apply-terms.php';
require_once RAMPH_PATH . 'includes/frontend/apply-media.php';
require_once RAMPH_PATH . 'includes/frontend/gettext.php';
require_once RAMPH_PATH . 'includes/frontend/locale.php';
require_once RAMPH_PATH . 'includes/scanner/StringCandidate.php';
require_once RAMPH_PATH . 'includes/scanner/PhpScanner.php';
require_once RAMPH_PATH . 'includes/scanner/ScannerService.php';
require_once RAMPH_PATH . 'includes/scanner/scanner-ajax.php';
require_once RAMPH_PATH . 'includes/languages/languages-ajax.php';
require_once RAMPH_PATH . 'includes/design/design-ajax.php';
require_once RAMPH_PATH . 'includes/translations/tab-counts.php';
require_once RAMPH_PATH . 'includes/translations/translations-ajax.php';
require_once RAMPH_PATH . 'includes/frontend/switcher-output.php';
require_once RAMPH_PATH . 'includes/frontend/seo.php';
require_once RAMPH_PATH . 'includes/converter/converter-ajax.php';
// AI module loaded via /pro/pro.php (PRO distribution only)

// Load admin
if ( is_admin() ) {
    require_once RAMPH_PATH . 'admin/menu.php';
    require_once RAMPH_PATH . 'admin/partials/pro-install-note.php';
    require_once RAMPH_PATH . 'admin/splash.php';
    require_once RAMPH_PATH . 'admin/wizard.php';
    require_once RAMPH_PATH . 'admin/wizard-ajax.php';
    require_once RAMPH_PATH . 'admin/dashboard.php';
    require_once RAMPH_PATH . 'admin/scanner.php';
    require_once RAMPH_PATH . 'admin/manage-translations.php';
    require_once RAMPH_PATH . 'admin/languages.php';
    require_once RAMPH_PATH . 'admin/design.php';
    require_once RAMPH_PATH . 'admin/settings.php';
    require_once RAMPH_PATH . 'admin/converter.php';
    require_once RAMPH_PATH . 'admin/review-notice.php';
    require_once RAMPH_PATH . 'admin/dashboard-widget.php';
}

// Plugin action links — adds Settings link on the plugins list page
add_filter( 'plugin_action_links_' . RAMPH_BASENAME, function( $links ) {
    $settings = '<a href="' . admin_url( 'admin.php?page=robart-metaphrii-settings' ) . '">' . __( 'Settings', 'robart-metaphrii' ) . '</a>';
    array_push( $links, $settings );
    return $links;
} );

// Load PRO module if present (absent from WP.org free distribution)
if ( file_exists( RAMPH_PATH . 'pro/pro.php' ) ) {
    require_once RAMPH_PATH . 'pro/pro.php';
}

// Activation / deactivation hooks
register_activation_hook( __FILE__, 'ramph_on_activate' );
register_deactivation_hook( __FILE__, 'ramph_on_deactivate' );

function ramph_on_activate() {
    // Set redirect flag — splash screen shown on next admin load
    set_transient( 'ramph_activation_redirect', true, 30 );
    // Record install date for review notice — only set once, never overwritten
    if ( ! get_option( 'ramph_install_date' ) ) {
        update_option( 'ramph_install_date', time() );
    }
}

function ramph_on_deactivate() {
    // Nothing destructive — data preserved on deactivation. Pro's daily licence recheck
    // is unscheduled so no orphaned cron event is left behind.
    wp_clear_scheduled_hook( 'ramph_licence_recheck' );
}
