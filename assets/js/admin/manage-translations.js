(function(){
    var ajaxUrl = ramphTransData.ajaxUrl;

    // Every translation action returns fresh tab counts; refresh the badges from them.
    function ramphUpdateTabCounts(counts) {
        Object.keys(counts).forEach(function(key){
            var badge = document.querySelector('[data-ramph-tab="' + key + '"] .ramph-trans-tab-count');
            if (!badge) return;
            badge.textContent = counts[key];
            badge.hidden = !(counts[key] > 0);
        });
    }
    function ramphReadJson(r) {
        return r.json().then(function(res){
            if (res && res.success && res.data && res.data.tab_counts) ramphUpdateTabCounts(res.data.tab_counts);
            return res;
        });
    }
    var nonce   = ramphTransData.nonce;

    // ── Auto-save on blur ──────────────────────────────────────────
    function ramphSaveTranslation( textarea, status ) {
        var row      = textarea.closest('.ramph-trans-row');
        var langBlock = textarea.closest('.ramph-trans-lang-block');
        var stringId = textarea.dataset.stringId;
        var langId   = textarea.dataset.langId;
        var text     = textarea.value;
        var indicator = row.querySelector('.ramph-trans-save-indicator');
        var statusIcon = langBlock ? langBlock.querySelector('.ramph-trans-status-icon') : null;

        if ( indicator ) { indicator.textContent = '…'; indicator.className = 'ramph-trans-save-indicator'; }

        var fd = new FormData();
        fd.append('action',    'ramph_save_translation');
        fd.append('nonce',     nonce);
        fd.append('string_id', stringId);
        fd.append('lang_id',   langId);
        fd.append('text',      text);
        fd.append('status',    status || 'complete');

        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        })
        .then(ramphReadJson)
        .then(function(res){
            if (res.success) {
                // Update status icon
                if (statusIcon) {
                    var iconMap = {
                        untranslated: 'status_untranslated_orange.svg',
                        draft:        'status_draft_blue.svg',
                        needs_review: 'status_needs_review_orange.svg',
                        complete:     'status_complete.svg'
                    };
                    var newIcon = iconMap[res.data.status] || iconMap.untranslated;
                    statusIcon.src   = ramphTransData.iconBase + newIcon;
                    statusIcon.alt   = res.data.status;
                    statusIcon.title = res.data.status.replace('_',' ').replace(/^\w/,function(c){return c.toUpperCase();});
                }
                if (indicator) {
                    indicator.textContent = '✓';
                    indicator.className = 'ramph-trans-save-indicator ramph-trans-save-indicator--ok';
                    setTimeout(function(){ indicator.textContent = ''; }, 2000);
                }
                if (res.data.workflow_status) {
                    ramphUpdateWorkflowIcon( row, res.data.workflow_status );
                    // Remove from untranslated tab once fully drafted
                    var currentTab = ramphTransData.tab;
                    if ( currentTab === 'untranslated' && res.data.workflow_status === 'draft' ) {
                        setTimeout(function(){ row.style.opacity = '0'; setTimeout(function(){ row.remove(); }, 300); }, 800);
                    }
                }
            } else {
                if (indicator) { indicator.textContent = '!'; indicator.className = 'ramph-trans-save-indicator ramph-trans-save-indicator--err'; }
            }
        })
        .catch(function(){
            if (indicator) { indicator.textContent = '!'; indicator.className = 'ramph-trans-save-indicator ramph-trans-save-indicator--err'; }
        });
    }

    document.querySelectorAll('.ramph-trans-textarea').forEach(function(ta){
        // Hidden textareas back richviews — don't bind blur, richview handles save
        if ( ta.classList.contains('ramph-trans-textarea--hidden') ) return;
        ta.addEventListener('blur', function(){ ramphSaveTranslation(ta, 'complete'); });
    });

    // ── Richview (contenteditable) blur-save ───────────────────────
    document.querySelectorAll('.ramph-trans-richview').forEach(function(rv){
        var block    = rv.closest('.ramph-trans-lang-block');
        var textarea = block ? block.querySelector('.ramph-trans-textarea') : null;
        if ( !textarea ) return;

        function rvCheckEmpty() {
            var text = rv.innerText || rv.textContent || '';
            rv.classList.toggle('ramph-trans-richview--empty', text.trim() === '');
        }
        setTimeout(rvCheckEmpty, 0);
        rv.addEventListener('input', rvCheckEmpty);

        // On blur — sync to hidden textarea and save
        rv.addEventListener('blur', function(){
            textarea.value = rv.innerHTML;
            ramphSaveTranslation( textarea, 'complete' );
        });

        // Paste handler — prefer HTML from clipboard, fall back to plain text
        // Clears existing content first to avoid browser nesting pasted blocks
        rv.addEventListener('paste', function(e){
            e.preventDefault();
            var cd  = e.clipboardData || window.clipboardData;
            var html = cd.getData('text/html');
            var plain = cd.getData('text/plain');

            if ( html ) {
                // Strip Word/browser wrapper junk, keep inner body content only
                var tmp = document.createElement('div');
                tmp.innerHTML = html;
                // Extract just the body content if a full HTML doc was pasted
                var body = tmp.querySelector('body');
                var clean = body ? body.innerHTML : tmp.innerHTML;
                rv.innerHTML = clean;
            } else {
                // Plain text — convert newlines to <br> to preserve line breaks
                rv.innerHTML = plain
                    .replace(/&/g,'&amp;')
                    .replace(/</g,'&lt;')
                    .replace(/>/g,'&gt;')
                    .replace(/\n/g,'<br>');
            }
            rvCheckEmpty();
            // Place cursor at end
            var range = document.createRange();
            var sel   = window.getSelection();
            range.selectNodeContents(rv);
            range.collapse(false);
            sel.removeAllRanges();
            sel.addRange(range);
        });
    });

    // ── Complete tab: click to edit ────────────────────────────────
    window.ramphEditRow = function(el) {
        var textarea = el.nextElementSibling;
        if (!textarea) return;
        el.style.display = 'none';
        textarea.classList.remove('ramph-trans-textarea--hidden');
        textarea.focus();
        textarea.addEventListener('blur', function(){
            el.textContent = textarea.value || el.textContent;
            el.style.display = '';
            textarea.classList.add('ramph-trans-textarea--hidden');
            ramphSaveTranslation(textarea, 'complete');
        }, { once: true });
    };

    // ── Copy source ────────────────────────────────────────────────
    function ramphCopyText( text, btn ) {
        var img = btn.querySelector('img');
        var origSrc = img ? img.src : '';
        function onSuccess() {
            btn.classList.add('ramph-trans-copy-btn--ok');
            if (img) img.src = ramphTransData.iconBase + 'tick_blue.svg';
            setTimeout(function(){
                btn.classList.remove('ramph-trans-copy-btn--ok');
                if (img) img.src = origSrc;
            }, 1500);
        }
        if ( navigator.clipboard && navigator.clipboard.writeText ) {
            navigator.clipboard.writeText(text).then(onSuccess).catch(function(){ ramphFallbackCopy(text, btn, onSuccess); });
        } else {
            ramphFallbackCopy(text, btn, onSuccess);
        }
    }

    function ramphFallbackCopy( text, btn, onSuccess ) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try { document.execCommand('copy'); onSuccess(); } catch(e) {}
        document.body.removeChild(ta);
    }

    document.querySelectorAll('.ramph-trans-copy-btn').forEach(function(btn){
        btn.addEventListener('click', function(){ ramphCopyText(btn.dataset.copy, btn); });
    });

    // ── Auto-expand textareas ──────────────────────────────────────
    function ramphAutoResize( ta ) {
        ta.style.height = 'auto';
        ta.style.height = ta.scrollHeight + 'px';
    }
    document.querySelectorAll('.ramph-trans-textarea').forEach(function(ta){
        ramphAutoResize(ta);
        ta.addEventListener('input', function(){ ramphAutoResize(ta); });
    });

    // ── CodeMirror toggle ──────────────────────────────────────────
    document.querySelectorAll('.ramph-trans-code-toggle').forEach(function(btn){
        btn.addEventListener('click', function(){
            var block    = btn.closest('.ramph-trans-lang-block');
            var textarea = block.querySelector('.ramph-trans-textarea');
            var richview = block.querySelector('.ramph-trans-richview');
            if ( !textarea ) return;

            if ( textarea.dataset.cmActive ) {
                // Tear down CM — sync value back to richview and show it
                var cmInstance = textarea._cmInstance;
                if ( cmInstance ) {
                    var html = cmInstance.getValue();
                    textarea.value = html;
                    cmInstance.toTextArea();
                    textarea.classList.add('ramph-trans-textarea--hidden');
                }
                if ( richview ) {
                    richview.innerHTML = textarea.value;
                    richview.style.display = '';
                    var rvText = richview.innerText || richview.textContent || '';
                    richview.classList.toggle('ramph-trans-richview--empty', rvText.trim() === '');
                }
                delete textarea.dataset.cmActive;
                delete textarea._cmInstance;
                btn.classList.remove('ramph-trans-code-toggle--active');
            } else {
                // Switching to CM — sync richview -> textarea, hide richview
                if ( richview ) {
                    textarea.value = richview.innerHTML;
                    richview.style.display = 'none';
                }
                textarea.classList.remove('ramph-trans-textarea--hidden');
                // Initialise CodeMirror
                if ( typeof wp === 'undefined' || ! wp.CodeMirror ) return;
                textarea.style.height = 'auto';
                var cm = wp.CodeMirror.fromTextArea( textarea, {
                    mode:         'htmlmixed',
                    lineNumbers:  true,
                    lineWrapping: true,
                    indentUnit:   2,
                    tabSize:      2,
                    theme:        'default',
                });
                cm.setSize( '100%', null );
                cm.on('change', function(){ cm.save(); });
                cm.on('blur',   function(){
                    cm.save();
                    ramphSaveTranslation( textarea, 'draft' );
                });
                textarea._cmInstance  = cm;
                textarea.dataset.cmActive = '1';
                btn.classList.add('ramph-trans-code-toggle--active');
            }
        });
    });

    // ── Live search ────────────────────────────────────────────────
    var searchInput = document.querySelector('.ramph-trans-search-input');
    if ( searchInput ) {
        var searchTimer;
        searchInput.addEventListener('input', function(){
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function(){
                searchInput.closest('form').submit();
            }, 400);
        });
    }

    // ── Workflow status icon update ────────────────────────────────
    var workflowIconMap = {
        'untranslated': ramphTransData.iconBase + 'status_untranslated_orange.svg',
        'partial':      ramphTransData.iconBase + 'status_partial_translated_orange.svg',
        'draft':        ramphTransData.iconBase + 'status_draft_blue.svg',
        'needs_review': ramphTransData.iconBase + 'status_needs_review_orange.svg',
        'complete':     ramphTransData.iconBase + 'status_complete.svg',
    };
    function ramphUpdateWorkflowIcon( row, workflowStatus ) {
        var icon = row.querySelector('.ramph-trans-workflow-icon');
        if ( icon && workflowIconMap[workflowStatus] ) {
            icon.src   = workflowIconMap[workflowStatus];
            icon.alt   = workflowStatus;
            icon.title = workflowStatus.replace(/_/g,' ').replace(/\b\w/g, function(c){ return c.toUpperCase(); });
        }
    }

    // ── Flag for review ────────────────────────────────────────────
    document.querySelectorAll('.ramph-trans-btn-flag').forEach(function(btn){
        btn.addEventListener('click', function(){
            var row      = btn.closest('.ramph-trans-row');
            var stringId = btn.dataset.stringId;
            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'ramph_flag_string', nonce: nonce, string_id: stringId })
            })
            .then(ramphReadJson)
            .then(function(res){
                if (res.success) {
                    ramphUpdateWorkflowIcon( row, 'needs_review' );
                    setTimeout(function(){ row.style.opacity = '0'; setTimeout(function(){ row.remove(); }, 300); }, 500);
                }
            });
        });
    });

    // ── Approve ────────────────────────────────────────────────────
    document.querySelectorAll('.ramph-trans-btn-approve').forEach(function(btn){
        btn.addEventListener('click', function(){
            var row      = btn.closest('.ramph-trans-row');
            var stringId = btn.dataset.stringId;
            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'ramph_approve_string', nonce: nonce, string_id: stringId })
            })
            .then(ramphReadJson)
            .then(function(res){
                if (res.success) {
                    ramphUpdateWorkflowIcon( row, 'complete' );
                    setTimeout(function(){ row.style.opacity = '0'; setTimeout(function(){ row.remove(); }, 300); }, 500);
                }
            });
        });
    });

    // ── Bulk approve ───────────────────────────────────────────────
    var checkAll    = document.getElementById('ramph-check-all') || document.getElementById('ramph-check-all-th');
    var bulkBtn     = document.getElementById('ramph-bulk-approve-btn');
    var bulkCount   = document.getElementById('ramph-bulk-count');

    function ramphUpdateBulkBar() {
        var checked = document.querySelectorAll('.ramph-trans-row-check:checked');
        // Validity check — exclude rows with any empty textarea
        var valid = Array.from(checked).filter(function(cb){
            var row = cb.closest('.ramph-trans-row');
            var empty = Array.from( row.querySelectorAll('.ramph-trans-textarea') ).some(function(ta){
                return ta.value.trim() === '';
            });
            return !empty;
        });
        var hasIncomplete = valid.length < checked.length;
        if ( bulkBtn ) {
            bulkBtn.disabled = valid.length === 0;
        }
        if ( bulkCount ) {
            if ( checked.length === 0 ) {
                bulkCount.textContent = '';
            } else if ( hasIncomplete ) {
                bulkCount.textContent = valid.length + ' of ' + checked.length + ' selected are complete';
                bulkCount.style.color = '#e67e22';
            } else {
                bulkCount.textContent = valid.length + ' selected';
                bulkCount.style.color = '';
            }
        }
        // Store valid IDs on the button for use on click
        if ( bulkBtn ) bulkBtn.dataset.validIds = JSON.stringify( valid.map(function(cb){ return cb.value; }) );
    }

    document.querySelectorAll('.ramph-trans-row-check').forEach(function(cb){
        cb.addEventListener('change', ramphUpdateBulkBar);
    });

    if ( checkAll ) {
        checkAll.addEventListener('change', function(){
            document.querySelectorAll('.ramph-trans-row-check').forEach(function(cb){ cb.checked = checkAll.checked; });
            // sync both checkboxes
            var other = checkAll.id === 'ramph-check-all' ? document.getElementById('ramph-check-all-th') : document.getElementById('ramph-check-all');
            if (other) other.checked = checkAll.checked;
            ramphUpdateBulkBar();
        });
    }

    if ( bulkBtn ) {
        bulkBtn.addEventListener('click', function(){
            var ids = JSON.parse( bulkBtn.dataset.validIds || '[]' );
            if ( !ids.length ) return;
            var params = new URLSearchParams({ action: 'ramph_bulk_approve', nonce: nonce });
            ids.forEach(function(id){ params.append('string_ids[]', id); });
            fetch(ajaxUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: params })
            .then(ramphReadJson)
            .then(function(res){
                if (res.success) {
                    document.querySelectorAll('.ramph-trans-row-check:checked').forEach(function(cb){
                        var row = cb.closest('.ramph-trans-row');
                        row.style.opacity = '0';
                        setTimeout(function(){ row.remove(); }, 300);
                    });
                    if (bulkCount) bulkCount.textContent = res.data.approved + ' approved';
                    if (bulkBtn)  bulkBtn.disabled = true;
                }
            });
        });
    }

    // ── AI popover tooltip ─────────────────────────────────────────
    var aiPopover = document.createElement('div');
    aiPopover.id = 'ramph-ai-popover';
    aiPopover.className = 'ramph-ai-popover';
    aiPopover.style.display = 'none';
    document.body.appendChild(aiPopover);

    function showAiPopover(btn, msg, isError) {
        var rect = btn.getBoundingClientRect();
        aiPopover.textContent = msg;
        aiPopover.className   = 'ramph-ai-popover' + (isError ? ' ramph-ai-popover--error' : ' ramph-ai-popover--ok');
        aiPopover.style.display = 'block';
        aiPopover.style.top  = (window.scrollY + rect.top - aiPopover.offsetHeight - 8) + 'px';
        aiPopover.style.left = (window.scrollX + rect.left + rect.width / 2 - aiPopover.offsetWidth / 2) + 'px';
        clearTimeout(aiPopover._timer);
        aiPopover._timer = setTimeout(function(){ aiPopover.style.display = 'none'; }, 4000);
    }

    // ── AI translate ───────────────────────────────────────────────
    document.querySelectorAll('.ramph-trans-btn-ai').forEach(function(btn){
        btn.addEventListener('click', function(){
            var row      = btn.closest('.ramph-trans-row');
            var stringId = btn.dataset.stringId;
            var langIds  = (btn.dataset.langIds || '').split(',').filter(Boolean);

            if (!langIds.length) return;

            btn.disabled = true;
            showAiPopover(btn, 'Translating…', false);

            // Translate each language sequentially
            var completed = 0;
            var errors    = [];

            function doNext(i) {
                if (i >= langIds.length) {
                    btn.disabled = false;
                    if (errors.length) {
                        // Deduplicate repeated error messages
                        var unique = errors.filter(function(v, i, a){ return a.indexOf(v) === i; });
                        showAiPopover(btn, '⚠ ' + unique.join(' · '), true);
                    } else {
                        showAiPopover(btn, '✓ Translated ' + completed + ' language' + (completed !== 1 ? 's' : ''), false);
                    }
                    return;
                }
                var langId = langIds[i];
                fetch(ajaxUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ action: 'ramph_ai_translate_string', nonce: nonce, string_id: stringId, lang_id: langId })
                })
                .then(ramphReadJson)
                .then(function(res) {
                    if (res.success) {
                        var ta = row.querySelector('textarea[data-string-id="' + stringId + '"][data-lang-id="' + langId + '"]');
                        if (ta) {
                            ta.value = res.data.translation;
                            ta.dispatchEvent(new Event('input', { bubbles: true }));
                            ramphSaveTranslation(ta, 'complete');
                        }
                        completed++;
                    } else {
                        errors.push(res.data.message || 'Error');
                    }
                    doNext(i + 1);
                })
                .catch(function(){ errors.push('Connection error'); doNext(i + 1); });
            }
            doNext(0);
        });
    });

    // ── Delete ─────────────────────────────────────────────────────
    document.querySelectorAll('.ramph-trans-btn-delete').forEach(function(btn){
        btn.addEventListener('click', function(){
            var row      = btn.closest('.ramph-trans-row');
            var stringId = btn.dataset.stringId;
            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'ramph_delete_string', nonce: nonce, string_id: stringId })
            })
            .then(ramphReadJson)
            .then(function(res){
                if (res.success) {
                    row.classList.add('ramph-trans-row--deleted');
                    btn.outerHTML = '<button type="button" class="ramph-trans-icon-btn ramph-trans-btn-recover" data-string-id="' + stringId + '" title="Recover string">'
                        + '<img src="' + ramphTransData.iconBase + 'recover_blue.svg' + '" alt="Recover" style="width:24px;height:24px;"></button>';
                    var newBtn = row.querySelector('.ramph-trans-btn-recover');
                    if (newBtn) newBtn.addEventListener('click', ramphRecoverHandler);
                }
            });
        });
    });

    // ── Recover ────────────────────────────────────────────────────
    function ramphRecoverHandler() {
        var btn      = this;
        var row      = btn.closest('.ramph-trans-row');
        var stringId = btn.dataset.stringId;
        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'ramph_recover_string', nonce: nonce, string_id: stringId })
        })
        .then(ramphReadJson)
        .then(function(res){
            if (res.success) {
                row.classList.remove('ramph-trans-row--deleted');
                btn.outerHTML = '<button type="button" class="ramph-trans-icon-btn ramph-trans-btn-delete" data-string-id="' + stringId + '" title="Delete string">'
                    + '<img src="' + ramphTransData.iconBase + 'delete_blue.svg' + '" alt="Delete" style="width:24px;height:24px;"></button>';
                var newBtn = row.querySelector('.ramph-trans-btn-delete');
                if (newBtn) newBtn.addEventListener('click', ramphDeleteHandler);
            }
        });
    }

    function ramphDeleteHandler() {
        var btn      = this;
        var row      = btn.closest('.ramph-trans-row');
        var stringId = btn.dataset.stringId;
        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'ramph_delete_string', nonce: nonce, string_id: stringId })
        })
        .then(ramphReadJson)
        .then(function(res){
            if (res.success) {
                row.classList.add('ramph-trans-row--deleted');
                btn.outerHTML = '<button type="button" class="ramph-trans-icon-btn ramph-trans-btn-recover" data-string-id="' + stringId + '" title="Recover string">'
                    + '<img src="' + ramphTransData.iconBase + 'recover_blue.svg' + '" alt="Recover" style="width:24px;height:24px;"></button>';
                var newBtn = row.querySelector('.ramph-trans-btn-recover');
                if (newBtn) newBtn.addEventListener('click', ramphRecoverHandler);
            }
        });
    }

    document.querySelectorAll('.ramph-trans-btn-recover').forEach(function(btn){
        btn.addEventListener('click', ramphRecoverHandler.bind(btn));
    });

    // Filter dropdowns: each option's value is the filtered page's address.
    document.querySelectorAll('select[data-ramph-nav]').forEach(function(sel){
        sel.addEventListener('change', function(){ if (sel.value) window.location = sel.value; });
    });

})();
