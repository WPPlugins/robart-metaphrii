<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — translate Elementor-rendered page content.
 *
 * Elementor renders a page's widgets straight from `_elementor_data` and returns the
 * finished HTML through its own `elementor/frontend/the_content` filter, AFTER WordPress's
 * `the_content` has been removed (see Elementor\Frontend::get_builder_content). So the
 * plugin's own `the_content` swap (ramph_filter_content) never fires on a builder page and
 * the widget text stays in the source language.
 *
 * This module post-processes that rendered HTML. For the current post it collects every
 * completed translation fragment (the page body stored as `post_content`, plus any
 * `elementor`-type rows), then swaps each source fragment for its translation wherever the
 * fragment fills a whole tag — the same tag-bounded technique used for block widgets
 * (see ramph_filter_widget_html). Only the text inside tags is replaced, so headings,
 * paragraphs, icon labels and their Elementor styling are left exactly as rendered.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin's own tables; the map below is cached per request.

/**
 * Translate the rendered HTML of an Elementor-built page.
 *
 * Hooked at a late priority so it runs after Elementor has produced the widget markup
 * but is still the content Elementor returns to the theme.
 */
add_filter( 'elementor/frontend/the_content', 'ramph_translate_elementor_content', 20 );
function ramph_translate_elementor_content( $content ) {
    if ( is_admin() || ! is_string( $content ) || '' === $content ) {
        return $content;
    }
    if ( ! ramph_current_language_id() ) {
        return $content; // source language — nothing to translate.
    }
    $post_id = get_the_ID();
    if ( ! $post_id ) {
        return $content;
    }

    $fragments = ramph_elementor_fragments( (int) $post_id );
    if ( empty( $fragments ) ) {
        return $content;
    }

    // Index the fragments by the normalised visible text of each source, so a rendered block
    // can be matched to its translation whatever inline tags, attributes or texturisation the
    // widget added. The translation is stored keyed by the source's plain text.
    $by_text = array();
    foreach ( $fragments as $source => $translated ) {
        $key = ramph_fragment_plain( (string) $source );
        if ( '' === $key || isset( $by_text[ $key ] ) ) {
            continue;
        }
        $by_text[ $key ] = (string) $translated;
    }
    if ( empty( $by_text ) ) {
        return $content;
    }

    // Translate every leaf text element Elementor renders, in two passes so each kind of leaf is
    // matched at the right level. A leaf is an element holding one run of translatable text.
    //
    // Pass 1 — BLOCK leaves: <h1-6>, <p>, <li>. These carry the structural copy of a page
    // (text-editor paragraphs, headings and list items). The guard forbids only nested BLOCK
    // tags, so a paragraph that contains inline markup — <strong>, <em>, a <a> link, a <span> —
    // is still matched as ONE whole leaf and its inline tags/links are carried through untouched.
    //
    // Pass 2 — INLINE / WRAPPER leaves: <span>, <a>, <div>. Widgets wrap a title or label in one
    // of these (icon-box <h3><span>…</span></h3>, accordion <a>…</a>, tab <div>…</div>,
    // testimonial/counter <div>…</div>). The guard here forbids any nested block OR wrapper leaf,
    // so the INNERMOST wrapper is matched — e.g. the <span> inside the icon-box heading, not the
    // <h3>. Pass 1 runs first; where it has already translated a block leaf the text no longer
    // matches a source fragment, so pass 2 leaves it alone.
    //
    // In both passes the inner run is replaced only when its whole visible text equals a captured
    // source fragment, so the element, its tag and its Elementor classes are kept exactly; only
    // the words change.
    $swap = static function ( $m ) use ( $by_text ) {
        $key = ramph_fragment_plain( $m[3] );
        if ( '' === $key || ! isset( $by_text[ $key ] ) ) {
            return $m[0];
        }
        $translated = ramph_apply_fragment_markup( $m[3], $by_text[ $key ] );
        if ( '' === trim( $translated ) ) {
            return $m[0];
        }
        return $m[1] . $translated . $m[4];
    };

    $block = 'h[1-6]|p|li';

    // Pass 1a — headings and paragraphs. These hold one run of copy that MAY carry inline markup
    // (<strong>, <em>, a <a> link, a styling <span>); the guard forbids only nested block tags,
    // so such a paragraph is matched whole and its inline tags and links are carried through.
    $pattern = '~(<(h[1-6]|p)\b[^>]*>)((?:(?!</?(?:' . $block . '|div|ul|ol)\b)[\s\S])*?)(</\2>)~i';
    $content = preg_replace_callback( $pattern, $swap, $content );

    // Pass 1b — list items whose text sits directly in the <li> (a text-editor <ul>/<ol>). The
    // guard also forbids a nested wrapper leaf, so an <li> that wraps its text in a <span> with a
    // sibling icon (an icon-list item renders <li><span>icon</span><span>text</span></li>) is NOT
    // matched here — pass 2 swaps its text <span> instead, leaving the icon untouched.
    $pattern = '~(<(li)\b[^>]*>)((?:(?!</?(?:' . $block . '|div|ul|ol|span|a)\b)[\s\S])*?)(</\2>)~i';
    $content = preg_replace_callback( $pattern, $swap, $content );

    // Pass 2 — inline / wrapper leaves (guard: no nested block OR wrapper leaf → innermost).
    $wrap    = 'span|a|div';
    $pattern = '~(<(' . $wrap . ')\b[^>]*>)((?:(?!</?(?:' . $block . '|' . $wrap . ')\b)[\s\S])*?)(</\2>)~i';
    $content = preg_replace_callback( $pattern, $swap, $content );

    return (string) $content;
}

/**
 * Prepare a translation for injection into a rendered leaf element.
 *
 * The replacement goes INSIDE one existing element (a heading or paragraph the widget already
 * rendered), so it must carry no block-level or media nodes of its own — otherwise it would add
 * a second image, figure or heading to the page. A body fragment can hold such nodes (e.g. the
 * stored block "<img …>\n<h2>Care Instructions</h2>" whose plain text is just "Care Instructions"
 * matches the rendered heading), so every block-level / media element is stripped here, leaving
 * only the inline run that belongs in the leaf. Inline formatting (bold, italics, links, spans,
 * breaks) is kept. The line break the rendered block used is preserved, and the result is passed
 * through the post-content kses.
 */
function ramph_apply_fragment_markup( string $rendered_inner, string $translated ): string {
    $translated = ramph_inline_only( (string) $translated );

    if ( false !== stripos( $rendered_inner, '<br' ) ) {
        $translated = preg_replace( '~\r\n|\r|\n~', '<br>', $translated );
    }
    return ramph_kses_translation( $translated );
}

/**
 * Reduce HTML to its inline content: drop every block-level and media/embedded element but keep
 * what sits inside it, so the text survives while images, figures, headings, lists and other
 * structural nodes are removed. A leaf-element replacement must contain none of those, or it
 * would add nodes the rendered page did not have.
 */
function ramph_inline_only( string $html ): string {
    // Block-level and media/void elements whose markup must not enter a leaf. Opening and self-
    // closing tags are removed and their matching closers too; the text between them is kept.
    $block = 'img|figure|figcaption|picture|source|video|audio|iframe|embed|object|svg|canvas'
           . '|h[1-6]|div|section|article|aside|header|footer|main|nav|ul|ol|li|table|thead'
           . '|tbody|tfoot|tr|td|th|hr|form|input|button|select|textarea|blockquote|pre';
    // Strip the tags themselves (both <tag …> and </tag>), leaving inner text/inline markup.
    $html = preg_replace( '~</?(?:' . $block . ')\b[^>]*>~i', '', $html );
    // Trim edges, including the &nbsp; spacers (literal or entity) a body block can carry next
    // to its text, so none bleed into the heading or paragraph the run is injected into.
    $html = preg_replace( '~^(?:\s|&nbsp;|\x{00A0})+|(?:\s|&nbsp;|\x{00A0})+$~iu', '', $html );
    return trim( $html );
}

/**
 * Collect the completed translation fragments for a post, keyed by source text.
 *
 * The page body is stored as a single `post_content` string whose translation the user
 * approves as one block; split both on the same block boundaries so each paragraph /
 * heading / label becomes a source => translation pair that can be matched against the
 * rendered widget it came from. Any per-widget `elementor`-type rows are added too, and win
 * over the body split when they cover the same text (they carry the widget's own wording).
 *
 * @return array<string,string> source fragment => translated fragment (both plain-ish HTML).
 */
function ramph_elementor_fragments( int $post_id ): array {
    static $cache = array();
    if ( isset( $cache[ $post_id ] ) ) {
        return $cache[ $post_id ];
    }

    $lang_id = ramph_current_language_id();
    if ( ! $lang_id || ! ramph_tables_ready() ) {
        return $cache[ $post_id ] = array();
    }

    global $wpdb;
    $strings      = esc_sql( ramph_table( 'strings' ) );
    $translations = esc_sql( ramph_table( 'translations' ) );

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from ramph_table().
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT s.type, s.source_text, t.translated_text
         FROM {$strings} s
         INNER JOIN {$translations} t ON t.string_id = s.id
         WHERE s.origin_post_id = %d
           AND s.type IN ( 'post_content', 'elementor' )
           AND t.language_id = %d
           AND t.status = 'complete'
           AND s.status = 'active'",
        $post_id,
        intval( $lang_id )
    ) );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    $map = array();

    // Body first: split the whole-body string into aligned fragments.
    foreach ( (array) $rows as $r ) {
        if ( 'post_content' !== $r->type ) {
            continue;
        }
        foreach ( ramph_align_body_fragments( (string) $r->source_text, (string) $r->translated_text ) as $src => $tr ) {
            if ( '' !== $src && '' !== $tr ) {
                $map[ $src ] = $tr;
            }
        }
    }

    // Per-widget rows override, carrying the widget's exact wording.
    foreach ( (array) $rows as $r ) {
        if ( 'elementor' !== $r->type ) {
            continue;
        }
        $src = trim( (string) $r->source_text );
        $tr  = (string) $r->translated_text;
        if ( '' !== $src && '' !== trim( $tr ) ) {
            $map[ $src ] = $tr;
        }
    }

    return $cache[ $post_id ] = $map;
}

/**
 * Split a whole-body source string and its translation into aligned fragments.
 *
 * The body is one translation unit; its paragraphs and headings are separated by blank
 * lines (the boundaries WordPress's wpautop also uses). Splitting both halves on those
 * boundaries and dropping nothing keeps them in lock-step, so the Nth source block pairs
 * with the Nth translated block. A block that is only whitespace or spacing entities on
 * BOTH sides is skipped; if the two halves split into a different number of blocks the
 * body is left out rather than risk mis-pairing.
 *
 * @return array<string,string> source block => translated block.
 */
function ramph_align_body_fragments( string $source, string $translation ): array {
    $src_blocks = ramph_split_blocks( $source );
    $tr_blocks  = ramph_split_blocks( $translation );

    if ( count( $src_blocks ) !== count( $tr_blocks ) || empty( $src_blocks ) ) {
        // Can't line them up safely — swap the whole body only if it appears verbatim.
        return array( trim( $source ) => $translation );
    }

    $out = array();
    foreach ( $src_blocks as $i => $s ) {
        $t = $tr_blocks[ $i ];
        // Skip pure-spacer blocks (empty, whitespace, or &nbsp; only).
        if ( '' === ramph_fragment_plain( $s ) ) {
            continue;
        }
        $out[ $s ] = $t;
    }
    return $out;
}

/** Split an HTML-ish body into blocks on blank lines, each trimmed. */
function ramph_split_blocks( string $html ): array {
    $html   = str_replace( array( "\r\n", "\r" ), "\n", $html );
    $blocks = preg_split( '~\n{2,}~', $html );
    return array_map( 'trim', (array) $blocks );
}

/**
 * The visible text of a fragment, normalised so the stored source and Elementor's rendered
 * output compare equal: tags stripped, entities decoded, curly quotes/dashes folded back to
 * straight (Elementor runs text through wptexturize), and whitespace collapsed.
 */
function ramph_fragment_plain( string $html ): string {
    // <br> and block closers mark a line break — treat them as a space so a run split across
    // them (e.g. "<strong>Label</strong><br>Body") normalises the same as its "Label Body"
    // source. Without this the two would differ only by the lost break and never match.
    $html  = preg_replace( '~<br\s*/?>~i', ' ', (string) $html );
    $plain = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $plain = ramph_fold_typography( $plain );
    return trim( preg_replace( '/\s+/u', ' ', $plain ) );
}

/** Fold the characters wptexturize introduces (curly quotes, en/em dashes, ellipsis) to plain. */
function ramph_fold_typography( string $text ): string {
    return strtr( $text, array(
        "\xE2\x80\x98" => "'",  "\xE2\x80\x99" => "'",   // ‘ ’
        "\xE2\x80\x9C" => '"',  "\xE2\x80\x9D" => '"',   // “ ”
        "\xE2\x80\x93" => '-',  "\xE2\x80\x94" => '-',   // – —
        "\xE2\x80\xA6" => '...',                          // …
        "\xC2\xA0"     => ' ',                            // nbsp
    ) );
}
