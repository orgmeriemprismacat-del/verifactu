'use strict';

// UC-107: issue an authenticated V2 confirmation for the ORIGINAL enrollment.
// This script never calls an enrollment writer or a payment-intent endpoint.
const uc107Endpoint = new URL('../ajax/cursos/obtenirUrlConfirmacio.php', document.currentScript.src);

document.addEventListener('click', async function (event) {
    const button = event.target.closest && event.target.closest('[data-uc107-confirmation]');
    if (!button) return;
    event.preventDefault();
    if (button.dataset.recoveryBusy === '1') return;

    const raw = button.getAttribute('data-id-insc');
    const status = document.getElementById('course-payment-message');
    const refusal = 'No es pot recuperar aquest comprovant. Consulta secretaria.';
    if (!/^[1-9][0-9]*$/.test(raw || '')) {
        if (status) status.textContent = refusal;
        return;
    }

    button.dataset.recoveryBusy = '1';
    button.disabled = true;
    if (status) status.textContent = 'Obrint la confirmació…';
    try {
        const endpoint = new URL(uc107Endpoint);
        endpoint.searchParams.set('idInsc', raw);
        const response = await fetch(endpoint, {
            method: 'GET', credentials: 'same-origin', cache: 'no-store',
            headers: {Accept: 'application/json'},
        });
        if (!response.ok) throw new Error('UC107_RECOVERY_DENIED');
        const result = await response.json();
        if (result.ok !== true || typeof result.url !== 'string') {
            throw new Error('UC107_RECOVERY_DENIED');
        }
        const target = new URL(result.url);
        const expectedOrigin = document.body.dataset.payOrigin;
        if (!expectedOrigin || target.origin !== expectedOrigin
            || target.protocol !== 'https:' || target.username || target.password
            || target.search || !['/confirmacio/', '/tallers/confirmacio/'].includes(target.pathname)
            || !/^#uc107v2\.[A-Za-z0-9_-]{39,240}$/.test(target.hash)) {
            throw new Error('UC107_RECOVERY_DENIED');
        }
        // The capability is carried exclusively in the fragment, never the HTTP path/query.
        window.location.assign(target.href);
    } catch (error) {
        if (status) status.textContent = refusal;
    } finally {
        delete button.dataset.recoveryBusy;
        button.disabled = false;
    }
}, true);
