function ramphSetSwStyle(el) {
    document.querySelectorAll('.ramph-sw-type-option').forEach(function(o){
        o.classList.remove('ramph-sw-type-option--active');
    });
    el.classList.add('ramph-sw-type-option--active');
    document.getElementById('ramph-set-sw-style').value = el.dataset.value;
}

function ramphCopyDebug() {
    var text  = document.getElementById('ramph-debug-block').innerText;
    var label = document.getElementById('ramph-debug-copy-label');
    navigator.clipboard.writeText(text).then(function() {
        label.textContent = '✓ Copied!';
        setTimeout(function() { label.textContent = 'Copy to Clipboard'; }, 2000);
    });
}

// Switcher style picker: every option shown is one this site has.
(function(){
    document.querySelectorAll('.ramph-sw-type-grid .ramph-sw-type-option[data-value]').forEach(function(o){
        o.addEventListener('click', function() { ramphSetSwStyle(this); });
    });
})();

// AI usage reset link.
(function(){
    var reset = document.querySelector('.ramph-reset-ai-usage');
    if (!reset) return;
    reset.addEventListener('click', function(e) {
        if (!confirm('Reset all AI usage counters?')) e.preventDefault();
    });
})();

// Debug copy button.
(function(){
    var copyBtn = document.getElementById('ramph-debug-copy');
    if (copyBtn) copyBtn.addEventListener('click', ramphCopyDebug);
})();
