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

require_once __DIR__ . '/PhpScannerVisitor.php';

/**
 * Scans a single PHP file with PHP's own tokenizer (token_get_all), no third-party parser.
 *
 * The file is read as tokens, never run. The scanner looks for three things and hands each
 * to RAMPH_PhpScannerVisitor, which decides what is a translatable string:
 *   - function calls (name followed by "("), with each argument's literal text, if any;
 *   - echo statements (and the short echo tag), with each expression's literal text;
 *   - print statements.
 * A "literal" is a quoted string, a heredoc/nowdoc without variables, or several of those
 * joined with "."; anything built from variables or other code has no literal text.
 *
 * Two modes:
 *   - extract:  find strings already wrapped in the configured wrapper function
 *   - detect:   find unwrapped string candidates via confidence scoring
 */
class RAMPH_PhpScanner {

    /** @var string The configured wrapper function name e.g. 'ramph_t' */
    private $wrapper_name;

    /** @var string[] WP core i18n function names — already translated, skip */
    private $wp_i18n = array( '__', '_e', '_x', '_ex', '_n', '_nx', 'esc_html__', 'esc_html_e', 'esc_html_x', 'esc_attr__', 'esc_attr_e', 'esc_attr_x' );

    /** @var string[] Functions whose arguments are never translatable strings */
    private $skip_functions = array(
        'add_action', 'add_filter', 'remove_action', 'remove_filter',
        'wp_enqueue_script', 'wp_enqueue_style', 'wp_register_script', 'wp_register_style',
        'register_post_type', 'register_taxonomy',
        'plugin_basename', 'plugin_dir_path', 'plugin_dir_url',
        'defined', 'define', 'constant',
        'add_rewrite_rule', 'add_rewrite_tag',
        'class_exists', 'function_exists', 'method_exists',
        'get_option', 'update_option', 'delete_option',
        'get_post_meta', 'update_post_meta', 'delete_post_meta',
        // printf family: a bare format string is CODE (a genuinely translatable
        // format is wrapped in __()/esc_html__() and collected on the gettext path,
        // not as a bare sprintf arg). Skipping these drops Twig/Elementor internals
        // like "sprintf() arg 1" that are really PHP expressions with $vars and %1$s.
        'sprintf', 'printf', 'vsprintf', 'vprintf', 'sscanf', 'fprintf',
        // Inline CSS / JS blobs — the arg is a stylesheet or a script, never copy.
        'wp_add_inline_style', 'wp_add_inline_script',
        // Raw HTTP headers — "X-Content-Type-Options: nosniff" etc.
        'header',
        // Template / code plumbing whose string args are identifiers or code.
        'loadtemplate', 'do_action', 'apply_filters', 'wp_json_encode', 'json_encode',
        'preg_match', 'preg_replace', 'preg_match_all', 'str_starts_with', 'str_contains',
        'str_ends_with', 'wp_remote_get', 'wp_remote_post',
    );

    /** @var string[] Known WP output functions — string args are likely translatable */
    private $output_functions = array(
        'esc_html', 'esc_attr', 'esc_html__', 'esc_attr__', 'wp_kses_post', 'wp_kses',
        'the_title', 'the_content', 'the_excerpt',
        'add_menu_page', 'add_submenu_page', 'add_options_page',
        'add_meta_box',
    );

    /** @var string[] Variable name segments that signal translatability */
    private $label_vars = array( 'label', 'message', 'title', 'error', 'placeholder', 'text', 'button', 'description', 'heading', 'caption', 'tooltip', 'notice' );

    /** @var bool Collect strings inside WordPress i18n functions as 'gettext' candidates */
    private $collect_gettext = false;

    /** @var array Significant tokens of the file being scanned: list of [ id, text, line ]. */
    private $toks = array();

    public function set_collect_gettext( bool $on ): void {
        $this->collect_gettext = $on;
    }

    public function __construct( string $wrapper_name = 'ramph_t', array $known_wrappers = array() ) {
        $this->wrapper_name = $wrapper_name;
        // Merge user-defined aliases into the wp_i18n skip list
        if ( ! empty( $known_wrappers ) ) {
            $this->wp_i18n = array_unique( array_merge( $this->wp_i18n, $known_wrappers ) );
        }
    }

    /** Is the scanner usable on this server? (PHP's tokenizer extension, on by default.) */
    public static function available(): bool {
        return function_exists( 'token_get_all' );
    }

    /**
     * Scan a file. Returns array of RAMPH_StringCandidate objects.
     *
     * @param string $file     Absolute path to PHP file
     * @param string $mode     'extract' | 'detect'
     * @return RAMPH_StringCandidate[]
     */
    public function scan( string $file, string $mode = 'detect' ): array {
        if ( ! self::available() ) {
            return array();
        }

        $code = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- reading a local theme file to scan it; unreadable files are skipped.
        if ( $code === false || $code === '' ) return array();

        $this->toks = $this->tokenise( $code );

        $visitor = new RAMPH_PhpScannerVisitor( $file, $mode, $this->wrapper_name, $this->wp_i18n, $this->skip_functions, $this->output_functions, $this->label_vars, $this->collect_gettext );
        $this->walk( $visitor );
        $this->toks = array();

        return $visitor->get_candidates();
    }

    // ── TOKENS ────────────────────────────────────────────────────────────────

    /**
     * The file's tokens without whitespace and comments, each as [ id, text, line ].
     * Single-character tokens ( ( ) , ; . etc. ) use the character itself as the id.
     * The short echo tag counts as echo; a closing tag ends a statement like ";".
     */
    private function tokenise( string $code ): array {
        $out  = array();
        $line = 1;
        foreach ( token_get_all( $code ) as $t ) {
            if ( is_array( $t ) ) {
                list( $id, $text, $line ) = $t;
                if ( T_WHITESPACE === $id || T_COMMENT === $id || T_DOC_COMMENT === $id || T_OPEN_TAG === $id ) continue;
                if ( T_HALT_COMPILER === $id ) break;
                if ( T_OPEN_TAG_WITH_ECHO === $id ) $id = T_ECHO;
                if ( T_CLOSE_TAG === $id || T_INLINE_HTML === $id ) { $id = ';'; }
                $out[] = array( $id, $text, $line );
            } else {
                $out[] = array( $t, $t, $line );
            }
        }
        return $out;
    }

    /** Tokens that open a bracket, and the character that closes each. */
    private function opener( $id ): ?string {
        if ( '(' === $id ) return ')';
        if ( '[' === $id || T_ATTRIBUTE === $id ) return ']';
        if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) return '}';
        return null;
    }

    /** Index of the bracket that closes the one at $i (or the last token if unbalanced). */
    private function closing( int $i ): int {
        $depth = 0;
        $n     = count( $this->toks );
        for ( $j = $i; $j < $n; $j++ ) {
            $id = $this->toks[ $j ][0];
            if ( null !== $this->opener( $id ) ) {
                $depth++;
            } elseif ( ')' === $id || ']' === $id || '}' === $id ) {
                $depth--;
                if ( 0 === $depth ) return $j;
            }
        }
        return $n - 1;
    }

    /**
     * Split the tokens from $from up to (not including) $to at top-level commas.
     *
     * @return array[] List of [ start, end ) index pairs.
     */
    private function split_commas( int $from, int $to ): array {
        $parts = array();
        $depth = 0;
        $start = $from;
        for ( $j = $from; $j < $to; $j++ ) {
            $id = $this->toks[ $j ][0];
            if ( null !== $this->opener( $id ) ) {
                $depth++;
            } elseif ( ')' === $id || ']' === $id || '}' === $id ) {
                $depth--;
            } elseif ( ',' === $id && 0 === $depth ) {
                $parts[] = array( $start, $j );
                $start   = $j + 1;
            }
        }
        if ( $start < $to ) $parts[] = array( $start, $to );
        return $parts;
    }

    // ── WALK ──────────────────────────────────────────────────────────────────

    /** Go through every token once, reporting calls, echo and print to the visitor. */
    private function walk( RAMPH_PhpScannerVisitor $visitor ): void {
        $n = count( $this->toks );
        for ( $i = 0; $i < $n; $i++ ) {
            $id = $this->toks[ $i ][0];

            // Attributes (#[...]) hold class names, not calls: skip them whole.
            if ( T_ATTRIBUTE === $id ) {
                $i = $this->closing( $i );
                continue;
            }

            if ( T_ECHO === $id ) {
                $end    = $this->statement_end( $i + 1 );
                $values = array();
                foreach ( $this->split_commas( $i + 1, $end ) as $part ) {
                    $values[] = $this->literal( $part[0], $part[1] );
                }
                $visitor->on_echo( $values, (int) $this->toks[ $i ][2] );
                continue; // the expressions are walked as usual, for calls inside them.
            }

            if ( T_PRINT === $id ) {
                $end = $this->expression_end( $i + 1 );
                $visitor->on_print( $this->literal( $i + 1, $end ), (int) $this->toks[ $i ][2] );
                continue;
            }

            $name = $this->call_name( $i );
            if ( null === $name ) continue;

            $close = $this->closing( $i + 1 );
            $args  = array();
            foreach ( $this->split_commas( $i + 2, $close ) as $part ) {
                $args[] = $this->literal( $this->skip_arg_name( $part[0], $part[1] ), $part[1] );
            }
            $visitor->on_call( $name, $args, (int) $this->toks[ $i ][2] );
        }
    }

    /**
     * The function name when the token at $i starts a plain function call, else null.
     * Method calls ($x->f(), X::f()), declarations (function f(), fn), and new X() are not.
     */
    private function call_name( int $i ): ?string {
        $id = $this->toks[ $i ][0];
        if ( T_STRING !== $id && T_NAME_QUALIFIED !== $id && T_NAME_FULLY_QUALIFIED !== $id && T_NAME_RELATIVE !== $id ) {
            return null;
        }
        if ( ( $this->toks[ $i + 1 ][0] ?? null ) !== '(' ) return null;

        $prev = $this->toks[ $i - 1 ][0] ?? null;
        if ( '&' === $prev && ( $this->toks[ $i - 2 ][0] ?? null ) === T_FUNCTION ) return null; // function &f()
        if ( in_array( $prev, array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST ), true ) ) {
            return null;
        }

        $name = $this->toks[ $i ][1];
        if ( T_NAME_FULLY_QUALIFIED === $id ) $name = ltrim( $name, '\\' );
        if ( T_NAME_RELATIVE === $id ) $name = substr( $name, strlen( 'namespace\\' ) );
        return $name;
    }

    /** Named argument (text: 'Hello'): start after the name and colon. */
    private function skip_arg_name( int $from, int $to ): int {
        if ( $to - $from >= 3 && ':' === $this->toks[ $from + 1 ][0] && is_int( $this->toks[ $from ][0] )
            && preg_match( '/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $this->toks[ $from ][1] ) ) {
            return $from + 2;
        }
        return $from;
    }

    /** End of an echo statement: the ";" (or closing tag) at this level. */
    private function statement_end( int $from ): int {
        $n = count( $this->toks );
        for ( $j = $from; $j < $n; $j++ ) {
            $id = $this->toks[ $j ][0];
            if ( null !== $this->opener( $id ) ) {
                $j = $this->closing( $j );
                continue;
            }
            if ( ';' === $id || ')' === $id || ']' === $id || '}' === $id ) return $j;
        }
        return $n;
    }

    /** End of a print expression: as statement_end, and also a top-level comma. */
    private function expression_end( int $from ): int {
        $end = $this->statement_end( $from );
        foreach ( $this->split_commas( $from, $end ) as $part ) {
            return $part[1];
        }
        return $end;
    }

    // ── LITERALS ──────────────────────────────────────────────────────────────

    /**
     * The literal text of the expression in tokens [ $from, $to ), or null when it isn't
     * made only of strings: 'a', "b", heredoc/nowdoc, joined with "." and in brackets.
     */
    private function literal( int $from, int $to ): ?string {
        if ( $from >= $to ) return null;

        // Split at top-level "." into operands.
        $operands = array();
        $depth    = 0;
        $start    = $from;
        for ( $j = $from; $j < $to; $j++ ) {
            $id = $this->toks[ $j ][0];
            if ( null !== $this->opener( $id ) ) {
                $depth++;
            } elseif ( ')' === $id || ']' === $id || '}' === $id ) {
                $depth--;
            } elseif ( '.' === $id && 0 === $depth ) {
                $operands[] = array( $start, $j );
                $start      = $j + 1;
            }
        }
        $operands[] = array( $start, $to );

        $text = '';
        foreach ( $operands as $op ) {
            $part = $this->operand( $op[0], $op[1] );
            if ( null === $part ) return null;
            $text .= $part;
        }
        return $text;
    }

    /** One operand of a literal: a string token, a heredoc/nowdoc, or ( literal ). */
    private function operand( int $from, int $to ): ?string {
        $len = $to - $from;
        if ( $len <= 0 ) return null;
        $first = $this->toks[ $from ];

        if ( 1 === $len && T_CONSTANT_ENCAPSED_STRING === $first[0] ) {
            return self::unquote( $first[1] );
        }

        if ( T_START_HEREDOC === $first[0] && T_END_HEREDOC === $this->toks[ $to - 1 ][0] ) {
            if ( 2 === $len ) return '';
            if ( 3 === $len && T_ENCAPSED_AND_WHITESPACE === $this->toks[ $from + 1 ][0] ) {
                return self::heredoc( $first[1], $this->toks[ $from + 1 ][1], $this->toks[ $to - 1 ][1] );
            }
            return null; // has variables in it
        }

        if ( '(' === $first[0] && $this->closing( $from ) === $to - 1 ) {
            return $this->literal( $from + 1, $to - 1 );
        }

        return null;
    }

    /** The value of a quoted PHP string token ('…' or "…", optionally b-prefixed). */
    private static function unquote( string $tok ): string {
        if ( 'b' === $tok[0] || 'B' === $tok[0] ) $tok = substr( $tok, 1 );
        $quote = $tok[0];
        $body  = substr( $tok, 1, -1 );
        if ( "'" === $quote ) {
            return preg_replace( "/\\\\([\\\\'])/", '$1', $body );
        }
        return self::unescape( $body, '"' );
    }

    /** The value of a heredoc / nowdoc body, with the closing marker's indentation removed. */
    private static function heredoc( string $start, string $body, string $end ): string {
        $body   = preg_replace( '/\r?\n$/', '', $body );
        $indent = strlen( $end ) - strlen( ltrim( $end, " \t" ) );
        if ( $indent > 0 ) {
            $body = preg_replace( '/^[ \t]{0,' . $indent . '}/m', '', $body );
        }
        $nowdoc = (bool) preg_match( "/^[bB]?<<<[ \t]*'/", $start );
        return $nowdoc ? $body : self::unescape( $body, '' );
    }

    /** PHP double-quoted escape sequences (\n, \t, \x41, \u{1F600}, \101, \\, \$, \"). */
    private static function unescape( string $s, string $quote ): string {
        $map = array( 'n' => "\n", 't' => "\t", 'r' => "\r", 'v' => "\v", 'e' => "\x1B", 'f' => "\f", '\\' => '\\', '$' => '$' );
        if ( '' !== $quote ) $map[ $quote ] = $quote;
        return preg_replace_callback(
            '/\\\\(?:([ntrvef\\\\$"])|([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|u\{([0-9A-Fa-f]+)\})/',
            static function ( $m ) use ( $map ) {
                if ( isset( $m[1] ) && '' !== $m[1] ) {
                    return $map[ $m[1] ] ?? $m[0];
                }
                if ( isset( $m[2] ) && '' !== $m[2] ) return chr( octdec( $m[2] ) & 255 );
                if ( isset( $m[3] ) && '' !== $m[3] ) return chr( hexdec( $m[3] ) );
                $cp = hexdec( $m[4] );
                return function_exists( 'mb_chr' ) ? (string) mb_chr( (int) $cp, 'UTF-8' ) : $m[0];
            },
            $s
        );
    }
}
