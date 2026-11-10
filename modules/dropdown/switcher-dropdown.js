/**
 * FILE: switcher-dropdown.js
 * PATH: /wp-content/plugins/robart-metaphrii/modules/dropdown/switcher-dropdown.js
 * VERSION: 0.1.0
 *
 * Frontend behaviour for the Dropdown switcher type.
 * Handles toggle, click-outside, Escape key, and cookie persistence.
 *
 Copyright © Rob Art | Illustration 2026
 * All Rights Reserved.
 */

(function () {
    'use strict';

    function closeAll() {
        document.querySelectorAll('.ramph-switcher--dropdown').forEach(function (sw) {
            var btn  = sw.querySelector('.ramph-switcher-toggle');
            var menu = sw.querySelector('.ramph-switcher-menu');
            if (btn)  btn.setAttribute('aria-expanded', 'false');
            if (menu) menu.classList.remove('ramph-switcher-menu--open');
        });
    }

    /* Inside a box that scrolls or clips (e.g. a theme's mobile menu drawer), a floating
       menu would be cut off at the box's edge, so it opens in place instead. */
    function inClippingBox(el) {
        for (var p = el.parentElement; p && p !== document.body; p = p.parentElement) {
            var cs = window.getComputedStyle(p);
            if (/(auto|scroll|hidden|clip)/.test(cs.overflow + ' ' + cs.overflowX + ' ' + cs.overflowY)) return true;
        }
        return false;
    }

    function init() {
        document.querySelectorAll('.ramph-switcher--dropdown').forEach(function (sw) {
            var btn  = sw.querySelector('.ramph-switcher-toggle');
            var menu = sw.querySelector('.ramph-switcher-menu');
            if (!btn || !menu) return;

            /* ── Toggle open / close ── */
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                e.preventDefault();
                var isOpen = btn.getAttribute('aria-expanded') === 'true';
                closeAll();
                if (!isOpen) {
                    btn.setAttribute('aria-expanded', 'true');
                    menu.classList.toggle('ramph-switcher-menu--inflow', inClippingBox(sw));
                    menu.classList.add('ramph-switcher-menu--open');
                }
            }, true); // capture phase — runs before any theme handlers
        });

        /* ── Close on outside click (single document handler) ── */
        document.addEventListener('click', function (e) {
            var inside = false;
            document.querySelectorAll('.ramph-switcher--dropdown').forEach(function (sw) {
                if (sw.contains(e.target)) inside = true;
            });
            if (!inside) closeAll();
        });

        /* ── Close on Escape ── */
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeAll();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
