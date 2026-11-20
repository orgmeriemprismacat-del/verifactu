/* DEV-only UC-042/avisos review: no mail, fiscal mutation or payment link issuance. */
(function () {
    'use strict';
    var panel = document.getElementById('intra-pending-notice');
    if (!panel) return;
    var form = document.getElementById('intra-pending-notice-form');
    var statusBox = document.getElementById('intra-pending-notice-result');
    var linkBox = document.getElementById('intra-pending-notice-link');
    var csrf = panel.getAttribute('data-csrf') || '';
    function reset() {
        statusBox.textContent = '';
        linkBox.hidden = true;
        linkBox.replaceChildren();
    }
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        reset();
        if (!form.reportValidity()) return;
        var id = form.elements.id_insc.value.trim();
        if (!/^[1-9][0-9]{0,9}$/.test(id) || Number(id) > 2147483647) {
            statusBox.textContent = 'Introdueix un ID de matrícula vàlid.';
            return;
        }
        var button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        statusBox.textContent = 'Consultant el SIF…';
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
            if (!data || data.ok !== true) throw new Error('Resposta econòmica no verificada.');
            var amount = typeof data.amount_due === 'string' ? data.amount_due : '';
            if (data.status === 'PENDING' && data.payment_instructions_allowed === true && amount) {
                statusBox.textContent = 'Pendent confirmat de la matrícula ' + id + ': '
                    + amount + ' €. Aquesta comprovació no envia cap missatge.';
                if (typeof data.staff_payment_link_page === 'string'
                    && /^\/enllac-pagament-curs\.php\?idInsc=[1-9][0-9]*$/.test(data.staff_payment_link_page)) {
                    var a = document.createElement('a');
                    a.href = data.staff_payment_link_page;
                    a.textContent = 'Obtenir l’enllaç de pagament autoritzat a Secretaria';
                    a.rel = 'nofollow noreferrer';
                    linkBox.appendChild(a);
                    var msg = document.createElement('p');
                    msg.className = 'small text-muted';
                    msg.textContent = 'Cal verificar el pagador i l’enllaç abans d’afegir el text de pagament al correu habitual.';
                    linkBox.appendChild(msg);
                    linkBox.hidden = false;
                }
            } else if (data.status === 'COVERED') {
                statusBox.textContent = 'No consta import pendent en les factures exclusives d’aquesta matrícula. No adjuntis instruccions de pagament.';
            } else {
                statusBox.textContent = 'No es pot determinar un pendent amb certesa. Revisa la matrícula al SIF abans d’enviar cap instrucció de pagament.';
            }
        }).catch(function (error) {
            reset();
            statusBox.textContent = error.message || 'El SIF no està disponible.';
        }).finally(function () { button.disabled = false; });
    });
}());
