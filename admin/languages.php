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

add_action( 'admin_enqueue_scripts', 'ramph_languages_enqueue_assets', 20 );

function ramph_languages_enqueue_assets( $hook ) {
    if ( ! is_string( $hook ) || ! str_ends_with( $hook, '_page_robart-metaphrii-languages' ) ) return;

    wp_enqueue_script( 'ramph-languages', RAMPH_URL . 'assets/js/admin/languages.js', array(), RAMPH_VERSION, true );
    wp_add_inline_script( 'ramph-languages', 'var ramphLanguages = ' . wp_json_encode( array(
        'nonce'   => wp_create_nonce( 'ramph_languages_nonce' ),
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
    ) ) . ';', 'before' );
}

function ramph_page_languages() {
    global $wpdb;

    $languages   = ramph_get_all_languages();
    $available   = ramph_available_languages();
    $nonce       = wp_create_nonce( 'ramph_languages_nonce' );
    $ajax_url    = admin_url( 'admin-ajax.php' );

    // Codes already added — used to hide them from the Add panel
    $added_codes = array_column( $languages, 'code' );

    // Separate source from targets
    $source_lang = null;
    $target_langs = array();
    foreach ( $languages as $lang ) {
        if ( $lang['is_source'] ) {
            $source_lang = $lang;
        } else {
            $target_langs[] = $lang;
        }
    }
    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/source_lang.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Languages</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">

            <div class="ramph-main">

                <!-- ── ACTIVE LANGUAGES LIST ─────────────────────────────── -->
                <div class="ramph-lang-panel">

                    <div class="ramph-scope-block">
                        <div class="ramph-scope-block-header">
                            <span class="ramph-scope-block-title"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/translate.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Active Languages</span>
                            <span class="ramph-lang-panel-hint">Use ▲▼ to set switcher order</span>
                        </div>
                        <div class="ramph-scope-block-body ramph-lang-list-wrap">

                    <ul class="ramph-lang-list" id="ramph-lang-list">

                        <?php if ( $source_lang ) : ?>
                        <!-- Source language — pinned, cannot be moved or removed -->
                        <li class="ramph-lang-row ramph-lang-row--source" data-id="<?php echo esc_attr( $source_lang['id'] ); ?>">
                            <span class="ramph-lang-handle ramph-lang-handle--disabled" aria-hidden="true">&#9776;</span>
                            <span class="ramph-lang-flag"><?php echo esc_html( $source_lang['flag'] ); ?></span>
                            <span class="ramph-lang-name">
                                <?php echo esc_html( $source_lang['name'] ); ?>
                                <span class="ramph-lang-native"><?php echo esc_html( $source_lang['native_name'] ); ?></span>
                            </span>
                            <span class="ramph-lang-code"><?php echo esc_html( $source_lang['code'] ); ?></span>
                            <span class="ramph-lang-badge ramph-lang-badge--source">Source</span>
                            <span class="ramph-lang-actions ramph-lang-actions--source">
                                <span class="ramph-lang-move-disabled" title="Source language cannot be moved">▲</span>
                                <span class="ramph-lang-move-disabled" title="Source language cannot be moved">▼</span>
                            </span>
                        </li>
                        <?php endif; ?>

                        <?php foreach ( $target_langs as $lang ) :
                            $active_class = $lang['is_active'] ? '' : ' ramph-lang-row--inactive';
                        ?>
                        <li class="ramph-lang-row<?php echo esc_attr( $active_class ); ?>" data-id="<?php echo esc_attr( $lang['id'] ); ?>">
                            <span class="ramph-lang-handle" title="Drag to reorder" aria-hidden="true">&#9776;</span>
                            <span class="ramph-lang-flag"><?php echo esc_html( $lang['flag'] ); ?></span>
                            <span class="ramph-lang-name">
                                <?php echo esc_html( $lang['name'] ); ?>
                                <span class="ramph-lang-native"><?php echo esc_html( $lang['native_name'] ); ?></span>
                            </span>
                            <span class="ramph-lang-code"><?php echo esc_html( $lang['code'] ); ?></span>
                            <label class="ramph-flip-switch ramph-lang-toggle" title="<?php echo esc_attr( $lang['is_active'] ? 'Active — click to disable' : 'Inactive — click to enable' ); ?>">
                                <input type="checkbox" class="ramph-lang-active-cb" data-id="<?php echo esc_attr( $lang['id'] ); ?>" <?php checked( $lang['is_active'] ); ?> value="1">
                                <span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>
                            </label>
                            <span class="ramph-lang-actions">
                                <button type="button" class="ramph-lang-move-btn ramph-lang-move-up" data-id="<?php echo esc_attr( $lang['id'] ); ?>" title="Move up">▲</button>
                                <button type="button" class="ramph-lang-move-btn ramph-lang-move-down" data-id="<?php echo esc_attr( $lang['id'] ); ?>" title="Move down">▼</button>
                                <button type="button" class="ramph-lang-remove-btn" data-id="<?php echo esc_attr( $lang['id'] ); ?>" title="Remove language">&#10005;</button>
                            </span>
                        </li>
                        <?php endforeach; ?>

                        <?php if ( empty( $target_langs ) ) : ?>
                        <li class="ramph-lang-empty" id="ramph-lang-empty">
                            No target languages added yet. Use the panel on the right to add one.
                        </li>
                        <?php endif; ?>

                    </ul>

                        </div><!-- /.ramph-scope-block-body -->
                    </div><!-- /.ramph-scope-block -->

                </div>
                <!-- /active languages list -->

                <!-- ── ADD LANGUAGE ──────────────────────────────────────── -->
                <div class="ramph-lang-add-panel">

                    <div class="ramph-scope-block">
                        <div class="ramph-scope-block-header">
                            <span class="ramph-scope-block-title"><img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/add_lang.svg' ); ?>" class="ramph-scope-block-icon" alt=""> Add Language</span>
                        </div>
                        <div class="ramph-scope-block-body">

                    <div class="ramph-lang-search-wrap">
                        <input type="text" id="ramph-lang-search" class="ramph-lang-search" placeholder="Search languages…" autocomplete="off">
                    </div>

                    <ul class="ramph-lang-available" id="ramph-lang-available">
                        <?php foreach ( $available as $code => $lang ) :
                            $already = in_array( $code, $added_codes, true );
                        ?>
                        <li class="ramph-lang-avail-row<?php echo esc_attr( $already ? ' ramph-lang-avail-row--added' : '' ); ?>"
                            data-code="<?php echo esc_attr( $code ); ?>"
                            data-name="<?php echo esc_attr( strtolower( $lang['name'] . ' ' . $lang['native'] ) ); ?>">
                            <span class="ramph-lang-flag"><?php echo esc_html( $lang['flag'] ); ?></span>
                            <span class="ramph-lang-avail-name">
                                <?php echo esc_html( $lang['name'] ); ?>
                                <span class="ramph-lang-native"><?php echo esc_html( $lang['native'] ); ?></span>
                            </span>
                            <?php if ( $already ) : ?>
                            <span class="ramph-lang-avail-added">Added</span>
                            <?php else : ?>
                            <button type="button" class="ramph-btn ramph-btn-sm ramph-btn-primary ramph-lang-add-btn" data-code="<?php echo esc_attr( $code ); ?>">Add</button>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>

                        </div><!-- /.ramph-scope-block-body -->
                    </div><!-- /.ramph-scope-block -->

                </div>
                <!-- /add language -->

            </div><!-- /.ramph-main -->

            <div class="ramph-sidebar">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">About Languages</div>
                    <p class="ramph-sidebar-text">Your <strong>source language</strong> is the language your site is written in. It is always shown first and cannot be removed.</p>
                    <p class="ramph-sidebar-text" style="margin-top:8px;"><strong>Target languages</strong> are the languages you translate into. The order here controls the order in your frontend language switcher.</p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Language Switcher</div>
                    <?php
                    $s = ramph_get_setting( 'switcher_style' ) ?: 'dropdown';
                    $switcher_labels = array(
                        'dropdown' => 'Dropdown',
                        'inline'   => 'Inline list',
                        'flags'    => 'Flags only',
                        'floating' => 'Floating Blob',
                        'sidetab'  => 'Side Tab',
                        'inject'   => 'Inject',
                    );
                    $show_flags = ramph_get_setting( 'switcher_show_flags' );
                    $show_names = ramph_get_setting( 'switcher_show_names' );
                    ?>
                    <div class="ramph-sidebar-config">
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Style</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( $switcher_labels[ $s ] ?? $s ); ?></span>
                        </div>
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Flags</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( $show_flags ? 'On' : 'Off' ); ?></span>
                        </div>
                        <div class="ramph-sidebar-config-row">
                            <span class="ramph-sidebar-config-label">Names</span>
                            <span class="ramph-sidebar-config-value"><?php echo esc_html( $show_names ? 'On' : 'Off' ); ?></span>
                        </div>
                    </div>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-settings' ) ); ?>" class="ramph-sidebar-btn ramph-sidebar-btn-sm" style="margin-top:12px;display:block;text-align:center;">
                        Switcher Settings
                    </a>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Shortcode</div>
                    <p class="ramph-sidebar-text">Place the language switcher anywhere with:</p>
                    <code class="ramph-sidebar-code">[ramph_switcher]</code>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">Or add it to your theme via PHP:</p>
                    <code class="ramph-sidebar-code">echo do_shortcode('[ramph_switcher]');</code>
                </div>

            </div><!-- /.ramph-sidebar -->

        </div><!-- /.ramph-body -->

        <div class="ramph-footer">
            <span class="ramph-footer-left">RobArt Metaphrii <?php echo esc_html( RAMPH_VERSION ); ?></span>
            <span class="ramph-footer-centre">A Rob Art | Illustration WordPress plugin</span>
            <span class="ramph-footer-right">created by <?php echo esc_html( gmdate( 'Y' ) ); ?> Rob Snow / Rob Art | Illustration</span>
        </div>

    </div><!-- /.ramph-wrap -->
    <?php
}
