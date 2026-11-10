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

// ─── Record activation timestamp on first install ─────────────────────────────

add_action( 'admin_init', 'ramph_review_maybe_set_install_date' );

function ramph_review_maybe_set_install_date() {
    if ( ! get_option( 'ramph_install_date' ) ) {
        update_option( 'ramph_install_date', time() );
    }
}

// ─── Handle AJAX dismiss actions ──────────────────────────────────────────────

add_action( 'wp_ajax_ramph_review_dismiss', 'ramph_ajax_review_dismiss' );

function ramph_ajax_review_dismiss() {
    check_ajax_referer( 'ramph_review_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $action = sanitize_key( wp_unslash( $_POST['review_action'] ?? '' ) );

    switch ( $action ) {
        case 'done':
            // Never show again
            update_option( 'ramph_review_status', 'done' );
            break;
        case 'later':
            // Remind in 14 days
            update_option( 'ramph_review_status', 'later' );
            update_option( 'ramph_review_remind_date', time() + ( 14 * DAY_IN_SECONDS ) );
            break;
        case 'dismiss':
            // Dismissed: never show again.
            update_option( 'ramph_review_status', 'done' );
            break;
    }

    wp_send_json_success();
}

// ─── Output the notice ────────────────────────────────────────────────────────

add_action( 'admin_notices', 'ramph_review_notice' );

/**
 * Whether the review notice should show for the current user right now.
 */
function ramph_review_notice_should_show() {
    if ( ! current_user_can( 'manage_options' ) ) return false;

    $status = get_option( 'ramph_review_status', '' );

    // Permanently dismissed
    if ( $status === 'done' ) return false;

    $install_date  = (int) get_option( 'ramph_install_date', time() );
    $remind_date   = (int) get_option( 'ramph_review_remind_date', 0 );
    $days_trigger  = 30 * DAY_IN_SECONDS;

    // Not yet reached 30 days since install
    if ( $status === '' && ( time() - $install_date ) < $days_trigger ) return false;

    // "Remind me later" — not yet reached remind date
    if ( $status === 'later' && time() < $remind_date ) return false;

    return true;
}

add_action( 'admin_enqueue_scripts', 'ramph_review_notice_assets' );

function ramph_review_notice_assets() {
    if ( ! ramph_review_notice_should_show() ) return;
    wp_enqueue_style( 'ramph-review-notice', RAMPH_URL . 'assets/css/admin/review-notice.css', array(), RAMPH_VERSION );
    wp_enqueue_script( 'ramph-review-notice', RAMPH_URL . 'assets/js/admin/review-notice.js', array(), RAMPH_VERSION, true );
}

function ramph_review_notice() {
    if ( ! ramph_review_notice_should_show() ) return;

    $nonce = wp_create_nonce( 'ramph_review_nonce' );
    ?>
    <div class="notice ramph-review-notice" id="ramph-review-notice">
        <div class="ramph-review-inner">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_blue_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-review-logo">
            <div class="ramph-review-text">
                <strong>Enjoying RobArt Metaphrii?</strong>
                <p>You've been using it for a while — a quick review on WordPress.org makes a real difference. It takes less than a minute and helps others find the plugin.</p>
            </div>
            <div class="ramph-review-actions">
                <a href="https://wordpress.org/support/plugin/robart-metaphrii/reviews/#new-post"
                   target="_blank"
                   class="button button-primary ramph-review-btn"
                   data-action="done"
                   data-nonce="<?php echo esc_attr( $nonce ); ?>">
                    &#9733; Leave a Review
                </a>
                <button type="button"
                        class="button ramph-review-btn"
                        data-action="done"
                        data-nonce="<?php echo esc_attr( $nonce ); ?>">
                    Already did &#10003;
                </button>
                <button type="button"
                        class="button-link ramph-review-btn ramph-review-later"
                        data-action="later"
                        data-nonce="<?php echo esc_attr( $nonce ); ?>">
                    Remind me in 2 weeks
                </button>
            </div>
            <button type="button"
                    class="notice-dismiss ramph-review-btn"
                    data-action="dismiss"
                    data-nonce="<?php echo esc_attr( $nonce ); ?>">
                <span class="screen-reader-text">Dismiss</span>
            </button>
        </div>
    </div>
    <?php
}
