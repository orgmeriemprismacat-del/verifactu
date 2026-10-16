'use strict';

const coursePaymentEndpoint = new URL('../ajax/cursos/obtenirUrlPagament.php', document.currentScript.src);

// Also binds the original pay-IDPAG-TYPE buttons when installed on Meus cursos.
document.addEventListener('click', async function (event) {
    const button = event.target.closest && event.target.closest('.payInsc');
    if (!button) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (button.dataset.paymentBusy === '1') return;
    const raw = button.dataset.idpag || (button.id || '').split('-')[1];
    const message = document.getElementById('course-payment-message');
    const fail = () => {
        const text = 'No es pot obrir aquest pagament. Torna als teus cursos o contacta amb secretaria.';
        if (message) message.textContent = text;
        else window.alert(text);
    };
    if (!/^[1-9][0-9]*$/.test(raw || '')) { fail(); return; }
    button.dataset.paymentBusy = '1';
    button.disabled = true;
    if (message) message.textContent = 'Obrint el pagament…';
    try {
        const endpoint = new URL(coursePaymentEndpoint);
        endpoint.searchParams.set('idPag', raw);
        const response = await fetch(endpoint, {
            credentials: 'same-origin', cache: 'no-store',
            headers: {Accept: 'application/json'},
            // IDPAG is the sole browser selector, the server verifies ownership.
        });
        if (!response.ok) throw new Error('ACCESS_UNAVAILABLE');
        const result = await response.json();
        const target = new URL(result.url);
        if (result.ok !== true || target.origin !== document.body.dataset.payOrigin
            || target.username || target.password || target.search || target.pathname !== '/pagament/'
            || !/^#v1\.[1-9][0-9]*\.[1-9][0-9]*\.[1-9][0-9]*\.[A-Za-z0-9_-]{43}$/.test(target.hash)) {
            throw new Error('ACCESS_UNAVAILABLE');
        }
        window.location.assign(target.href);
    } catch (error) { fail(); }
    finally { delete button.dataset.paymentBusy; button.disabled = false; }
}, true);
