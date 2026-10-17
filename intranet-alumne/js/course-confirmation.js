'use strict';

// UC107: a confirmation is separate from payment and from new enrollment.
// Only our own buttons are handled; no legacy .payInsc handler is intercepted.
const uc107ConfirmEndpoint = new URL('../ajax/cursos/obtenirUrlConfirmacio.php', document.currentScript.src);
const uc107RecoveryPage = new URL('../../pagaments-cursos.php', uc107ConfirmEndpoint);

// The canonical meus-cursos.php loads this module when the feature is staged.
// The legacy AJAX may replace the mainpanel, so restore only this small link.
function addUc107RecoveryNavigation() {
    const container = document.querySelector('#content-page') || document.querySelector('.mainpanel');
    if (!container || container.querySelector('[data-uc107-recovery-navigation]')) return;
    const nav = document.createElement('nav');
    nav.setAttribute('data-uc107-recovery-navigation', '1');
    nav.setAttribute('aria-label', 'Recuperació de comprovants');
    const link = document.createElement('a');
    link.href = uc107RecoveryPage.href;
    link.textContent = 'Recuperar comprovant de matrícula';
    nav.appendChild(link);
    container.prepend(nav);
}
addUc107RecoveryNavigation();
new MutationObserver(addUc107RecoveryNavigation).observe(document.documentElement, {
    childList: true, subtree: true,
});

document.addEventListener('click', async event => {
    const button = event.target.closest && event.target.closest('[data-uc107-confirmation]');
    if (!button) return;
    event.preventDefault();
    if (button.dataset.recoveryBusy === '1') return;
    const raw = button.getAttribute('data-id-insc');
    const csrf = document.body.dataset.uc107Sesskey;
    const status = document.getElementById('course-payment-message');
    const refusal = 'No es pot recuperar aquest comprovant. Consulta secretaria.';
    if (!/^[1-9][0-9]*$/.test(raw || '') || !csrf) {
        if (status) status.textContent = refusal;
        return;
    }
    button.dataset.recoveryBusy = '1';
    button.disabled = true;
    if (status) status.textContent = 'Obrint la confirmació…';
    try {
        const payOrigin = document.body.dataset.payOrigin;
        if (!/^https:\/\/pay(?:-dev|-pre|-test)?\.prisma\.cat$/.test(payOrigin || '')) {
            throw new Error('UC107_RECOVERY_REFUSED');
        }
        const response = await fetch(uc107ConfirmEndpoint, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: {'Accept':'application/json',
                'Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({idInsc:raw, sesskey:csrf}),
        });
        if (!response.ok) throw new Error('UC107_RECOVERY_REFUSED');
        const result = await response.json();
        if (result.ok !== true || typeof result.url !== 'string') {
            throw new Error('UC107_RECOVERY_REFUSED');
        }
        const target = new URL(result.url);
        if (target.origin !== payOrigin || target.protocol !== 'https:'
            || target.username || target.password || target.search
            || !['/confirmacio/','/tallers/confirmacio/'].includes(target.pathname)
            || !/^#uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(target.hash)) {
            throw new Error('UC107_RECOVERY_REFUSED');
        }
        // The bearer is in the fragment only: it never reaches PAY's HTTP path/query.
        window.location.assign(target.href);
    } catch (error) {
        if (status) status.textContent = refusal;
    } finally {
        delete button.dataset.recoveryBusy;
        button.disabled = false;
    }
}, true);
