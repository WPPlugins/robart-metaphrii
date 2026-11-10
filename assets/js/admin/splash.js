function ramphShowWizardPanel() {
    document.getElementById('ramph-splash-main').classList.add('ramph-hidden');
    document.getElementById('ramph-splash-actions-intro').classList.add('ramph-hidden');
    document.getElementById('ramph-splash-wizard').classList.remove('ramph-hidden');
    document.getElementById('ramph-splash-actions-wizard').classList.remove('ramph-hidden');
}

(function() {
    var startBtn = document.getElementById('ramph-splash-start');
    if (startBtn) startBtn.addEventListener('click', ramphShowWizardPanel);
})();
