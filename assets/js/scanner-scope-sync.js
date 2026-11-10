/**
 * RobArt Metaphrii — Scanner panel switches follow their ticks.
 *
 * A panel's header switch is on while at least one of its boxes is ticked and off
 * when none are. Flipping the switch ticks or clears every box in the panel. The
 * "Select All" button label follows too. Lists loaded later (Plugins) are picked
 * up by a MutationObserver.
 */
( function () {
    'use strict';

    function boxesOf( body ) {
        return body.querySelectorAll( 'input[type="checkbox"]:not(:disabled)' );
    }

    function masterFor( body ) {
        return document.querySelector( '.ramph-scope-master-toggle[data-scope="' + body.id + '"]' );
    }

    function sync( body ) {
        var boxes   = boxesOf( body );
        var ticked  = 0;
        boxes.forEach( function ( cb ) { if ( cb.checked ) ticked++; } );

        var master = masterFor( body );
        if ( master ) master.checked = ticked > 0;

        var btn = body.querySelector( '.ramph-check-all-btn' );
        if ( btn ) {
            var all   = boxes.length > 0 && ticked === boxes.length;
            var label = all ? 'Deselect All' : 'Select All';
            btn.dataset.state = all ? 'all' : 'none';
            // Only write when it changes: rewriting the text is itself a DOM change,
            // which would re-trigger the MutationObserver below forever.
            if ( btn.textContent !== label ) btn.textContent = label;
        }
    }

    function init() {
        var bodies = [];
        document.querySelectorAll( '.ramph-scope-master-toggle' ).forEach( function ( master ) {
            var body = document.getElementById( master.dataset.scope );
            if ( ! body ) return;
            bodies.push( body );

            master.addEventListener( 'change', function () {
                var on = master.checked;
                boxesOf( body ).forEach( function ( cb ) { cb.checked = on; } );
                sync( body );
            } );

            body.addEventListener( 'change', function ( e ) {
                if ( e.target.matches( 'input[type="checkbox"]' ) ) sync( body );
            } );

            // Select All changes boxes in code (no change event), so sync after its own handler.
            body.addEventListener( 'click', function ( e ) {
                if ( e.target.closest( '.ramph-check-all-btn' ) ) setTimeout( function () { sync( body ); }, 0 );
            } );

            // Watch only for boxes being added (the Plugins list loads later); ignore other DOM changes.
            new MutationObserver( function ( records ) {
                var added = records.some( function ( r ) {
                    return Array.prototype.some.call( r.addedNodes, function ( n ) {
                        return n.nodeType === 1 && ( n.matches( 'input[type="checkbox"]' ) || n.querySelector( 'input[type="checkbox"]' ) );
                    } );
                } );
                if ( added ) sync( body );
            } ).observe( body, { childList: true, subtree: true } );
        } );

        bodies.forEach( sync );
    }

    /*
     * Labels, Notices and Form Text are sorted out of the UI Strings scan, so ticking
     * any of them ticks UI Strings, and unticking UI Strings clears them.
     */
    var UI_CHILDREN = [ 'scope_string_labels', 'scope_string_notices', 'scope_string_forms' ];

    function initUiLink() {
        var ui = document.querySelector( 'input[name="scope_string_ui"]' );
        if ( ! ui ) return;
        var body = ui.closest( '.ramph-scope-block-body' );

        UI_CHILDREN.forEach( function ( name ) {
            var child = document.querySelector( 'input[name="' + name + '"]' );
            if ( ! child ) return;
            child.addEventListener( 'change', function () {
                if ( child.checked && ! ui.checked ) {
                    ui.checked = true;
                    if ( body ) sync( body );
                }
            } );
        } );

        ui.addEventListener( 'change', function () {
            if ( ui.checked ) return;
            UI_CHILDREN.forEach( function ( name ) {
                var child = document.querySelector( 'input[name="' + name + '"]' );
                if ( child ) child.checked = false;
            } );
            if ( body ) sync( body );
        } );
    }

    function start() {
        init();
        initUiLink();
    }

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', start );
    } else {
        start();
    }
} )();
