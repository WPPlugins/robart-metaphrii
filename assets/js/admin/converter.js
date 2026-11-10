(function() {
    var nonce    = ramphConverter.nonce;
    var ajaxUrl  = ramphConverter.ajaxUrl;
    var exportFormat  = 'csv';
    var exportPackage = 'raw';
    var importFile    = null;

    // ── Toggle button groups ──────────────────────────────────────────

    function initToggleGroup(containerId, onSelect) {
        var wrap = document.getElementById(containerId);
        if (!wrap) return;
        wrap.querySelectorAll('.ramph-conv-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                wrap.querySelectorAll('.ramph-conv-btn').forEach(function(b) {
                    b.classList.remove('ramph-conv-btn--active');
                });
                btn.classList.add('ramph-conv-btn--active');
                onSelect(btn.dataset.val);
            });
        });
    }

    initToggleGroup('ramph-export-format',  function(v) { exportFormat  = v; });
    initToggleGroup('ramph-export-package', function(v) { exportPackage = v; });

    // ── Export ────────────────────────────────────────────────────────

    document.getElementById('ramph-do-export').addEventListener('click', function() {
        var msg = document.getElementById('ramph-export-msg');
        msg.textContent = 'Preparing download…';
        msg.className   = 'ramph-converter-msg';

        // Use a hidden form POST — allows streaming a file download through AJAX
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = ajaxUrl;
        form.style.display = 'none';
        function addField(name, val) {
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = name; i.value = val;
            form.appendChild(i);
        }
        addField('action',  'ramph_export');
        addField('nonce',   nonce);
        addField('format',  exportFormat);
        addField('package', exportPackage);
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);

        setTimeout(function() { msg.textContent = ''; }, 3000);
    });

    // ── Tutorial toggle ───────────────────────────────────────────────

    document.getElementById('ramph-tutorial-btn').addEventListener('click', function() {
        var panel = document.getElementById('ramph-tutorial-panel');
        panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
    });

    // Text guide toggle
    document.getElementById('ramph-tutorial-text-btn').addEventListener('click', function() {
        var content = document.getElementById('ramph-tutorial-text-content');
        var isOpen  = content.style.display !== 'none';
        content.style.display = isOpen ? 'none' : 'block';
        this.classList.toggle('ramph-tutorial-option-btn--active', !isOpen);
    });

    // Video tutorial: opens on YouTube in a new tab. Nothing is embedded in the admin,
    // so the plugin itself never loads content from another server.
    var VIDEO_URL = 'https://www.youtube.com/watch?v=fBRBsdFr09I';
    document.getElementById('ramph-tutorial-video-btn').addEventListener('click', function() {
        window.open(VIDEO_URL, '_blank', 'noopener');
    });
    // Copy formula buttons
    document.querySelectorAll('.ramph-tutorial-copy-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var text = this.dataset.copy;
            navigator.clipboard.writeText(text).then(function() {
                var img = btn.querySelector('img');
                img.style.opacity = '0.4';
                setTimeout(function() { img.style.opacity = '1'; }, 800);
            });
        });
    });

    // ── Import — file selection ───────────────────────────────────────

    var fileInput   = document.getElementById('ramph-import-file');
    var dropZone    = document.getElementById('ramph-drop-zone');
    var fileInfo    = document.getElementById('ramph-import-file-info');
    var fileName    = document.getElementById('ramph-import-file-name');
    var fileRemove  = document.getElementById('ramph-import-file-remove');
    var importBtn   = document.getElementById('ramph-do-import');

    function setImportFile(file) {
        if (!file) return;
        var allowed = ['csv','po','pot','json','zip','gz'];
        var ext = file.name.split('.').pop().toLowerCase();
        if (allowed.indexOf(ext) < 0) {
            document.getElementById('ramph-import-msg').textContent = 'Unsupported file type: .' + ext;
            document.getElementById('ramph-import-msg').className = 'ramph-converter-msg ramph-converter-msg--error';
            return;
        }
        importFile = file;
        fileName.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        fileInfo.style.display = 'block';
        importBtn.disabled = false;
        document.getElementById('ramph-import-msg').textContent = '';
        document.getElementById('ramph-import-result').style.display = 'none';
    }

    fileInput.addEventListener('change', function() {
        setImportFile(this.files[0] || null);
    });

    fileRemove.addEventListener('click', function() {
        importFile = null;
        fileInput.value = '';
        fileInfo.style.display = 'none';
        importBtn.disabled = true;
    });

    // Drag and drop
    dropZone.addEventListener('dragover', function(e) {
        e.preventDefault();
        dropZone.classList.add('ramph-drop-zone--over');
    });
    dropZone.addEventListener('dragleave', function() {
        dropZone.classList.remove('ramph-drop-zone--over');
    });
    dropZone.addEventListener('drop', function(e) {
        e.preventDefault();
        dropZone.classList.remove('ramph-drop-zone--over');
        setImportFile(e.dataTransfer.files[0] || null);
    });

    // ── Import — submit ───────────────────────────────────────────────

    importBtn.addEventListener('click', function() {
        if (!importFile) return;
        var msg    = document.getElementById('ramph-import-msg');
        var result = document.getElementById('ramph-import-result');

        importBtn.disabled   = true;
        importBtn.textContent = 'Importing…';
        msg.textContent      = '';
        result.style.display = 'none';

        var fd = new FormData();
        fd.append('action',      'ramph_import');
        fd.append('nonce',       nonce);
        fd.append('import_file', importFile);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                importBtn.textContent = 'Import File';
                if (res.success) {
                    msg.textContent = '';
                    result.style.display = 'block';
                    result.innerHTML =
                        '<div class="ramph-import-result-box ramph-import-result-box--ok">' +
                        '<strong>Import complete</strong><br>' +
                        '<span>' + res.data.message + '</span>' +
                        '<br><br>' +
                        '<a href="' + ramphConverter.translationsUrl + '" class="ramph-btn ramph-btn-primary ramph-btn-sm">Review in Translations →</a>' +
                        '</div>';
                    // Reset file selection
                    importFile = null;
                    fileInput.value = '';
                    fileInfo.style.display = 'none';
                } else {
                    msg.textContent = res.data.message || 'Import failed.';
                    msg.className   = 'ramph-converter-msg ramph-converter-msg--error';
                    importBtn.disabled = false;
                }
            })
            .catch(function() {
                importBtn.textContent = 'Import File';
                importBtn.disabled    = false;
                msg.textContent = 'Connection error. Please try again.';
                msg.className   = 'ramph-converter-msg ramph-converter-msg--error';
            });
    });

})();
