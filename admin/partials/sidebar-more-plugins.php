<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — sidebar cross-promo card for the other Rob Art plugins.
 * Required inline from the dashboard sidebar. Shown to every tier.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$ramph_more_base    = 'https://robart-illustration.eu/plugins-wordpress-development/';
$ramph_more_plugins = array(
    array( 'Allaxi',   'allaxi-timeline-slider-creator/',        __( 'Before/after and timeline sliders', 'robart-metaphrii' ) ),
    array( 'Phaerixa', 'phaerixa-discovery-forensics-indexing/', __( 'SEO diagnostics and crawl insight', 'robart-metaphrii' ) ),
    array( 'Aegra',    'aegra-site-monitor/',                    __( 'Activity log, broken links and site monitoring', 'robart-metaphrii' ) ),
    array( 'Indetpha', 'indetpha-data-health/',                  __( 'Visual database health checks', 'robart-metaphrii' ) ),
    array( 'Briefli',  'briefli-maintenance-mode/',              __( 'Branded maintenance mode', 'robart-metaphrii' ) ),
);
?>
<div class="ramph-sidebar-section ramph-sidebar-promo">
    <div class="ramph-sidebar-promo-eyebrow"><?php esc_html_e( 'Also from Rob Art', 'robart-metaphrii' ); ?></div>
    <div class="ramph-sidebar-promo-headline"><?php esc_html_e( 'More tools for your site', 'robart-metaphrii' ); ?></div>
    <ul class="ramph-sidebar-promo-list">
        <?php foreach ( $ramph_more_plugins as $ramph_more ) : ?>
            <li>
                <a href="<?php echo esc_url( $ramph_more_base . $ramph_more[1] ); ?>" target="_blank" rel="noopener" class="ramph-sidebar-promo-item">
                    <span class="ramph-sidebar-promo-name"><?php echo esc_html( $ramph_more[0] ); ?></span>
                    <span class="ramph-sidebar-promo-desc"><?php echo esc_html( $ramph_more[2] ); ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <a href="<?php echo esc_url( $ramph_more_base ); ?>" target="_blank" rel="noopener" class="ramph-sidebar-promo-btn"><?php esc_html_e( 'See all plugins', 'robart-metaphrii' ); ?> &rarr;</a>
</div>
<?php
unset( $ramph_more_base, $ramph_more_plugins, $ramph_more );
