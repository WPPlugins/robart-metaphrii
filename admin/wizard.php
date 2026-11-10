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

add_action( 'admin_enqueue_scripts', 'ramph_wizard_enqueue_assets', 20 );

function ramph_wizard_enqueue_assets( $hook ) {
    global $wpdb;
    if ( ! is_string( $hook ) || ! str_ends_with( $hook, '_page_robart-metaphrii-wizard' ) ) return;

    // Depends on ramph-admin (admin/menu.php) for the shared ramphData object.
    wp_enqueue_script( 'ramph-wizard', RAMPH_URL . 'assets/js/admin/wizard.js', array( 'ramph-admin' ), RAMPH_VERSION, true );
    wp_add_inline_script( 'ramph-wizard', 'var ramphWizard = ' . wp_json_encode( array(
        'wpPrefix' => $wpdb->prefix,
    ) ) . ';', 'before' );
}

function ramph_page_wizard() {
    global $wpdb;
    $wp_prefix = $wpdb->prefix; // the site's own table prefix — not always wp_
    $icon_url = RAMPH_URL . 'assets/icons/';
    ?>
    <div class="ramph-wrap ramph-wizard">
        <div class="ramph-wizard-card">

            <!-- STEP INDICATOR -->
            <div class="ramph-wiz-steps" id="ramph-wiz-steps">
                <?php
                $steps = [ 'Welcome', 'Database', 'Source Language', 'Languages', 'Wrapper', 'Scan Scope', 'Licence', 'Ready' ];
                foreach ( $steps as $i => $label ) :
                    $n = $i + 1;
                ?>
                <div class="ramph-wiz-step" id="ramph-wiz-step-dot-<?php echo esc_attr( $n ); ?>">
                    <div class="ramph-wiz-step-dot"><?php echo esc_html( $n ); ?></div>
                    <span class="ramph-wiz-step-label"><?php echo esc_html( $label ); ?></span>
                </div>
                <?php if ( $n < count( $steps ) ) : ?>
                <div class="ramph-wiz-step-line"></div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <!-- STEP PANELS -->

            <!-- STEP 1: WELCOME -->
            <div class="ramph-wiz-panel" id="ramph-wiz-panel-1">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'wizard_blue.svg' ); ?>" alt="">
                </div>
                <h2>You&rsquo;re about to configure RobArt Metaphrii</h2>

                <p class="ramph-wiz-intro">This takes around 5 minutes. At the end your system will be ready to scan, translate, and publish.</p>
                <ul class="ramph-wiz-summary-list">
                    <li><span class="ramph-wiz-step-num">2</span> Set up your database tables</li>
                    <li><span class="ramph-wiz-step-num">3</span> Choose your source language</li>
                    <li><span class="ramph-wiz-step-num">4</span> Add translation languages</li>
                    <li><span class="ramph-wiz-step-num">5</span> Set your wrapper function name</li>
                    <li><span class="ramph-wiz-step-num">6</span> Define your scanner scope</li>
                    <li><span class="ramph-wiz-step-num">7</span> Activate your licence <span class="ramph-wiz-optional">(optional)</span></li>
                </ul>
                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-primary" onclick="ramphWizGo(2)">Begin Setup &rarr;</button>
                </div>
            </div>

            <!-- STEP 2: DATABASE -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-2">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'database_blue.svg' ); ?>" alt="">
                </div>
                <h2>Database Setup</h2>
                <p class="ramph-wiz-intro">RobArt Metaphrii needs four dedicated tables. Choose how they are stored.</p>

                <div class="ramph-wiz-radio-cards">
                    <label class="ramph-wiz-radio-card ramph-wiz-radio-selected" id="ramph-db-opt-a">
                        <input type="radio" name="ramph_db_mode" value="dedicated" checked>
                        <div class="ramph-wiz-radio-content">
                            <strong>New dedicated tables <span class="ramph-wiz-badge-recommended">Recommended</span></strong>
                            <span>Creates four new tables exclusively for RobArt Metaphrii. Clean, isolated, safest choice.</span>
                        </div>
                    </label>
                    <label class="ramph-wiz-radio-card" id="ramph-db-opt-b">
                        <input type="radio" name="ramph_db_mode" value="existing">
                        <div class="ramph-wiz-radio-content">
                            <strong>Use existing table with prefix</strong>
                            <span>Adds RobArt Metaphrii data into an existing table using a prefix. For hosts with strict table limits.</span>
                        </div>
                    </label>
                    <label class="ramph-wiz-radio-card" id="ramph-db-opt-c">
                        <input type="radio" name="ramph_db_mode" value="custom">
                        <div class="ramph-wiz-radio-content">
                            <strong>Custom prefix</strong>
                            <span>Define your own table prefix. For advanced users with site naming conventions.</span>
                        </div>
                    </label>
                </div>

                <div class="ramph-wiz-field-row">
                    <label class="ramph-wiz-label">Table prefix</label>
                    <input type="text" class="ramph-wiz-input" id="ramph-table-prefix" value="ramph_" maxlength="20" oninput="ramphUpdateTablePreview()">
                    <p class="ramph-wiz-field-note">This cannot be changed after setup. Changing it later requires a full migration.</p>
                </div>

                <div class="ramph-wiz-table-preview" id="ramph-table-preview">
                    <p class="ramph-wiz-preview-label">Your tables will be created as:</p>
                    <ul class="ramph-wiz-table-list">
                        <li id="ramph-tbl-strings"><span class="ramph-wiz-tbl-dot"></span><code><?php echo esc_html( $wp_prefix ); ?>ramph_strings</code> &mdash; translatable strings and seed registry</li>
                        <li id="ramph-tbl-translations"><span class="ramph-wiz-tbl-dot"></span><code><?php echo esc_html( $wp_prefix ); ?>ramph_translations</code> &mdash; translations per language</li>
                        <li id="ramph-tbl-languages"><span class="ramph-wiz-tbl-dot"></span><code><?php echo esc_html( $wp_prefix ); ?>ramph_languages</code> &mdash; active language registry</li>
                        <li id="ramph-tbl-log"><span class="ramph-wiz-tbl-dot"></span><code><?php echo esc_html( $wp_prefix ); ?>ramph_log</code> &mdash; audit trail</li>
                    </ul>
                </div>

                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" onclick="ramphWizGo(1)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-create-tables-btn" onclick="ramphShowDbWarning()">Create Tables</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-db-next-btn" onclick="ramphWizGo(3)">Next Step &rarr;</button>
                </div>
                <div class="ramph-wiz-db-status ramph-hidden" id="ramph-db-status"></div>
            </div>


            <!-- STEP 3: SOURCE LANGUAGE -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-3">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'source_lang_blue.svg' ); ?>" alt="">
                </div>
                <h2>Source Language</h2>
                <p class="ramph-wiz-intro">This is the language your existing content is written in. It becomes the source for all translations.</p>

                <div class="ramph-wiz-field-row">
                    <label class="ramph-wiz-label">Select your source language</label>
                    <div class="ramph-wiz-select-wrap">
                        <input type="text" class="ramph-wiz-input" id="ramph-source-lang-search" placeholder="Search languages&hellip;" oninput="ramphFilterLangs('ramph-source-lang-list', this.value)">
                        <ul class="ramph-wiz-lang-list" id="ramph-source-lang-list">
                            <li class="ramph-wiz-lang-item ramph-wiz-lang-selected" data-value="en_gb">🇬🇧 English — British</li>
                            <li class="ramph-wiz-lang-item" data-value="en_us">🇺🇸 English — American</li>
                            <li class="ramph-wiz-lang-item" data-value="fr_fr">🇫🇷 French — Français</li>
                            <li class="ramph-wiz-lang-item" data-value="de_de">🇩🇪 German — Deutsch</li>
                            <li class="ramph-wiz-lang-item" data-value="es_es">🇪🇸 Spanish — Español</li>
                            <li class="ramph-wiz-lang-item" data-value="it_it">🇮🇹 Italian — Italiano</li>
                            <li class="ramph-wiz-lang-item" data-value="nl_nl">🇳🇱 Dutch — Nederlands</li>
                            <li class="ramph-wiz-lang-item" data-value="pt_pt">🇵🇹 Portuguese — Português</li>
                            <li class="ramph-wiz-lang-item" data-value="pl_pl">🇵🇱 Polish — Polski</li>
                            <li class="ramph-wiz-lang-item" data-value="sv_se">🇸🇪 Swedish — Svenska</li>
                            <li class="ramph-wiz-lang-item" data-value="el_gr">🇬🇷 Greek — Ελληνικά</li>
                            <li class="ramph-wiz-lang-item" data-value="ja_jp">🇯🇵 Japanese — 日本語</li>
                            <li class="ramph-wiz-lang-item" data-value="zh_cn">🇨🇳 Chinese — 中文</li>
                            <li class="ramph-wiz-lang-item" data-value="ar_ar">🇸🇦 Arabic — العربية</li>
                        </ul>
                    </div>
                    <p class="ramph-wiz-field-note ramph-hidden" id="ramph-source-lang-warning">Make sure this matches your existing content.</p>
                </div>

                <p class="ramph-wiz-field-note ramph-hidden ramph-colour-err" id="ramph-source-lang-error"></p>
                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" onclick="ramphWizGo(2)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-source-lang-btn" onclick="ramphSaveSourceLang()">Confirm Source Language &rarr;</button>
                </div>
            </div>

            <!-- STEP 4: ADD LANGUAGES -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-4">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'translate_blue.svg' ); ?>" alt="">
                </div>
                <h2>Translation Languages</h2>
                <p class="ramph-wiz-intro">Choose the languages to translate your site into. You need at least one to continue.</p>

                <div class="ramph-wiz-field-row">
                    <input type="text" class="ramph-wiz-input" id="ramph-target-lang-search" placeholder="Search languages&hellip;" oninput="ramphFilterLangs('ramph-target-lang-list', this.value)">
                    <ul class="ramph-wiz-lang-list ramph-wiz-lang-addable" id="ramph-target-lang-list">
                        <li class="ramph-wiz-lang-item" data-value="fr_fr">🇫🇷 French — Français</li>
                        <li class="ramph-wiz-lang-item" data-value="de_de">🇩🇪 German — Deutsch</li>
                        <li class="ramph-wiz-lang-item" data-value="es_es">🇪🇸 Spanish — Español</li>
                        <li class="ramph-wiz-lang-item" data-value="it_it">🇮🇹 Italian — Italiano</li>
                        <li class="ramph-wiz-lang-item" data-value="nl_nl">🇳🇱 Dutch — Nederlands</li>
                        <li class="ramph-wiz-lang-item" data-value="pt_pt">🇵🇹 Portuguese — Português</li>
                        <li class="ramph-wiz-lang-item" data-value="pl_pl">🇵🇱 Polish — Polski</li>
                        <li class="ramph-wiz-lang-item" data-value="sv_se">🇸🇪 Swedish — Svenska</li>
                        <li class="ramph-wiz-lang-item" data-value="el_gr">🇬🇷 Greek — Ελληνικά</li>
                        <li class="ramph-wiz-lang-item" data-value="ja_jp">🇯🇵 Japanese — 日本語</li>
                        <li class="ramph-wiz-lang-item" data-value="zh_cn">🇨🇳 Chinese — 中文</li>
                        <li class="ramph-wiz-lang-item" data-value="ar_ar">🇸🇦 Arabic — العربية</li>
                    </ul>
                    <div class="ramph-wiz-selected-langs" id="ramph-selected-langs">
                        <p class="ramph-wiz-selected-label">Language(s) selected:</p>
                        <div class="ramph-wiz-lang-pills" id="ramph-lang-pills"><span class="ramph-wiz-no-langs">None selected yet</span></div>
                    </div>
                </div>

                <p class="ramph-wiz-field-note ramph-hidden ramph-colour-err" id="ramph-target-lang-error"></p>
                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" onclick="ramphWizGo(3)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-target-lang-btn" onclick="ramphSaveTargetLangs()">Continue &rarr;</button>
                </div>
            </div>

            <!-- STEP 5: WRAPPER FUNCTION -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-5">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'wrapper_blue.svg' ); ?>" alt="">
                </div>
                <h2>Wrapper Function</h2>
                <p class="ramph-wiz-intro">Theme text written as <code>ramph_t('…')</code> is found by the scanner and translated. If your theme uses its own helper function that calls <code>ramph_t()</code>, enter that function's name here so the scanner finds its strings too.</p>

                <div class="ramph-wiz-field-row">
                    <label class="ramph-wiz-label">Function name</label>
                    <input type="text" class="ramph-wiz-input ramph-wiz-input-mono" id="ramph-wrapper-name" value="ramph_t" oninput="ramphUpdateWrapperPreview()">
                    <div class="ramph-wiz-conflict-status" id="ramph-conflict-status">
                        <span class="ramph-wiz-conflict-ok">&#10003; No conflict found</span>
                    </div>
                    <div class="ramph-wiz-code-preview" id="ramph-wrapper-preview">
                        <code>ramph_t('Your string here')</code>
                    </div>
                </div>

                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" onclick="ramphWizGo(4)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-wrapper-btn" onclick="ramphSaveWrapper()">Confirm &rarr;</button>
                </div>
            </div>

            <!-- STEP 6: SCANNER SCOPE -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-6">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'scan_scope_blue.svg' ); ?>" alt="">
                </div>
                <h2>Scanner Scope</h2>
                <p class="ramph-wiz-intro">Define which areas of your site the scanner will look for translatable strings.</p>

                <div class="ramph-wiz-toggle-row">
                    <label class="ramph-wiz-toggle-label">
                        <input type="radio" name="ramph_scan_frontend" value="frontend" checked onchange="ramphToggleBackend(false)">
                        Translate frontend strings only <span class="ramph-wiz-badge-recommended">Recommended</span>
                    </label>
                    <label class="ramph-wiz-toggle-label">
                        <input type="radio" name="ramph_scan_frontend" value="both" onchange="ramphToggleBackend(true)">
                        Include backend / admin strings
                    </label>
                    <p class="ramph-wiz-field-note">Frontend only: translates what your visitors see. Backend strings (admin labels, notices, settings pages) are excluded and the admin UI stays in your language.</p>
                </div>

                <div class="ramph-wiz-scope-section">
                    <p class="ramph-wiz-scope-heading">Frontend scope</p>
                    <ul class="ramph-wiz-checkbox-list">
                        <?php
                        $ramph_available = ramph_scope_available_keys();
                        $ramph_on        = array( 'theme_php', 'menus', 'widgets', 'post_content' ); // ticked by default
                        $ramph_more_scopes = false;
                        foreach ( ramph_scope_options() as $ramph_key => $ramph_opt ) :
                            if ( 'admin_strings' === $ramph_key ) continue; // in the backend list below
                            if ( ! in_array( $ramph_key, $ramph_available, true ) ) { $ramph_more_scopes = true; continue; } // only areas this site can scan
                            ?>
                        <li><label><input type="checkbox" data-key="<?php echo esc_attr( $ramph_key ); ?>"<?php checked( in_array( $ramph_key, $ramph_on, true ) ); ?>> <?php echo esc_html( $ramph_opt[0] ); ?> <span class="ramph-wiz-scope-desc">— <?php echo esc_html( $ramph_opt[1] ); ?></span></label></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ( ! empty( $ramph_more_scopes ) ) : ?>
                    <p class="ramph-wiz-scope-desc"><?php esc_html_e( 'More scan areas (JavaScript, plugins, ACF, page builders) come with the separate Metaphrii Pro add-on.', 'robart-metaphrii' ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="ramph-wiz-scope-section ramph-hidden" id="ramph-backend-scope">
                    <p class="ramph-wiz-scope-heading">Backend scope</p>
                    <ul class="ramph-wiz-checkbox-list">
                        <li><label><input type="checkbox" data-key="admin_strings"> Admin UI strings <span class="ramph-wiz-scope-desc">— Labels, buttons, notices in the WP admin</span></label></li>
                        <li><label><input type="checkbox" data-key="ramph_strings"> RobArt Metaphrii UI strings <span class="ramph-wiz-scope-desc">— This plugin&rsquo;s own admin interface</span></label></li>
                    </ul>
                </div>

                <div class="ramph-wiz-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" onclick="ramphWizGo(5)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" id="ramph-scope-btn" onclick="ramphSaveScope()">Save Scope &rarr;</button>
                </div>
            </div>

            <!-- STEP 7: LICENCE -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-7">
                <div class="ramph-wiz-panel-icon">
                    <img src="<?php echo esc_url( $icon_url . 'activate_blue.svg' ); ?>" alt="">
                </div>
                <h2>Licence Activation</h2>
                <p class="ramph-wiz-intro">Metaphrii Pro is an optional add-on with extra tools. Everything you have set up so far works without it.</p>

                <div class="ramph-wiz-tier-compare">
                    <div class="ramph-wiz-tier-col">
                        <strong class="ramph-tier-free">Free</strong>
                        <ul>
                            <li>Unlimited languages</li>
                            <li>Scanner: theme files, content, menus, widgets, image text</li>
                            <li>Dropdown language switcher</li>
                        </ul>
                    </div>
                    <div class="ramph-wiz-tier-col">
                        <strong class="ramph-tier-pro">Pro</strong>
                        <ul>
                            <li>More switcher styles</li>
                            <li>JavaScript, plugin and ACF scanning</li>
                            <li>Page builder support</li>
                        </ul>
                    </div>
                    <div class="ramph-wiz-tier-col">
                        <strong class="ramph-tier-premium">Premium</strong>
                        <ul>
                            <li>Everything in Pro</li>
                            <li>AI auto-translate</li>
                            <li>Priority support</li>
                        </ul>
                    </div>
                </div>

                <?php
                // Key entry is a Pro-package concern (pro/licence/ui.php).
                if ( has_action( 'ramph_wizard_licence_fields' ) ) {
                    do_action( 'ramph_wizard_licence_fields' );
                } else {
                    ramph_render_pro_install_note( 'ramph-wiz-note' );
                }
                ?>

                <div class="ramph-wiz-actions" id="ramph-licence-actions">
                    <button class="ramph-btn ramph-btn-secondary ramph-wiz-back" id="ramph-licence-back" onclick="ramphWizGo(6)">&larr; Back</button>
                    <button class="ramph-btn ramph-btn-primary" onclick="ramphWizGo(8)">Continue &rarr;</button>
                </div>
            </div>

            <!-- STEP 8: READY -->
            <div class="ramph-wiz-panel ramph-hidden" id="ramph-wiz-panel-8">
                <div class="ramph-wiz-panel-icon ramph-wiz-panel-icon-lg">
                    <img src="<?php echo esc_url( $icon_url . 'wizard_blue.svg' ); ?>" alt="">
                </div>
                <h2>You&rsquo;re all set up!</h2>
                <p class="ramph-wiz-intro">RobArt Metaphrii is configured and ready. Here&rsquo;s a summary of your setup.</p>

                <div class="ramph-wiz-summary-card">

                    <div class="ramph-wiz-summary-section-head">Database</div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Health</span>
                        <span class="ramph-wiz-summary-val ramph-ready-ok" id="ramph-ready-health">Checking&hellip;</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Writeable</span>
                        <span class="ramph-wiz-summary-val ramph-ready-ok" id="ramph-ready-writeable">Checking&hellip;</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Storage mode</span>
                        <span class="ramph-wiz-summary-val" id="ramph-ready-db-mode">New dedicated tables</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Table prefix</span>
                        <span class="ramph-wiz-summary-val"><code id="ramph-ready-db-prefix">ramph_</code></span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Tables created</span>
                        <span class="ramph-wiz-summary-val ramph-ready-ok" id="ramph-ready-db-tables">&#10003; <?php echo esc_html( implode( ', ', array_map( function ( $t ) use ( $wp_prefix ) { return $wp_prefix . 'ramph_' . $t; }, array( 'strings', 'translations', 'languages', 'log' ) ) ) ); ?></span>
                    </div>

                    <div class="ramph-wiz-summary-section-head">Configuration</div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Source language</span>
                        <span class="ramph-wiz-summary-val" id="ramph-ready-source">English — British</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Translation language(s)</span>
                        <span class="ramph-wiz-summary-val" id="ramph-ready-langs">—</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Wrapper function</span>
                        <span class="ramph-wiz-summary-val"><code id="ramph-ready-wrapper">ramph_t()</code></span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Scanner scope</span>
                        <span class="ramph-wiz-summary-val" id="ramph-ready-scope">Frontend only</span>
                    </div>
                    <div class="ramph-wiz-summary-row">
                        <span class="ramph-wiz-summary-key">Licence</span>
                        <span class="ramph-wiz-summary-val ramph-tier-free" id="ramph-ready-licence">Free</span>
                    </div>

                </div>

                <!-- System Compatibility Check -->
                <div class="ramph-wiz-compat" id="ramph-wiz-compat">
                    <button type="button" class="ramph-wiz-compat-toggle" id="ramph-wiz-compat-toggle" onclick="ramphToggleCompat()">
                        <span id="ramph-wiz-compat-status">&#9679; Checking system compatibility&hellip;</span>
                        <span class="ramph-wiz-compat-arrow" id="ramph-wiz-compat-arrow">&#9660;</span>
                    </button>
                    <div class="ramph-wiz-compat-body ramph-hidden" id="ramph-wiz-compat-body">
                        <div id="ramph-wiz-compat-rows">
                            <div class="ramph-wiz-compat-row">
                                <span class="ramph-wiz-compat-label">Checking&hellip;</span>
                                <span class="ramph-wiz-compat-val">—</span>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="ramph-wiz-tip">Don&rsquo;t forget to add a language switcher &mdash; go to <strong>Settings &rsaquo; Language Switcher</strong> to choose placement and style.</p>

                <div class="ramph-wiz-actions ramph-wiz-actions-ready">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=robart-metaphrii-scanner' ) ); ?>" class="ramph-btn ramph-btn-primary" onclick="ramphCompleteWizard(); return false;" id="ramph-complete-btn">Run First Scan &rarr;</a>
                    <button class="ramph-btn ramph-btn-secondary" onclick="ramphCompleteWizard()" id="ramph-complete-dash-btn">Go to Dashboard</button>
                </div>
                <p class="ramph-wiz-note">You can revisit any of these settings at any time from the Settings panel.</p>
            </div>

        </div><!-- /.ramph-wizard-card -->
    </div>

    <!-- DB WARNING OVERLAY — outside wizard card so fixed positioning works correctly -->
    <div class="ramph-wiz-overlay ramph-hidden" id="ramph-db-overlay">
        <div class="ramph-overlay-card">
            <h3>Before you continue</h3>
            <p>RobArt Metaphrii is about to create new tables in your WordPress database. While this process is safe, <strong>database operations always carry a small risk</strong>.</p>
            <p>Please ensure you have a <strong>current backup of your database</strong> before proceeding. Rob Art&nbsp;|&nbsp;Illustration accepts no responsibility for data loss resulting from this action.</p>
            <p class="ramph-overlay-note">If you are unsure how to back up your database, cancel now and consult your hosting provider or use a plugin such as UpdraftPlus before continuing.</p>
            <div class="ramph-overlay-actions">
                <button class="ramph-btn ramph-btn-secondary" onclick="ramphHideDbWarning()">Cancel</button>
                <button class="ramph-btn ramph-btn-primary" onclick="ramphHideDbWarning(); ramphCreateTables();">I have a backup &mdash; Continue</button>
            </div>
        </div>
    </div>
    <?php
}
