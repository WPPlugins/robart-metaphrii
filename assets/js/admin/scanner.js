/**
 * RobArt Metaphrii — Scanner page: Select All buttons, run scan, results, approve.
 * Data from PHP arrives as window.ramphScanner (admin/menu.php).
 */
(function() {
    var cfg     = window.ramphScanner || {};
    var nonce   = cfg.nonce;
    var ajaxUrl = cfg.ajaxUrl;

    // Inject select-all sub-headers into scope blocks that have checkboxes
    document.querySelectorAll('.ramph-scope-block-body').forEach(function(body) {
        var boxes = body.querySelectorAll('input[type="checkbox"]');
        if ( boxes.length < 2 ) return;
        var bar = document.createElement('div');
        bar.className = 'ramph-scope-subheader';
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ramph-check-all-btn';
        btn.dataset.state = 'none';
        btn.textContent = 'Select All';
        btn.addEventListener('click', function() {
            var allBoxes = body.querySelectorAll('input[type="checkbox"]:not(:disabled)');
            var select = btn.dataset.state === 'none';
            allBoxes.forEach(function(cb) { cb.checked = select; });
            btn.dataset.state = select ? 'all' : 'none';
            btn.textContent   = select ? 'Deselect All' : 'Select All';
        });
        bar.appendChild(btn);
        body.insertBefore(bar, body.firstChild);
    });

    // Master scope toggles: assets/js/scanner-scope-sync.js

    // Plugin list loader — handled by PRO module if present

    // Run scan
    document.getElementById('ramph-run-scan').addEventListener('click', function() {
        var btn      = this;
        var wrap     = document.getElementById('ramph-scan-progress-wrap');
        var bar      = document.getElementById('ramph-scan-progress-bar');
        var lbl      = document.getElementById('ramph-scan-progress-label');
        var results  = document.getElementById('ramph-scan-results');
        var summary  = document.getElementById('ramph-scan-summary');

        btn.disabled    = true;
        btn.textContent = 'Scanning…';
        wrap.style.display = 'block';
        results.style.display = 'none';
        summary.textContent = '';

        // Animate progress bar (indeterminate while waiting)
        bar.style.width = '0%';
        bar.classList.add('ramph-progress-indeterminate');

        var params = new URLSearchParams({ action: 'ramph_run_scan', nonce: nonce });

        // Collect scope checkboxes
        var checkboxes = document.querySelectorAll(
            'input[name="scope_themes[]"], input[name="scope_plugins[]"], ' +
            'input[name="scope_post_types[]"], input[name="scope_builder[]"], ' +
            'input[name="scope_frontend"], input[name="scope_backend"], input[name="scope_js"], ' +
            'input[name="scope_string_ui"], input[name="scope_string_widgets"], input[name="scope_string_menus"], ' +
            'input[name="scope_string_labels"], input[name="scope_string_notices"], input[name="scope_string_forms"], ' +
            'input[name="scope_string_media"], input[name="scope_string_acf"]'
        );
        checkboxes.forEach( function( cb ) {
            if ( cb.checked ) params.append( cb.name, cb.value );
        });

        // Posts and media are read in batches after the main scan, so every item is scanned.
        params.append( 'db_paged', '1' );
        var doPosts = !! document.querySelector( 'input[name="scope_post_types[]"]:checked' );
        var doMedia = !! document.querySelector( 'input[name="scope_string_media"]:checked' );

        function post( extra ) {
            var body = new URLSearchParams( params.toString() );
            Object.keys( extra || {} ).forEach( function( k ) { body.set( k, extra[ k ] ); } );
            return fetch( ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then( function( r ) { return r.json(); } );
        }

        function fail( message ) {
            bar.classList.remove('ramph-progress-indeterminate');
            lbl.textContent = message;
            btn.disabled    = false;
            btn.textContent = 'Run Scanner';
        }

        // Read one area (posts | media) batch by batch, adding each batch's groups to data.
        function readArea( data, area, label ) {
            var seen = 0, total = 0;
            function step( after ) {
                return post( { action: 'ramph_scan_batch', area: area, after: String( after ) } ).then( function( resp ) {
                    if ( ! resp || ! resp.success ) throw new Error( ( resp && resp.data && resp.data.message ) || 'Batch failed.' );
                    var d = resp.data;
                    if ( d.total ) total = d.total;
                    seen += d.read;
                    ramphMergeGroups( data, d.groups );
                    bar.classList.remove('ramph-progress-indeterminate');
                    bar.style.width = ( total ? Math.min( 100, Math.round( seen / total * 100 ) ) : 100 ) + '%';
                    lbl.textContent = 'Reading ' + label + ': ' + seen.toLocaleString() + ( total ? ' of ' + total.toLocaleString() : '' ) + '…';
                    return d.next ? step( d.next ) : data;
                } );
            }
            return step( 0 );
        }

        lbl.textContent = 'Scanning theme and site text…';
        post( { action: 'ramph_run_scan' } )
        .then( function( resp ) {
            if ( ! resp.success ) throw new Error( ( resp.data && resp.data.message ) || 'Unknown error.' );
            var data = resp.data;
            var chain = Promise.resolve( data );
            if ( doPosts ) chain = chain.then( function( d ) { return readArea( d, 'posts', 'posts and pages' ); } );
            if ( doMedia ) chain = chain.then( function( d ) { return readArea( d, 'media', 'media items' ); } );
            return chain;
        })
        .then( function( data ) {
            data.duplicates = ( data.duplicates || 0 ) + ramphDedupeGroups( data );
            data.total      = Object.keys( data.groups || {} ).reduce( function( n, t ) { return n + data.groups[ t ].candidates.length; }, 0 );

            bar.classList.remove('ramph-progress-indeterminate');
            bar.style.width = '100%';
            lbl.textContent = 'Scan complete.';

            btn.disabled    = false;
            btn.textContent = 'Run Scanner';

            summary.textContent = data.total + ' candidate' + ( data.total === 1 ? '' : 's' ) + ' found across ' + data.files_scanned + ' file' + ( data.files_scanned === 1 ? '' : 's' ) + '.'
                + ( data.duplicates ? ' ' + data.duplicates + ' duplicate' + ( data.duplicates === 1 ? '' : 's' ) + ' skipped.' : '' );

            ramphShowScanLimits( summary, data.limits || [] );

            ramphRenderResults( data );
            results.style.display = 'block';

            // Hide progress bar after a moment
            setTimeout( function() { wrap.style.display = 'none'; }, 1500 );
        })
        .catch( function( err ) {
            var msg = err && err.message && err.message !== 'Failed to fetch' ? err.message : '';
            if ( msg ) summary.textContent = 'Error: ' + msg;
            fail( msg ? 'Scan stopped.' : 'Scan failed — check your connection.' );
        });
    });

    function ramphRenderResults( data ) {
        var title  = document.getElementById('ramph-results-title');
        var groups = document.getElementById('ramph-results-groups');

        var totalNew     = data.total - (data.total > 0 ? Object.values(data.groups).reduce(function(n,g){ return n + g.candidates.filter(function(c){ return c.already_exists; }).length; }, 0) : 0);
        var totalExists  = data.total - totalNew;
        title.textContent = 'Results — ' + totalNew + ' new' + ( totalExists > 0 ? ', ' + totalExists + ' already imported' : '' );
        groups.innerHTML  = '';

        if ( ! data.groups || Object.keys(data.groups).length === 0 ) {
            groups.innerHTML = '<p class="ramph-scan-empty">No translatable candidates found with the selected scope.</p>';
            return;
        }

        // Toggle for already-imported strings
        if ( totalExists > 0 ) {
            var toggleBar = document.createElement('div');
            toggleBar.className = 'ramph-exists-toggle-bar';
            toggleBar.innerHTML = '<span>' + totalExists + ' already imported string' + (totalExists===1?'':'s') + ' hidden</span>'
                + '<button type="button" class="ramph-btn ramph-btn-ghost ramph-btn-sm" id="ramph-toggle-exists">Show</button>';
            groups.appendChild(toggleBar);
            var showExists = false;
            toggleBar.querySelector('#ramph-toggle-exists').addEventListener('click', function(){
                showExists = !showExists;
                document.querySelectorAll('.ramph-cand-row--exists').forEach(function(r){ r.classList.toggle('ramph-cand-row--visible', showExists); });
                this.textContent = showExists ? 'Hide' : 'Show';
                toggleBar.querySelector('span').textContent = showExists
                    ? totalExists + ' already imported string' + (totalExists===1?'':'s') + ' shown'
                    : totalExists + ' already imported string' + (totalExists===1?'':'s') + ' hidden';
            });
        }

        Object.keys(data.groups).forEach( function( type ) {
            var group = data.groups[type];
            var panel = document.createElement('div');
            panel.className = 'ramph-results-panel';

            var newCount = group.candidates.filter( c => !c.already_exists ).length;
            var high   = group.candidates.filter( c => c.tier === 'high' );
            var medium = group.candidates.filter( c => c.tier === 'medium' );

            panel.innerHTML =
                '<div class="ramph-results-panel-header">'
              +   '<span class="ramph-results-panel-title">' + ramphEsc(group.label) + '</span>'
              +   '<span class="ramph-results-panel-count">' + newCount + ' new</span>'
              +   '<button type="button" class="ramph-btn ramph-btn-ghost-white ramph-btn-sm ramph-approve-group" data-type="' + ramphEsc(type) + '">'
              +     'Approve selected'
              +   '</button>'
              + '</div>'
              + '<div class="ramph-results-panel-body">'
              + ramphRenderCandidateList( high, 'High Confidence', 'high' )
              + ramphRenderCandidateList( medium, 'Review', 'medium' )
              + '</div>';

            groups.appendChild( panel );
        });

        // Approve all global
        document.getElementById('ramph-approve-all').onclick = function() {
            ramphApproveAll( data );
        };

        // Buttons always say how many ticked rows they will import
        document.getElementById('ramph-results-groups').addEventListener('change', function(e) {
            if ( e.target.classList.contains('ramph-cand-checkbox') ) ramphRefreshApproveCounts();
        });
        ramphRefreshApproveCounts();

        // Event delegation on results container
        document.getElementById('ramph-results-groups').addEventListener('click', function(e) {
            // Check All / Deselect All
            var checkBtn = e.target.closest('.ramph-check-all-btn');
            if ( checkBtn ) {
                var groupEl = document.getElementById( checkBtn.dataset.group );
                if ( ! groupEl ) return;
                var boxes = groupEl.querySelectorAll('.ramph-cand-checkbox');
                var allChecked = checkBtn.dataset.state === 'all';
                boxes.forEach( function(cb) { if ( ! cb.disabled ) cb.checked = ! allChecked; } );
                checkBtn.dataset.state = allChecked ? 'none' : 'all';
                checkBtn.textContent   = allChecked ? 'Select All' : 'Deselect All';
                ramphRefreshApproveCounts();
                return;
            }
            // Approve group
            var approveBtn = e.target.closest('.ramph-approve-group');
            if ( approveBtn ) {
                var panel = approveBtn.closest('.ramph-results-panel');
                ramphDoApprove( ramphCollectChecked( panel ), approveBtn );
            }
        });
    }

    function ramphRenderCandidateList( candidates, heading, tier ) {
        if ( ! candidates.length ) return '';
        var groupId = 'ramph-group-' + tier + '-' + Math.random().toString(36).slice(2,7);
        var html = '<div class="ramph-cand-group ramph-cand-group-' + tier + '" id="' + groupId + '">';
        html += '<div class="ramph-cand-group-heading">'
              + '<span class="ramph-conf-dot ramph-conf-' + tier + '"></span>'
              + heading + ' <span class="ramph-cand-group-count">(' + candidates.length + ')</span>'
              + '</div>'
              + '<div class="ramph-cand-group-subheader">'
              + '<button type="button" class="ramph-check-all-btn" data-group="' + groupId + '" data-state="all">Deselect All</button>'
              + '</div>';
        candidates.forEach( function( c, i ) {
            var exists = !! c.already_exists;
            html += '<div class="ramph-cand-row' + ( exists ? ' ramph-cand-row--exists' : '' ) + '"'
                  + ' data-text="'       + ramphEsc(c.text)         + '"'
                  + ' data-type="'       + ramphEsc(c.type)         + '"'
                  + ' data-file="'       + ramphEsc(c.file||'')     + '"'
                  + ' data-line="'       + ramphEsc(c.line||'')     + '"'
                  + ' data-post-id="'    + ramphEsc(c.post_id||'')  + '"'
                  + ' data-field="'      + ramphEsc(c.field||'')    + '"'
                  + ' data-confidence="' + ramphEsc(c.confidence||50) + '"'
                  + ' data-context="'    + ramphEsc(c.context_note||'') + '"'
                  + ' data-domain="'     + ramphEsc(c.domain||'')   + '"'
                  + ' data-msgctxt="'    + ramphEsc(c.msgctxt||'')  + '"'
                  + '>'
                  + '<label class="ramph-cand-check">'
                  + '<input type="checkbox" class="ramph-cand-checkbox"' + ( exists ? '' : ' checked' ) + ( exists ? ' disabled' : '' ) + '>'
                  + '</label>'
                  + '<div class="ramph-cand-text">' + ramphEsc(c.text) + '</div>'
                  + '<div class="ramph-cand-meta">'
                  + ( exists ? '<span class="ramph-cand-exists-badge">Already imported</span>' : '' )
                  + ( c.file ? '<span class="ramph-cand-file">' + ramphEsc( c.file.split('/').slice(-2).join('/') ) + ':' + (c.line||'') + '</span>' : '' )
                  + ( c.post_id ? '<span class="ramph-cand-file">Post #' + c.post_id + ' — ' + ramphEsc(c.field||'') + '</span>' : '' )
                  + '<span class="ramph-cand-context">' + ramphEsc(c.context_note) + '</span>'
                  + ( c.has_html ? '<img src="' + cfg.wrapperIcon + '" class="ramph-cand-type-icon" title="HTML string — uses rich editor" alt="">' : '' )
                  + '</div>'
                  + '</div>';
        });
        html += '</div>';
        return html;
    }

    // Live counts on the import buttons; disabled when nothing is ticked.
    function ramphRefreshApproveCounts() {
        document.querySelectorAll('.ramph-results-panel').forEach( function( panel ) {
            var btn = panel.querySelector('.ramph-approve-group');
            if ( ! btn || btn.dataset.busy ) return;
            var n = panel.querySelectorAll('.ramph-cand-checkbox:checked').length;
            btn.textContent = 'Approve selected (' + n + ')';
            btn.disabled    = n === 0;
        });
        var all = document.getElementById('ramph-approve-all');
        if ( all && ! all.dataset.busy ) {
            var total = document.querySelectorAll('#ramph-results-groups .ramph-cand-checkbox:checked').length;
            all.textContent = 'Import selected (' + total + ') to Translations';
            all.disabled    = total === 0;
        }
    }

    function ramphCollectChecked( container ) {
        var checked = (container || document).querySelectorAll('.ramph-cand-checkbox:checked');
        var candidates = [];
        checked.forEach( function( cb ) {
            var row = cb.closest('.ramph-cand-row');
            if ( row ) candidates.push({
                text:         row.dataset.text        || '',
                type:         row.dataset.type        || '',
                file:         row.dataset.file        || '',
                line:         row.dataset.line        || '',
                post_id:      row.dataset.postId      || '',
                field:        row.dataset.field       || '',
                confidence:   row.dataset.confidence  || '50',
                context_note: row.dataset.context     || '',
                domain:       row.dataset.domain      || '',
                msgctxt:      row.dataset.msgctxt     || '',
            });
        });
        return candidates;
    }

    function ramphDoApprove( candidates, btnEl ) {
        if ( ! candidates.length ) {
            btnEl.textContent = 'Nothing selected';
            setTimeout( function() { btnEl.textContent = btnEl._origText; btnEl.disabled = false; }, 2000 );
            return;
        }

        btnEl._origText  = btnEl._origText || btnEl.textContent;
        btnEl.dataset.busy = '1';
        btnEl.disabled   = true;
        btnEl.textContent = 'Saving…';

        var params = new URLSearchParams({
            action: 'ramph_approve_strings',
            nonce:  nonce,
        });
        candidates.forEach( function( c, i ) {
            Object.keys(c).forEach( function(k) {
                params.append( 'candidates[' + i + '][' + k + ']', c[k] );
            });
        });

        fetch( ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        })
        .then( function(r) { return r.json(); } )
        .then( function( resp ) {
            if ( resp.success ) {
                btnEl.textContent = '✓ ' + resp.data.message + ' Redirecting…';
                btnEl.style.background = '#27ae60';
                setTimeout( function() {
                    window.location.href = cfg.translationsUrl;
                }, 1200 );
            } else {
                btnEl.textContent = 'Error — try again';
                btnEl.disabled = false;
                delete btnEl.dataset.busy;
            }
        })
        .catch( function() {
            btnEl.textContent = 'Connection error';
            btnEl.disabled = false;
            delete btnEl.dataset.busy;
        });
    }

    function ramphApproveAll( data ) {
        var btn = document.getElementById('ramph-approve-all');
        ramphDoApprove( ramphCollectChecked(), btn );
    }

    function ramphEsc( str ) {
        if ( str == null ) return '';
        return String(str)
            .replace(/&/g,'&amp;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;');
    }

    // Add a batch's groups to the running results.
    function ramphMergeGroups( data, groups ) {
        data.groups = data.groups || {};
        Object.keys( groups || {} ).forEach( function( type ) {
            if ( ! data.groups[ type ] ) {
                data.groups[ type ] = { label: groups[ type ].label, candidates: [] };
            }
            Array.prototype.push.apply( data.groups[ type ].candidates, groups[ type ].candidates );
        } );
    }

    // Same rules as the server's de-duplication, applied across all batches:
    // a post's blocks are dropped when its whole body is already there; otherwise one per key.
    // Returns how many were dropped.
    function ramphDedupeGroups( data ) {
        var bodies = {}, seen = {}, dropped = 0;
        Object.keys( data.groups || {} ).forEach( function( type ) {
            data.groups[ type ].candidates.forEach( function( c ) {
                if ( c.type === 'post_content' && c.post_id ) bodies[ c.post_id ] = true;
            } );
        } );
        Object.keys( data.groups || {} ).forEach( function( type ) {
            var g = data.groups[ type ];
            g.candidates = g.candidates.filter( function( c ) {
                if ( c.type === 'gutenberg_block' && bodies[ c.post_id ] ) { dropped++; return false; }
                var key = c.type === 'gettext'
                    ? 'g|' + c.domain + '|' + c.msgctxt + '|' + c.text
                    : ( c.post_id ? 'p|' + c.post_id + '|' + c.type + '|' + String( c.text ).trim() : 'f|' + c.text + '|' + c.file + '|' + c.line + '|' + c.field );
                if ( seen[ key ] ) { dropped++; return false; }
                seen[ key ] = true;
                return true;
            } );
            if ( ! g.candidates.length ) delete data.groups[ type ];
        } );
        return dropped;
    }

    // Areas that stopped at their scan limit: say so under the summary.
    function ramphShowScanLimits( summary, limits ) {
        var old = document.getElementById( 'ramph-scan-limits' );
        if ( old ) old.remove();
        if ( ! limits.length ) return;
        var box = document.createElement( 'div' );
        box.id        = 'ramph-scan-limits';
        box.className = 'ramph-notice ramph-notice-warn';
        var head = document.createElement( 'strong' );
        head.textContent = 'Not everything was scanned';
        box.appendChild( head );
        var list = document.createElement( 'ul' );
        limits.forEach( function( text ) {
            var li = document.createElement( 'li' );
            li.textContent = text;
            list.appendChild( li );
        } );
        box.appendChild( list );
        var tip = document.createElement( 'p' );
        tip.textContent = 'Scan again with fewer content types ticked, or ask your developer to raise the limit (ramph_scan_limit filter).';
        box.appendChild( tip );
        summary.parentNode.insertBefore( box, summary.nextSibling );
    }
})();
