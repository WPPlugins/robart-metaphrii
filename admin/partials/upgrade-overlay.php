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

$ramph_tier       = ramph_tier();
$settings_url   = admin_url( 'admin.php?page=robart-metaphrii-settings' );
$upgrade_img    = RAMPH_URL . 'assets/images/upgrade.jpg';
$is_pro_upgrade = ( $ramph_tier === 'pro' );

// This partial renders mid-page, so the script is enqueued here and printed in the footer.
wp_enqueue_script( 'ramph-upgrade-overlay', RAMPH_URL . 'assets/js/admin/upgrade-overlay.js', array(), RAMPH_VERSION, true );
?>
<div class="ramph-overlay-backdrop" id="ramph-upgrade-overlay" role="dialog" aria-modal="true" aria-labelledby="ramph-overlay-title" style="display:none;">
    <div class="ramph-overlay">

        <!-- Close -->
        <button type="button" class="ramph-overlay-close" id="ramph-overlay-close" aria-label="Close">&times;</button>

        <!-- LEFT: image + tiers -->
        <div class="ramph-overlay-left">

            <div class="ramph-overlay-hero">
                <img src="<?php echo esc_url( $upgrade_img ); ?>" alt="RobArt Metaphrii <?php echo esc_attr( $is_pro_upgrade ? 'Premium' : 'PRO' ); ?>" class="ramph-overlay-hero-img">
            </div>

            <div class="ramph-overlay-left-body">

                <h2 class="ramph-overlay-title" id="ramph-overlay-title">
                    <?php echo esc_html( $is_pro_upgrade ? 'Metaphrii Premium' : 'Metaphrii Pro' ); ?>
                </h2>

                <p class="ramph-overlay-intro">
                    <?php if ( $is_pro_upgrade ) : ?>
                        AI translation, priority support, and everything PRO includes.
                    <?php else : ?>
                        More switcher styles, JavaScript and plugin scanning, and page-builder support — at a price that actually makes sense.
                    <?php endif; ?>
                </p>

                <!-- Seat selector -->
                <div class="ramph-overlay-seats">
                    <button type="button" class="ramph-seat-btn ramph-seat-btn--active" data-seat="1">1 Site</button>
                    <button type="button" class="ramph-seat-btn" data-seat="5">5 Sites</button>
                    <button type="button" class="ramph-seat-btn" data-seat="u">Unlimited</button>
                </div>

                <div class="ramph-overlay-tiers">

                    <?php if ( ! $is_pro_upgrade ) : ?>
                    <div class="ramph-overlay-tier ramph-overlay-tier--pro ramph-overlay-tier--highlight">
                        <div class="ramph-overlay-tier-header">
                            <span class="ramph-overlay-tier-name">PRO</span>
                            <div class="ramph-overlay-tier-price">
                                <span class="ramph-overlay-price-main" id="ramph-price-pro-yr">€29<span class="ramph-overlay-price-period">/yr</span></span>
                                <span class="ramph-overlay-price-alt" id="ramph-price-pro-life">or €79 lifetime</span>
                            </div>
                        </div>
                        <ul class="ramph-overlay-features">
                            <li>Inline, Flags Only, Floating Blob and Tabs switchers</li>
                            <li>JavaScript, plugin, ACF and page-builder scanning</li>
                            <li>Custom CSS editor</li>
                            <li>All Free features included</li>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <div class="ramph-overlay-tier ramph-overlay-tier--premium<?php echo esc_attr( $is_pro_upgrade ? ' ramph-overlay-tier--highlight' : '' ); ?>">
                        <div class="ramph-overlay-tier-header">
                            <span class="ramph-overlay-tier-name">Premium</span>
                            <div class="ramph-overlay-tier-price">
                                <span class="ramph-overlay-price-main" id="ramph-price-prem-yr">€59<span class="ramph-overlay-price-period">/yr</span></span>
                                <span class="ramph-overlay-price-alt" id="ramph-price-prem-life">or €149 lifetime</span>
                            </div>
                        </div>
                        <ul class="ramph-overlay-features">
                            <li>AI-assisted translation</li>
                            <li>Priority support</li>
                            <li>All PRO features included</li>
                        </ul>
                    </div>

                </div>

            </div>
        </div>
        <!-- /left -->

        <!-- RIGHT: licence + action -->
        <div class="ramph-overlay-right">

            <div class="ramph-overlay-right-top">

                <h3 class="ramph-overlay-right-heading">Already purchased?</h3>
                <?php
                // Key entry is a Pro-package concern (pro/licence/ui.php).
                if ( has_action( 'ramph_overlay_licence_fields' ) ) {
                    do_action( 'ramph_overlay_licence_fields' );
                } else {
                    ramph_render_pro_install_note( 'ramph-overlay-right-sub' );
                }
                ?>

            </div>

            <div class="ramph-overlay-right-bottom">
                <div class="ramph-overlay-divider"></div>
                <p class="ramph-overlay-right-sub" style="margin-bottom:12px;">Ready to buy? View all plans and seat options on our product page.</p>
                <a href="<?php echo esc_url( RAMPH_PURCHASE_URL ); ?>" target="_blank" rel="noopener" class="ramph-btn ramph-btn-primary ramph-overlay-settings-btn" id="ramph-overlay-buy-btn">
                    View Pricing &amp; Buy
                </a>
                <p class="ramph-overlay-secure"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/lock_blue.svg' ); ?>" alt="" class="ramph-lock-icon"> Secure checkout via Lemon Squeezy</p>
            </div>

        </div>
        <!-- /right -->

    </div><!-- /.ramph-overlay -->
</div><!-- /.ramph-overlay-backdrop -->
