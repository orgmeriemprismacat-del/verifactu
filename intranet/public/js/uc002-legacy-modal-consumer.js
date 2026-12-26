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

    async function querySif(id, output, button, isCurrent) {
        if (!isCurrent()) return false;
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
            // The enrollment may have changed while the SIF request was in flight.
            // Never paint an old invoice or success message into a reused modal.
            if (!isCurrent()) return false;
            render(output, payload);
            return true;
        } finally {
            button.disabled = false;
        }
    }

    // The original name/surname search is owned by Consulta alumne (#1130).
    // Mount only inside the existing modal; never create a competing search.
    function mount(modal = document.getElementById('modalConsultaInformacio')) {
        if (!modal || typeof modal.querySelector !== 'function') return;
        const parent = modal.querySelector('.modal-body');
        if (!parent) return;

        // Revalidate the ID on EVERY open. Original search reuses this modal
        // for many students. A cached button closure must never query an old ID.
        const enrollment = modal.querySelector('#id-insc');
        const id = enrollment ? positiveId(String(enrollment.textContent || '').trim()) : null;
        const oldPanel = parent.querySelector('#uc002-legacy-modal-panel');
        if (oldPanel && oldPanel.getAttribute('data-uc002-enrollment-id') === String(id || '')) return;
        if (oldPanel) oldPanel.remove();
        const section = node('section');
        section.id = 'uc002-legacy-modal-panel';
        section.setAttribute('data-uc002-enrollment-id', String(id || ''));
        section.setAttribute('aria-label', 'Consulta econòmica SIF de només lectura');
        section.appendChild(node('h3', 'Situació econòmica SIF · només lectura'));
        section.appendChild(node('p',
            'Aquesta consulta no desa pagaments, imports, fraccions ni observacions.'));
        const form = node('form');
        form.id = 'uc002-legacy-modal-search';
        form.appendChild(node('span', id === null
            ? 'Matrícula no identificada en aquesta fitxa.'
            : 'Matrícula ' + id));
        const button = node('button', 'Consultar SIF');
        button.type = 'submit';
        button.disabled = id === null;
        form.appendChild(button);
        const link = node('a', 'Obrir workspace de pagaments');
        link.href = paymentWorkspace;
        link.rel = 'nofollow';
        const status = node('div');
        status.id = 'uc002-legacy-modal-status';
        status.setAttribute('role', 'status');
        const output = node('div');
        output.setAttribute('aria-live', 'polite');
        section.appendChild(form);
        section.appendChild(link);
        section.appendChild(status);
        section.appendChild(output);
        parent.appendChild(section);
        // Optional text-only SAVE from #1167. Server still 503; never grant
        // legacy economic fields or SAVE_SEND through this read-only adapter.
        if (window.Uc002LegacyNoteEditor &&
            typeof window.Uc002LegacyNoteEditor.mount === 'function') {
            window.Uc002LegacyNoteEditor.mount(section, modal, id);
        }
        function isCurrent() {
            const current = modal.querySelector('#id-insc');
            const currentId = current ? positiveId(String(current.textContent || '').trim()) : null;
            return parent.querySelector('#uc002-legacy-modal-panel') === section && currentId === id;
        }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            if (!isCurrent()) return;
            output.replaceChildren();
            if (id === null) {
                status.textContent = 'Identificador de matrícula absent o invàlid. Obre el workspace.';
                return;
            }
            status.textContent = 'Llegint l’estat del SIF…';
            querySif(id, output, button, isCurrent).then(function (applied) {
                if (applied && isCurrent()) status.textContent = 'Consulta SIF completada sense cap mutació.';
            }).catch(function (error) {
                if (isCurrent()) status.textContent = error && error.message ? error.message : 'Consulta SIF no disponible.';
            });
        });
    }

    // The legacy modal is hydrated asynchronously by its existing search.
    // Bootstrap's shown event runs after that hydration, including reopen.
    document.addEventListener('shown.bs.modal', function (event) {
        if (event.target && event.target.id === 'modalConsultaInformacio') mount(event.target);
    });


    // The safe exact-document enrollment search already exists on this page
    // (UC116). This optional shortcut uses its selected ID, not a new lookup.
    // It deliberately does not reuse the legacy monetary form or its handlers.
    function bindExistingEnrollmentShortcut() {
        const button = document.getElementById('uc002-open-from-existing-search');
        if (!button || button.getAttribute('data-uc002-bound') === '1') return;
        button.setAttribute('data-uc002-bound', '1');
        button.addEventListener('click', function () {
            const input = document.getElementById('uc116-discount-direct-id');
            const notice = document.getElementById('uc002-existing-search-status');
            const id = input ? positiveId(String(input.value || '').trim()) : null;
            if (!id || id > 2147483647) {
                if (notice) notice.textContent = 'Selecciona primer una matrícula vàlida al cercador existent.';
                return;
            }
            if (notice) notice.textContent = '';
            let dialog = document.getElementById('uc002-consulta-readonly-dialog');
            if (!dialog) {
                dialog = node('dialog');
                dialog.id = 'uc002-consulta-readonly-dialog';
                dialog.setAttribute('aria-label', 'Consulta SIF de la matrícula');
                const selectedId = node('span', String(id));
                selectedId.id = 'id-insc';
                const body = node('div');
                body.className = 'modal-body';
                const close = node('button', 'Tancar consulta');
                close.type = 'button';
                close.addEventListener('click', function () { dialog.close(); });
                dialog.appendChild(selectedId);
                dialog.appendChild(body);
                dialog.appendChild(close);
                document.body.appendChild(dialog);
            }
            if (typeof dialog.showModal !== 'function') {
                if (notice) notice.textContent = 'No es pot obrir la consulta en aquest navegador. Obre el workspace.';
                return;
            }
            dialog.querySelector('#id-insc').textContent = String(id);
            mount(dialog);
            if (!dialog.open) dialog.showModal();
        });
    }

    // Capturing before jQuery delegates legacy save/save-send handlers.
    document.addEventListener('click', preventLegacyEconomicWrites, true);
    document.addEventListener('submit', preventLegacyFormSubmit, true);
    function initialize() {
        mount();
        bindExistingEnrollmentShortcut();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, {once: true});
    } else {
        initialize();
    }

    // Explicit V12 context: mount only in Pagament, not the removed legacy
    // modal and never attach the legacy note editor or a monetary writer.
    function mountContext(parent, rawId, isCurrent) {
        const id = positiveId(rawId);
        if (!parent || id === null || id > 2147483647 || typeof isCurrent !== 'function' || !isCurrent()) return;
        const section = node('section', undefined, 'v12-sif-context border rounded p-3 w-100 text-start');
        const button = node('button', 'Consultar situació econòmica SIF', 'btn btn-outline-primary btn-sm');
        button.type = 'button';
        const workspace = node('a', 'Obrir gestió de pagaments', 'btn btn-link btn-sm');
        workspace.href = paymentWorkspace;
        workspace.rel = 'nofollow';
        const status = node('p');
        status.setAttribute('role', 'status');
        const output = node('div');
        output.setAttribute('aria-live', 'polite');
        section.append(button, workspace, status, output);
        parent.appendChild(section);
        const current = () => section.isConnected && isCurrent();
        button.addEventListener('click', async () => {
            if (!current() || button.disabled) return;
            output.replaceChildren();
            status.textContent = 'Llegint l’estat del SIF…';
            try {
                if (await querySif(id, output, button, current) && current()) status.textContent = 'Consulta SIF completada.';
            } catch (error) {
                if (current()) status.textContent = error && error.message ? error.message : 'Consulta SIF no disponible.';
            }
        });
    }

    // Public read-only context mount and pure diagnostics; no mutation API.
    window.Uc002LegacyModalReadOnly = Object.freeze({
        positiveId: positiveId,
        validReadOnlyResult: validReadOnlyResult,
        mountContext: mountContext
    });
}(window, document));
