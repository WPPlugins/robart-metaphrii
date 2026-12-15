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

/**
 * Decides which strings found by RAMPH_PhpScanner are translatable, and collects them.
 * The scanner reads the file's tokens and reports each function call, echo and print with
 * the literal text of its arguments (null where an argument isn't plain text).
 */
class RAMPH_PhpScannerVisitor {

    private $file;
    private $mode;
    private $wrapper_name;
    private $wp_i18n;
    private $skip_functions;
    private $output_functions;
    private $label_vars;
    private $collect_gettext;

    /**
     * WordPress i18n functions → argument positions.
     * text = msgid, plural = msgid_plural (null if none), ctx = msgctxt (null if none), domain.
     */
    private const GETTEXT_ARGS = array(
        '__'         => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        '_e'         => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        'esc_html__' => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        'esc_html_e' => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        'esc_attr__' => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        'esc_attr_e' => array( 'text' => 0, 'plural' => null, 'ctx' => null, 'domain' => 1 ),
        '_x'         => array( 'text' => 0, 'plural' => null, 'ctx' => 1,    'domain' => 2 ),
        '_ex'        => array( 'text' => 0, 'plural' => null, 'ctx' => 1,    'domain' => 2 ),
        'esc_html_x' => array( 'text' => 0, 'plural' => null, 'ctx' => 1,    'domain' => 2 ),
        'esc_attr_x' => array( 'text' => 0, 'plural' => null, 'ctx' => 1,    'domain' => 2 ),
        '_n'         => array( 'text' => 0, 'plural' => 1,    'ctx' => null, 'domain' => 3 ),
        '_nx'        => array( 'text' => 0, 'plural' => 1,    'ctx' => 3,    'domain' => 4 ),
    );

    /** @var RAMPH_StringCandidate[] */
    private $candidates = array();

    public function __construct( string $file, string $mode, string $wrapper_name, array $wp_i18n, array $skip_functions, array $output_functions, array $label_vars, bool $collect_gettext = false ) {
        $this->collect_gettext  = $collect_gettext;
        $this->file             = $file;
        $this->mode             = $mode;
        $this->wrapper_name     = $wrapper_name;
        $this->wp_i18n          = $wp_i18n;
        $this->skip_functions   = $skip_functions;
        $this->output_functions = $output_functions;
        $this->label_vars       = $label_vars;
    }

    // ── NORMALISE ─────────────────────────────────────────────────────────────

    /**
     * Normalise a function name for comparison — PHP function calls are case-insensitive.
     */
    private function norm( string $name ): string {
        return strtolower( $name );
    }

    // ── EVENTS (from RAMPH_PhpScanner) ────────────────────────────────────────

    /**
     * A function call.
     *
     * @param string        $name Function name as written (namespace kept, leading \ removed).
     * @param (string|null)[] $args Literal text of each argument, null where it isn't plain text.
     * @param int           $line Line of the call.
     */
    public function on_call( string $name, array $args, int $line ): void {
        if ( $this->mode === 'extract' ) {
            $this->try_extract( $name, $args, $line );
        } else {
            $this->try_detect( $name, $args, $line );
        }
    }

    /**
     * An echo statement (or the short echo tag).
     *
     * @param (string|null)[] $values Literal text of each expression echoed.
     */
    public function on_echo( array $values, int $line ): void {
        if ( $this->mode === 'extract' ) return;
        foreach ( $values as $text ) {
            if ( $text === null ) continue;
            $score = $this->score( $text, 'echo', null );
            $this->add( $text, 'ui_string', $line, $score, 'echo statement' );
        }
    }

    /** A print statement, with the literal text printed (or null). */
    public function on_print( ?string $text, int $line ): void {
        if ( $this->mode === 'extract' || $text === null ) return;
        $score = $this->score( $text, 'print', null );
        $this->add( $text, 'ui_string', $line, $score, 'print statement' );
    }

    // ── EXTRACT MODE ──────────────────────────────────────────────────────────

    private function try_extract( string $name, array $args, int $line ): void {
        if ( $this->norm( $name ) !== $this->norm( $this->wrapper_name ) ) return;

        $text = $args[0] ?? null;
        if ( $text === null ) return;

        $this->add( $text, 'ui_string', $line, 5, 'Wrapped in ' . $this->wrapper_name . '()' );
    }

    // ── DETECT MODE ───────────────────────────────────────────────────────────

    private function try_detect( string $func_name, array $args, int $line ): void {
        // Skip wrapper (already registered) and all i18n functions
        $func_norm = $this->norm( $func_name );
        if ( $func_norm === $this->norm( $this->wrapper_name ) ) return;
        if ( isset( self::GETTEXT_ARGS[ $func_norm ] ) ) {
            if ( $this->collect_gettext ) {
                $this->collect_gettext_call( $args, $func_norm, $line );
            }
            return;
        }
        if ( in_array( $func_norm, array_map( array( $this, 'norm' ), $this->wp_i18n ), true ) ) return;

        // Skip functions whose args are never translatable
        if ( in_array( $func_norm, array_map( array( $this, 'norm' ), $this->skip_functions ), true ) ) return;

        $is_output = in_array( $func_name, $this->output_functions, true );

        foreach ( $args as $i => $text ) {
            if ( $text === null ) continue;

            $context = $is_output ? 'output_function' : 'function_arg';
            $score   = $this->score( $text, $context, null );
            $note    = $func_name . '() arg ' . ( $i + 1 );
            $this->add( $text, 'ui_string', $line, $score, $note );
        }
    }

    // ── GETTEXT ───────────────────────────────────────────────────────────────

    /**
     * A WordPress i18n call (__, _e, esc_html__ and friends) with a literal text and domain. These strings are
     * translatable by design; Metaphrii translates them at runtime via the gettext
     * filters (includes/frontend/gettext.php). Only literal text + literal domain
     * are collected; calls built from variables can't be matched at runtime anyway.
     * Plural calls add the singular and the plural form as two candidates.
     */
    private function collect_gettext_call( array $args, string $func, int $line ): void {
        $map    = self::GETTEXT_ARGS[ $func ];
        $domain = $args[ $map['domain'] ] ?? null;
        if ( $domain === null ) {
            // No domain argument = WordPress core's 'default' domain.
            if ( count( $args ) > $map['domain'] ) return; // domain given but not a literal
            $domain = 'default';
        }
        $ctx = $map['ctx'] === null ? '' : ( $args[ $map['ctx'] ] ?? null );
        if ( $ctx === null ) return;

        $forms = array( $map['text'] );
        if ( $map['plural'] !== null ) $forms[] = $map['plural'];

        foreach ( $forms as $pos ) {
            $text = $args[ $pos ] ?? null;
            if ( $text === null || ! self::has_words( $text ) ) continue;
            $this->candidates[] = new RAMPH_StringCandidate( array(
                'text'         => $text,
                'type'         => 'gettext',
                'file'         => $this->file,
                'line'         => $line,
                'confidence'   => 5,
                'context_note' => $func . '() · ' . $domain . ( $ctx !== '' ? ' · ' . $ctx : '' ),
                'domain'       => $domain,
                'msgctxt'      => $ctx,
            ) );
        }
    }

    /**
     * True when the string has letters left after removing HTML tags and printf
     * placeholders (%s, %1$s, %d…). '<a href="%s">%s</a>' has none — nothing to translate.
     */
    public static function has_words( string $text ): bool {
        $bare = preg_replace( '/%(\d+\$)?[-+ 0#]*\d*(\.\d+)?[bcdeEfFgGosuxX]/', '', wp_strip_all_tags( $text ) );
        return (bool) preg_match( '/\p{L}{2,}/u', (string) $bare );
    }

    // ── HELPERS ───────────────────────────────────────────────────────────────

    /**
     * Confidence scoring. Returns integer score per spec.
     */
    private function score( string $text, string $context, ?string $var_name ): int {
        $score = 0;

        // Positive signals
        if ( str_contains( $text, ' ' ) )                             $score += 2;
        if ( preg_match( '/[.?!:]$/', $text ) )                      $score += 1;
        if ( preg_match( '/^[A-Z][a-z].*\s/', $text ) )              $score += 1; // sentence form
        if ( in_array( $context, array( 'echo', 'print' ), true ) )  $score += 2;
        if ( $context === 'output_function' )                         $score += 1;

        if ( $var_name !== null ) {
            $lower = strtolower( $var_name );
            foreach ( $this->label_vars as $kw ) {
                if ( str_contains( $lower, $kw ) ) {
                    $score += 2;
                    break;
                }
            }
        }

        // Negative signals
        if ( preg_match( '/^\d+(\.\d+)?$/', $text ) )                  $score -= 3; // numeric only
        if ( preg_match( '/^https?:\/\//', $text ) )                   $score -= 3; // full URL
        if ( preg_match( '/^#?[a-f0-9]{6,8}$/i', $text ) )            $score -= 3; // hex colour
        if ( preg_match( '/^[\w.]+@[\w.]+$/', $text ) )                $score -= 3; // email
        if ( preg_match( '/^[a-z0-9]+[-_][a-z0-9_\-]+$/', $text ) )   $score -= 2; // kebab/snake
        if ( preg_match( '/^[a-z][a-zA-Z0-9]+$/', $text ) )           $score -= 2; // camelCase
        if ( preg_match( '/^[A-Z][a-zA-Z0-9]+$/', $text ) )           $score -= 2; // PascalCase
        if ( preg_match( '/^[A-Z_]+$/', $text ) )                      $score -= 2; // ALL_CAPS
        if ( str_contains( $text, '::' ) || str_contains( $text, '\\' ) ) $score -= 3;
        if ( mb_strlen( $text ) < 2 )                                  $score -= 2;

        // URL path — leading slash e.g. /cookie-policy or /cookie policy or /wp-content/themes/foo
        if ( preg_match( '/^\/[\w]/', $text ) )                        $score -= 5;

        // Any path-like string with slashes and no spaces (catches word/word patterns)
        if ( preg_match( '/^[\w.\-]+\/[\w.\-\/]+$/', $text ) )         $score -= 3;

        // String contains only HTML tags and whitespace — no translatable text
        $stripped = wp_strip_all_tags( $text );
        if ( $stripped === '' && str_contains( $text, '<' ) )          $score -= 5;

        // String has no word characters at all (pure punctuation/symbols/tags)
        if ( ! preg_match( '/\w/', $text ) )                           $score -= 3;

        // Only markup and printf placeholders, e.g. '<a href="%s">%s</a>' — never translatable
        if ( ! self::has_words( $text ) )                               $score -= 5;

        // ── CODE / CSS / JS / HEADER heuristics ───────────────────────────────
        // These catch code the scanner must never offer as copy, regardless of which
        // function wrapped it — e.g. Twig/Elementor internals, inline CSS/JS, HTTP
        // headers. A strong penalty (-8) drops them below the add() threshold (score
        // <= 0 is discarded entirely), so they never appear as a ticked candidate.
        if ( self::looks_like_code( $text ) )                           $score -= 8;

        return $score;
    }

    /**
     * True when a string reads as CODE, CSS, JS or an HTTP header rather than
     * user-facing copy. Deliberately conservative: it targets shapes that prose
     * does not have, so real sentences (even ones with the odd symbol) are kept.
     */
    public static function looks_like_code( string $text ): bool {
        $t = trim( $text );
        if ( $t === '' ) return false;

        // PHP variable interpolation: $var, $this->x, ${...}, $%1$s positional specifier.
        if ( preg_match( '/\$[A-Za-z_{]/', $t ) )           return true;
        if ( preg_match( '/%\d+\$[bcdeEfFgGosuxX]/', $t ) ) return true; // %1$s style

        // Code operators / syntax that prose doesn't use: ->  =>  &&  ||  ::  ();
        if ( preg_match( '/(->|=>|&&|\|\||::|\(\s*\)|\)\s*;|\{\s*\$)/', $t ) ) return true;

        // A statement that ends in a semicolon and carries a bracket/paren/assignment.
        if ( preg_match( '/;\s*$/', $t ) && preg_match( '/[(){}\[\]=]/', $t ) ) return true;

        // JavaScript give-aways.
        if ( preg_match( '/\b(function|return|typeof|document|window|console|var|const|let)\b\s*[\(.]/', $t ) ) return true;
        if ( preg_match( '/\b(document|window)\./', $t ) ) return true;

        // CSS: a selector/at-rule that opens a declaration block { ... }.
        if ( preg_match( '/[.#@][A-Za-z_][^\n{]*\{[^}]*\}/', $t ) )              return true;
        if ( preg_match( '/^\s*@(media|supports|keyframes|font-face|import)\b/i', $t ) ) return true;
        // A CSS declaration: "property: value;" with a CSS-ish property name.
        if ( preg_match( '/^[a-z-]+\s*:\s*[^;]+;\s*$/i', $t ) && preg_match( '/[;{}]/', $t ) ) return true;

        // HTTP header shape: "Header-Name: value", the name being Token-Token with no
        // spaces (prose never has a hyphenated capitalised token immediately before a colon).
        if ( preg_match( '/^[A-Za-z][A-Za-z0-9]*(-[A-Za-z0-9]+)+\s*:\s/', $t ) ) return true;

        return false;
    }

    private function add( string $text, string $type, int $line, int $score, string $note ): void {
        // Skip if score too low or text is empty
        if ( $score <= 0 ) return;
        if ( trim( $text ) === '' ) return;

        $this->candidates[] = new RAMPH_StringCandidate( array(
            'text'         => $text,
            'type'         => $type,
            'file'         => $this->file,
            'line'         => $line,
            'confidence'   => $score,
            'context_note' => $note,
        ) );
    }

    public function get_candidates(): array {
        return $this->candidates;
    }
}
