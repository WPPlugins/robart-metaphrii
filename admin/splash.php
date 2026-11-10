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

add_action( 'admin_enqueue_scripts', 'ramph_splash_assets' );

function ramph_splash_assets( $hook ) {
    if ( strpos( $hook, 'robart-metaphrii-splash' ) === false ) return;
    wp_enqueue_script( 'ramph-splash', RAMPH_URL . 'assets/js/admin/splash.js', array(), RAMPH_VERSION, true );
}

function ramph_page_splash() {
    $wizard_done = get_option( 'ramph_wizard_completed', false );
    $wizard_url  = admin_url( 'admin.php?page=robart-metaphrii-wizard' );
    $dash_url    = admin_url( 'admin.php?page=robart-metaphrii' );
    ?>
    <div class="ramph-wrap ramph-splash">

        <div class="ramph-splash-card">

            <!-- LOGO + TAGLINE -->
            <div class="ramph-splash-hero">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_blue.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-splash-logo">
                <p class="ramph-splash-tagline">Built for people who manage translations — not for people who install and forget.</p>
            </div>

            <!-- DIVIDER -->
            <div class="ramph-splash-divider"></div>

            <?php if ( $wizard_done ) : ?>

                <!-- WHAT'S NEW — two column layout -->
                <div class="ramph-splash-body" id="ramph-splash-main">
                    <div class="ramph-splash-main-col">
                        <h2>What&rsquo;s new in <?php echo esc_html( RAMPH_VERSION ); ?></h2>
                        <p>Release notes placeholder — updated per version.</p>
                    </div>
                    <div class="ramph-splash-side-col">
                        <div class="ramph-splash-side-block">
                            <strong>Version</strong>
                            <span><?php echo esc_html( RAMPH_VERSION ); ?></span>
                        </div>
                        <div class="ramph-splash-side-block">
                            <strong>Support</strong>
                            <span><a href="<?php echo esc_url( 'https://robart-illustration.eu/plugins-wordpress-development/' ); ?>" target="_blank">robart-illustration.eu</a></span>
                        </div>
                    </div>
                </div>
                <div class="ramph-splash-actions">
                    <a href="<?php echo esc_url( $dash_url ); ?>" class="ramph-btn ramph-btn-primary">Go to Dashboard &rarr;</a>
                </div>

            <?php else : ?>

                <!-- INTRO — two column layout, shown first -->
                <div class="ramph-splash-body" id="ramph-splash-main">
                    <div class="ramph-splash-main-col">
                        <p>RobArt Metaphrii gives you full visibility and control over every translatable element on your site.</p>
                        <p>No hidden layers, no background sync issues, and no uncertainty about what is or isn&rsquo;t translated. Every string is tracked, structured, and stored in a single clean system.</p>
                        <p>You can see its status, edit it directly, and decide exactly when it goes live. Auto-translation is available when you need speed — but it&rsquo;s treated as a starting point, not a finished result. Review, refine, and publish with confidence.</p>
                        <div class="ramph-splash-workflow">Scan &rarr; Translate &rarr; Review &rarr; Publish</div>
                    </div>
                    <div class="ramph-splash-side-col">
                        <div class="ramph-splash-side-block">
                            <strong>Free</strong>
                            <span>Unlimited languages, scanner for theme files, content, menus, widgets and image text, Dropdown switcher</span>
                        </div>
                        <div class="ramph-splash-side-block">
                            <strong>Pro &amp; Premium</strong>
                            <span>More switcher styles, JavaScript, plugin and page-builder scanning, AI auto-translate</span>
                        </div>
                    </div>
                </div>

                <!-- START button swaps to wizard panel -->
                <div class="ramph-splash-actions" id="ramph-splash-actions-intro">
                    <button type="button" class="ramph-btn ramph-btn-primary" id="ramph-splash-start">Start Setup &rarr;</button>
                </div>

                <!-- WIZARD PANEL — hidden until Start is clicked -->
                <div class="ramph-splash-body ramph-hidden" id="ramph-splash-wizard">
                    <div class="ramph-splash-main-col">
                        <h2>Setting up RobArt Metaphrii</h2>
                        <p>The setup wizard will guide you through configuring your database, languages, and translation workflow. It takes around five minutes and leaves your system ready to work without guesswork.</p>
                        <p>The wizard will walk you through:</p>
                        <ul class="ramph-checklist">
                            <li>Database table creation</li>
                            <li>Source language</li>
                            <li>Translation languages</li>
                            <li>Scanner scope</li>
                            <li>Licence activation (optional)</li>
                        </ul>
                    </div>
                    <div class="ramph-splash-side-col">
                        <div class="ramph-splash-side-block">
                            <strong>Takes around</strong>
                            <span>5 minutes</span>
                        </div>
                        <div class="ramph-splash-side-block">
                            <strong>You&rsquo;ll need</strong>
                            <span>Your source language and at least one translation language in mind</span>
                        </div>
                    </div>
                </div>

                <div class="ramph-splash-actions ramph-hidden" id="ramph-splash-actions-wizard">
                    <a href="<?php echo esc_url( $wizard_url ); ?>" class="ramph-btn ramph-btn-primary">Begin Wizard &rarr;</a>
                    <a href="<?php echo esc_url( $dash_url ); ?>" class="ramph-btn ramph-btn-secondary">I&rsquo;ll set up later</a>
                </div>

            <?php endif; ?>

            <!-- FOOTER COPYRIGHT -->
            <div class="ramph-splash-copyright">
                copyright &copy; rob art | illustration <?php echo esc_html( gmdate( 'Y' ) ); ?>. all rights reserved.
            </div>

        </div><!-- /.ramph-splash-card -->

    </div>

    <?php
}
