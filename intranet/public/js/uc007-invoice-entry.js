(function () {
    'use strict';

    // This adapter only navigates to the existing UC007 reader. It never calls
    // the legacy invoice generator, payment writers or notification endpoints.
    var route = '/intranet-dev/alumnes/factura/#/enrollment/';
    var section;
    var maximum;

    function identifier(raw) {
        if (typeof raw !== 'string' || !/^[0-9]+$/.test(raw.trim())) return null;
        var value = raw.trim().replace(/^0+/, '');
        if (!value || !maximum || value.length > maximum.length
            || (value.length === maximum.length && value > maximum)) return null;
        return value;
    }

    function status(message) {
        var output = document.getElementById('uc007-invoice-entry-status');
        if (output) output.textContent = message;
    }

    function navigate(raw) {
        var id = identifier(raw);
        if (!id) {
            status('Introdueix un identificador de matrícula vàlid.');
            return;
        }
        status('Obrint la consulta de factures…');
        window.location.assign(route + id);
    }

    function modalIdentifier(modal) {
        if (!modal || typeof modal.querySelector !== 'function') return null;
        var field = modal.querySelector('#id-insc');
        return field ? identifier(typeof field.value === 'string' && field.value !== ''
            ? field.value : field.textContent) : null;
    }

    function refreshModal() {
        var modal = document.getElementById('modalConsultaInformacio');
        var body = modal && modal.querySelector('.modal-body');
        if (!body) return;
        var link = body.querySelector('#uc007-modal-invoice-entry');
        var id = modalIdentifier(modal);
        if (!id) {
            if (link) link.remove();
            return;
        }
        if (!link) {
            link = document.createElement('a');
            link.id = 'uc007-modal-invoice-entry';
            link.className = 'btn btn-outline-primary mt-2';
            link.rel = 'nofollow';
            link.textContent = 'Consultar factures d’aquesta matrícula';
            body.appendChild(link);
        }
        link.setAttribute('data-uc007-enrollment', id);
        link.href = route + id;
    }

    function initialize() {
        section = document.getElementById('uc007-invoice-entry');
        if (!section) return;
        var configuredMaximum = section.getAttribute('data-uc007-max-id');
        if (typeof configuredMaximum !== 'string' || !/^[1-9][0-9]*$/.test(configuredMaximum)) return;
        maximum = configuredMaximum;
        var form = document.getElementById('uc007-invoice-entry-form');
        var field = document.getElementById('uc007-invoice-entry-id');
        if (form && field) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                navigate(field.value);
            });
        }
        document.addEventListener('click', function (event) {
            var target = event.target;
            var control = target && typeof target.closest === 'function'
                ? target.closest('[data-uc007-enrollment]') : null;
            if (!control) return;
            event.preventDefault();
            event.stopPropagation();
            // Re-read a reused modal at click time. A retained element must
            // never navigate to the prior enrollment after the modal changes.
            var modal = control.closest('#modalConsultaInformacio');
            navigate(modal ? modalIdentifier(modal) : control.getAttribute('data-uc007-enrollment'));
        }, true);
        document.addEventListener('shown.bs.modal', function (event) {
            if (event.target && event.target.id === 'modalConsultaInformacio') refreshModal();
        });
        if (typeof window.jQuery === 'function') {
            window.jQuery(document).on('shown.bs.modal.uc007InvoiceEntry',
                '#modalConsultaInformacio', refreshModal);
        }
        refreshModal();
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
}());
