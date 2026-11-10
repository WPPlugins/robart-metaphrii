(function() {
    var nonce   = ramphLanguages.nonce;
    var ajaxUrl = ramphLanguages.ajaxUrl;

    // ── Search filter ─────────────────────────────────────────────────────
    document.getElementById('ramph-lang-search').addEventListener('input', function() {
        var q = this.value.toLowerCase();
        document.querySelectorAll('#ramph-lang-available .ramph-lang-avail-row').forEach(function(row) {
            row.style.display = row.dataset.name.indexOf(q) !== -1 ? '' : 'none';
        });
    });

    // ── Add language ──────────────────────────────────────────────────────
    document.querySelectorAll('.ramph-lang-add-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var code = this.dataset.code;
            var row  = this.closest('.ramph-lang-avail-row');
            btn.disabled = true;
            btn.textContent = '…';

            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'ramph_add_language',
                    nonce:  nonce,
                    code:   code,
                })
            })
            .then(r => r.json())
            .then(function(res) {
                if (!res.success) {
                    btn.disabled = false;
                    btn.textContent = 'Add';
                    // Upgrade required — open overlay instead of alert
                    if (res.data && res.data.upgrade) {
                        var overlay = document.getElementById('ramph-upgrade-overlay');
                        if (overlay) {
                            overlay.style.display = 'flex';
                            document.body.style.overflow = 'hidden';
                            setTimeout(function() { overlay.classList.add('ramph-overlay-visible'); }, 10);
                        }
                    } else {
                        alert(res.data.message || 'Could not add language.');
                    }
                    return;
                }
                var d = res.data;
                // Mark as added in available list
                btn.replaceWith(document.createTextNode(''));
                row.classList.add('ramph-lang-avail-row--added');
                var addedSpan = document.createElement('span');
                addedSpan.className = 'ramph-lang-avail-added';
                addedSpan.textContent = 'Added';
                row.appendChild(addedSpan);

                // Append to active list
                appendLangRow(d);
                removeEmpty();
            })
            .catch(function() {
                btn.disabled = false;
                btn.textContent = 'Add';
            });
        });
    });

    // ── Move up / down ────────────────────────────────────────────────────
    document.getElementById('ramph-lang-list').addEventListener('click', function(e) {
        var btn = e.target.closest('.ramph-lang-move-btn');
        if (!btn) return;
        var li  = btn.closest('.ramph-lang-row');
        var list = document.getElementById('ramph-lang-list');

        if (btn.classList.contains('ramph-lang-move-up')) {
            var prev = li.previousElementSibling;
            // Skip the source language row
            while (prev && prev.classList.contains('ramph-lang-row--source')) {
                prev = prev.previousElementSibling;
            }
            if (prev && !prev.classList.contains('ramph-lang-row--source')) {
                list.insertBefore(li, prev);
            }
        } else if (btn.classList.contains('ramph-lang-move-down')) {
            var next = li.nextElementSibling;
            if (next) {
                list.insertBefore(next, li);
            }
        }
        saveOrder();
    });

    // ── Toggle active ─────────────────────────────────────────────────────
    document.getElementById('ramph-lang-list').addEventListener('change', function(e) {
        var cb = e.target.closest('.ramph-lang-active-cb');
        if (!cb) return;
        var id     = cb.dataset.id;
        var active = cb.checked ? 1 : 0;
        var row    = cb.closest('.ramph-lang-row');

        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'ramph_toggle_language',
                nonce:  nonce,
                id:     id,
                active: active,
            })
        })
        .then(r => r.json())
        .then(function(res) {
            if (!res.success) {
                cb.checked = !cb.checked; // revert
                alert(res.data.message || 'Could not toggle language.');
                return;
            }
            row.classList.toggle('ramph-lang-row--inactive', !active);
        });
    });

    // ── Remove ────────────────────────────────────────────────────────────
    document.getElementById('ramph-lang-list').addEventListener('click', function(e) {
        var btn = e.target.closest('.ramph-lang-remove-btn');
        if (!btn) return;
        var id  = btn.dataset.id;
        var row = btn.closest('.ramph-lang-row');

        if (!confirm('Remove this language? Existing translations will be kept in the database.')) return;

        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'ramph_remove_language',
                nonce:  nonce,
                id:     id,
            })
        })
        .then(r => r.json())
        .then(function(res) {
            if (!res.success) {
                alert(res.data.message || 'Could not remove language.');
                return;
            }
            // Re-enable in available list
            var code = row.querySelector('.ramph-lang-code').textContent.trim();
            var availRow = document.querySelector('#ramph-lang-available [data-code="' + code + '"]');
            if (availRow) {
                availRow.classList.remove('ramph-lang-avail-row--added');
                var added = availRow.querySelector('.ramph-lang-avail-added');
                if (added) added.remove();
                var addBtn = document.createElement('button');
                addBtn.type = 'button';
                addBtn.className = 'ramph-btn ramph-btn-sm ramph-btn-primary ramph-lang-add-btn';
                addBtn.dataset.code = code;
                addBtn.textContent = 'Add';
                availRow.appendChild(addBtn);
                addBtn.addEventListener('click', addBtnHandler);
            }
            row.remove();
            checkEmpty();
        });
    });

    // ── Save order helper ─────────────────────────────────────────────────
    function saveOrder() {
        var ids = [];
        document.querySelectorAll('#ramph-lang-list .ramph-lang-row:not(.ramph-lang-row--source)').forEach(function(li) {
            ids.push(li.dataset.id);
        });
        var params = new URLSearchParams({ action: 'ramph_reorder_languages', nonce: nonce });
        ids.forEach(function(id) { params.append('ordered_ids[]', id); });
        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params,
        });
    }

    // ── Append a new row to the list ──────────────────────────────────────
    function appendLangRow(d) {
        var list  = document.getElementById('ramph-lang-list');
        var li    = document.createElement('li');
        li.className  = 'ramph-lang-row';
        li.dataset.id = d.id;
        li.innerHTML  =
            '<span class="ramph-lang-handle" title="Drag to reorder" aria-hidden="true">&#9776;</span>' +
            '<span class="ramph-lang-flag">' + escHtml(d.flag) + '</span>' +
            '<span class="ramph-lang-name">' + escHtml(d.name) + '<span class="ramph-lang-native">' + escHtml(d.native_name) + '</span></span>' +
            '<span class="ramph-lang-code">' + escHtml(d.code) + '</span>' +
            '<label class="ramph-flip-switch ramph-lang-toggle">' +
                '<input type="checkbox" class="ramph-lang-active-cb" data-id="' + d.id + '" checked value="1">' +
                '<span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>' +
            '</label>' +
            '<span class="ramph-lang-actions">' +
                '<button type="button" class="ramph-lang-move-btn ramph-lang-move-up" data-id="' + d.id + '" title="Move up">▲</button>' +
                '<button type="button" class="ramph-lang-move-btn ramph-lang-move-down" data-id="' + d.id + '" title="Move down">▼</button>' +
                '<button type="button" class="ramph-lang-remove-btn" data-id="' + d.id + '" title="Remove language">&#10005;</button>' +
            '</span>';
        list.appendChild(li);
    }

    function removeEmpty() {
        var empty = document.getElementById('ramph-lang-empty');
        if (empty) empty.remove();
    }

    function checkEmpty() {
        var list = document.getElementById('ramph-lang-list');
        var targets = list.querySelectorAll('.ramph-lang-row:not(.ramph-lang-row--source)');
        if (targets.length === 0 && !document.getElementById('ramph-lang-empty')) {
            var li = document.createElement('li');
            li.id = 'ramph-lang-empty';
            li.className = 'ramph-lang-empty';
            li.textContent = 'No target languages added yet. Use the panel on the right to add one.';
            list.appendChild(li);
        }
    }

    function escHtml(str) {
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function addBtnHandler() {
        // Handled via event delegation above — placeholder for dynamically added buttons
    }

})();
