(function() {
    var overlay  = document.getElementById('ramph-upgrade-overlay');
    var closeBtn = document.getElementById('ramph-overlay-close');
    if (!overlay || !closeBtn) return;

    function openOverlay() {
        overlay.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        setTimeout(function() { overlay.classList.add('ramph-overlay-visible'); }, 10);
    }

    function closeOverlay() {
        overlay.classList.remove('ramph-overlay-visible');
        document.body.style.overflow = '';
        setTimeout(function() { overlay.style.display = 'none'; }, 200);
    }

    document.addEventListener('click', function(e) {
        var trigger = e.target.closest('.ramph-upgrade-trigger');
        if (trigger) {
            e.preventDefault();
            openOverlay();
        }
    });

    // ── Seat selector + price lookup ──────────────────────────────────────────
    var prices = {
        '1': { proYr: '€29', proLife: '€79',  premYr: '€59',  premLife: '€149' },
        '5': { proYr: '€59', proLife: '€149', premYr: '€99',  premLife: '€249' },
        'u': { proYr: '€99', proLife: '€229', premYr: '€169', premLife: '€399' },
    };

    function updatePrices(seat) {
        var p = prices[seat];
        if (!p) return;

        var proYrEl    = document.getElementById('ramph-price-pro-yr');
        var proLifeEl  = document.getElementById('ramph-price-pro-life');
        var premYrEl   = document.getElementById('ramph-price-prem-yr');
        var premLifeEl = document.getElementById('ramph-price-prem-life');

        if (proYrEl)    proYrEl.innerHTML    = p.proYr  + '<span class="ramph-overlay-price-period">/yr</span>';
        if (proLifeEl)  proLifeEl.textContent = 'or ' + p.proLife + ' lifetime';
        if (premYrEl)   premYrEl.innerHTML    = p.premYr + '<span class="ramph-overlay-price-period">/yr</span>';
        if (premLifeEl) premLifeEl.textContent = 'or ' + p.premLife + ' lifetime';
    }

    document.querySelectorAll('.ramph-seat-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.ramph-seat-btn').forEach(function(b) {
                b.classList.remove('ramph-seat-btn--active');
            });
            this.classList.add('ramph-seat-btn--active');
            updatePrices(this.dataset.seat);
        });
    });

    closeBtn.addEventListener('click', closeOverlay);

    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) closeOverlay();
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && overlay.style.display !== 'none') closeOverlay();
    });
    // Licence key entry (Pro package only): pro/assets/js/licence.js.
})();
