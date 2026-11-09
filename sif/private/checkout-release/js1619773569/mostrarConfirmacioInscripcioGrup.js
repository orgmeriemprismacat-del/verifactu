(function () {
    'use strict';
    const status = document.getElementById('group-confirmation-status');
    const details = document.getElementById('group-academic');
    const unavailable = function () {
        details.hidden = true;
        status.textContent = 'No s’ha pogut consultar la confirmació. Conserva l’enllaç original i consulta Secretaria abans de repetir la inscripció.';
    };
    const view = new URLSearchParams(window.location.search).get('view');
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
            || typeof academic.course !== 'string' || academic.course.length < 1 || academic.course.length > 100
            || typeof academic.year !== 'string' || !/^[0-9]{4}$/.test(academic.year)
            || typeof academic.edition !== 'string' || academic.edition.length < 1 || academic.edition.length > 50
            || !Number.isSafeInteger(academic.participants) || academic.participants < 1) {
            throw new Error('unavailable');
        }
        document.getElementById('group-course').textContent = academic.course;
        document.getElementById('group-year').textContent = academic.year;
        document.getElementById('group-edition').textContent = academic.edition;
        document.getElementById('group-participants').textContent = String(academic.participants);
        details.hidden = false;
        status.textContent = 'La inscripció acadèmica del grup ha quedat registrada.';
    }).catch(unavailable);
})();
