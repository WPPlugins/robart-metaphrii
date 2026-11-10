<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — show translated widget text.
 *
 * The scanner stores widget titles and text by their wording (widgets have no post), so
 * each widget output is matched against those strings: classic widget titles, the Text
 * widget, and block widgets (WordPress 5.8+). Block widgets often mix stored text with live
 * output (a "Recent Posts" heading above a list of posts), so their text is swapped piece by
 * piece wherever a stored string fills a whole tag.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Widget title: swapped whole. */
function ramph_filter_widget_title( $title ) {
    if ( is_admin() || ! is_string( $title ) || '' === $title || ! ramph_map_has( 'widget_text' ) ) return $title;
    $translated = ramph_map_text( 'widget_text', $title );
    return null === $translated ? $title : ramph_kses_translation( $translated );
}
add_filter( 'widget_title', 'ramph_filter_widget_title', 20 );

/** Text widget and block widgets (rendered HTML). */
function ramph_filter_widget_html( $html ) {
    if ( is_admin() || ! is_string( $html ) || '' === $html || ! ramph_map_has( 'widget_text' ) ) return $html;

    // The whole widget is one stored string (a Text widget).
    $translated = ramph_map_text( 'widget_text', $html );
    if ( null !== $translated ) {
        // Translation keeps its own markup: use it as is. Plain text: keep the widget's wrapper.
        $translated = ramph_kses_translation( $translated );
        if ( wp_strip_all_tags( $translated ) !== $translated ) return $translated;
        return wp_kses_post( ramph_swap_text_in_html( $html, ramph_norm_text( $html ), $translated ) );
    }

    // Otherwise swap each stored string that fills a whole tag, e.g. <h2>Recent Posts</h2>.
    $map = ramph_translation_map();
    foreach ( $map['text']['widget_text'][0] ?? array() as $source => $tr ) {
        $tr = ramph_kses_translation( $tr );
        foreach ( array_unique( array( $source, esc_html( $source ), wptexturize( esc_html( $source ) ) ) ) as $needle ) {
            if ( false === strpos( $html, $needle ) ) continue;
            $html = preg_replace( '~(>\s*)' . preg_quote( $needle, '~' ) . '(\s*<)~u', '${1}' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $tr ) . '${2}', $html );
            break;
        }
    }
    return $html;
}
add_filter( 'widget_text', 'ramph_filter_widget_html', 20 );
add_filter( 'widget_block_content', 'ramph_filter_widget_html', 20 );
