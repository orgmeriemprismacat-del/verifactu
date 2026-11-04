/* UC-006 staged view. All allocation amounts come from locked SIF rows. */
(function () {
    'use strict';

    const page = document.getElementById('shared-receipt-page');
    if (!page) return;

    const findForm = document.getElementById('shared-find-form');
    const registerForm = document.getElementById('shared-register-form');
    const options = document.getElementById('shared-invoice-options');
    const confirmPanel = document.getElementById('shared-confirm');
    const confirmSummary = document.getElementById('shared-confirm-summary');
    const submitButton = document.getElementById('shared-submit');
    const editButton = document.getElementById('shared-edit');
    const hint = document.getElementById('shared-invoice-hint');
    const status = document.getElementById('shared-status');
    const uuidPattern = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;

    let preview = null;
    let draft = null;
    let busy = false;
    let posted = false;

    function say(message, error) {
        status.textContent = message;
        status.className = error ? 'error' : 'notice';
    }

    function cents(value) {
        const raw = String(value || '').trim().replace(',', '.');
        if (!/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/.test(raw)) {
            throw new Error('Indica un import exacte amb un màxim de dos decimals.');
        }
        const parts = raw.split('.');
        return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
    }

    function money(value) {
        return String(Math.floor(value / 100)) + '.' +
            String(value % 100).padStart(2, '0');
    }

    function field(name) {
        return registerForm.elements.namedItem(name);
    }

    async function api(path, payload) {
        const response = await fetch(path, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'error',
            headers: {
                'Content-Type': 'application/json; charset=utf-8',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': page.dataset.csrf
            },
            body: JSON.stringify(payload)
        });
        const result = await response.json();
        if (!response.ok || !result || result.ok !== true) {
            throw new Error((result && result.error) || 'El SIF no ha confirmat l’operació.');
        }
        return result;
    }

    function create(tag, text) {
        const el = document.createElement(tag);
        if (text !== undefined) el.textContent = String(text);
        return el;
    }

    function renderPreview(data) {
        if (!Array.isArray(data.invoices) || !data.invoices.length
            || !Array.isArray(data.pending_enrollment_lines)
            || !data.pending_enrollment_lines.length
            || !['PACK', 'GRUP'].includes(data.source_type)
            || !uuidPattern.test(data.uuid_operation)
            || !Number.isInteger(data.idpag) || data.idpag <= 0) {
            throw new Error('El SIF ha retornat un abast incomplet; no es pot cobrar.');
        }
        // Treat an incomplete, duplicate or unsorted server projection as
        // unavailable; it must never become a basis for operator allocation.
        const invoiceIds = new Set(data.invoices.map(function (invoice) {
            return invoice.uuid_factura;
        }));
        if (data.invoices.some(function (invoice) {
            return !Number.isInteger(invoice.first_pending_id_insc)
                || invoice.first_pending_id_insc <= 0;
        })) {
            throw new Error('La previsualització no identifica les inscripcions pendents.');
        }
        if (invoiceIds.size !== data.invoices.length
            || data.pending_enrollment_lines.some(function (line) {
                return !invoiceIds.has(line.uuid_factura)
                    || !Number.isInteger(line.id_insc) || line.id_insc <= 0
                    || !Number.isInteger(line.invoice_line_id) || line.invoice_line_id <= 0;
            })) {
            throw new Error('La consulta de cobertura del SIF és inconsistent.');
        }
        preview = data;
        draft = null;
        posted = false;
        confirmPanel.hidden = true;
        registerForm.hidden = false;
        document.getElementById('shared-operation-summary').textContent =
            data.source_type + ' · Operació ' + data.uuid_operation +
            ' · Referència interna de pagament ' + data.idpag;
        options.replaceChildren();
        data.invoices.forEach(function (invoice) {
            if (!uuidPattern.test(invoice.uuid_factura)) return;
            const line = create('label');
            line.className = 'invoice-choice';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = 'selected_invoice';
            input.value = invoice.uuid_factura;
            line.append(input, create('span',
                (invoice.num_visible || invoice.uuid_factura) +
                ' · 1a inscripció pendent ' + invoice.first_pending_id_insc +
                ' · pendent orientatiu ' + invoice.outstanding + ' €'
            ));
            options.append(line);
        });
        document.getElementById('shared-review').disabled = data.posting_enabled !== true;
        hint.textContent = data.posting_enabled === true
            ? 'Selecciona factures del mateix rebut; cada factura seleccionada ha de rebre import positiu.'
            : 'Mode de consulta: el registre de cobraments compartits continua desactivat a DEV/TEST.';
        say(data.message || 'Consulta completada. No s’ha registrat cap moviment.', false);
    }

    // All lines are ordered by enrollment ID by the server. An invoice
    // with interleaved enrollments must not jump ahead of another invoice.
    function calculateSuggestedInvoices(amountCents, allowedInvoices) {
        if (!preview) throw new Error('Cal una consulta SIF abans de repartir.');
        const lines = preview.pending_enrollment_lines;
        let remaining = amountCents;
        const byInvoice = new Map();
        const byEnrollmentLine = [];
        lines.forEach(function (line) {
            if (remaining <= 0 || !allowedInvoices.has(line.uuid_factura)) return;
            const pending = cents(line.outstanding);
            const allocation = Math.min(pending, remaining);
            if (allocation <= 0) return;
            byInvoice.set(line.uuid_factura, (byInvoice.get(line.uuid_factura) || 0) + allocation);
            byEnrollmentLine.push({
                id_insc: line.id_insc,
                invoice_line_id: line.invoice_line_id,
                uuid_factura: line.uuid_factura,
                cents: allocation
            });
            remaining -= allocation;
        });
        return { byInvoice: byInvoice, byEnrollmentLine: byEnrollmentLine, remaining: remaining };
    }

    function suggestInvoices() {
        if (!preview) return;
        const amount = cents(field('amount').value);
        if (amount <= 0) throw new Error('L’import rebut ha de ser positiu.');
        const inputs = Array.from(options.querySelectorAll('input[name=selected_invoice]'));
        const allowed = new Set(preview.invoices.map(function (invoice) {
            return invoice.uuid_factura;
        }));
        const suggestion = calculateSuggestedInvoices(amount, allowed);
        inputs.forEach(function (input) {
            input.checked = suggestion.byInvoice.has(input.value);
        });
        if (suggestion.remaining !== 0 || suggestion.byInvoice.size === 0) {
            hint.textContent = 'L’import supera els pendents verificats per inscripció. Cal revisar el rebut.';
            return;
        }
        hint.textContent = 'Proposta orientativa per ordre d’inscripció: ' +
            Array.from(suggestion.byInvoice, function (part) {
                const invoice = preview.invoices.find(function (row) {
                    return row.uuid_factura === part[0];
                });
                return (invoice.num_visible || part[0]) + ': ' + money(part[1]) + ' €';
            }).join(' · ') +
            '. El SIF sempre recalcula i valida els imports sota bloqueig.';
    }

    function validatedDraft() {
        if (!preview) throw new Error('Consulta abans les factures SIF.');
        if (preview.posting_enabled !== true) {
            throw new Error('El SIF encara no ha activat el registre de cobraments compartits.');
        }
        const selected = Array.from(options.querySelectorAll('input[name=selected_invoice]:checked'),
            function (input) { return input.value; });
        if (!selected.length || new Set(selected).size !== selected.length) {
            throw new Error('Cal seleccionar una o més factures originals no duplicades.');
        }
        if (selected.some(function (uuid) {
            return !preview.invoices.some(function (inv) { return inv.uuid_factura === uuid; });
        })) {
            throw new Error('La selecció ha canviat respecte a les factures consultades.');
        }

        const total = cents(field('amount').value);
        if (total <= 0) throw new Error('L’import rebut ha de ser positiu.');
        // A selection must match the earliest pending enrollments across
        // the *whole* operation, not merely the earliest among selected
        // invoices. Otherwise the operator could skip an earlier invoice.
        const all = new Set(preview.invoices.map(function (item) {
            return item.uuid_factura;
        }));
        const ordered = calculateSuggestedInvoices(total, all);
        if (ordered.remaining !== 0) {
            throw new Error('El rebut supera el pendent original de les inscripcions de l’operació.');
        }
        const selectedSet = new Set(selected);
        if (selectedSet.size !== ordered.byInvoice.size
            || Array.from(ordered.byInvoice.keys()).some(function (uuid) {
                return !selectedSet.has(uuid);
            })) {
            throw new Error(
                'Selecciona exactament les factures amb inscripcions pendents que corresponen al rebut en ordre d’inscripció.'
            );
        }
        const reference = field('external_receipt_id').value.trim();
        const receiptType = field('external_receipt_type').value;
        if (!['BANK_REFERENCE', 'PROVIDER_REF'].includes(receiptType)
            || !reference || reference.length > (receiptType === 'PROVIDER_REF' ? 80 : 120)) {
            throw new Error('Cal una referència de transferència/rebut vàlida i estable.');
        }
        const payerType = field('payer_type').value;
        const payerRef = field('payer_ref').value.trim();
        if (!['PERSON', 'ENTITY'].includes(payerType) || !payerRef || payerRef.length > 120) {
            throw new Error('Indica la persona o entitat que consta com a pagadora al rebut.');
        }
        const dateInput = field('movement_date').value.trim();
        const movementDate = dateInput.replace('T', ' ') +
            (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(dateInput) ? ':00' : '');
        if (!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(movementDate)) {
            throw new Error('Indica data i hora reals del moviment.');
        }
        return {
            source_type: preview.source_type,
            uuid_operation: preview.uuid_operation,
            idpag: preview.idpag,
            external_receipt_type: receiptType,
            external_receipt_id: reference,
            amount: money(total),
            movement_date: movementDate,
            invoice_uuids: selected,
            recorded_payer: { type: payerType, ref: payerRef }
        };
    }

    findForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (busy) return;
        const uuid = document.getElementById('shared-seed-invoice').value.trim();
        if (!uuidPattern.test(uuid)) {
            say('Introdueix un UUID vàlid de factura SIF.', true);
            return;
        }
        busy = true;
        preview = null;
        registerForm.hidden = true;
        confirmPanel.hidden = true;
        try {
            const data = await api('/intranet-dev/ajax/alumnes/sifCobramentCompartitContext.php', {
                uuid_factura: uuid.toLowerCase()
            });
            renderPreview(data);
        } catch (error) {
            say(error.message || 'Error de consulta.', true);
        } finally {
            busy = false;
        }
    });

    document.getElementById('shared-suggest').addEventListener('click', function () {
        try {
            suggestInvoices();
        } catch (error) {
            say(error.message, true);
        }
    });

    registerForm.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy || posted) return;
        try {
            draft = validatedDraft();
            const guide = calculateSuggestedInvoices(
                cents(draft.amount), new Set(draft.invoice_uuids)
            );
            confirmSummary.textContent = [
                'PACK/GRUP: ' + draft.source_type,
                'Operació: ' + draft.uuid_operation,
                'Referència: ' + draft.external_receipt_id,
                'Import: ' + draft.amount + ' €',
                'Data: ' + draft.movement_date,
                'Pagador consignat: ' + draft.recorded_payer.type + ' · ' + draft.recorded_payer.ref,
                'Factures originals: ' + draft.invoice_uuids.join(', '),
                '',
                'Repartiment ORIENTATIU per ordre d’inscripció (NO s’envia al SIF):',
                ...guide.byEnrollmentLine.map(function (line) {
                    return 'Inscripció ' + line.id_insc +
                        ' · línia ' + line.invoice_line_id +
                        ' · ' + money(line.cents) + ' €';
                }),
                '',
                'El SIF comprovarà de nou el saldo real abans del registre.'
            ].join('\n');
            confirmPanel.hidden = false;
            say('Revisa la informació abans de confirmar. Encara no s’ha registrat el cobrament.', false);
        } catch (error) {
            say(error.message, true);
        }
    });

    editButton.addEventListener('click', function () {
        if (busy || posted) return;
        draft = null;
        confirmPanel.hidden = true;
    });

    submitButton.addEventListener('click', async function () {
        if (busy || posted || !draft) return;
        // If the operator changes a field after the review, require a new review.
        try {
            if (JSON.stringify(validatedDraft()) !== JSON.stringify(draft)) {
                draft = null;
                confirmPanel.hidden = true;
                throw new Error('Les dades han canviat: torna a revisar el rebut.');
            }
        } catch (error) {
            say(error.message, true);
            return;
        }
        busy = true;
        submitButton.disabled = true;
        try {
            const result = await api('/intranet-dev/ajax/alumnes/sifCobramentCompartit.php', draft);
            posted = true;
            const reused = result.idempotency_reused === true;
            say((reused ? 'Reintent idempotent confirmat.' : 'Cobrament confirmat al SIF.') +
                ' UUID_PAYMENT: ' + (result.uuid_payment || 'no retornat') +
                '. No es generarà un segon cobrament des d’aquesta pantalla.', false);
        } catch (error) {
            say((error.message || 'Error de registre.') +
                ' Conserva la mateixa referència de rebut si el reintentes; no la canviïs per evitar duplicats.', true);
        } finally {
            busy = false;
            submitButton.disabled = posted;
        }
    });

    if (document.getElementById('shared-seed-invoice').value) {
        findForm.requestSubmit();
    }
}());
