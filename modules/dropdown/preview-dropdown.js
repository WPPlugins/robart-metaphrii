/**
 * FILE: preview-dropdown.js
 * PATH: /wp-content/plugins/robart-metaphrii/modules/dropdown/preview-dropdown.js
 * VERSION: 0.1.0
 *
 * Design-panel interactive preview for the Dropdown switcher type.
 * Loaded by design.php when the dropdown type is active.
 * Expects window.ramphPreview (bridge object set up by design.php).
 *
 Copyright © Rob Art | Illustration 2026
 * All Rights Reserved.
 */

(function () {
    'use strict';

    var container = null;
    var open      = false;

    /* ── Read a setting with fallback ── */
    function s(key, fallback) {
        var v = ramphPreview.settings && ramphPreview.settings[key];
        return (v !== undefined && v !== null && v !== '') ? v : fallback;
    }

    /* ── Collect current style values ── */
    function getVals() {
        var langs     = ramphPreview.langs || [];

        var showFlags = s('switcher_show_flags', '1') !== '0';
        var showNames = s('switcher_show_names', '1') !== '0';
        var nameFmt   = s('sw_name_format', 'english');
        var flagSize  = { small: '16px', medium: '20px', large: '26px' }[s('sw_flag_size', 'medium')] || '20px';

        var bg        = s('sw_bg',           '#ffffff');
        var text      = s('sw_text',         '#333333');
        var border    = s('sw_border',       '#dddddd');
        var bw        = parseInt(s('sw_border_width', 1), 10) || 1;
        var activeBg  = s('sw_active_bg',    '#5184b3');
        var activeTxt = s('sw_active_text',  '#ffffff');
        var radius    = (parseInt(s('sw_radius', 6), 10) || 0) + 'px';
        var menuGap   = (parseInt(s('sw_menu_gap',   4),  10) || 0) + 'px';
        var marginTop = (parseInt(s('sw_margin_top', 0),  10) || 0) + 'px';
        var marginBot = (parseInt(s('sw_margin_bottom',0),10) || 0) + 'px';
        var padding   = (parseInt(s('sw_padding',    4),  10) || 0) + 'px';
        var gap       = (parseInt(s('sw_gap',        6),  10) || 0) + 'px';
        var align     = s('sw_align', 'left');

        /* Local label builder that wraps the flag in a sized span */
        function labelHTML(lang) {
            var out = '';
            if (showFlags && lang.flag) out += '<span style="font-size:' + flagSize + ';line-height:1;">' + lang.flag + '</span> ';
            if (showNames) {
                if      (nameFmt === 'native') out += lang.native;
                else if (nameFmt === 'code')   out += lang.code;
                else if (nameFmt === 'both')   out += lang.name + ' / ' + lang.native;
                else                            out += lang.name;
            }
            return out.trim() || lang.code;
        }

        return { langs: langs, labelHTML: labelHTML, showFlags: showFlags, showNames: showNames,
                 nameFmt: nameFmt, bg: bg, text: text, border: border, bw: bw,
                 activeBg: activeBg, activeTxt: activeTxt, radius: radius,
                 menuGap: menuGap, marginTop: marginTop, marginBot: marginBot,
                 padding: padding, gap: gap, align: align };
    }

    /* ── Full initial render (builds DOM once) ── */
    function render() {
        container = document.getElementById('ramph-preview-widget');
        if (!container) return;

        var v = getVals();
        var current   = v.langs[0] || { flag: '🌐', name: 'English', native: 'English', code: 'EN' };
        var toggleLbl = v.labelHTML(current);

        var alignMap  = { left: 'flex-start', center: 'center', right: 'flex-end' };
        var alignVal  = alignMap[v.align] || 'flex-start';

        var items = v.langs.map(function (l, i) {
            var lbg  = i === 0 ? v.activeBg  : v.bg;
            var ltxt = i === 0 ? v.activeTxt : v.text;
            return '<div class="ramph-pd-item" data-idx="' + i + '" style="' +
                'padding:' + v.padding + ' 14px;background:' + lbg + ';color:' + ltxt + ';' +
                'font-size:12px;display:flex;align-items:center;gap:' + v.gap + ';' +
                'white-space:nowrap;' + (i === 0 ? 'font-weight:600;' : '') + '">' +
                v.labelHTML(l) + '</div>';
        }).join('');

        container.innerHTML =
            '<div class="ramph-pd-outer" style="' +
                'display:flex;justify-content:' + alignVal + ';' +
                'margin-top:' + v.marginTop + ';margin-bottom:' + v.marginBot + ';">' +
                '<div class="ramph-pd-wrap" style="display:inline-block;position:relative;">' +
                    '<div class="ramph-pd-toggle" style="' +
                        'background:' + v.bg + ';' +
                        'border:' + v.bw + 'px solid ' + v.border + ';' +
                        'border-radius:' + v.radius + ';' +
                        'padding:6px 12px;display:inline-flex;align-items:center;gap:8px;' +
                        'cursor:pointer;font-size:13px;white-space:nowrap;' +
                        'color:' + v.text + ';user-select:none;">' +
                        '<span class="ramph-pd-label">' + toggleLbl + '</span>' +
                        '<span class="ramph-pd-arrow" style="font-size:14px;opacity:.6;transition:transform .2s;">▾</span>' +
                    '</div>' +
                    '<div class="ramph-pd-menu" style="' +
                        'background:' + v.bg + ';' +
                        'border:' + v.bw + 'px solid ' + v.border + ';' +
                        'border-radius:' + v.radius + ';' +
                        'margin-top:' + v.menuGap + ';overflow:hidden;width:max-content;display:none;">' +
                        items +
                    '</div>' +
                '</div>' +
            '</div>';

        open = false;
        bindToggle();

        var hint = document.getElementById('ramph-preview-widget-hint');
        if (hint) hint.textContent = '| click to open';
    }

    /* ── Lightweight style update — patches existing DOM, keeps open state ── */
    function applyStyles() {
        if (!container) return;
        var v = getVals();

        var toggle = container.querySelector('.ramph-pd-toggle');
        var menu   = container.querySelector('.ramph-pd-menu');
        var lbl    = container.querySelector('.ramph-pd-label');

        if (!toggle || !menu) { render(); return; } /* safety: re-render if DOM gone */

        var current   = v.langs[0] || { flag: '🌐', name: 'English', native: 'English', code: 'EN' };
        var borderStr = v.bw + 'px solid ' + v.border;
        var alignMap  = { left: 'flex-start', center: 'center', right: 'flex-end' };
        var outer     = container.querySelector('.ramph-pd-outer');

        /* Outer wrapper — margin + alignment */
        if (outer) {
            outer.style.marginTop    = v.marginTop;
            outer.style.marginBottom = v.marginBot;
            outer.style.justifyContent = alignMap[v.align] || 'flex-start';
        }

        /* Toggle button */
        toggle.style.background   = v.bg;
        toggle.style.border       = borderStr;
        toggle.style.borderRadius = v.radius;
        toggle.style.color        = v.text;
        if (lbl) lbl.innerHTML    = v.labelHTML(current);

        /* Menu shell */
        menu.style.background   = v.bg;
        menu.style.border       = borderStr;
        menu.style.borderRadius = v.radius;
        menu.style.marginTop    = v.menuGap;

        /* Menu items — padding + gap + colours + labels */
        var itemEls = menu.querySelectorAll('.ramph-pd-item');
        itemEls.forEach(function (el, i) {
            var lbg  = i === 0 ? v.activeBg  : v.bg;
            var ltxt = i === 0 ? v.activeTxt : v.text;
            el.style.background  = lbg;
            el.style.color       = ltxt;
            el.style.paddingTop    = v.padding;
            el.style.paddingBottom = v.padding;
            el.style.gap           = v.gap;
            if (v.langs[i]) el.innerHTML = v.labelHTML(v.langs[i]);
        });
    }

    /* ── Wire up the toggle click (called once after initial render) ── */
    function bindToggle() {
        var toggle = container.querySelector('.ramph-pd-toggle');
        var menu   = container.querySelector('.ramph-pd-menu');
        var arrow  = container.querySelector('.ramph-pd-arrow');
        if (!toggle || !menu) return;

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            open = !open;
            menu.style.display    = open ? 'block' : 'none';
            arrow.style.transform = open ? 'rotate(180deg)' : 'rotate(0deg)';
        });

        /* Close only on clicks within the preview card itself, not design controls */
        var wrap = document.getElementById('ramph-preview-widget-wrap') || container;
        wrap.addEventListener('click', function (e) {
            if (!open || toggle.contains(e.target)) return;
            open = false;
            menu.style.display    = 'none';
            arrow.style.transform = 'rotate(0deg)';
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && open) {
                open = false;
                menu.style.display    = 'none';
                arrow.style.transform = 'rotate(0deg)';
            }
        });
    }

    /* ── Register with design.php update cycle ── */
    if (typeof ramphPreview !== 'undefined') {
        ramphPreview.renderDropdown = render;
        /* applyStyles on every settings change — no DOM rebuild, keeps open state */
        if (typeof ramphPreview.onUpdate === 'function') {
            ramphPreview.onUpdate(applyStyles);
        }
    }

    /* Initial full render */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', render);
    } else {
        render();
    }

})();
