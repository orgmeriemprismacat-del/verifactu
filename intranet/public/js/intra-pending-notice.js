/* DEV-only ordinary notice review. WEB is the communication source; no email or payment writes. */
(function () {
    'use strict';
    var panel = document.getElementById('intra-pending-notice');
    if (!panel) return;
    var form = document.getElementById('intra-pending-notice-form');
    var statusBox = document.getElementById('intra-pending-notice-result');
    var linkBox = document.getElementById('intra-pending-notice-link');
    var csrf = panel.getAttribute('data-csrf') || '';

    function clear() {
        statusBox.textContent = '';
        linkBox.hidden = true;
        linkBox.replaceChildren();
    }

    var sequence = 0;
    var button = form.querySelector('button[type="submit"]');
    function resetResult() { ++sequence; clear(); button.disabled = false; }
    form.addEventListener('reset', resetResult);
    form.addEventListener('input', resetResult);
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        clear();
        if (!form.reportValidity()) return;
        var id = form.elements.id_insc.value.trim();
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647) {
            statusBox.textContent = 'Introdueix un ID de matrícula vàlid.';
            return;
        }
        var current = ++sequence;
        button.disabled = true;
        statusBox.textContent = 'Consultant les dades de la matrícula al WEB…';
        fetch('/ajax/avisos-cursos-pendents.php', {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf
            },
            body: JSON.stringify({id_insc: Number(id)})
        }).then(function (r) {
            if (!r.ok) throw new Error('Consulta no disponible (' + r.status + ').');
            return r.json();
        }).then(function (data) {
            if (current !== sequence) return;
            if (!data || data.id_insc !== Number(id) || data.ok !== true || data.source !== 'WEB_INSCRIPCIONS') {
                throw new Error('Resposta de la matrícula no verificada.');
            }
            var amount = typeof data.amount_due === 'string' ? data.amount_due : '';
            if (data.status === 'PENDING' && data.payment_instructions_allowed === true && amount) {
                var prefix = data.payment_state === 'PARTIAL'
                    ? 'Pagament parcial registrat. ' : 'Sense pagament registrat. ';
                statusBox.textContent = prefix + 'Import restant segons WEB per a la matrícula '
                    + id + ': ' + amount + ' €. Aquesta consulta no envia avisos.';
                if (typeof data.staff_payment_link_page === 'string'
                    && /^\/enllac-pagament-curs\.php\?idInsc=[1-9][0-9]*$/.test(data.staff_payment_link_page)) {
                    var a = document.createElement('a');
                    a.href = data.staff_payment_link_page;
                    a.textContent = 'Obtenir l’enllaç temporal de Secretaria (30 minuts, no per enviar per correu)';
                    a.rel = 'nofollow noreferrer';
                    linkBox.appendChild(a);
                } else {
                    var warning = document.createElement('p');
                    warning.textContent = 'No consta un enllaç temporal disponible. Per als correus cal un accés durador i verificat, no un token de 30 minuts.';
                    linkBox.appendChild(warning);
                }
                var msg = document.createElement('p');
                msg.className = 'small text-muted';
                msg.textContent = 'Aquesta dada del WEB serveix per al recordatori habitual. Per a una reclamació formal o un cas especial, verifica el SIF.';
                linkBox.appendChild(msg);
                linkBox.hidden = false;
            } else if (data.status === 'COVERED') {
                statusBox.textContent = data.payment_state === 'NO_PAYMENT_REQUIRED'
                    ? 'La matrícula no té import a pagar. No afegeixis instruccions de pagament.'
                    : 'El WEB registra el pagament complet de la matrícula. No afegeixis instruccions de pagament.';
            } else {
                statusBox.textContent = 'Dades econòmiques especials o incoherents. Cal revisió abans d’afegir instruccions de pagament.';
            }
        }).catch(function (error) {
            if (current !== sequence) return;
            clear();
            statusBox.textContent = error.message || 'La consulta WEB no està disponible.';
        }).finally(function () { if (current === sequence) button.disabled = false; });
    });
}());
