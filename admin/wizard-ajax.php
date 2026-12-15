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

// ─── Step 2: Create DB tables ─────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_create_tables', 'ramph_ajax_wizard_create_tables' );

function ramph_ajax_wizard_create_tables() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $prefix   = sanitize_key( $_POST['table_prefix'] ?? 'ramph_' );
    $db_mode  = sanitize_key( $_POST['db_mode'] ?? 'dedicated' );

    // Store prefix before creating tables (ramph_table() reads this option)
    update_option( 'ramph_table_prefix', $prefix );
    update_option( 'ramph_db_mode',      $db_mode );

    $results = ramph_create_tables();
    $errors  = array_filter( $results, fn( $ok ) => ! $ok );

    if ( ! empty( $errors ) ) {
        wp_send_json_error( array(
            'message' => 'Some tables could not be created.',
            'failed'  => array_keys( $errors ),
        ) );
    }

    // Run writeable check
    $writeable = ramph_check_db_writeable();

    wp_send_json_success( array(
        'tables'    => array_keys( $results ),
        'writeable' => $writeable,
        'prefix'    => $prefix,
        'mode'      => $db_mode,
    ) );
}

// ─── Step 3: Save source language ─────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_save_source_lang', 'ramph_ajax_wizard_save_source_lang' );

function ramph_ajax_wizard_save_source_lang() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $code = sanitize_key( $_POST['language_code'] ?? '' );
    if ( empty( $code ) ) wp_send_json_error( 'No language code provided.' );

    $languages = ramph_available_languages();
    if ( ! isset( $languages[ $code ] ) ) wp_send_json_error( 'Invalid language code.' );

    ramph_update_setting( 'source_language', $code );

    // Insert source language into DB table
    global $wpdb;
    $lang  = $languages[ $code ];
    $table = esc_sql( ramph_table( 'languages' ) );

    // Only one source language: going Back and choosing another must replace the first
    // choice, not add a second one. A previous choice with no translations is removed;
    // one that has translations is kept as a (switched-off) translation language.
    $tr_table = esc_sql( ramph_table( 'translations' ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
    $old = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$table} WHERE is_source = 1 AND code <> %s", $code ) );
    foreach ( (array) $old as $row ) {
        $used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tr_table} WHERE language_id = %d", $row->id ) );
        if ( $used ) {
            $wpdb->update( $table, array( 'is_source' => 0, 'is_active' => 0 ), array( 'id' => (int) $row->id ) );
        } else {
            $wpdb->delete( $table, array( 'id' => (int) $row->id ) );
        }
    }
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->replace( $table, array(
        'code'        => $code,
        'name'        => $lang['name'],
        'native_name' => $lang['native'],
        'flag'        => $lang['flag'],
        'is_source'   => 1,
        'is_active'   => 1,
        'sort_order'  => 0,
    ) );

    wp_send_json_success( array( 'code' => $code, 'label' => $lang['flag'] . ' ' . $lang['name'] ) );
}

// ─── Step 4: Save translation languages ───────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_save_target_langs', 'ramph_ajax_wizard_save_target_langs' );

function ramph_ajax_wizard_save_target_langs() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $codes = array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['language_codes'] ?? array() ) ) );
    if ( empty( $codes ) ) wp_send_json_error( 'No languages selected.' );

    $languages = ramph_available_languages();
    global $wpdb;
    $table = esc_sql( ramph_table( 'languages' ) );
    $saved = array();

    foreach ( $codes as $i => $code ) {
        if ( ! isset( $languages[ $code ] ) ) continue;
        $lang = $languages[ $code ];
        $wpdb->replace( $table, array(
            'code'        => $code,
            'name'        => $lang['name'],
            'native_name' => $lang['native'],
            'flag'        => $lang['flag'],
            'is_source'   => 0,
            'is_active'   => 1,
            'sort_order'  => $i + 1,
        ) );
        $saved[] = $lang['flag'] . ' ' . $lang['name'];
    }

    wp_send_json_success( array( 'saved' => $saved ) );
}

// ─── Step 5: Save wrapper function name ───────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_save_wrapper', 'ramph_ajax_wizard_save_wrapper' );

function ramph_ajax_wizard_save_wrapper() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $name = sanitize_key( $_POST['wrapper_name'] ?? 'ramph_t' );
    if ( empty( $name ) ) $name = 'ramph_t';

    ramph_update_setting( 'wrapper_name', $name );
    wp_send_json_success( array( 'wrapper_name' => $name ) );
}

// ─── Step 6: Save scanner scope ───────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_save_scope', 'ramph_ajax_wizard_save_scope' );

function ramph_ajax_wizard_save_scope() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $frontend_only = ( sanitize_key( wp_unslash( $_POST['frontend_only'] ?? 'frontend' ) ) === 'frontend' );

    // Scope areas (core/scan-scope.php): only available ones can be switched on.
    $available = ramph_scope_available_keys();
    $raw_scope = array_map( 'sanitize_key', (array) wp_unslash( $_POST['scope'] ?? array() ) );
    $scope     = array();

    foreach ( array_merge( array_keys( ramph_scope_options() ), array( 'ramph_strings' ) ) as $key ) {
        $scope[ $key ] = in_array( $key, $raw_scope, true ) && in_array( $key, $available, true );
    }

    ramph_update_setting( 'frontend_only', $frontend_only );
    ramph_update_setting( 'scanner_scope', $scope );

    wp_send_json_success( array(
        'frontend_only' => $frontend_only,
        'scope'         => $scope,
    ) );
}

// ─── Step 8: Complete wizard ───────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_complete', 'ramph_ajax_wizard_complete' );

function ramph_ajax_wizard_complete() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    update_option( 'ramph_wizard_completed', true );
    do_action( 'ramph_wizard_complete' );

    wp_send_json_success( array(
        'redirect' => admin_url( 'admin.php?page=robart-metaphrii' ),
    ) );
}

// ─── DB health check ──────────────────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_db_health', 'ramph_ajax_wizard_db_health' );

function ramph_ajax_wizard_db_health() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    $tables_exist = ramph_tables_exist();
    $writeable    = ramph_check_db_writeable();
    $all_exist    = ! in_array( false, $tables_exist, true );

    wp_send_json_success( array(
        'health'    => $all_exist,
        'writeable' => $writeable,
        'tables'    => $tables_exist,
        'prefix'    => get_option( 'ramph_table_prefix', 'ramph_' ),
        'mode'      => get_option( 'ramph_db_mode', 'dedicated' ),
    ) );
}

// ─── System compatibility check ───────────────────────────────────────────────

add_action( 'wp_ajax_ramph_wizard_compat_check', 'ramph_ajax_wizard_compat_check' );

function ramph_ajax_wizard_compat_check() {
    check_ajax_referer( 'ramph_wizard_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorised', 403 );

    global $wpdb;
    $checks = array();

    // PHP version
    $php_ver = phpversion();
    $checks[] = array(
        'label'    => 'PHP Version',
        'value'    => $php_ver,
        'pass'     => version_compare( $php_ver, '8.0', '>=' ),
        'required' => true,
    );

    // WordPress version
    $wp_ver = get_bloginfo( 'version' );
    $checks[] = array(
        'label'    => 'WordPress Version',
        'value'    => $wp_ver,
        'pass'     => version_compare( $wp_ver, '6.0', '>=' ),
        'required' => true,
    );

    // MySQL version
    $mysql_ver = $wpdb->db_version();
    $checks[] = array(
        'label'    => 'MySQL Version',
        'value'    => $mysql_ver,
        'pass'     => version_compare( $mysql_ver, '5.7', '>=' ),
        'required' => true,
    );

    // PHP mbstring
    $checks[] = array(
        'label'    => 'PHP mbstring Extension',
        'value'    => extension_loaded( 'mbstring' ) ? 'Installed' : 'Not found',
        'pass'     => extension_loaded( 'mbstring' ),
        'required' => true,
    );

    // PHP DOM
    $checks[] = array(
        'label'    => 'PHP DOM Extension',
        'value'    => extension_loaded( 'dom' ) ? 'Installed' : 'Not found',
        'pass'     => extension_loaded( 'dom' ),
        'required' => true,
    );

    // PHP SimpleXML
    $checks[] = array(
        'label'    => 'PHP SimpleXML Extension',
        'value'    => extension_loaded( 'simplexml' ) ? 'Installed' : 'Not found',
        'pass'     => extension_loaded( 'simplexml' ),
        'required' => false,
    );

    // PHP OpenSSL
    $checks[] = array(
        'label'    => 'PHP OpenSSL Extension',
        'value'    => extension_loaded( 'openssl' ) ? 'Installed' : 'Not found',
        'pass'     => extension_loaded( 'openssl' ),
        'required' => false,
    );

    // PHP's tokenizer extension (on by default): the theme scanner reads files with it.
    $parser_loaded = RAMPH_PhpScanner::available();
    $checks[] = array(
        'label'    => 'PHP Tokenizer',
        'value'    => $parser_loaded ? 'Available' : 'Not available — ask your host to enable the PHP tokenizer extension',
        'pass'     => $parser_loaded,
        'required' => true,
    );


    // DB writeable
    $checks[] = array(
        'label'    => 'Database Writeable',
        'value'    => ramph_check_db_writeable() ? 'OK' : 'Failed',
        'pass'     => ramph_check_db_writeable(),
        'required' => true,
    );

    $all_pass = ! in_array( false, array_column(
        array_filter( $checks, fn( $c ) => $c['required'] ),
        'pass'
    ), true );

    wp_send_json_success( array(
        'checks'   => $checks,
        'all_pass' => $all_pass,
    ) );
}

// ─── Helper: DB writeable check ───────────────────────────────────────────────

function ramph_check_db_writeable() {
    global $wpdb;
    $table = esc_sql( ramph_table( 'log' ) );

    // Attempt a test insert and immediate delete
    $inserted = $wpdb->insert( $table, array(
        'action'  => 'health_check',
        'note'    => 'Writeable test — safe to delete',
    ) );

    if ( $inserted && $wpdb->insert_id ) {
        $wpdb->delete( $table, array( 'id' => $wpdb->insert_id ) );
        return true;
    }
    return false;
}

// ─── Helper: Available languages list ─────────────────────────────────────────

function ramph_available_languages() {
    return array(
        // European — Western
        'en_gb' => array( 'name' => 'English — British',      'native' => 'English',          'flag' => '🇬🇧' ),
        'en_us' => array( 'name' => 'English — American',     'native' => 'English',          'flag' => '🇺🇸' ),
        'en_au' => array( 'name' => 'English — Australian',   'native' => 'English',          'flag' => '🇦🇺' ),
        'en_ca' => array( 'name' => 'English — Canadian',     'native' => 'English',          'flag' => '🇨🇦' ),
        'fr_fr' => array( 'name' => 'French',                 'native' => 'Français',         'flag' => '🇫🇷' ),
        'fr_be' => array( 'name' => 'French — Belgian',       'native' => 'Français',         'flag' => '🇧🇪' ),
        'fr_ch' => array( 'name' => 'French — Swiss',         'native' => 'Français',         'flag' => '🇨🇭' ),
        'fr_ca' => array( 'name' => 'French — Canadian',      'native' => 'Français',         'flag' => '🇨🇦' ),
        'de_de' => array( 'name' => 'German',                 'native' => 'Deutsch',          'flag' => '🇩🇪' ),
        'de_at' => array( 'name' => 'German — Austrian',      'native' => 'Deutsch',          'flag' => '🇦🇹' ),
        'de_ch' => array( 'name' => 'German — Swiss',         'native' => 'Deutsch',          'flag' => '🇨🇭' ),
        'es_es' => array( 'name' => 'Spanish — Spain',        'native' => 'Español',          'flag' => '🇪🇸' ),
        'es_mx' => array( 'name' => 'Spanish — Mexico',       'native' => 'Español',          'flag' => '🇲🇽' ),
        'es_ar' => array( 'name' => 'Spanish — Argentina',    'native' => 'Español',          'flag' => '🇦🇷' ),
        'es_co' => array( 'name' => 'Spanish — Colombia',     'native' => 'Español',          'flag' => '🇨🇴' ),
        'it_it' => array( 'name' => 'Italian',                'native' => 'Italiano',         'flag' => '🇮🇹' ),
        'pt_pt' => array( 'name' => 'Portuguese',             'native' => 'Português',        'flag' => '🇵🇹' ),
        'pt_br' => array( 'name' => 'Portuguese — Brazilian', 'native' => 'Português',        'flag' => '🇧🇷' ),
        'nl_nl' => array( 'name' => 'Dutch',                  'native' => 'Nederlands',       'flag' => '🇳🇱' ),
        'nl_be' => array( 'name' => 'Dutch — Belgian',        'native' => 'Nederlands',       'flag' => '🇧🇪' ),
        'sv_se' => array( 'name' => 'Swedish',                'native' => 'Svenska',          'flag' => '🇸🇪' ),
        'nb_no' => array( 'name' => 'Norwegian — Bokmål',     'native' => 'Norsk',            'flag' => '🇳🇴' ),
        'nn_no' => array( 'name' => 'Norwegian — Nynorsk',    'native' => 'Norsk',            'flag' => '🇳🇴' ),
        'da_dk' => array( 'name' => 'Danish',                 'native' => 'Dansk',            'flag' => '🇩🇰' ),
        'fi_fi' => array( 'name' => 'Finnish',                'native' => 'Suomi',            'flag' => '🇫🇮' ),
        'is_is' => array( 'name' => 'Icelandic',              'native' => 'Íslenska',         'flag' => '🇮🇸' ),
        // European — Eastern
        'pl_pl' => array( 'name' => 'Polish',                 'native' => 'Polski',           'flag' => '🇵🇱' ),
        'cs_cz' => array( 'name' => 'Czech',                  'native' => 'Čeština',          'flag' => '🇨🇿' ),
        'sk_sk' => array( 'name' => 'Slovak',                 'native' => 'Slovenčina',       'flag' => '🇸🇰' ),
        'hu_hu' => array( 'name' => 'Hungarian',              'native' => 'Magyar',           'flag' => '🇭🇺' ),
        'ro_ro' => array( 'name' => 'Romanian',               'native' => 'Română',           'flag' => '🇷🇴' ),
        'bg_bg' => array( 'name' => 'Bulgarian',              'native' => 'Български',        'flag' => '🇧🇬' ),
        'hr_hr' => array( 'name' => 'Croatian',               'native' => 'Hrvatski',         'flag' => '🇭🇷' ),
        'sr_rs' => array( 'name' => 'Serbian',                'native' => 'Српски',           'flag' => '🇷🇸' ),
        'sl_si' => array( 'name' => 'Slovenian',              'native' => 'Slovenščina',      'flag' => '🇸🇮' ),
        'uk_ua' => array( 'name' => 'Ukrainian',              'native' => 'Українська',       'flag' => '🇺🇦' ),
        'ru_ru' => array( 'name' => 'Russian',                'native' => 'Русский',          'flag' => '🇷🇺' ),
        'et_ee' => array( 'name' => 'Estonian',               'native' => 'Eesti',            'flag' => '🇪🇪' ),
        'lv_lv' => array( 'name' => 'Latvian',                'native' => 'Latviešu',         'flag' => '🇱🇻' ),
        'lt_lt' => array( 'name' => 'Lithuanian',             'native' => 'Lietuvių',         'flag' => '🇱🇹' ),
        'el_gr' => array( 'name' => 'Greek',                  'native' => 'Ελληνικά',         'flag' => '🇬🇷' ),
        'mk_mk' => array( 'name' => 'Macedonian',             'native' => 'Македонски',       'flag' => '🇲🇰' ),
        'sq_al' => array( 'name' => 'Albanian',               'native' => 'Shqip',            'flag' => '🇦🇱' ),
        'bs_ba' => array( 'name' => 'Bosnian',                'native' => 'Bosanski',         'flag' => '🇧🇦' ),
        // Middle East & Central Asia
        'ar_sa' => array( 'name' => 'Arabic',                 'native' => 'العربية',          'flag' => '🇸🇦' ),
        'ar_eg' => array( 'name' => 'Arabic — Egyptian',      'native' => 'العربية',          'flag' => '🇪🇬' ),
        'he_il' => array( 'name' => 'Hebrew',                 'native' => 'עברית',            'flag' => '🇮🇱' ),
        'fa_ir' => array( 'name' => 'Persian (Farsi)',         'native' => 'فارسی',            'flag' => '🇮🇷' ),
        'tr_tr' => array( 'name' => 'Turkish',                'native' => 'Türkçe',           'flag' => '🇹🇷' ),
        'ka_ge' => array( 'name' => 'Georgian',               'native' => 'ქართული',          'flag' => '🇬🇪' ),
        'hy_am' => array( 'name' => 'Armenian',               'native' => 'Հայերեն',          'flag' => '🇦🇲' ),
        'az_az' => array( 'name' => 'Azerbaijani',            'native' => 'Azərbaycanca',     'flag' => '🇦🇿' ),
        'kk_kz' => array( 'name' => 'Kazakh',                 'native' => 'Қазақша',          'flag' => '🇰🇿' ),
        'uz_uz' => array( 'name' => 'Uzbek',                  'native' => 'Oʻzbekcha',        'flag' => '🇺🇿' ),
        // South & Southeast Asia
        'hi_in' => array( 'name' => 'Hindi',                  'native' => 'हिन्दी',           'flag' => '🇮🇳' ),
        'bn_bd' => array( 'name' => 'Bengali',                'native' => 'বাংলা',            'flag' => '🇧🇩' ),
        'ur_pk' => array( 'name' => 'Urdu',                   'native' => 'اردو',             'flag' => '🇵🇰' ),
        'pa_in' => array( 'name' => 'Punjabi',                'native' => 'ਪੰਜਾਬੀ',           'flag' => '🇮🇳' ),
        'gu_in' => array( 'name' => 'Gujarati',               'native' => 'ગુજરાતી',          'flag' => '🇮🇳' ),
        'mr_in' => array( 'name' => 'Marathi',                'native' => 'मराठी',            'flag' => '🇮🇳' ),
        'ta_in' => array( 'name' => 'Tamil',                  'native' => 'தமிழ்',            'flag' => '🇮🇳' ),
        'te_in' => array( 'name' => 'Telugu',                 'native' => 'తెలుగు',           'flag' => '🇮🇳' ),
        'kn_in' => array( 'name' => 'Kannada',                'native' => 'ಕನ್ನಡ',            'flag' => '🇮🇳' ),
        'ml_in' => array( 'name' => 'Malayalam',              'native' => 'മലയാളം',           'flag' => '🇮🇳' ),
        'si_lk' => array( 'name' => 'Sinhala',                'native' => 'සිංහල',            'flag' => '🇱🇰' ),
        'ne_np' => array( 'name' => 'Nepali',                 'native' => 'नेपाली',           'flag' => '🇳🇵' ),
        'th_th' => array( 'name' => 'Thai',                   'native' => 'ภาษาไทย',          'flag' => '🇹🇭' ),
        'vi_vn' => array( 'name' => 'Vietnamese',             'native' => 'Tiếng Việt',       'flag' => '🇻🇳' ),
        'id_id' => array( 'name' => 'Indonesian',             'native' => 'Bahasa Indonesia',  'flag' => '🇮🇩' ),
        'ms_my' => array( 'name' => 'Malay',                  'native' => 'Bahasa Melayu',    'flag' => '🇲🇾' ),
        'tl_ph' => array( 'name' => 'Filipino',               'native' => 'Filipino',         'flag' => '🇵🇭' ),
        'km_kh' => array( 'name' => 'Khmer',                  'native' => 'ភាសាខ្មែរ',        'flag' => '🇰🇭' ),
        'lo_la' => array( 'name' => 'Lao',                    'native' => 'ລາວ',              'flag' => '🇱🇦' ),
        'my_mm' => array( 'name' => 'Burmese',                'native' => 'မြန်မာဘာသာ',       'flag' => '🇲🇲' ),
        // East Asia
        'ja_jp' => array( 'name' => 'Japanese',               'native' => '日本語',            'flag' => '🇯🇵' ),
        'zh_cn' => array( 'name' => 'Chinese — Simplified',   'native' => '中文（简体）',       'flag' => '🇨🇳' ),
        'zh_tw' => array( 'name' => 'Chinese — Traditional',  'native' => '中文（繁體）',       'flag' => '🇹🇼' ),
        'zh_hk' => array( 'name' => 'Chinese — Hong Kong',    'native' => '中文（香港）',       'flag' => '🇭🇰' ),
        'ko_kr' => array( 'name' => 'Korean',                 'native' => '한국어',            'flag' => '🇰🇷' ),
        'mn_mn' => array( 'name' => 'Mongolian',              'native' => 'Монгол',           'flag' => '🇲🇳' ),
        // Africa
        'sw_ke' => array( 'name' => 'Swahili',                'native' => 'Kiswahili',        'flag' => '🇰🇪' ),
        'am_et' => array( 'name' => 'Amharic',                'native' => 'አማርኛ',             'flag' => '🇪🇹' ),
        'yo_ng' => array( 'name' => 'Yoruba',                 'native' => 'Yorùbá',           'flag' => '🇳🇬' ),
        'ig_ng' => array( 'name' => 'Igbo',                   'native' => 'Igbo',             'flag' => '🇳🇬' ),
        'ha_ng' => array( 'name' => 'Hausa',                  'native' => 'Hausa',            'flag' => '🇳🇬' ),
        'zu_za' => array( 'name' => 'Zulu',                   'native' => 'isiZulu',          'flag' => '🇿🇦' ),
        'af_za' => array( 'name' => 'Afrikaans',              'native' => 'Afrikaans',        'flag' => '🇿🇦' ),
        'so_so' => array( 'name' => 'Somali',                 'native' => 'Soomaali',         'flag' => '🇸🇴' ),
        // Other / International
        'ca_es' => array( 'name' => 'Catalan',                'native' => 'Català',           'flag' => '🏴' ),
        'eu_es' => array( 'name' => 'Basque',                 'native' => 'Euskara',          'flag' => '🏴' ),
        'gl_es' => array( 'name' => 'Galician',               'native' => 'Galego',           'flag' => '🏴' ),
        'cy_gb' => array( 'name' => 'Welsh',                  'native' => 'Cymraeg',          'flag' => '🏴󠁧󠁢󠁷󠁬󠁳󠁿' ),
        'ga_ie' => array( 'name' => 'Irish',                  'native' => 'Gaeilge',          'flag' => '🇮🇪' ),
        'mt_mt' => array( 'name' => 'Maltese',                'native' => 'Malti',            'flag' => '🇲🇹' ),
        'lb_lu' => array( 'name' => 'Luxembourgish',          'native' => 'Lëtzebuergesch',   'flag' => '🇱🇺' ),
        'be_by' => array( 'name' => 'Belarusian',             'native' => 'Беларуская',       'flag' => '🇧🇾' ),
    );
}
