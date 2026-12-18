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
            'input[name="scope_string_ui"], input[name="scope_string_widgets"], input[name="scope_string_menus"], input[name="scope_string_terms"], ' +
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
            // Carry the frontend-only skip count (how many backend strings were filtered out).
            data.skipped_total = parseInt( resp.data.skipped_total, 10 ) || 0;
            data.skipped_files = parseInt( resp.data.skipped_files, 10 ) || 0;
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
                + ( data.duplicates ? ' ' + data.duplicates + ' duplicate' + ( data.duplicates === 1 ? '' : 's' ) + ' skipped.' : '' )
                + ( data.skipped_total ? ' ' + data.skipped_total + ' backend string' + ( data.skipped_total === 1 ? '' : 's' ) + ' filtered out (frontend-only).' : '' );

            ramphShowScanLimits( summary, data.limits || [] );

            ramphRenderResults( data );
            results.style.display = 'block';

            // Hide progress bar after a moment
            setTimeout( function() { wrap.style.display = 'none'; }, 1500 );

            // NOTE: the paint-scan cross-check does NOT run here. At this point the candidates are
            // only on screen — nothing is in the Translations DB yet — so there would be nothing to
            // cross-check. It runs AFTER the strings are imported (see the import handler below).
        })
        .catch( function( err ) {
            var msg = err && err.message && err.message !== 'Failed to fetch' ? err.message : '';
            if ( msg ) summary.textContent = 'Error: ' + msg;
            fail( msg ? 'Scan stopped.' : 'Scan failed — check your connection.' );
        });
    });

    // ──────────────────────────────────────────────────────────────────────
    // RESULTS DATA MODEL (decoupled from the DOM)
    //
    // A big site finds tens of thousands of candidates. Painting every row into
    // the DOM at once hangs the browser, so the full candidate set lives HERE,
    // in JS memory, and only a window of rows per confidence group is rendered.
    //
    // Selection state (checked / imported) is tracked on the model rows, NOT read
    // from rendered checkboxes — so "Select all", counts, and Approve/Import act
    // on EVERY candidate, including those not currently painted.
    // ──────────────────────────────────────────────────────────────────────

    // How many rows of a confidence group to paint before offering "Show more".
    var RAMPH_RENDER_WINDOW = 150;

    // The live results model. Rebuilt on every scan.
    //   groups: ordered list of { type, label, tiers: { high, medium } }
    //   each tier: { heading, tier, rows: [ modelRow, … ], shown: <int> }
    //   modelRow: { c, checked, imported, hasHtml }  (c = the raw candidate)
    var ramphModel = null;
    var ramphShowExists = false;

    function ramphBuildModel( data ) {
        var model = { groups: [], newCount: 0, existsCount: 0 };
        Object.keys( data.groups ).forEach( function( type ) {
            var group = data.groups[ type ];
            var g = { type: type, label: group.label, tiers: {}, newCount: 0 };

            [ [ 'high', 'High Confidence' ], [ 'medium', 'Review' ] ].forEach( function( pair ) {
                var tier = pair[0], heading = pair[1];
                var rows = [];
                group.candidates.forEach( function( c ) {
                    if ( c.tier !== tier ) return;
                    var exists = !! c.already_exists;
                    // idx = this row's position in its tier's rows[]; the DOM carries
                    // it in data-idx so a checkbox change maps back to the model row.
                    rows.push( { c: c, checked: ! exists, imported: exists, hasHtml: !! c.has_html, idx: rows.length } );
                    if ( exists ) { model.existsCount++; } else { model.newCount++; g.newCount++; }
                } );
                g.tiers[ tier ] = { tier: tier, heading: heading, rows: rows, shown: 0 };
            } );

            model.groups.push( g );
        } );
        return model;
    }

    // Candidates a tier shows right now (hide already-imported unless toggled on).
    function ramphTierVisibleRows( tierModel ) {
        if ( ramphShowExists ) return tierModel.rows;
        return tierModel.rows.filter( function( r ) { return ! r.imported; } );
    }

    // Build the HTML for one candidate row from a model row at a given model index.
    function ramphRowHtml( row, idx ) {
        var c = row.c;
        var exists = row.imported;
        return '<div class="ramph-cand-row' + ( exists ? ' ramph-cand-row--exists ramph-cand-row--visible' : '' ) + '"'
              + ' data-idx="' + idx + '"'
              + '>'
              + '<label class="ramph-cand-check">'
              + '<input type="checkbox" class="ramph-cand-checkbox"' + ( row.checked ? ' checked' : '' ) + ( exists ? ' disabled' : '' ) + '>'
              + '</label>'
              + '<div class="ramph-cand-text">' + ramphEsc(c.text) + '</div>'
              + '<div class="ramph-cand-meta">'
              + ( exists ? '<span class="ramph-cand-exists-badge">Already imported</span>' : '' )
              + ( c.file ? '<span class="ramph-cand-file">' + ramphEsc( c.file.split('/').slice(-2).join('/') ) + ':' + (c.line||'') + '</span>' : '' )
              + ( c.post_id ? '<span class="ramph-cand-file">' + ( 'taxonomy_term' === c.type ? 'Term #' : 'Post #' ) + c.post_id + ' — ' + ramphEsc(c.field||'') + '</span>' : '' )
              + '<span class="ramph-cand-context">' + ramphEsc(c.context_note) + '</span>'
              + ( row.hasHtml ? '<img src="' + cfg.wrapperIcon + '" class="ramph-cand-type-icon" title="HTML string — uses rich editor" alt="">' : '' )
              + '</div>'
              + '</div>';
    }

    // Paint (or re-paint) a tier's list body: its heading, the Select/Deselect
    // button, the current window of rows, and a "Show more" button if the tier
    // holds more visible rows than are painted. `listEl` is the tier container.
    function ramphRenderTier( listEl, tierModel ) {
        var visible = ramphTierVisibleRows( tierModel );
        if ( ! visible.length ) { listEl.innerHTML = ''; listEl.style.display = 'none'; return; }
        listEl.style.display = '';

        if ( tierModel.shown < RAMPH_RENDER_WINDOW ) tierModel.shown = Math.min( RAMPH_RENDER_WINDOW, visible.length );
        tierModel.shown = Math.min( tierModel.shown, visible.length );

        var html = '<div class="ramph-cand-group-heading">'
              + '<span class="ramph-conf-dot ramph-conf-' + tierModel.tier + '"></span>'
              + tierModel.heading + ' <span class="ramph-cand-group-count">(' + visible.length + ')</span>'
              + '</div>'
              + '<div class="ramph-cand-group-subheader">'
              + '<button type="button" class="ramph-check-all-btn ramph-cand-select-all" data-state="' + ( ramphTierAllChecked( tierModel ) ? 'all' : 'none' ) + '">'
              + ( ramphTierAllChecked( tierModel ) ? 'Deselect All' : 'Select All' )
              + '</button>'
              + '</div>';

        for ( var i = 0; i < tierModel.shown; i++ ) {
            var row = visible[ i ];
            html += ramphRowHtml( row, row.idx );
        }

        if ( visible.length > tierModel.shown ) {
            var remaining = visible.length - tierModel.shown;
            var next      = Math.min( RAMPH_RENDER_WINDOW, remaining );
            html += '<div class="ramph-cand-show-more-bar">'
                  + '<button type="button" class="ramph-btn ramph-btn-ghost ramph-btn-sm ramph-cand-show-more">'
                  + 'Show ' + next.toLocaleString() + ' more (' + remaining.toLocaleString() + ' not shown)'
                  + '</button></div>';
        }

        listEl.innerHTML = html;
    }

    // True when every (enabled) row in the tier's VISIBLE set is checked.
    function ramphTierAllChecked( tierModel ) {
        var visible = ramphTierVisibleRows( tierModel ).filter( function( r ) { return ! r.imported; } );
        if ( ! visible.length ) return false;
        return visible.every( function( r ) { return r.checked; } );
    }

    function ramphRenderResults( data ) {
        var title  = document.getElementById('ramph-results-title');
        var groups = document.getElementById('ramph-results-groups');

        ramphModel      = ramphBuildModel( data );
        ramphShowExists = false;

        var totalNew    = ramphModel.newCount;
        var totalExists = ramphModel.existsCount;
        title.textContent = 'Results — ' + totalNew + ' new' + ( totalExists > 0 ? ', ' + totalExists + ' already imported' : '' );
        groups.innerHTML  = '';

        if ( ! ramphModel.groups.length ) {
            groups.innerHTML = '<p class="ramph-scan-empty">No translatable candidates found with the selected scope.</p>';
            ramphRefreshApproveCounts();
            return;
        }

        // Toggle for already-imported strings
        if ( totalExists > 0 ) {
            var toggleBar = document.createElement('div');
            toggleBar.className = 'ramph-exists-toggle-bar';
            toggleBar.innerHTML = '<span>' + totalExists + ' already imported string' + (totalExists===1?'':'s') + ' hidden</span>'
                + '<button type="button" class="ramph-btn ramph-btn-ghost ramph-btn-sm" id="ramph-toggle-exists">Show</button>';
            groups.appendChild(toggleBar);
            toggleBar.querySelector('#ramph-toggle-exists').addEventListener('click', function(){
                ramphShowExists = !ramphShowExists;
                this.textContent = ramphShowExists ? 'Hide' : 'Show';
                toggleBar.querySelector('span').textContent = ramphShowExists
                    ? totalExists + ' already imported string' + (totalExists===1?'':'s') + ' shown'
                    : totalExists + ' already imported string' + (totalExists===1?'':'s') + ' hidden';
                // Repaint every tier so imported rows appear/disappear from the window.
                document.querySelectorAll('.ramph-cand-group').forEach( function( listEl ) {
                    var tierModel = ramphTierFor( listEl );
                    if ( tierModel ) { tierModel.shown = 0; ramphRenderTier( listEl, tierModel ); }
                } );
            });
        }

        ramphModel.groups.forEach( function( g ) {
            var panel = document.createElement('div');
            panel.className = 'ramph-results-panel';

            panel.innerHTML =
                '<div class="ramph-results-panel-header">'
              +   '<span class="ramph-results-panel-title">' + ramphEsc(g.label) + '</span>'
              +   '<span class="ramph-results-panel-count">' + g.newCount + ' new</span>'
              +   '<button type="button" class="ramph-btn ramph-btn-ghost-white ramph-btn-sm ramph-approve-group">'
              +     'Approve selected'
              +   '</button>'
              + '</div>'
              + '<div class="ramph-results-panel-body"></div>';

            var body = panel.querySelector('.ramph-results-panel-body');
            [ 'high', 'medium' ].forEach( function( tier ) {
                var tierModel = g.tiers[ tier ];
                if ( ! tierModel.rows.length ) return;
                var listEl = document.createElement('div');
                listEl.className = 'ramph-cand-group ramph-cand-group-' + tier;
                tierModel._el = listEl;      // model → element link
                ramphRenderTier( listEl, tierModel );
                body.appendChild( listEl );
            } );

            groups.appendChild( panel );
        });

        // Approve all global
        document.getElementById('ramph-approve-all').onclick = function() {
            ramphApproveAll();
        };

        // Event delegation on results container — change (checkbox) + click (buttons)
        groups.addEventListener('change', ramphOnResultsChange);
        groups.addEventListener('click',  ramphOnResultsClick);

        ramphRefreshApproveCounts();
    }

    // Find the tier model that a `.ramph-cand-group` element renders.
    function ramphTierFor( listEl ) {
        if ( ! ramphModel ) return null;
        for ( var gi = 0; gi < ramphModel.groups.length; gi++ ) {
            var g = ramphModel.groups[ gi ];
            if ( g.tiers.high && g.tiers.high._el === listEl )   return g.tiers.high;
            if ( g.tiers.medium && g.tiers.medium._el === listEl ) return g.tiers.medium;
        }
        return null;
    }

    // Checkbox toggled → update the MODEL row, then counts. (The DOM is a view.)
    function ramphOnResultsChange( e ) {
        if ( ! e.target.classList.contains('ramph-cand-checkbox') ) return;
        var listEl = e.target.closest('.ramph-cand-group');
        var rowEl  = e.target.closest('.ramph-cand-row');
        var tierModel = ramphTierFor( listEl );
        if ( ! tierModel || ! rowEl ) return;
        var idx = parseInt( rowEl.dataset.idx, 10 );
        var row = tierModel.rows[ idx ];
        if ( row && ! row.imported ) {
            row.checked = e.target.checked;
            // Keep the tier's Select/Deselect button label in step.
            var selBtn = listEl.querySelector('.ramph-cand-select-all');
            if ( selBtn ) {
                var all = ramphTierAllChecked( tierModel );
                selBtn.dataset.state = all ? 'all' : 'none';
                selBtn.textContent   = all ? 'Deselect All' : 'Select All';
            }
        }
        ramphRefreshApproveCounts();
    }

    function ramphOnResultsClick( e ) {
        // Show more rows of this tier
        var moreBtn = e.target.closest('.ramph-cand-show-more');
        if ( moreBtn ) {
            var listM = moreBtn.closest('.ramph-cand-group');
            var tm    = ramphTierFor( listM );
            if ( tm ) { tm.shown += RAMPH_RENDER_WINDOW; ramphRenderTier( listM, tm ); }
            return;
        }

        // Select All / Deselect All for this confidence tier — acts on ALL rows
        // of the tier in the model, not just painted ones.
        var checkBtn = e.target.closest('.ramph-cand-select-all');
        if ( checkBtn ) {
            var listEl    = checkBtn.closest('.ramph-cand-group');
            var tierModel = ramphTierFor( listEl );
            if ( ! tierModel ) return;
            var select = checkBtn.dataset.state !== 'all';
            ramphTierVisibleRows( tierModel ).forEach( function( r ) { if ( ! r.imported ) r.checked = select; } );
            checkBtn.dataset.state = select ? 'all' : 'none';
            checkBtn.textContent   = select ? 'Deselect All' : 'Select All';
            // Reflect on the painted checkboxes only.
            listEl.querySelectorAll('.ramph-cand-checkbox:not(:disabled)').forEach( function( cb ) { cb.checked = select; } );
            ramphRefreshApproveCounts();
            return;
        }

        // Approve group — read the model, not the DOM. Per-group approve STAYS on
        // the page (only global Import All redirects), so the user can keep working
        // through the other groups without losing their selections.
        var approveBtn = e.target.closest('.ramph-approve-group');
        if ( approveBtn ) {
            var panel = approveBtn.closest('.ramph-results-panel');
            ramphDoApprove( ramphCheckedRowsFromPanel( panel ), approveBtn, { redirect: false, panel: panel } );
        }
    }

    // Live counts on the import buttons; disabled when nothing is ticked.
    // Counts come from the MODEL, so they include rows that are not painted.
    function ramphRefreshApproveCounts() {
        var panels = document.querySelectorAll('.ramph-results-panel');
        panels.forEach( function( panel, i ) {
            var btn = panel.querySelector('.ramph-approve-group');
            if ( ! btn || btn.dataset.busy ) return;
            // A group just imported shows its "✓ N added" result; but if the user
            // ticks more rows in that same group afterwards, let the button come back.
            if ( btn.dataset.done ) {
                var gd = ramphModel ? ramphModel.groups[ i ] : null;
                if ( gd && ramphGroupCheckedCount( gd ) > 0 ) {
                    delete btn.dataset.done;
                    btn.style.background = '';
                } else {
                    return;
                }
            }
            var g = ramphModel ? ramphModel.groups[ i ] : null;
            var n = g ? ramphGroupCheckedCount( g ) : 0;
            btn.textContent = 'Approve selected (' + n + ')';
            btn.disabled    = n === 0;
        });
        var all = document.getElementById('ramph-approve-all');
        if ( all && ! all.dataset.busy ) {
            var total = ramphModel ? ramphAllCheckedCount() : 0;
            all.textContent = 'Import selected (' + total + ') to Translations';
            all.disabled    = total === 0;
        }
    }

    function ramphGroupCheckedCount( g ) {
        var n = 0;
        [ 'high', 'medium' ].forEach( function( tier ) {
            g.tiers[ tier ].rows.forEach( function( r ) { if ( r.checked && ! r.imported ) n++; } );
        } );
        return n;
    }

    function ramphAllCheckedCount() {
        var n = 0;
        ramphModel.groups.forEach( function( g ) { n += ramphGroupCheckedCount( g ); } );
        return n;
    }

    // Turn a model row's candidate into the plain object the import endpoint wants.
    function ramphCandFromRow( row ) {
        var c = row.c;
        return {
            text:         c.text         != null ? String( c.text )         : '',
            type:         c.type         != null ? String( c.type )         : '',
            file:         c.file         != null ? String( c.file )         : '',
            line:         c.line         != null ? String( c.line )         : '',
            post_id:      c.post_id      != null ? String( c.post_id )      : '',
            field:        c.field        != null ? String( c.field )        : '',
            confidence:   c.confidence                 ? String( c.confidence )   : '50',
            context_note: c.context_note != null ? String( c.context_note ) : '',
            domain:       c.domain       != null ? String( c.domain )       : '',
            msgctxt:      c.msgctxt      != null ? String( c.msgctxt )      : '',
        };
    }

    // Checked, not-yet-imported MODEL ROWS for one group panel (not candidate
    // objects — the caller needs the rows so it can mark them imported on success).
    function ramphCheckedRowsFromPanel( panel ) {
        var panels = Array.prototype.slice.call( document.querySelectorAll('.ramph-results-panel') );
        var idx = panels.indexOf( panel );
        var g = ramphModel ? ramphModel.groups[ idx ] : null;
        if ( ! g ) return [];
        var out = [];
        [ 'high', 'medium' ].forEach( function( tier ) {
            g.tiers[ tier ].rows.forEach( function( r ) { if ( r.checked && ! r.imported ) out.push( r ); } );
        } );
        return out;
    }

    // Every checked, not-yet-imported MODEL ROW across all groups.
    function ramphCheckedRowsAll() {
        if ( ! ramphModel ) return [];
        var out = [];
        ramphModel.groups.forEach( function( g ) {
            [ 'high', 'medium' ].forEach( function( tier ) {
                g.tiers[ tier ].rows.forEach( function( r ) { if ( r.checked && ! r.imported ) out.push( r ); } );
            } );
        } );
        return out;
    }

    // Import is sent in CHUNKS, not one request. The chunk is base64-JSON encoded
    // into a SINGLE field (see ramphApproveChunk), so PHP's max_input_vars no longer
    // applies — a chunk is one input var whatever its size. Chunking now only bounds
    // the per-request TIME and MEMORY of the server-side insert loop, so an import of
    // any size makes steady, resumable progress on a slow or small host rather than
    // one huge request that could hit max_execution_time. The server de-duplicates by
    // string_key, so chunks never double-insert. 40 is a comfortable batch; raising
    // it is safe transport-wise (bounded only by post_max_size) but keep it modest so
    // each request stays quick and progress stays visible.
    var RAMPH_APPROVE_CHUNK = 40;

    // UTF-8-safe base64 of a string (btoa() alone throws on non-Latin1 chars such
    // as an en-dash or emoji, which translatable UI strings often contain).
    function ramphB64Encode( str ) {
        var utf8 = encodeURIComponent( str ).replace( /%([0-9A-F]{2})/g, function( _, h ) {
            return String.fromCharCode( parseInt( h, 16 ) );
        } );
        return btoa( utf8 );
    }

    // Send ONE chunk of candidates; resolves with {saved, skipped} or rejects.
    //
    // The candidates are JSON-encoded, then base64-encoded, and sent as a SINGLE
    // field (payload_b64). Many sites sit behind a Web Application Firewall
    // (ModSecurity/Comodo, Cloudflare, Wordfence…) whose XSS rules reject any POST
    // body containing raw HTML tags — and legitimate UI strings often ARE HTML
    // (e.g. <span class="…">&ndash;</span>). Such a request is blocked with a 403
    // at the web-server layer, before WordPress runs, so the import failed instantly
    // with nothing in any PHP log. Base64 turns the HTML into opaque characters the
    // firewall has nothing to match, so the import gets through. It also collapses
    // the whole chunk into one field, so PHP's max_input_vars no longer applies at
    // all (size is now bounded by post_max_size, which is large).
    function ramphApproveChunk( chunk ) {
        var params = new URLSearchParams({
            action:      'ramph_approve_strings',
            nonce:       nonce,
            payload_b64: ramphB64Encode( JSON.stringify( chunk ) ),
        });

        return fetch( ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        } )
        .then( function(r) { return r.json(); } )
        .then( function( resp ) {
            if ( ! resp || ! resp.success ) {
                throw new Error( resp && resp.data && resp.data.message ? resp.data.message : 'save failed' );
            }
            return {
                saved:   parseInt( resp.data.saved, 10 )   || 0,
                skipped: parseInt( resp.data.skipped, 10 ) || 0,
            };
        } );
    }

    // Import the given MODEL ROWS.
    //   opts.redirect : true only for the global Import All — go to Translations when
    //                   done. Per-group approve stays on the page so the user keeps
    //                   working through the other groups.
    //   opts.panel    : the group panel (per-group approve) to refresh afterwards.
    function ramphDoApprove( rows, btnEl, opts ) {
        opts = opts || {};
        if ( ! rows.length ) {
            btnEl.textContent = 'Nothing selected';
            setTimeout( function() { btnEl.textContent = btnEl._origText; btnEl.disabled = false; }, 2000 );
            return;
        }

        btnEl._origText  = btnEl._origText || btnEl.textContent;
        btnEl.dataset.busy = '1';
        btnEl.disabled   = true;

        // Split into chunks that stay under PHP's max_input_vars. Keep each chunk's
        // ROWS alongside its serialised candidates so a chunk's rows can be marked
        // imported THE MOMENT that chunk saves — then if a later chunk fails, a
        // re-click genuinely resumes (the collectors skip already-imported rows)
        // instead of re-sending the chunk that already succeeded.
        var chunks = [];
        for ( var i = 0; i < rows.length; i += RAMPH_APPROVE_CHUNK ) {
            var slice = rows.slice( i, i + RAMPH_APPROVE_CHUNK );
            chunks.push( { rows: slice, cands: slice.map( ramphCandFromRow ) } );
        }

        var total   = rows.length;
        var done     = 0;
        var saved    = 0;
        var skipped  = 0;

        function showProgress() {
            // Only show the running count for multi-chunk imports.
            btnEl.textContent = total > RAMPH_APPROVE_CHUNK
                ? 'Saving… ' + Math.min( done, total ) + ' / ' + total
                : 'Saving…';
        }
        showProgress();

        // Run chunks SEQUENTIALLY so a slow host isn't hit by a burst of parallel
        // writes, and so progress is accurate.
        var chain = Promise.resolve();
        chunks.forEach( function( chunk ) {
            chain = chain.then( function() {
                return ramphApproveChunk( chunk.cands ).then( function( r ) {
                    saved   += r.saved;
                    skipped += r.skipped;
                    done    += chunk.rows.length;
                    // This chunk is safely in Translations — mark its rows imported now.
                    chunk.rows.forEach( function( row ) { row.imported = true; row.checked = false; } );
                    showProgress();
                } );
            } );
        } );

        chain.then( function() {
            var msg = saved + ' string' + ( saved === 1 ? '' : 's' ) + ' added to Translations.'
                + ( skipped ? ' ' + skipped + ' skipped (already exist or empty).' : '' );

            if ( opts.redirect ) {
                // Global Import All: everything selected is now in the Translations DB.
                // Pro: if the "Paint-scan cross-check" toggle is on, THIS is the moment to run it —
                // the strings exist to be matched. Render every page, mark what paints, then go to
                // Translations (where Clean up opens pre-ticked by the paint result).
                var paintToggle = document.getElementById( 'ramph-toggle-paint' );
                if ( paintToggle && paintToggle.checked && typeof window.ramphRunPaintScan === 'function' ) {
                    btnEl.textContent = '✓ ' + msg + ' Running paint scan…';
                    btnEl.style.background = '#27ae60';
                    window.ramphRunPaintScan().then( function ( r ) {
                        var note = r ? ( ' Paint scan: ' + r.seen + ' of ' + r.active + ' strings seen on a page.' ) : '';
                        btnEl.textContent = '✓ ' + msg + note + ' Redirecting…';
                        setTimeout( function () { window.location.href = cfg.translationsUrl; }, 1400 );
                    }, function () {
                        btnEl.textContent = '✓ ' + msg + ' (paint scan could not finish) Redirecting…';
                        setTimeout( function () { window.location.href = cfg.translationsUrl; }, 1400 );
                    } );
                    return;
                }

                // No paint cross-check: go straight to Translations.
                btnEl.textContent = '✓ ' + msg + ' Redirecting…';
                btnEl.style.background = '#27ae60';
                setTimeout( function() {
                    window.location.href = cfg.translationsUrl;
                }, 1400 );
                return;
            }

            // Per-group approve: STAY on the page. Show the result on this group's
            // button, repaint this group so its imported rows show their new state,
            // and refresh every count — the user's selections in other groups are
            // untouched.
            delete btnEl.dataset.busy;
            btnEl.dataset.done     = '1';   // keep the ✓ message; refresh skips it
            btnEl.textContent      = '✓ ' + msg;
            btnEl.style.background  = '#27ae60';
            btnEl.disabled          = true;

            if ( opts.panel ) ramphRepaintPanelTiers( opts.panel );
            ramphRefreshApproveCounts();
            ramphRefreshResultsTitle();
        } ).catch( function() {
            // A chunk failed. Every chunk that DID succeed already marked its rows
            // imported (above), so a re-click truly RESUMES from where it stopped
            // instead of re-sending work that already saved. Repaint so the UI shows
            // the partial progress, then let the user retry the remainder.
            delete btnEl.dataset.busy;
            if ( opts.panel ) ramphRepaintPanelTiers( opts.panel );
            ramphRefreshApproveCounts();
            ramphRefreshResultsTitle();
            btnEl.textContent = done > 0
                ? 'Saved ' + saved + ' of ' + total + ' — click to resume the rest'
                : 'Import failed — click to try again';
            btnEl.disabled = false;
        } );
    }

    // Repaint every tier list inside a group panel (after a per-group import).
    function ramphRepaintPanelTiers( panel ) {
        panel.querySelectorAll('.ramph-cand-group').forEach( function( listEl ) {
            var tierModel = ramphTierFor( listEl );
            if ( tierModel ) { tierModel.shown = 0; ramphRenderTier( listEl, tierModel ); }
        } );
        // Update the panel's "N new" header count from the model.
        var panels = Array.prototype.slice.call( document.querySelectorAll('.ramph-results-panel') );
        var idx = panels.indexOf( panel );
        var g = ramphModel ? ramphModel.groups[ idx ] : null;
        var countEl = panel.querySelector('.ramph-results-panel-count');
        if ( g && countEl ) {
            var newLeft = 0;
            [ 'high', 'medium' ].forEach( function( tier ) {
                g.tiers[ tier ].rows.forEach( function( r ) { if ( ! r.imported ) newLeft++; } );
            } );
            countEl.textContent = newLeft + ' new';
        }
    }

    // Keep the "Results — N new, M already imported" title in step after a per-group
    // import moves rows from new → imported.
    function ramphRefreshResultsTitle() {
        var title = document.getElementById('ramph-results-title');
        if ( ! title || ! ramphModel ) return;
        var newCount = 0, existsCount = 0;
        ramphModel.groups.forEach( function( g ) {
            [ 'high', 'medium' ].forEach( function( tier ) {
                g.tiers[ tier ].rows.forEach( function( r ) { if ( r.imported ) existsCount++; else newCount++; } );
            } );
        } );
        title.textContent = 'Results — ' + newCount + ' new' + ( existsCount > 0 ? ', ' + existsCount + ' already imported' : '' );
    }

    function ramphApproveAll() {
        var btn = document.getElementById('ramph-approve-all');
        ramphDoApprove( ramphCheckedRowsAll(), btn, { redirect: true } );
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
