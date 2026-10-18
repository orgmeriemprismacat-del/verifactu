(function (window, document) {
    'use strict';

    // UC-002 legacy student consultation: independent SIF reader. Never call
    // guardarDadesPagament, guardarEnviarDadesPagament, or registerPayment.
    // The server endpoint is still 503 until authorized E2E cutover.
    const endpoint = '/ajax/alumnes/uc002ModalConsulta.php';
    const paymentWorkspace = '/alumnes/pagaments/';
    const maxInvoices = 50;

    function positiveId(value) {
        const text = String(value === undefined || value === null ? '' : value);
        return /^[1-9][0-9]{0,14}$/.test(text) &&
            Number.isSafeInteger(Number(text)) && Number(text) > 0
            ? Number(text) : null;
    }

    function validReadOnlyResult(reply, id) {
        if (!reply || reply.ok !== true ||
            (reply.resolution !== 'NO_SIF_INVOICE' && reply.resolution !== 'READ_ONLY_SIF') ||
            reply.id_insc !== id || reply.mutation_allowed !== false ||
            reply.legacy_save_allowed !== false || reply.legacy_send_allowed !== false ||
            reply.invoice_issuance_allowed !== false || reply.has_more !== false ||
            !Array.isArray(reply.invoices) || reply.invoices.length > maxInvoices ||
            reply.count !== reply.invoices.length ||
            (reply.resolution === 'NO_SIF_INVOICE' && reply.count !== 0) ||
            (reply.resolution === 'READ_ONLY_SIF' && reply.count === 0)) {
            return false;
        }
        const seen = new Set();
        return reply.invoices.every(function (invoice) {
            if (!invoice || typeof invoice.uuid_factura !== 'string' ||
                !/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i.test(invoice.uuid_factura) ||
                seen.has(invoice.uuid_factura.toLowerCase()) ||
                typeof invoice.read_integrity !== 'boolean' ||
                typeof invoice.requires_review !== 'boolean' ||
                invoice.requires_review === invoice.read_integrity ||
                (invoice.read_integrity === false && invoice.financial !== null) ||
                (invoice.read_integrity === true && (!invoice.financial ||
                  invoice.financial.scope !== 'INVOICE_NOT_ENROLLMENT'))) return false;
            seen.add(invoice.uuid_factura.toLowerCase());
            return true;
        });
    }

    function node(name, text, className) {
        const element = document.createElement(name);
        if (text !== undefined) element.textContent = String(text);
        if (className) element.className = className;
        return element;
    }

    function render(target, reply) {
        target.replaceChildren();
        if (reply.invoices.length === 0) {
            target.appendChild(node('p',
                'No hi ha factures SIF acreditades per aquesta matrícula. Això NO autoritza emetre’n una de nova.'));
            return;
        }
        const heading = node('p',
            'Situació SIF: ' + reply.count + ' factura(es). Imports de factura, NO necessàriament de la matrícula.');
        target.appendChild(heading);
        const list = node('ul');
        reply.invoices.forEach(function (invoice) {
            const item = node('li');
            item.appendChild(node('strong', invoice.num_visible || invoice.uuid_factura));
            item.appendChild(node('span',
                ' · ' + (invoice.estat_factura || 'Sense estat fiscal') +
                ' · ' + (invoice.flow_variant || 'Font no classificada')));
            if (invoice.read_integrity === true) {
                const f = invoice.financial;
                item.appendChild(node('p',
                    'Factura total: ' + f.total + ' €; cobrat: ' + f.paid +
                    ' €; pendent: ' + f.outstanding + ' €.' +
                    ' Aquest saldo és del document, no de cada alumne.'));
            } else {
                item.appendChild(node('p',
                    'Lectura econòmica incompleta o situació fiscal especial. Cal revisió abans de registrar diners.',
                    'text-warning'));
            }
            list.appendChild(item);
        });
        target.appendChild(list);
    }

    function showStatus(message) {
        const area = document.getElementById('uc002-legacy-modal-status');
        if (area) area.textContent = message;
    }

    function preventLegacyEconomicWrites(event) {
        const target = event.target;
        const blocked = target && typeof target.closest === 'function'
            ? target.closest([
                '#modalConsultaInformacio #dades-pagament .editar-apartat',
                '#modalConsultaInformacio #dades-pagament .save-result',
                '#modalConsultaInformacio #dades-pagament .send-result',
                '#modalConsultaInformacio #dades-pagament #recordatoriPagament-insc'
            ].join(','))
            : null;
        if (!blocked) return;
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        showStatus('L’edició i l’enviament econòmics antics estan retirats. Consulta el SIF; no es poden desar imports per GET.');
    }

    // Pressing Enter can submit a legacy payment form without clicking
    // save/send. Keep the old economic form disabled for every input method.
    function preventLegacyFormSubmit(event) {
        const form = event.target;
        if (!form || typeof form.closest !== 'function' ||
            !form.closest('#modalConsultaInformacio #dades-pagament')) return;
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        showStatus('El formulari econòmic llegat està retirat. Consulta el SIF; no es poden guardar pagaments per GET.');
    }

    async function querySif(id, output, button) {
        const meta = document.querySelector('meta[name="csrf-token-uc002-legacy-modal"]');
        const csrf = meta && meta.getAttribute('content');
        if (typeof csrf !== 'string' || !/^[a-f0-9]{64}$/.test(csrf)) {
            throw new Error('Manca el CSRF del lector econòmic.');
        }
        button.disabled = true;
        try {
            const response = await window.fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json; charset=utf-8',
                    'X-CSRF-Token': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({id_insc: id})
            });
            if (!response.ok) {
                throw new Error(response.status === 503
                    ? 'Consulta SIF temporalment no disponible (cutover pendent).'
                    : 'La consulta SIF no ha estat autoritzada o està incompleta.');
            }
            const payload = await response.json();
            if (!validReadOnlyResult(payload, id)) {
                throw new Error('La resposta del SIF no acredita una consulta de només lectura.');
            }
            render(output, payload);
        } finally {
            button.disabled = false;
        }
    }

    function mount() {
        if (document.getElementById('uc002-legacy-modal-panel')) return;
        const parent = document.querySelector('.mainpanel') || document.body;
        const section = node('section');
        section.id = 'uc002-legacy-modal-panel';
        section.setAttribute('aria-label', 'Consulta econòmica SIF');
        const title = node('h2', 'Consulta de pagaments SIF');
        const desc = node('p',
            'La consulta econòmica substitueix la lectura antiga del modal. ' +
            'No modifica PAGAMENT, A_PAGAR, DATA PAG, FRACCIO, factures o notificacions.');
        const form = node('form');
        form.id = 'uc002-legacy-modal-search';
        const label = node('label', 'ID de matrícula');
        const input = node('input');
        input.name = 'id_insc';
        input.type = 'number';
        input.min = '1';
        input.step = '1';
        input.required = true;
        input.autocomplete = 'off';
        label.appendChild(input);
        const button = node('button', 'Consultar SIF');
        button.type = 'submit';
        const link = node('a', 'Workspace de pagaments (canal separat)');
        link.href = paymentWorkspace;
        const output = node('div');
        output.setAttribute('aria-live', 'polite');
        const status = node('div');
        status.id = 'uc002-legacy-modal-status';
        status.setAttribute('role', 'status');
        form.appendChild(label);
        form.appendChild(button);
        section.appendChild(title);
        section.appendChild(desc);
        section.appendChild(form);
        section.appendChild(link);
        section.appendChild(status);
        section.appendChild(output);
        parent.appendChild(section);
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const id = positiveId(input.value);
            output.replaceChildren();
            if (id === null) {
                showStatus('Indica un identificador de matrícula positiu i exacte.');
                return;
            }
            showStatus('Llegint l’estat del SIF…');
            querySif(id, output, button).then(function () {
                showStatus('Consulta SIF completada sense cap mutació.');
            }).catch(function (error) {
                showStatus(error && error.message ? error.message : 'Consulta SIF no disponible.');
            });
        });
    }

    // Capturing before jQuery delegates legacy save/save-send handlers.
    document.addEventListener('click', preventLegacyEconomicWrites, true);
    document.addEventListener('submit', preventLegacyFormSubmit, true);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mount, {once: true});
    } else {
        mount();
    }

    // Harmless, pure diagnostics for offline regressions; no mutation API.
    window.Uc002LegacyModalReadOnly = Object.freeze({
        positiveId: positiveId,
        validReadOnlyResult: validReadOnlyResult
    });
}(window, document));
