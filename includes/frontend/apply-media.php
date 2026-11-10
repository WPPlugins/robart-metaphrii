<?php
// Copyright © Rob Art | Illustration 2026
/**
 * RobArt Metaphrii — show translated image text (Media Alt Text scan).
 *
 * Covers images WordPress outputs itself (featured images, galleries, wp_get_attachment_image)
 * and attachment captions. Alt text typed straight into a post's HTML is part of that post's
 * body and is translated with it.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Alt (and title) attribute of images printed by WordPress. */
function ramph_filter_image_attributes( $attr, $attachment ) {
    if ( is_admin() || ! is_array( $attr ) || ! ( $attachment instanceof WP_Post ) || ! ramph_map_has( 'media_alt' ) ) return $attr;

    $alt = ramph_map_field( 'media_alt', (int) $attachment->ID, 'alt' );
    if ( null !== $alt && ! empty( $attr['alt'] ) ) $attr['alt'] = sanitize_text_field( $alt );

    $title = ramph_map_field( 'media_alt', (int) $attachment->ID, 'post_title' );
    if ( null !== $title && ! empty( $attr['title'] ) ) $attr['title'] = sanitize_text_field( $title );

    return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'ramph_filter_image_attributes', 20, 2 );

/** Attachment caption. */
function ramph_filter_attachment_caption( $caption, $post_id ) {
    if ( is_admin() || '' === (string) $caption || ! ramph_map_has( 'media_alt' ) ) return $caption;
    $translated = ramph_map_field( 'media_alt', (int) $post_id, 'post_excerpt' );
    return null === $translated ? $caption : ramph_kses_translation( $translated );
}
add_filter( 'wp_get_attachment_caption', 'ramph_filter_attachment_caption', 20, 2 );
