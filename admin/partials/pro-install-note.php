<?php
// Copyright © Rob Art | Illustration 2026
/**
 * "Already bought Pro?" — shown where the Pro package would put its licence key field
 * (Settings card, wizard step 7, upgrade pop-up) when Pro is not installed. The free build
 * has no key entry and never downloads anything: Pro is a separate download that replaces
 * this plugin, keeping all settings and translations.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ramph_render_pro_install_note( $class = 'ramph-set-hint' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- ramph_ is the plugin prefix.
    ?>
    <p class="<?php echo esc_attr( $class ); ?>">
        <?php esc_html_e( 'Already bought Pro? Download the Pro version from your order email, then upload it under Plugins → Add New → Upload Plugin and choose "Replace current with uploaded". Your settings and translations are kept. Then enter your licence key here.', 'robart-metaphrii' ); ?>
    </p>
    <?php
}
