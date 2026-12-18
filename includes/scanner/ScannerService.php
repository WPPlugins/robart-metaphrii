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
/**
 * Orchestrates the full scan run.
 *
 * Accepts a scope array matching the scope selectors in the UI:
 *   'theme'    => true|false
 *   'plugins'  => array of plugin slugs (e.g. ['woocommerce', 'my-plugin'])
 *   'frontend' => true|false   (scan frontend-facing files)
 *   'backend'  => true|false   (scan admin/backend files)
 *   'js'       => true|false   (PRO — JS scanning via Peast)
 *   'scan_plugin_code' => true|false  (PRO — scan installed plugin PHP/JS)
 *
 * Returns array of RAMPH_StringCandidate objects grouped by type.
 */
class RAMPH_ScannerService {

    /** @var RAMPH_PhpScanner */
    private $php_scanner;

    /** @var string */
    protected $wrapper_name;

    public function __construct() {
        $this->wrapper_name   = ramph_wrapper_name();
        $known_wrappers       = ramph_get_setting( 'known_wrappers' ) ?? array();
        $this->php_scanner    = new RAMPH_PhpScanner( $this->wrapper_name, $known_wrappers );
    }

    /**
     * Run a full scan with the given scope.
     *
     * @param array $scope
     * @return array { candidates: RAMPH_StringCandidate[], files_scanned: int, errors: string[] }
     */
    public function run( array $scope ): array {
        $this->limit_notes   = array();
        $this->skipped_log   = array();
        $this->skipped_total = 0;
        $all_candidates = array();
        $files_scanned  = 0;
        $errors         = array();

        // Text inside __() / esc_html_e() etc. is collected with "UI Strings".
        $this->php_scanner->set_collect_gettext( ! empty( $scope['string_ui'] ) );

        $scan_frontend = ! empty( $scope['frontend'] );
        $scan_backend  = ! empty( $scope['backend'] );

        // ── THEMES ────────────────────────────────────────────────────────────
        if ( ! empty( $scope['themes'] ) && is_array( $scope['themes'] ) ) {
            $all_themes = wp_get_themes();
            foreach ( $scope['themes'] as $theme_slug ) {
                $theme_slug = sanitize_key( $theme_slug );
                if ( ! isset( $all_themes[ $theme_slug ] ) ) continue;
                $theme_dir = get_theme_root() . '/' . $theme_slug;
                if ( ! is_dir( $theme_dir ) ) continue;

                $result = $this->scan_directory( $theme_dir, 'theme_php', $scan_frontend, $scan_backend );
                $all_candidates = array_merge( $all_candidates, $result['candidates'] );
                $files_scanned += $result['files_scanned'];
                $errors         = array_merge( $errors, $result['errors'] );
            }
        }

        // ── THEME / PLUGIN-SUPPLIED STRINGS ───────────────────────────────────
        // Editable text a theme or plugin prints through translate( $text, $domain ):
        // Customizer values, menu names and the like. The scanner can't find these in
        // code, so they're handed over via a filter and collected as gettext strings.
        //
        //   add_filter( 'ramph_scannable_strings', function ( $strings ) {
        //       $strings[] = array( 'text' => get_theme_mod( 'tagline' ), 'domain' => 'my-theme', 'note' => 'Customizer: tagline' );
        //       return $strings;
        //   } );
        //
        // Optional keys: 'context' (gettext context), 'note' (shown in the scan results).
        if ( ! empty( $scope['string_ui'] ) ) {
            foreach ( (array) apply_filters( 'ramph_scannable_strings', array() ) as $item ) {
                $text   = is_array( $item ) ? trim( (string) ( $item['text'] ?? '' ) ) : '';
                $domain = is_array( $item ) ? sanitize_key( (string) ( $item['domain'] ?? '' ) ) : '';
                if ( '' === $text || '' === $domain || ! RAMPH_PhpScannerVisitor::has_words( $text ) ) {
                    continue;
                }
                $all_candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $text,
                    'type'         => 'gettext',
                    'confidence'   => 5,
                    'context_note' => sanitize_text_field( (string) ( $item['note'] ?? 'Supplied by theme/plugin' ) ) . ' · ' . $domain,
                    'domain'       => $domain,
                    'msgctxt'      => sanitize_text_field( (string) ( $item['context'] ?? '' ) ),
                ) );
            }
        }

        // ── DATABASE CONTENT + MEDIA ─────────────────────────────────────────
        // Read in batches so every post and media item is scanned, however many there are.
        // The Scanner screen fetches these batches itself, one request each (db_paged), so
        // a big library never has to fit into one request.
        if ( empty( $scope['db_paged'] ) ) {
            foreach ( array( 'posts', 'media' ) as $area ) {
                $after = 0;
                do {
                    $batch          = $this->scan_batch( $area, $scope, $after );
                    $all_candidates = array_merge( $all_candidates, $batch['candidates'] );
                    $after          = $batch['next'];
                } while ( $after > 0 );
            }
        }

        // ── WIDGETS ───────────────────────────────────────────────────────────
        if ( ! empty( $scope['string_widgets'] ) ) {
            $r = $this->scan_widgets();
            $all_candidates = array_merge( $all_candidates, $r['candidates'] );
        }

        // ── MENUS ─────────────────────────────────────────────────────────────
        if ( ! empty( $scope['string_menus'] ) ) {
            $r = $this->scan_menus();
            $all_candidates = array_merge( $all_candidates, $r['candidates'] );
        }

        // ── CATEGORIES, TAGS & ATTRIBUTES ─────────────────────────────────────
        if ( ! empty( $scope['string_terms'] ) ) {
            $r = $this->scan_terms();
            $all_candidates = array_merge( $all_candidates, $r['candidates'] );
        }

        // ── LABELS / NOTICES / FORM TEXT (file-based heuristics) ─────────────
        // These re-use PHP/JS file scanning with targeted confidence boosting
        // done at the type_label display level — no separate scan needed.
        // They are surfaced from existing theme/plugin scan results via type tagging.

        // ── EXTRA SCANS ───────────────────────────────────────────────────────
        // Other scanners (the Pro add-on) extend this class and add theirs in run_extras().
        $extra          = $this->run_extras( $scope );
        $all_candidates = array_merge( $all_candidates, $extra['candidates'] ?? array() );
        $files_scanned += (int) ( $extra['files_scanned'] ?? 0 );
        $errors         = array_merge( $errors, $extra['errors'] ?? array() );

        // Remove duplicates (same string found twice, or a post body found by two scans)
        $before         = count( $all_candidates );
        $all_candidates = $this->deduplicate( $all_candidates );

        // Persist the frontend-only skip log so the Pro autopsy can restore false positives.
        // Kept small (path => count/type/sample); refreshed each scan.
        if ( $this->skipped_total > 0 ) {
            update_option( 'ramph_scan_skipped_log', $this->skipped_log, false );
            update_option( 'ramph_scan_skipped_total', $this->skipped_total, false );
        } else {
            delete_option( 'ramph_scan_skipped_log' );
            delete_option( 'ramph_scan_skipped_total' );
        }

        return array(
            'candidates'    => $all_candidates,
            'files_scanned' => $files_scanned,
            'errors'        => $errors,
            'duplicates'    => $before - count( $all_candidates ),
            'limits'        => $this->limit_notes,
            'skipped_total' => $this->skipped_total,
            'skipped_files' => count( $this->skipped_log ),
        );
    }

    /** Rows read per batch when scanning posts and media (filterable: ramph_scan_batch_size). */
    public static function batch_size(): int {
        return max( 50, (int) apply_filters( 'ramph_scan_batch_size', 500 ) );
    }

    /**
     * One batch of posts or media: the rows after $after_id (by ID), up to batch_size().
     *
     * @param string $area     'posts' | 'media'
     * @param array  $scope    Scan scope (post_types for posts, media_alt for media).
     * @param int    $after_id Last ID of the previous batch (0 to start).
     * @return array { candidates: RAMPH_StringCandidate[], next: int (0 = done), read: int, total: int (first batch only) }
     */
    public function scan_batch( string $area, array $scope, int $after_id = 0 ): array {
        $none = array( 'candidates' => array(), 'next' => 0, 'read' => 0, 'total' => 0 );
        if ( 'posts' === $area ) {
            $types = ! empty( $scope['post_types'] ) && is_array( $scope['post_types'] ) ? $scope['post_types'] : array();
            return $types ? $this->scan_db_content( $types, $after_id ) : $none;
        }
        if ( 'media' === $area ) {
            return ! empty( $scope['media_alt'] ) ? $this->scan_media_alt( $after_id ) : $none;
        }
        return $none;
    }

    /** Notes shown under the scan results (an add-on's scans may add some). */
    protected $limit_notes = array();

    /**
     * Extra scans for a subclass to add (the Pro add-on does). Same return shape as run().
     */
    protected function run_extras( array $scope ): array {
        return array( 'candidates' => array(), 'files_scanned' => 0, 'errors' => array() );
    }

    /**
     * Scan all PHP files in a directory recursively.
     *
     * @param string $source_type  Type tag applied to all candidates e.g. 'theme_php', 'plugin_php'
     */
    protected function scan_directory( string $dir, string $source_type, bool $frontend, bool $backend ): array {
        $candidates    = array();
        $files_scanned = 0;
        $errors        = array();

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ( $iterator as $file ) {
            if ( ! $file->isFile() ) continue;
            if ( $file->getExtension() !== 'php' ) continue;

            $path = $file->getRealPath();

            // Skip vendor directories
            if ( str_contains( $path, '/vendor/' ) ) continue;
            if ( str_contains( $path, '/node_modules/' ) ) continue;

            // Frontend/backend filter based on path heuristics
            $is_admin_file = self::is_admin_path( $path );
            if ( ! $is_admin_file && ! $frontend ) continue;

            try {
                $file_candidates = $this->php_scanner->scan( $path, 'detect' );
                // Tag each candidate with the source type
                foreach ( $file_candidates as $c ) {
                    if ( 'gettext' !== $c->type ) {
                        $c->type = $source_type;
                    }
                }

                // Frontend-only scan: an admin file is filtered out, but we record WHAT was
                // skipped (path + the strings it holds) so the scan report can show the count
                // and the Pro autopsy can restore a whole file if the filter was wrong.
                if ( $is_admin_file && ! $backend ) {
                    $this->record_skipped_file( $path, $source_type, $file_candidates );
                    continue;
                }

                $candidates    = array_merge( $candidates, $file_candidates );
                $files_scanned++;
            } catch ( \Exception $e ) {
                $errors[] = $path . ': ' . $e->getMessage();
            }
        }

        return compact( 'candidates', 'files_scanned', 'errors' );
    }

    /**
     * Skip log for the frontend-only scan.
     *
     * When Scan Backend is OFF, admin files are not collected — but nothing is silently lost:
     * each skipped file is recorded here with the number of translatable strings it held and a
     * small sample of them. The scan report shows the total ("Skipped N backend strings"), and
     * the Pro autopsy reads this log to let the user restore a file the filter wrongly flagged.
     *
     * @var array<string,array{count:int,type:string,sample:string[]}>
     */
    protected $skipped_log = array();

    /** Total translatable strings skipped as backend in this run (frontend-only scope). */
    protected $skipped_total = 0;

    /**
     * Record one admin file that the frontend-only scan skipped.
     *
     * @param RAMPH_StringCandidate[] $file_candidates
     */
    protected function record_skipped_file( string $path, string $source_type, array $file_candidates ): void {
        $n = count( $file_candidates );
        if ( $n < 1 ) {
            return; // nothing translatable in it — not worth logging
        }
        $sample = array();
        foreach ( array_slice( $file_candidates, 0, 3 ) as $c ) {
            $sample[] = (string) ( $c->text ?? '' );
        }
        $this->skipped_total       += $n;
        $this->skipped_log[ $path ] = array(
            'count'  => $n,
            'type'   => $source_type,
            'sample' => $sample,
        );
    }

    /**
     * Decide whether a PHP file is "admin / backend" for the frontend/backend scope filter.
     *
     * Source code can't tell us for certain whether a __() string reaches a visitor — a
     * plugin can print the same string on the shop and in its settings screen. So we work
     * from the path, which in practice sorts the overwhelming majority correctly:
     *
     *   - Explicit admin/backend directories.
     *   - WordPress/WooCommerce conventions: includes/admin*, *-admin.php, class-*-admin.php,
     *     settings pages, importers/exporters, WP-CLI commands.
     *   - Engine internals that never emit visitor text: REST/Store API, src/Internal,
     *     src/Database, bundled libraries (action-scheduler, /packages/).
     *   - Pure data arrays that ship fully translated in the locale's language pack and so
     *     must never be sent for translation: WooCommerce i18n/states|countries|currencies|continents.
     *   - Admin-only UI: the Customizer and widget admin classes.
     *
     * This is deliberately broad: when the Backend scope is OFF, a false "this is admin"
     * only means a borderline string isn't captured — and anything genuinely visitor-facing
     * that it skips (Woo cart/checkout/emails, etc.) is covered by the locale language pack,
     * not by Metaphrii. Tune per site with the 'ramph_admin_path_pattern' filter.
     *
     * @param string $path Absolute file path (forward slashes).
     * @return bool True if the file should be treated as backend/admin.
     */
    public static function is_admin_path( string $path ): bool {
        $path = str_replace( '\\', '/', $path );

        // One case-insensitive alternation. Kept as a single pattern so it's cheap to run
        // per file and easy to read/extend. Anchored loosely on path segments, not filenames
        // alone, to avoid matching e.g. a legitimate "administrator-greeting" string file.
        $pattern = '~'
            . '/admin/|/backend/|'                               // explicit admin dirs
            . '/includes/admin|/admin-|'                         // includes/admin*, admin-views/, admin-*
            . '-admin\.php$|class-[a-z0-9-]*-admin|'             // *-admin.php, class-*-admin.php
            . '/settings/|-settings\.php$|/settings\.php$|class-[a-z0-9-]*-settings|' // settings pages: dir, *-settings.php, bare settings.php, class-*-settings
            . 'customizer\.php$|'                                // theme inc/customizer.php (a FILE, not just /customizer/ dir)
            . '/importers?/|/exporters?/|/export/|class-[a-z0-9-]*-(?:importer|exporter)|' // import/export tooling
            . '/cli/|class-[a-z0-9-]*-cli|'                      // WP-CLI
            . '/rest-api/|/storeapi/|/store-api/|class-[a-z0-9-]*-rest|rest-[a-z0-9-]*\.php$|' // REST: dirs + class-*-rest*, rest-*.php
            . '/src/internal/|/src/database/|'                   // engine internals
            . '/gateways?/|class-[a-z0-9-]*-gateway|'            // payment gateway settings (Authorize.net etc.)
            . '/editor/|/editor-templates/|/admin-templates/|'  // builder editor UIs (Elementor etc.)
            . '/packages/|/action-scheduler/|'                   // bundled libraries
            . '/i18n/(?:states|countries|currencies|continents)|' // data arrays (ship in language pack)
            . '/customizer/|/widgets/'                           // admin-side UI
            . '~i';

        /**
         * Filter the admin-path detection pattern, or short-circuit with a boolean.
         *
         * Return null (default) to use the built-in pattern. Return true/false to force
         * the decision for this path. Return a string to replace the regex entirely.
         *
         * @param string|bool|null $pattern Built-in regex (default).
         * @param string           $path    The file path being classified.
         */
        $override = apply_filters( 'ramph_admin_path_pattern', $pattern, $path );
        if ( is_bool( $override ) ) {
            return $override;
        }
        if ( is_string( $override ) && '' !== $override ) {
            $pattern = $override;
        }

        return (bool) preg_match( $pattern, $path );
    }

    /**
     * Scan database post content for translatable text.
     *
     * @param string[] $post_types e.g. ['post', 'page', 'product']
     */
    private function scan_db_content( array $post_types, int $after_id = 0 ): array {
        global $wpdb;
        $candidates = array();

        $post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
        if ( ! $post_types ) {
            return array( 'candidates' => $candidates, 'next' => 0, 'read' => 0, 'total' => 0 );
        }
        $holders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
        $batch   = self::batch_size();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $holders is one %s per post type, built above, so the checker can't count them; every value goes through prepare(). A one-off scan read, not worth caching.
        $total = 0;
        if ( 0 === $after_id ) {
            $total = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$holders})",
                $post_types
            ) );
        }
        $posts = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_title, post_content, post_excerpt, post_type
             FROM {$wpdb->posts}
             WHERE post_status = 'publish'
             AND post_type IN ({$holders})
             AND ID > %d
             ORDER BY ID ASC
             LIMIT %d",
            array_merge( $post_types, array( $after_id, $batch ) )
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $next = count( $posts ) === $batch ? (int) end( $posts )->ID : 0;

        foreach ( $posts as $post ) {
            // Post title
            if ( ! empty( $post->post_title ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $post->post_title,
                    'type'         => 'post_title',
                    'post_id'      => (int) $post->ID,
                    'field'        => 'post_title',
                    'confidence'   => 4,
                    'context_note' => $post->post_type . ' title',
                ) );
            }

            // Post excerpt
            if ( ! empty( $post->post_excerpt ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $post->post_excerpt,
                    'type'         => 'post_excerpt',
                    'post_id'      => (int) $post->ID,
                    'field'        => 'post_excerpt',
                    'confidence'   => 4,
                    'context_note' => $post->post_type . ' excerpt',
                ) );
            }

            // Post content — preserve HTML markup, strip Gutenberg block comments
            if ( ! empty( $post->post_content ) ) {
                $content = preg_replace( '/<!--\s*wp:[^>]*-->/U', '', $post->post_content );
                $content = preg_replace( '/<!--\s*\/wp:[^>]*-->/U', '', $content );
                $content = trim( $content );
                if ( mb_strlen( wp_strip_all_tags( $content ) ) > 5 ) {
                    $candidates[] = new RAMPH_StringCandidate( array(
                        'text'         => $content,
                        'type'         => 'post_content',
                        'post_id'      => (int) $post->ID,
                        'field'        => 'post_content',
                        'confidence'   => 3,
                        'context_note' => $post->post_type . ' content',
                    ) );
                }
            }
        }

        return array( 'candidates' => $candidates, 'next' => $next, 'read' => count( $posts ), 'total' => $total );
    }

    /**
     * Scan media library for translatable text: title, caption, description, alt text.
     */
    private function scan_media_alt( int $after_id = 0 ): array {
        global $wpdb;
        $candidates = array();
        $batch      = self::batch_size();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off scan read, not worth caching.
        $total = 0;
        if ( 0 === $after_id ) {
            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit'" );
        }
        $attachments = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_title, post_excerpt, post_content
             FROM {$wpdb->posts}
             WHERE post_type = 'attachment'
             AND post_status = 'inherit'
             AND ID > %d
             ORDER BY ID ASC
             LIMIT %d",
            $after_id,
            $batch
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $next = count( $attachments ) === $batch ? (int) end( $attachments )->ID : 0;
        // Alt text for the whole batch in one query.
        update_meta_cache( 'post', array_map( static function ( $a ) { return (int) $a->ID; }, $attachments ) );

        foreach ( $attachments as $att ) {
            // Title / Name
            if ( ! empty( $att->post_title ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $att->post_title,
                    'type'         => 'media_alt',
                    'post_id'      => (int) $att->ID,
                    'field'        => 'post_title',
                    'confidence'   => 3,
                    'context_note' => 'Media title',
                ) );
            }

            // Caption (post_excerpt)
            if ( ! empty( $att->post_excerpt ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $att->post_excerpt,
                    'type'         => 'media_alt',
                    'post_id'      => (int) $att->ID,
                    'field'        => 'post_excerpt',
                    'confidence'   => 3,
                    'context_note' => 'Media caption',
                ) );
            }

            // Description (post_content)
            if ( ! empty( $att->post_content ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $att->post_content,
                    'type'         => 'media_alt',
                    'post_id'      => (int) $att->ID,
                    'field'        => 'post_content',
                    'confidence'   => 3,
                    'context_note' => 'Media description',
                ) );
            }

            // Alt text (postmeta)
            $alt = get_post_meta( (int) $att->ID, '_wp_attachment_image_alt', true );
            if ( ! empty( $alt ) ) {
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $alt,
                    'type'         => 'media_alt',
                    'post_id'      => (int) $att->ID,
                    'field'        => 'alt',
                    'confidence'   => 3,
                    'context_note' => 'Media alt text',
                ) );
            }
        }

        return array( 'candidates' => $candidates, 'next' => $next, 'read' => count( $attachments ), 'total' => $total );
    }

    /**
     * Scan registered widget areas for translatable text.
     * Reads the serialised sidebars_widgets option and pulls text/title fields.
     */
    private function scan_widgets(): array {
        $candidates = array();
        $sidebars   = get_option( 'sidebars_widgets', array() );
        $all_widget_options = array();

        // Collect all widget option keys
        foreach ( $sidebars as $sidebar_id => $widget_ids ) {
            if ( ! is_array( $widget_ids ) ) continue;
            foreach ( $widget_ids as $widget_id ) {
                if ( ! is_string( $widget_id ) ) continue;
                // widget_id is e.g. "text-2" — base is "text", number is 2
                if ( ! preg_match( '/^(.+)-(\d+)$/', $widget_id, $m ) ) continue;
                $base   = $m[1];
                $number = (int) $m[2];
                $option_name = 'widget_' . $base;
                if ( ! isset( $all_widget_options[ $option_name ] ) ) {
                    $all_widget_options[ $option_name ] = get_option( $option_name, array() );
                }
                $instance = $all_widget_options[ $option_name ][ $number ] ?? null;
                if ( ! is_array( $instance ) ) continue;

                // Extract text fields
                $text_keys = array( 'title', 'text', 'content', 'before_title', 'after_title' );
                foreach ( $text_keys as $key ) {
                    if ( empty( $instance[ $key ] ) ) continue;
                    $val = wp_strip_all_tags( (string) $instance[ $key ] );
                    if ( mb_strlen( trim( $val ) ) < 2 ) continue;
                    $candidates[] = new RAMPH_StringCandidate( array(
                        'text'         => trim( $val ),
                        'type'         => 'widget_text',
                        'context_note' => 'Widget: ' . $base . ' — ' . $key,
                        'confidence'   => 3,
                    ) );
                }
            }
        }

        return array( 'candidates' => $candidates );
    }

    /**
     * Scan registered nav menus for translatable item labels.
     */
    private function scan_menus(): array {
        $candidates = array();
        $menus      = wp_get_nav_menus();

        foreach ( $menus as $menu ) {
            $items = wp_get_nav_menu_items( $menu->term_id );
            if ( ! is_array( $items ) ) continue;
            foreach ( $items as $item ) {
                $label = trim( $item->title ?? '' );
                if ( mb_strlen( $label ) < 1 ) continue;
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $label,
                    'type'         => 'menu_label',
                    'post_id'      => (int) $item->ID,
                    'field'        => 'title',
                    'context_note' => 'Menu: ' . $menu->name,
                    'confidence'   => 4,
                ) );
            }
        }

        return array( 'candidates' => $candidates );
    }

    /**
     * Taxonomies whose terms visitors see: categories, tags, product categories and tags,
     * product attributes (sizes, colours…) and any other taxonomy with an admin screen.
     * Internal ones (menus, post formats, product types…) are left out.
     */
    public static function term_taxonomies(): array {
        $skip = array( 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area',
                       'wp_pattern_category', 'product_type', 'product_visibility', 'product_shipping_class',
                       'elementor_library_type', 'elementor_library_category', 'elementor_font_type' );
        $taxonomies = array();
        foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
            if ( in_array( $tax->name, $skip, true ) ) continue;
            // Product attributes (pa_*) are often not public, but their values show on every product.
            if ( ! $tax->show_ui && 0 !== strpos( $tax->name, 'pa_' ) ) continue;
            $taxonomies[] = $tax->name;
        }
        return (array) apply_filters( 'ramph_scan_taxonomies', $taxonomies );
    }

    /**
     * Scan category, tag and attribute names and their descriptions.
     * Stored against the term ID (in the post-ID column), field 'name' or 'description'.
     */
    private function scan_terms(): array {
        $candidates = array();
        $taxonomies = self::term_taxonomies();
        if ( empty( $taxonomies ) ) return array( 'candidates' => $candidates );

        $terms = get_terms( array( 'taxonomy' => $taxonomies, 'hide_empty' => false ) );
        if ( is_wp_error( $terms ) ) return array( 'candidates' => $candidates );

        foreach ( $terms as $term ) {
            $tax   = get_taxonomy( $term->taxonomy );
            $label = $tax ? $tax->labels->singular_name : $term->taxonomy;
            foreach ( array( 'name' => $term->name, 'description' => $term->description ) as $field => $text ) {
                $text = trim( (string) $text );
                if ( '' === $text || '' === ramph_norm_text( $text ) ) continue;
                if ( 'name' === $field && 'Uncategorized' === $text && 'category' === $term->taxonomy ) continue;
                $candidates[] = new RAMPH_StringCandidate( array(
                    'text'         => $text,
                    'type'         => 'taxonomy_term',
                    'post_id'      => (int) $term->term_id,
                    'field'        => $field,
                    'context_note' => $label . ( 'description' === $field ? ' description: ' : ': ' ) . $term->name,
                    'confidence'   => 'name' === $field ? 4 : 3,
                ) );
            }
        }
        return array( 'candidates' => $candidates );
    }

    /**
     * Remove duplicate candidates.
     *
     * - gettext: one per domain + context + text, wherever it is used.
     * - Post strings (post_id set): one per post + type + text.
     * - Gutenberg blocks of a post whose whole body was already collected as post_content
     *   are dropped: the body translation already covers them.
     * - Everything else: one per text + file + line.
     *
     * @param RAMPH_StringCandidate[] $candidates
     * @return RAMPH_StringCandidate[]
     */
    private function deduplicate( array $candidates ): array {
        $bodies = array();
        foreach ( $candidates as $c ) {
            if ( 'post_content' === $c->type && $c->post_id ) $bodies[ (int) $c->post_id ] = true;
        }

        $seen = array();
        $out  = array();

        foreach ( $candidates as $c ) {
            if ( 'gutenberg_block' === $c->type && isset( $bodies[ (int) $c->post_id ] ) ) continue;

            if ( 'gettext' === $c->type ) {
                $key = md5( 'gettext|' . $c->domain . '|' . $c->msgctxt . '|' . $c->text );
            } elseif ( $c->post_id ) {
                // Type stays in the key: the front end looks post translations up by post + type,
                // so a title and an excerpt with the same wording each need their own row.
                $key = md5( 'post|' . (int) $c->post_id . '|' . $c->type . '|' . trim( $c->text ) );
            } else {
                $key = md5( $c->text . '|' . $c->file . '|' . $c->line . '|' . $c->field );
            }
            if ( isset( $seen[ $key ] ) ) continue;
            $seen[ $key ] = true;
            $out[]        = $c;
        }

        return $out;
    }

    /**
     * " AND <column> IN ('a','b')" for the given post types, or '' when none are given.
     */
    protected function post_type_sql( array $post_types, string $column ): string {
        global $wpdb;
        $post_types = array_filter( array_map( 'sanitize_key', $post_types ) );
        if ( empty( $post_types ) ) return '';
        $list = implode( ',', array_map( function( $pt ) use ( $wpdb ) {
            return $wpdb->prepare( '%s', $pt );
        }, $post_types ) );
        return " AND {$column} IN ({$list})";
    }

    /**
     * Group candidates by type for the results UI.
     *
     * @param RAMPH_StringCandidate[] $candidates
     * @return array<string, RAMPH_StringCandidate[]>
     */
    public static function group_by_type( array $candidates ): array {
        $groups = array();
        foreach ( $candidates as $c ) {
            $groups[ $c->type ][] = $c;
        }
        ksort( $groups );
        return $groups;
    }

    /**
     * Type display labels for the results UI.
     */
    public static function type_label( string $type ): string {
        $labels = array(
            'gettext'         => 'Theme & Plugin Text (translation-ready)',
            'theme_php'       => 'Theme — PHP Strings',
            'theme_js'        => 'Theme — JavaScript Strings',
            'plugin_php'      => 'Plugin — PHP Strings',
            'plugin_js'       => 'Plugin — JavaScript Strings',
            'ui_string'       => 'UI Strings',
            'js_string'       => 'JavaScript Strings',
            'post_title'      => 'Page / Post Titles',
            'post_content'    => 'Page / Post Content',
            'post_excerpt'    => 'Excerpts',
            'media_alt'       => 'Media Alt Text',
            'widget_text'     => 'Widgets',
            'menu_label'      => 'Menu Labels',
            'taxonomy_term'   => 'Categories, Tags & Attributes',
            'acf_field'       => 'Custom Fields (ACF)',
            'woo_product'     => 'WooCommerce',
            'elementor'       => 'Elementor',
            'wpbakery'        => 'WPBakery',
            'beaver_builder'  => 'Beaver Builder',
            'gutenberg_block' => 'Gutenberg Blocks',
        );
        return $labels[ $type ] ?? ucwords( str_replace( '_', ' ', $type ) );
    }
}

/**
 * The scanner to use. An add-on can supply a subclass of RAMPH_ScannerService:
 *     add_filter( 'ramph_scanner_service_class', fn() => 'My_Scanner' );
 */
function ramph_scanner_service(): RAMPH_ScannerService {
    $class = (string) apply_filters( 'ramph_scanner_service_class', 'RAMPH_ScannerService' );
    if ( ! class_exists( $class ) || ! is_a( $class, 'RAMPH_ScannerService', true ) ) {
        $class = 'RAMPH_ScannerService';
    }
    return new $class();
}
