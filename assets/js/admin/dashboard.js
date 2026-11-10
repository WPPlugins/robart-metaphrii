/**
 * RobArt Metaphrii — Dashboard: open/close the Manual, README and Licence modals.
 */
(function() {
    [
        { open: 'ramph-open-manual',  close: 'ramph-manual-modal-close',  backdrop: 'ramph-manual-modal'  },
        { open: 'ramph-open-readme',  close: 'ramph-readme-modal-close',  backdrop: 'ramph-readme-modal'  },
        { open: 'ramph-open-licence', close: 'ramph-licence-modal-close', backdrop: 'ramph-licence-modal' },
    ].forEach( function( cfg ) {
        var openBtn  = document.getElementById( cfg.open );
        var closeBtn = document.getElementById( cfg.close );
        var backdrop = document.getElementById( cfg.backdrop );
        if ( ! openBtn || ! backdrop ) return;

        var body = backdrop.querySelector( '.ramph-modal-body' );

        openBtn.addEventListener( 'click', function( e ) {
            e.preventDefault();
            backdrop.style.display = 'flex';
            if ( body ) body.scrollTop = 0;
        } );

        if ( closeBtn ) {
            closeBtn.addEventListener( 'click', function() {
                backdrop.style.display = 'none';
            } );
        }

        backdrop.addEventListener( 'click', function( e ) {
            if ( e.target === backdrop ) backdrop.style.display = 'none';
        } );

        document.addEventListener( 'keydown', function( e ) {
            if ( e.key === 'Escape' && backdrop.style.display !== 'none' ) {
                backdrop.style.display = 'none';
            }
        } );

        if ( body ) {
            body.addEventListener( 'click', function( e ) {
                var a = e.target.closest( 'a' );
                if ( ! a ) return;
                var href = a.getAttribute( 'href' );
                if ( ! href || href.charAt( 0 ) !== '#' ) return;
                e.preventDefault();
                var target = body.querySelector( '[id="' + href.slice( 1 ) + '"]' );
                if ( target ) target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
            } );
        }
    } );
})();
