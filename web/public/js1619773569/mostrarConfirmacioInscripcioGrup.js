(function () {
    'use strict';
    const status = document.getElementById('group-confirmation-status');
    const details = document.getElementById('group-academic');
    if (!status || !details) return;

    const unavailable = function () {
        details.hidden = true;
        status.textContent = 'No s’ha pogut consultar la confirmació. Conserva l’enllaç original i consulta Secretaria abans de repetir la inscripció.';
        status.setAttribute('data-state', 'error');
    };

    // V2 bearer remains in the original gc2 path, accessed only by the
    // endpoint-scoped HttpOnly cookie. Historic ?view remains readable.
    const fromPage = document.body && document.body.getAttribute
        ? document.body.getAttribute('data-group-confirmation-view') : null;
    const fromUrl = new URLSearchParams(window.location.search).getAll('view');
    const view = fromPage || (fromUrl.length === 1 ? fromUrl[0] : null);
    if (typeof view !== 'string' || !/^[a-f0-9]{16}$/.test(view)) {
        unavailable();
        return;
    }

    fetch('/ajax/mostrar_confirmacio_inscripcio_grup.php?view=' + view, {
        method: 'GET', credentials: 'same-origin', cache: 'no-store', referrerPolicy: 'no-referrer'
    }).then(function (response) {
        if (!response.ok) throw new Error('unavailable');
        return response.json();
    }).then(function (result) {
        const academic = result && result.academic;
        if (result.status !== 'confirmed' || !academic
            || typeof academic.course !== 'string' || academic.course.length < 1 || academic.course.length > 250
            || typeof academic.year !== 'string' || !/^[0-9]{4}$/.test(academic.year)
            || typeof academic.edition !== 'string' || academic.edition.length < 1 || academic.edition.length > 50
            || !Number.isSafeInteger(academic.participants) || academic.participants < 1) {
            throw new Error('unavailable');
        }

        // The proof is issued only by the server for the newly committed
        // enrollment session, never merely for possession of the URL.
        const proof = result && result.fresh_authorization;
        if (typeof proof === 'string' && /^[a-f0-9]{64}$/.test(proof)) {
            const form = document.getElementById('group-payment-form');
            if (form) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'fresh_authorization';
                input.value = proof;
                form.appendChild(input);
            }
        }

        // The same brief receipt as PACK, without showing academic/person data.
        // Authorization remains in the server's signed-journal and OTP checks.
        details.hidden = false;
        status.textContent = 'La teva sol·licitud ha estat enviada correctament.';
        status.setAttribute('data-state', 'success');
    }).catch(unavailable);
})();
