(function () {
    'use strict';
    const status = document.getElementById('group-confirmation-status');
    const details = document.getElementById('group-academic');
    const unavailable = function () {
        details.hidden = true;
        status.textContent = 'No s’ha pogut consultar la confirmació. Conserva l’enllaç original i consulta Secretaria abans de repetir la inscripció.';
        status.setAttribute?.('data-state', 'error');
    };
    // New gc2 confirmations keep the signed bearer in the address PATH.
    // The page supplies only a harmless per-AJAX cookie selector. Historical
    // ?view links remain readable in their original browser session.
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
        document.getElementById('group-course').textContent = academic.course;
        document.getElementById('group-year').textContent = academic.year;
        document.getElementById('group-edition').textContent = academic.edition;
        document.getElementById('group-participants').textContent = String(academic.participants);
        if (typeof academic.dates === 'string' && academic.dates.length > 0 && academic.dates.length < 100) {
            document.getElementById('group-dates').textContent = academic.dates;
            document.getElementById('group-dates').hidden = false;
            document.getElementById('group-dates-label').hidden = false;
        }
        if (typeof academic.contact_masked === 'string' && academic.contact_masked.includes('@')
            && academic.contact_masked.length < 260) {
            document.getElementById('group-contact').textContent = academic.contact_masked;
            document.getElementById('group-contact').hidden = false;
            document.getElementById('group-contact-label').hidden = false;
        }
        details.hidden = false;
        status.textContent = 'La inscripció acadèmica del grup ha quedat registrada.';
        status.setAttribute?.('data-state', 'success');
    }).catch(unavailable);
})();
