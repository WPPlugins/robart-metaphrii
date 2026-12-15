// ─── State ────────────────────────────────────────────────────────────────
var ramphCurrentStep  = 1;
var ramphActivatedTier = null; // set by the Pro licence script (pro/assets/js/licence.js) after activation
var ramphWizState = {
    dbPrefix   : 'ramph_',
    dbMode     : 'dedicated',
    sourceLang : 'en_gb',
    sourceLangLabel : 'English \u2014 British',
    targetLangs : [],
    wrapper    : 'ramph_t',
    frontendOnly : true,
};

// ─── Navigation ───────────────────────────────────────────────────────────
function ramphWizGo( step ) {
    document.getElementById( 'ramph-wiz-panel-' + ramphCurrentStep ).classList.add( 'ramph-hidden' );
    document.getElementById( 'ramph-wiz-step-dot-' + ramphCurrentStep ).classList.remove( 'ramph-wiz-step-active', 'ramph-wiz-step-done' );
    if ( ramphCurrentStep < step ) {
        document.getElementById( 'ramph-wiz-step-dot-' + ramphCurrentStep ).classList.add( 'ramph-wiz-step-done' );
    }
    ramphCurrentStep = step;
    document.getElementById( 'ramph-wiz-panel-' + ramphCurrentStep ).classList.remove( 'ramph-hidden' );
    document.getElementById( 'ramph-wiz-step-dot-' + ramphCurrentStep ).classList.add( 'ramph-wiz-step-active' );
    document.querySelector( '.ramph-wizard-card' ).scrollTop = 0;
    if ( step === 8 ) ramphLoadReady();
}

// ─── Step 2: Create tables ────────────────────────────────────────────────
function ramphCreateTables() {
    var prefix  = document.getElementById( 'ramph-table-prefix' ).value.trim() || 'ramph_';
    var modeEl  = document.querySelector( 'input[name="ramph_db_mode"]:checked' );
    var mode    = modeEl ? modeEl.value : 'dedicated';
    var btn     = document.getElementById( 'ramph-create-tables-btn' );
    var status  = document.getElementById( 'ramph-db-status' );

    ramphWizState.dbPrefix = prefix;
    ramphWizState.dbMode   = mode;

    btn.disabled     = true;
    btn.textContent  = 'Creating\u2026';
    status.className = 'ramph-wiz-db-status';
    status.textContent = '';

    ramphAjax( 'ramph_wizard_create_tables', { table_prefix: prefix, db_mode: mode }, function( res ) {
        if ( res.success ) {
            // Mark each table row green
            [ 'strings', 'translations', 'languages', 'log' ].forEach( function( t ) {
                var dot = document.querySelector( '#ramph-tbl-' + t + ' .ramph-wiz-tbl-dot' );
                if ( dot ) { dot.style.background = '#2a9d8f'; }
            } );
            status.textContent  = '\u2713 Tables created. Writeable: ' + ( res.data.writeable ? 'OK' : 'Warning \u2014 not writeable' );
            status.className    = 'ramph-wiz-db-status ramph-db-ok';
            btn.textContent     = '\u2713 Tables Created';
            btn.disabled        = true;
            btn.classList.add( 'ramph-btn-done' );
            // Enable Next Step
            document.getElementById( 'ramph-db-next-btn' ).disabled = false;
        } else {
            status.textContent = res.data.message || 'Table creation failed.';
            status.className   = 'ramph-wiz-db-status ramph-db-err';
            btn.disabled       = false;
            btn.textContent    = 'Retry';
        }
    } );
}

// ─── Step 3: Source language ──────────────────────────────────────────────
function ramphSaveSourceLang() {
    var selected = document.querySelector( '#ramph-source-lang-list .ramph-wiz-lang-selected' );
    if ( ! selected ) { ramphShowStepError( 'ramph-source-lang-error', 'Please select a language.' ); return; }
    ramphHideStepError( 'ramph-source-lang-error' );
    var code  = selected.dataset.value;
    var btn   = document.getElementById( 'ramph-source-lang-btn' );
    ramphBtnBusy( btn );

    ramphAjax( 'ramph_wizard_save_source_lang', { language_code: code }, function( res ) {
        ramphBtnReset( btn );
        if ( res.success ) {
            ramphWizState.sourceLang      = code;
            ramphWizState.sourceLangLabel = res.data.label;
            ramphHideSourceFromTargets( code );
            ramphWizGo( 4 );
        } else {
            ramphShowStepError( 'ramph-source-lang-error', res.data || 'Could not save language.' );
        }
    } );
}

// ─── Step 4: Target languages ─────────────────────────────────────────────
function ramphSaveTargetLangs() {
    var codes = ramphWizState.targetLangs;
    if ( ! codes.length ) { ramphShowStepError( 'ramph-target-lang-error', 'Please select at least one language.' ); return; }
    ramphHideStepError( 'ramph-target-lang-error' );
    var btn = document.getElementById( 'ramph-target-lang-btn' );
    ramphBtnBusy( btn );

    ramphAjax( 'ramph_wizard_save_target_langs', { language_codes: codes }, function( res ) {
        ramphBtnReset( btn );
        if ( res.success ) {
            ramphWizGo( 5 );
        } else {
            ramphShowStepError( 'ramph-target-lang-error', res.data || 'Could not save languages.' );
        }
    } );
}

// ─── Step 5: Wrapper ──────────────────────────────────────────────────────
function ramphSaveWrapper() {
    var name = document.getElementById( 'ramph-wrapper-name' ).value.trim() || 'ramph_t';
    var btn  = document.getElementById( 'ramph-wrapper-btn' );
    ramphBtnBusy( btn );

    ramphAjax( 'ramph_wizard_save_wrapper', { wrapper_name: name }, function( res ) {
        ramphBtnReset( btn );
        if ( res.success ) {
            ramphWizState.wrapper = res.data.wrapper_name;
            ramphWizGo( 6 );
        }
    } );
}

// ─── Step 6: Scope ────────────────────────────────────────────────────────
function ramphSaveScope() {
    var frontendEl   = document.querySelector( 'input[name="ramph_scan_frontend"]:checked' );
    var frontendOnly = ( ! frontendEl || frontendEl.value === 'frontend' );
    var scope        = [];
    document.querySelectorAll( '#ramph-wiz-panel-6 .ramph-wiz-checkbox-list input[type="checkbox"]:checked:not(:disabled)' ).forEach( function( cb ) {
        scope.push( cb.dataset.key );
    } );
    var btn = document.getElementById( 'ramph-scope-btn' );
    ramphBtnBusy( btn );

    ramphWizState.frontendOnly = frontendOnly;

    ramphAjax( 'ramph_wizard_save_scope', { frontend_only: frontendOnly ? 'frontend' : 'both', scope: scope }, function( res ) {
        ramphBtnReset( btn );
        if ( res.success ) {
            ramphWizGo( 7 );
        }
    } );
}

// ─── Step 8: Load ready screen (real DB health check) ─────────────────────
function ramphLoadReady() {
    // Pre-populate from in-memory state
    var modeLabels = { dedicated: 'New dedicated tables', existing: 'Use existing table with prefix', custom: 'Custom prefix' };
    document.getElementById( 'ramph-ready-db-mode' ).textContent   = modeLabels[ ramphWizState.dbMode ] || ramphWizState.dbMode;
    document.getElementById( 'ramph-ready-db-prefix' ).textContent = ramphWizState.dbPrefix;
    document.getElementById( 'ramph-ready-wrapper' ).textContent   = ramphWizState.wrapper + '()';
    document.getElementById( 'ramph-ready-scope' ).textContent     = ramphWizState.frontendOnly ? 'Frontend only' : 'Frontend + Backend';
    document.getElementById( 'ramph-ready-source' ).textContent    = ramphWizState.sourceLangLabel;

    if ( ramphActivatedTier ) {
        var licEl = document.getElementById( 'ramph-ready-licence' );
        licEl.textContent = ramphActivatedTier.charAt(0).toUpperCase() + ramphActivatedTier.slice(1) + ' activated';
        licEl.className   = 'ramph-wiz-summary-val ramph-tier-' + ramphActivatedTier;
    }

    // Live DB health check
    ramphAjax( 'ramph_wizard_db_health', {}, function( res ) {
        if ( res.success ) {
            var d = res.data;
            document.getElementById( 'ramph-ready-health' ).innerHTML    = d.health    ? '\u2713 OK' : '\u26a0 Error';
            document.getElementById( 'ramph-ready-health' ).className    = 'ramph-wiz-summary-val ' + ( d.health    ? 'ramph-ready-ok' : 'ramph-ready-warn' );
            document.getElementById( 'ramph-ready-writeable' ).innerHTML = d.writeable ? '\u2713 OK' : '\u26a0 Warning';
            document.getElementById( 'ramph-ready-writeable' ).className = 'ramph-wiz-summary-val ' + ( d.writeable ? 'ramph-ready-ok' : 'ramph-ready-warn' );

            // Build table list from actual DB response
            var tableNames = Object.keys( d.tables ).join( ', ' );
            document.getElementById( 'ramph-ready-db-tables' ).textContent = '\u2713 ' + tableNames;
        }
    } );

    // Target langs
    if ( ramphWizState.targetLangs.length ) {
        var pills = document.querySelectorAll( '#ramph-lang-pills .ramph-wiz-lang-pill' );
        var labels = Array.from( pills ).map( function(p) { return p.textContent.replace('\u00d7','').trim(); } );
        document.getElementById( 'ramph-ready-langs' ).textContent = labels.join( ', ' ) || '\u2014';
    }

    // System compatibility check
    ramphAjax( 'ramph_wizard_compat_check', {}, function( res ) {
        if ( ! res.success ) return;
        var checks  = res.data.checks;
        var allPass = res.data.all_pass;
        var rows    = '';

        checks.forEach( function( c ) {
            var icon = c.pass ? '\u2713' : ( c.required ? '\u2717' : '\u26a0' );
            var cls  = c.pass ? 'ramph-wiz-compat-ok' : ( c.required ? 'ramph-wiz-compat-fail' : 'ramph-wiz-compat-warn' );
            rows += '<div class="ramph-wiz-compat-row">'
                + '<span class="ramph-wiz-compat-label">' + c.label + '</span>'
                + '<span class="ramph-wiz-compat-val ' + cls + '">' + icon + ' ' + c.value + '</span>'
                + '</div>';
        } );

        document.getElementById( 'ramph-wiz-compat-rows' ).innerHTML = rows;

        var statusEl = document.getElementById( 'ramph-wiz-compat-status' );
        var toggle   = document.getElementById( 'ramph-wiz-compat-toggle' );
        if ( allPass ) {
            statusEl.innerHTML = '\u2713 All system checks passed';
            toggle.classList.add( 'ramph-wiz-compat-all-ok' );
        } else {
            statusEl.innerHTML = '\u26a0 Some checks need attention';
            toggle.classList.add( 'ramph-wiz-compat-has-issues' );
            // Auto-expand if there are issues
            document.getElementById( 'ramph-wiz-compat-body' ).classList.remove( 'ramph-hidden' );
            document.getElementById( 'ramph-wiz-compat-arrow' ).style.transform = 'rotate(180deg)';
        }
    } );
}

function ramphToggleCompat() {
    var body  = document.getElementById( 'ramph-wiz-compat-body' );
    var arrow = document.getElementById( 'ramph-wiz-compat-arrow' );
    if ( body.classList.contains( 'ramph-hidden' ) ) {
        body.classList.remove( 'ramph-hidden' );
        arrow.style.transform = 'rotate(180deg)';
    } else {
        body.classList.add( 'ramph-hidden' );
        arrow.style.transform = '';
    }
}

// ─── Wizard complete / redirect ───────────────────────────────────────────
function ramphCompleteWizard() {
    var btn = document.getElementById( 'ramph-complete-btn' );
    btn.disabled    = true;
    btn.textContent = 'Finishing\u2026';
    ramphAjax( 'ramph_wizard_complete', {}, function( res ) {
        if ( res.success ) {
            window.location.href = res.data.redirect;
        } else {
            btn.disabled    = false;
            btn.textContent = 'Go to Dashboard';
        }
    } );
}

// ─── Helpers ──────────────────────────────────────────────────────────────
function ramphAjax( action, data, callback ) {
    var params = Object.assign( { action: action, nonce: ramphData.nonce }, data );
    var body   = new URLSearchParams( params );
    // Handle array values
    Object.keys( data ).forEach( function( k ) {
        if ( Array.isArray( data[ k ] ) ) {
            body.delete( k );
            data[ k ].forEach( function( v ) { body.append( k + '[]', v ); } );
        }
    } );
    fetch( ramphData.ajaxUrl, {
        method  : 'POST',
        headers : { 'Content-Type': 'application/x-www-form-urlencoded' },
        body    : body.toString(),
    } )
    .then( function( r ) { return r.json(); } )
    .then( callback )
    .catch( function( err ) {
        console.error( 'RobArt Metaphrii AJAX error:', err );
        // Hand the failure back so the step's button is never left stuck on "Saving…".
        callback( { success: false, data: 'Could not reach the server. Please try again.' } );
    } );
}

// A step button while its save runs, and back to its own label afterwards (success or not),
// so pressing Back to an earlier step always finds a working button.
function ramphBtnBusy( btn ) {
    if ( ! btn.dataset.label ) btn.dataset.label = btn.textContent;
    btn.disabled    = true;
    btn.textContent = 'Saving\u2026';
}

function ramphBtnReset( btn ) {
    btn.disabled = false;
    if ( btn.dataset.label ) btn.textContent = btn.dataset.label;
}

function ramphHideStepError( id ) {
    var el = document.getElementById( id );
    if ( el ) { el.textContent = ''; el.classList.add( 'ramph-hidden' ); }
}

// The source language can't also be a translation language: hide it from step 4's list.
function ramphHideSourceFromTargets( code ) {
    document.querySelectorAll( '#ramph-target-lang-list .ramph-wiz-lang-item' ).forEach( function( item ) {
        var isSource = item.dataset.value === code;
        item.classList.toggle( 'ramph-hidden', isSource );
        if ( isSource && item.classList.contains( 'ramph-wiz-lang-selected' ) ) item.click(); // unpick it (rebuilds the pills)
    } );
}

function ramphShowStepError( id, msg ) {
    var el = document.getElementById( id );
    if ( el ) { el.textContent = msg; el.classList.remove( 'ramph-hidden' ); }
}

function ramphShowDbWarning() {
    document.getElementById( 'ramph-db-overlay' ).classList.remove( 'ramph-hidden' );
}

function ramphHideDbWarning() {
    document.getElementById( 'ramph-db-overlay' ).classList.add( 'ramph-hidden' );
}

function ramphUpdateTablePreview() {
    var prefix = document.getElementById( 'ramph-table-prefix' ).value || 'ramph_';
    [ 'strings', 'translations', 'languages', 'log' ].forEach( function( t ) {
        var el = document.getElementById( 'ramph-tbl-' + t ).querySelector( 'code' );
        el.textContent = ramphWizard.wpPrefix + prefix + t;
    } );
}

function ramphFilterLangs( listId, query ) {
    document.querySelectorAll( '#' + listId + ' .ramph-wiz-lang-item' ).forEach( function( item ) {
        item.style.display = item.textContent.toLowerCase().includes( query.toLowerCase() ) ? '' : 'none';
    } );
}

function ramphUpdateWrapperPreview() {
    var name = document.getElementById( 'ramph-wrapper-name' ).value || 'ramph_t';
    document.getElementById( 'ramph-wrapper-preview' ).querySelector( 'code' ).textContent = name + "('Your string here')";
}

function ramphToggleBackend( show ) {
    var el = document.getElementById( 'ramph-backend-scope' );
    show ? el.classList.remove( 'ramph-hidden' ) : el.classList.add( 'ramph-hidden' );
}

// ─── Init ─────────────────────────────────────────────────────────────────
document.addEventListener( 'DOMContentLoaded', function() {

    // Step indicator
    document.getElementById( 'ramph-wiz-step-dot-1' ).classList.add( 'ramph-wiz-step-active' );

    // Radio card highlighting
    document.querySelectorAll( '.ramph-wiz-radio-card input' ).forEach( function( radio ) {
        radio.addEventListener( 'change', function() {
            document.querySelectorAll( '.ramph-wiz-radio-card' ).forEach( function( c ) { c.classList.remove( 'ramph-wiz-radio-selected' ); } );
            radio.closest( '.ramph-wiz-radio-card' ).classList.add( 'ramph-wiz-radio-selected' );
        } );
    } );

    // Source language list — click to select
    document.querySelectorAll( '#ramph-source-lang-list .ramph-wiz-lang-item' ).forEach( function( item ) {
        item.addEventListener( 'click', function() {
            document.querySelectorAll( '#ramph-source-lang-list .ramph-wiz-lang-item' ).forEach( function( i ) {
                i.classList.remove( 'ramph-wiz-lang-selected' );
            } );
            item.classList.add( 'ramph-wiz-lang-selected' );
            // Show warning if not English
            var warn = document.getElementById( 'ramph-source-lang-warning' );
            warn.classList.toggle( 'ramph-hidden', item.dataset.value.startsWith( 'en_' ) );
        } );
    } );

    // Target language list: pick as many as you like.
    document.querySelectorAll( '#ramph-target-lang-list .ramph-wiz-lang-item' ).forEach( function( item ) {
        item.addEventListener( 'click', function() {
            item.classList.toggle( 'ramph-wiz-lang-selected' );
            ramphWizState.targetLangs = Array.from(
                document.querySelectorAll( '#ramph-target-lang-list .ramph-wiz-lang-selected' )
            ).map( function( i ) { return i.dataset.value; } );
            // Rebuild pills
            var pillsHtml = ramphWizState.targetLangs.map( function( code ) {
                var el    = document.querySelector( '#ramph-target-lang-list [data-value="' + code + '"]' );
                var lbl   = el ? el.textContent.trim() : code;
                return '<span class="ramph-wiz-lang-pill">' + lbl + '</span>';
            } ).join( '' );
            document.getElementById( 'ramph-lang-pills' ).innerHTML = pillsHtml || '<span class="ramph-wiz-no-langs">None selected yet</span>';
        } );
    } );

    // DB step — Next Step button starts disabled
    var dbNext = document.getElementById( 'ramph-db-next-btn' );
    if ( dbNext ) dbNext.disabled = true;


} );
