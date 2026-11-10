(function() {
    document.querySelectorAll('.ramph-review-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            var action = this.dataset.action;
            var nonce  = this.dataset.nonce;

            // The review link still opens; it is marked as done as well.
            fetch(ajaxurl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'ramph_review_dismiss',
                    nonce:  nonce,
                    review_action: action,
                }),
            }).then(function() {
                document.getElementById('ramph-review-notice').remove();
            });

            if ( this.tagName !== 'A' ) e.preventDefault();
        });
    });
})();
