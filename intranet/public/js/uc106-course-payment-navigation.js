'use strict';

// Extend the existing query modal without copying its student/fiscal handlers.
const uc106SecretaryEntry = new URL('../enllac-pagament-curs.php', document.currentScript.src);
function updateUc106SecretaryNavigation() {
    const modal = document.querySelector('#modalConsultaInformacio');
    if (!modal) return;
    const field = modal.querySelector('#id-insc');
    const raw = field ? String('value' in field ? field.value : field.textContent).trim() : '';
    let link = modal.querySelector('[data-uc106-secretary-navigation]');
    if (!/^[1-9][0-9]*$/.test(raw)) {
        if (link) link.remove();
        return;
    }
    const destination = new URL(uc106SecretaryEntry);
    destination.searchParams.set('idInsc', raw);
    if (!link) {
        link = document.createElement('a');
        link.setAttribute('data-uc106-secretary-navigation', '1');
        link.textContent = 'Obtenir un nou enllaç de pagament';
        link.rel = 'noreferrer';
        (modal.querySelector('#dades-pagament') || modal).appendChild(link);
    }
    link.href = destination.href;
}
updateUc106SecretaryNavigation();
document.addEventListener('shown.bs.modal', updateUc106SecretaryNavigation);
new MutationObserver(updateUc106SecretaryNavigation).observe(document.documentElement, {childList: true, subtree: true});
