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
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange

add_action( 'admin_enqueue_scripts', 'ramph_converter_enqueue_assets', 20 );

function ramph_converter_enqueue_assets( $hook ) {
    if ( ! is_string( $hook ) || ! str_ends_with( $hook, '_page_robart-metaphrii-converter' ) ) return;

    wp_enqueue_script( 'ramph-converter', RAMPH_URL . 'assets/js/admin/converter.js', array(), function_exists( 'ramph_asset_ver' ) ? ramph_asset_ver( 'assets/js/admin/converter.js' ) : RAMPH_VERSION, true );
    wp_add_inline_script( 'ramph-converter', 'var ramphConverter = ' . wp_json_encode( array(
        'nonce'           => wp_create_nonce( 'ramph_converter_nonce' ),
        'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
        'translationsUrl' => esc_url( admin_url( 'admin.php?page=robart-metaphrii-translations' ) ),
    ) ) . ';', 'before' );
}

function ramph_page_converter() {
    global $wpdb;

    $strings_table   = esc_sql( ramph_table( 'strings' ) );
    $languages_table = esc_sql( ramph_table( 'languages' ) );

    // String counts for export info. After a paint scan we offer a scope so you aren't forced to
    // export all 8k strings when the real job is the confirmed-render set.
    $paint_ran    = function_exists( 'ramph_paint_has_run' ) && ramph_paint_has_run();
    $count_all    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $count_job    = $paint_ran ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND paint_bucket = 1" ) : $count_all; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    $count_maybe  = $paint_ran ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$strings_table} WHERE status = 'active' AND paint_bucket = 2" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    // Default export scope: the real job after a paint run, else everything.
    $string_count = $count_job;
    $lang_count = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$languages_table} WHERE is_active = 1 AND is_source = 0" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from ramph_table().
    );

    ?>
    <div class="ramph-wrap">

        <div class="ramph-header">
            <img src="<?php echo esc_url( RAMPH_URL . 'assets/logo/Metaphrii_white_SM.svg' ); ?>" alt="RobArt Metaphrii" class="ramph-logo">
            <span class="ramph-header-sep">|</span>
            <div class="ramph-header-page">
                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/converter.svg' ); ?>" alt="" class="ramph-header-icon">
                <span class="ramph-header-title">Converter</span>
            </div>
            <?php require RAMPH_PATH . 'admin/partials/header-upgrade.php'; ?>
        </div>

        <div class="ramph-body">

            <div class="ramph-main">

                <!-- ── EXPORT ─────────────────────────────────────────── -->
                <div class="ramph-dash-card">
                    <div class="ramph-dash-card-header">
                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/export.svg' ); ?>" alt="" class="ramph-dash-card-icon" style="width:26px;height:26px;">
                        <h3>Export Strings</h3>
                    </div>
                    <div class="ramph-dash-card-body">

                        <p class="ramph-dash-muted" style="margin-bottom:16px;">
                            Download your strings and any existing translations.
                            Translate externally — Google Sheets, DeepL, a professional translator —
                            then import the file back in.
                            <?php if ( $string_count > 0 ) : ?>
                            <strong><span id="ramph-export-count"><?php echo number_format( $string_count ); ?></span> strings</strong> ready to export
                            across <strong><?php echo esc_html( (int) $lang_count ); ?> target language<?php echo esc_html( $lang_count !== 1 ? 's' : '' ); ?></strong>.
                            <?php endif; ?>
                        </p>

                        <?php if ( $string_count === 0 ) : ?>
                        <div class="ramph-converter-empty">
                            <p>No strings found. Add strings via the Scanner or Translations panel first.</p>
                        </div>
                        <?php else : ?>

                        <div class="ramph-converter-options">

                            <?php if ( $paint_ran ) : ?>
                            <div class="ramph-converter-group">
                                <div class="ramph-converter-group-label">Scope</div>
                                <div class="ramph-converter-btns" id="ramph-export-scope">
                                    <button type="button" class="ramph-conv-btn ramph-conv-btn--active" data-val="job" data-count="<?php echo esc_attr( $count_job ); ?>">
                                        <span class="ramph-conv-btn-title">To translate</span>
                                        <span class="ramph-conv-btn-hint"><?php echo esc_html( number_format( $count_job ) ); ?> confirmed on a page</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="maybe" data-count="<?php echo esc_attr( $count_maybe ); ?>">
                                        <span class="ramph-conv-btn-title">+ Maybe</span>
                                        <span class="ramph-conv-btn-hint"><?php echo esc_html( number_format( $count_maybe ) ); ?> possible front-end</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="all" data-count="<?php echo esc_attr( $count_all ); ?>">
                                        <span class="ramph-conv-btn-title">Everything</span>
                                        <span class="ramph-conv-btn-hint"><?php echo esc_html( number_format( $count_all ) ); ?> all collected</span>
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>

                            <div class="ramph-converter-group">
                                <div class="ramph-converter-group-label">Format</div>
                                <div class="ramph-converter-btns" id="ramph-export-format">
                                    <button type="button" class="ramph-conv-btn ramph-conv-btn--active" data-val="csv">
                                        <span class="ramph-conv-btn-title">CSV</span>
                                        <span class="ramph-conv-btn-hint">Best for Google Sheets</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="pot">
                                        <span class="ramph-conv-btn-title">POT</span>
                                        <span class="ramph-conv-btn-hint">GNU gettext template</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="json">
                                        <span class="ramph-conv-btn-title">JSON</span>
                                        <span class="ramph-conv-btn-hint">For developers</span>
                                    </button>
                                </div>
                            </div>

                            <div class="ramph-converter-group">
                                <div class="ramph-converter-group-label">Package</div>
                                <div class="ramph-converter-btns" id="ramph-export-package">
                                    <button type="button" class="ramph-conv-btn ramph-conv-btn--active" data-val="raw">
                                        <span class="ramph-conv-btn-title">Raw file</span>
                                        <span class="ramph-conv-btn-hint">Direct download</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="zip">
                                        <span class="ramph-conv-btn-title">ZIP</span>
                                        <span class="ramph-conv-btn-hint">Compressed archive</span>
                                    </button>
                                    <button type="button" class="ramph-conv-btn" data-val="gzip">
                                        <span class="ramph-conv-btn-title">GZIP</span>
                                        <span class="ramph-conv-btn-hint">.gz compressed</span>
                                    </button>
                                </div>
                            </div>

                        </div>

                        <div class="ramph-converter-actions">
                            <button type="button" class="ramph-btn ramph-btn-primary" id="ramph-do-export">
                                Download Export
                            </button>
                            <span class="ramph-converter-msg" id="ramph-export-msg"></span>

                            <!-- Tutorial placeholder — icon + label, content TBD after workflow test -->
                            <button type="button" class="ramph-btn ramph-btn-secondary ramph-conv-tutorial-btn" id="ramph-tutorial-btn" style="margin-left:auto;">
                                <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/gsheets_blue.svg' ); ?>" alt="" style="width:26px;height:26px;vertical-align:middle;margin-right:6px;">Google Sheets Workflow
                            </button>
                        </div>

                        <!-- Tutorial drawer -->
                        <div id="ramph-tutorial-panel" class="ramph-converter-tutorial" style="display:none;">
                            <div class="ramph-converter-tutorial-inner">
                                <div class="ramph-tutorial-intro">
                                    <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/gsheets_blue.svg' ); ?>" alt="" class="ramph-tutorial-gsheets-icon">
                                    <div>
                                        <p>
                                            There's a semi-automated way to translate your strings inside Google Sheets using the built-in
                                            <code>GOOGLETRANSLATE()</code> function — no third-party tools or API keys required.
                                            Export your strings as CSV, open in Google Sheets, run the formula across your target language columns,
                                            then import the completed file back in.
                                        </p>
                                        <p>Follow the tutorial via text guide or video walkthrough:</p>
                                        <div class="ramph-tutorial-options">
                                    <button type="button" class="ramph-tutorial-option-btn" id="ramph-tutorial-text-btn">
                                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/text_tutorial_blue.svg' ); ?>" alt="">
                                        <span class="ramph-tutorial-option-label">Text Guide</span>
                                        <span class="ramph-tutorial-option-hint">Step-by-step written tutorial</span>
                                    </button>
                                    <button type="button" class="ramph-tutorial-option-btn" id="ramph-tutorial-video-btn">
                                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/video_tutorial_blue.svg' ); ?>" alt="">
                                        <span class="ramph-tutorial-option-label">Video Walkthrough</span>
                                        <span class="ramph-tutorial-option-hint">Watch on YouTube</span>
                                    </button>
                                        </div><!-- /.ramph-tutorial-options -->
                                    </div>
                                </div><!-- /.ramph-tutorial-intro -->

                                <!-- Text tutorial content -->
                                <div id="ramph-tutorial-text-content" style="display:none;">
                                    <hr class="ramph-tutorial-divider">
                                    <ol class="ramph-tutorial-steps">
                                        <li>
                                            <strong>Export your strings</strong><br>
                                            Choose <em>CSV</em> format and <em>Raw file</em>, then click <em>Download Export</em>.
                                            The file contains your string keys, context, and one column per language.
                                        </li>
                                        <li>
                                            <strong>Open in Google Sheets</strong><br>
                                            Go to <a href="https://sheets.google.com" target="_blank" rel="noopener">sheets.google.com</a>,
                                            create a new spreadsheet, then go to <em>File → Import</em> and upload your CSV.
                                            Choose <em>Comma</em> as the separator type.
                                        </li>
                                        <li>
                                            <strong>Enter the translate formula</strong><br>
                                            Click the first empty cell in your first target language column (e.g. row 3 if row 1 is the header and row 2 is the source language label).
                                            Type the formula, replacing the column letter and language code to match your sheet:<br>
                                            <span class="ramph-tutorial-code-row">
                                                <code class="ramph-tutorial-code">=GOOGLETRANSLATE(<em>D</em>3, "en", "<em>fr</em>")</code>
                                                <button type="button" class="ramph-tutorial-copy-btn" data-copy='=GOOGLETRANSLATE(D3, "en", "fr")' title="Copy formula">
                                                    <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/clipboard_blue.svg' ); ?>" alt="Copy" width="18" height="18">
                                                </button>
                                            </span><br>
                                            Where <code>D</code> is the column containing your source (English) strings, and <code>fr</code> is the target language code.
                                            Press <kbd>Enter</kbd> — the cell will translate immediately.
                                        </li>
                                        <li>
                                            <strong>Fill down the column</strong><br>
                                            If the remaining rows don't auto-fill, click the translated cell again.
                                            Grab the small blue handle in the <strong>bottom-right corner</strong> of the cell
                                            and drag it down to the last string row. Google Sheets will translate each row in turn.
                                        </li>
                                        <li>
                                            <strong>Repeat for each language</strong><br>
                                            Move to the next language column and repeat steps 3–4, updating the target language code each time
                                            (e.g. <code>"de"</code> for German, <code>"es"</code> for Spanish, <code>"nl"</code> for Dutch).
                                        </li>
                                        <li>
                                            <strong>Export from Google Sheets &amp; import back</strong><br>
                                            Go to <em>File → Download → Comma-separated values (.csv)</em>.
                                            Then return here, drop the file into the Import zone below, and click <em>Import File</em>.
                                            All translations will be saved as <strong>Draft</strong> — nothing goes live until you approve them
                                            in the Translations panel.
                                        </li>
                                    </ol>
                                    <p class="ramph-tutorial-note">
                                        <strong>Tip:</strong> <code>GOOGLETRANSLATE()</code> is free but machine-translated — always review the results
                                        before marking strings as Complete, especially for marketing copy or anything context-sensitive.
                                    </p>
                                </div>

                            </div>
                        </div>

                        <?php endif; ?>

                    </div>
                </div>

                <!-- ── IMPORT ─────────────────────────────────────────── -->
                <div class="ramph-dash-card" style="margin-top:20px;">
                    <div class="ramph-dash-card-header">
                        <img src="<?php echo esc_url( RAMPH_URL . 'assets/icons/import.svg' ); ?>" alt="" class="ramph-dash-card-icon" style="width:26px;height:26px;">
                        <h3>Import Translations</h3>
                    </div>
                    <div class="ramph-dash-card-body">

                        <p class="ramph-dash-muted" style="margin-bottom:16px;">
                            Upload a translated CSV, PO, or JSON file (or a ZIP / GZIP containing one).
                            Matched translations are saved as <strong>Draft</strong> — nothing goes live without your review.
                        </p>

                        <div class="ramph-converter-import-zone" id="ramph-drop-zone">
                            <div class="ramph-import-drop-inner">
                                <span class="ramph-import-drop-icon">⬆</span>
                                <p class="ramph-import-drop-label">Drop file here or <label for="ramph-import-file" class="ramph-import-browse">browse</label></p>
                                <p class="ramph-import-drop-hint">Accepts: .csv, .po, .pot, .json, .zip, .gz</p>
                            </div>
                            <input type="file" id="ramph-import-file" accept=".csv,.po,.pot,.json,.zip,.gz" style="display:none;">
                        </div>

                        <div id="ramph-import-file-info" style="display:none;margin-top:10px;">
                            <div class="ramph-import-file-row">
                                <span class="ramph-import-file-name" id="ramph-import-file-name"></span>
                                <button type="button" class="ramph-import-file-remove" id="ramph-import-file-remove">&times;</button>
                            </div>
                        </div>

                        <div class="ramph-converter-actions" style="margin-top:16px;">
                            <button type="button" class="ramph-btn ramph-btn-primary" id="ramph-do-import" disabled>
                                Import File
                            </button>
                            <span class="ramph-converter-msg" id="ramph-import-msg"></span>
                        </div>

                        <!-- Import result summary -->
                        <div id="ramph-import-result" style="display:none;margin-top:16px;"></div>

                    </div>
                </div>

            </div><!-- /.ramph-main -->

            <div class="ramph-sidebar">

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">How it works</div>
                    <p class="ramph-sidebar-text">
                        <strong>1. Export</strong> — download your strings as CSV, POT, or JSON.<br><br>
                        <strong>2. Translate</strong> — open the file in your application of choice, or for a quick semi-automated result
                        open the CSV in Google Sheets and use <code>GOOGLETRANSLATE()</code> to auto-fill your language columns.
                        Review and correct as needed.<br><br>
                        <strong>3. Import</strong> — upload the completed file. Translations are saved as
                        <em>Draft</em> and appear in the Translations panel for review.
                    </p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">CSV column order</div>
                    <p class="ramph-sidebar-text" style="margin-bottom:8px;">The exported CSV has these columns:</p>
                    <div class="ramph-sidebar-info-block" style="font-family:monospace;font-size:11px;line-height:1.8;">
                        string_key<br>
                        context<br>
                        type<br>
                        [source language code]<br>
                        [target language codes…]
                    </div>
                    <p class="ramph-sidebar-text" style="margin-top:8px;">
                        Add your translations in the target language columns and re-import.
                        The <code>string_key</code> column is used to match rows back to your strings — do not modify it.
                    </p>
                </div>

                <div class="ramph-sidebar-section">
                    <div class="ramph-sidebar-heading">Import rules</div>
                    <ul class="ramph-sidebar-text" style="margin:0;padding-left:16px;line-height:1.8;">
                        <li>All imported translations saved as <strong>Draft</strong></li>
                        <li>Existing drafts are overwritten</li>
                        <li>Complete translations are not overwritten</li>
                        <li>Unrecognised string keys are skipped</li>
                        <li>Empty translation cells are skipped</li>
                    </ul>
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
