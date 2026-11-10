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
 * Value object representing a single translatable string candidate
 * discovered by the scanner.
 */
class RAMPH_StringCandidate {

    /** @var string The string value */
    public $text;

    /** @var string Type: ui_string | post_content | post_title | post_excerpt | media_alt | menu_label | acf_field | woo_product | js_string */
    public $type;

    /** @var string Absolute file path (file-based candidates) */
    public $file;

    /** @var int|null Line number within the file */
    public $line;

    /** @var int|null Post ID (DB-based candidates) */
    public $post_id;

    /** @var string|null Field name (DB-based candidates: post_title, post_content, etc.) */
    public $field;

    /** @var string|null JSON path within page builder data */
    public $json_path;

    /** @var int Confidence score — additive model, see spec */
    public $confidence;

    /** @var string Human-readable context note */
    public $context_note;

    /** @var string|null Text domain (gettext candidates only) */
    public $domain;

    /** @var string|null gettext context, from _x() / _nx() (gettext candidates only) */
    public $msgctxt;

    public function __construct( array $args ) {
        $this->text         = $args['text']         ?? '';
        $this->type         = $args['type']          ?? 'ui_string';
        $this->file         = $args['file']          ?? '';
        $this->line         = $args['line']          ?? null;
        $this->post_id      = $args['post_id']       ?? null;
        $this->field        = $args['field']         ?? null;
        $this->json_path    = $args['json_path']     ?? null;
        $this->confidence   = $args['confidence']    ?? 0;
        $this->context_note = $args['context_note']  ?? '';
        $this->domain       = $args['domain']        ?? null;
        $this->msgctxt      = $args['msgctxt']       ?? null;
    }

    /**
     * Confidence tier: high (≥3), medium (1–2), low (≤0)
     */
    public function tier(): string {
        if ( $this->confidence >= 3 ) return 'high';
        if ( $this->confidence >= 1 ) return 'medium';
        return 'low';
    }

    /**
     * Serialise to array for JSON output / AJAX responses.
     */
    public function to_array(): array {
        return array(
            'text'         => $this->text,
            'type'         => $this->type,
            'file'         => $this->file,
            'line'         => $this->line,
            'post_id'      => $this->post_id,
            'domain'       => $this->domain,
            'msgctxt'      => $this->msgctxt,
            'field'        => $this->field,
            'json_path'    => $this->json_path,
            'confidence'   => $this->confidence,
            'tier'         => $this->tier(),
            'context_note' => $this->context_note,
            'has_html'     => trim( $this->text ) !== wp_strip_all_tags( $this->text ),
        );
    }
}
