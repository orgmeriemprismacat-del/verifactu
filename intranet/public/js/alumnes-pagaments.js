let urlPagina = window.location.pathname.split('?')[0];
let path = "/ajax/";

// UC-002 invoice-local fence: persist a command identifier BEFORE payment dispatch.
// This per-tab journal is a replay blocker, never evidence of a SIF COMMIT.
const sifUc002InvoiceCommands = Object.create(null);
const sifUc002InvoiceJournalPrefix = 'uc002-invoice-command-v1:';
const sifUc002CommandPattern = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
function sifUc002InvoiceKey(uuid) {
    const key = String(uuid || '').trim().toLowerCase();
    return /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/.test(key) ? key : '';
}
function sifUc002Journal(uuid) {
    const key = sifUc002InvoiceKey(uuid);
    if (!key) return null;
    try {
        const storage = window.sessionStorage;
        if (!storage || typeof storage.getItem !== 'function'
            || typeof storage.setItem !== 'function'
            || typeof storage.removeItem !== 'function') {
            return {command: '', state: 'STORAGE_ERROR'};
        }
        const raw = storage.getItem(sifUc002InvoiceJournalPrefix + key);
        if (raw === null) return null;
        const parsed = JSON.parse(raw);
        if (!parsed || parsed.v !== 1 || parsed.uuid_factura !== key
            || typeof parsed.command !== 'string'
            || !sifUc002CommandPattern.test(parsed.command)
            || !['IN_FLIGHT', 'UNKNOWN'].includes(parsed.state)
            || Object.keys(parsed).sort().join(',') !== 'command,state,uuid_factura,v') {
            return {command: '', state: 'STORAGE_ERROR'};
        }
        return {command: parsed.command, state: parsed.state};
    } catch (_) {
        return {command: '', state: 'STORAGE_ERROR'};
    }
}
function sifUc002WriteJournal(uuid, command, state) {
    const key = sifUc002InvoiceKey(uuid);
    if (!key || !sifUc002CommandPattern.test(command)
        || !['IN_FLIGHT', 'UNKNOWN'].includes(state)) return false;
    try {
        const storage = window.sessionStorage;
        const raw = JSON.stringify({v: 1, uuid_factura: key, command: command, state: state});
        storage.setItem(sifUc002InvoiceJournalPrefix + key, raw);
        return storage.getItem(sifUc002InvoiceJournalPrefix + key) === raw;
    } catch (_) {
        return false;
    }
}
function sifUc002ExistingCommand(uuid) {
    const key = sifUc002InvoiceKey(uuid);
    if (!key) return null;
    const journal = sifUc002Journal(key);
    const memory = sifUc002InvoiceCommands[key] || null;
    if (journal && journal.state === 'STORAGE_ERROR') {
        return (sifUc002InvoiceCommands[key] = journal);
    }
    // A journal that vanished or changed while a command is live is never
    // proof of rollback; preserve an explicit lock, not another dispatch.
    if (memory && (journal === null || journal.command !== memory.command)) {
        return (sifUc002InvoiceCommands[key] = {command: '', state: 'STORAGE_ERROR'});
    }
    if (journal) {
        if (!memory) sifUc002InvoiceCommands[key] = journal;
        return sifUc002InvoiceCommands[key];
    }
    return null;
}
function sifUc002TrackInFlight(uuid, commandId) {
    const key = sifUc002InvoiceKey(uuid);
    const command = String(commandId || '').trim().toLowerCase();
    if (!key || !sifUc002CommandPattern.test(command)
        || sifUc002ExistingCommand(key)) return false;
    if (!sifUc002WriteJournal(key, command, 'IN_FLIGHT')) {
        sifUc002InvoiceCommands[key] = {command: '', state: 'STORAGE_ERROR'};
        return false;
    }
    sifUc002InvoiceCommands[key] = {command: command, state: 'IN_FLIGHT'};
    return true;
}
function sifUc002MarkUnknown(uuid, commandId) {
    const key = sifUc002InvoiceKey(uuid);
    const command = String(commandId || '').trim().toLowerCase();
    const pending = sifUc002ExistingCommand(key);
    if (!key || !pending || pending.command !== command) return false;
    if (!sifUc002WriteJournal(key, command, 'UNKNOWN')) {
        sifUc002InvoiceCommands[key] = {command: '', state: 'STORAGE_ERROR'};
        return false;
    }
    sifUc002InvoiceCommands[key] = {command: command, state: 'UNKNOWN'};
    return true;
}
function sifUc002ClearKnown(uuid, commandId) {
    const key = sifUc002InvoiceKey(uuid);
    const command = String(commandId || '').trim().toLowerCase();
    const existing = sifUc002ExistingCommand(key);
    if (!key || !existing || existing.command !== command) return false;
    try {
        const storage = window.sessionStorage;
        storage.removeItem(sifUc002InvoiceJournalPrefix + key);
        if (storage.getItem(sifUc002InvoiceJournalPrefix + key) !== null) {
            throw new Error('Invoice command journal could not be cleared');
        }
        delete sifUc002InvoiceCommands[key];
        return true;
    } catch (_) {
        sifUc002InvoiceCommands[key] = {command: '', state: 'STORAGE_ERROR'};
        return false;
    }
}
// END UC-002 invoice-local fence.


$(document).bind("ajaxSend", function () {
    $('#pagaments').attr('aria-busy', 'true');
}).bind("ajaxComplete", function () {
    $('#pagaments').attr('aria-busy', 'false');
});

function sifUuidV4() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
        return window.crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = Array.from(bytes, function (byte) {
        return byte.toString(16).padStart(2, '0');
    }).join('');

    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20)
    ].join('-');
}

function sifEscape(value) {
    return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
}

function sifMoney(value) {
    // The SIF monetary contract is a decimal *string*. Never round an
    // unknown/floating value in the browser and make it look confirmed.
    if (typeof value !== 'string') return '—';
    const match = /^(-?)([0-9]{1,15})(?:[.,]([0-9]{1,2}))?$/.exec(value.trim());
    if (!match) return '—';
    const whole = match[2].replace(/^0+(?=\d)/, '');
    const fraction = (match[3] || '').padEnd(2, '0');
    return match[1] + whole + '.' + fraction + ' €';
}

function sifTodayLocal() {
    // Date defaults use the configured SIF business timezone, not the operator's
    // device timezone. The server remains the authority for movement_date.
    const zone = String($('meta[name="sif-business-timezone"]').attr('content') || '').trim();
    if (!zone) return '';
    try {
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit'
        }).formatToParts(new Date());
        const values = Object.create(null);
        for (const part of parts) {
            if (part.type === 'year' || part.type === 'month' || part.type === 'day') {
                values[part.type] = part.value;
            }
        }
        if (!/^\d{4}$/.test(values.year || '') || !/^\d{2}$/.test(values.month || '')
            || !/^\d{2}$/.test(values.day || '')) return '';
        return values.year + '-' + values.month + '-' + values.day;
    } catch (_) {
        // An absent/invalid server timezone must not silently use local time.
        return '';
    }
}

function sifCsrfToken() {
    return String(
        $('meta[name="csrf-token-alumnes-pagaments"]').attr('content') || ''
    ).trim();
}

function sifAjaxJson(url, payload, options) {
    const csrfToken = sifCsrfToken();
    if (!csrfToken) {
        return $.Deferred().reject({
            responseJSON: { error: 'Token CSRF de pagaments absent.' }
        }).promise();
    }

    const settings = $.extend({
        url: url,
        method: "POST",
        contentType: "application/json; charset=utf-8",
        data: JSON.stringify(payload || {}),
        dataType: "json",
        headers: {
            "X-Requested-With": "XMLHttpRequest",
            "X-CSRF-Token": csrfToken
        }
    }, options || {});

    return $.ajax(settings);
}

function sifShowError(message) {
    $('#sif-payment-status').html('<div class="alert alert-danger">' +
        sifEscape(message || "S'ha produït un error") + '</div>');
}

function sifShowSuccess(message) {
    $('#sif-payment-status').html('<div class="alert alert-success">' +
        sifEscape(message || "El SIF ha registrat l'operació.") + '</div>');
}

function sifStatusBadge(label, value, successValues) {
    const normalized = String(value === undefined || value === null ? '' : value).toUpperCase();
    const success = (successValues || []).indexOf(normalized) !== -1;
    const css = success ? 'badge-success' : 'badge-secondary';

    return '<span class="badge ' + css + ' mr-2 mb-1">' +
        sifEscape(label) + ': ' + sifEscape(value || '—') + '</span>';
}

function renderSearchResults(response) {
    const $target = $('#resultats-cerca');
    $target.empty().prop('hidden', false).show();

    if (!response || response.ok !== true) {
        $target.html('<div class="alert alert-danger">No s’ha pogut consultar el SIF.</div>');
        return;
    }

    const results = Array.isArray(response.results) ? response.results : [];
    // A truncated or malformed SIF search is informational, not a selector
    // from which a payment workflow may be opened.
    const searchComplete = response.has_more === false
        && Number.isSafeInteger(response.count)
        && response.count === results.length;
    if (results.length === 0) {
        $target.html(
            '<div class="alert alert-warning">' +
            '<strong>' + (!searchComplete ? 'Consulta incompleta: cal afinar la cerca.' : 'No s’ha trobat cap factura amb aquest criteri.') + '</strong><br>' +
            'No es pot registrar cap cobrament des d’aquesta pantalla fins que el flux d’origen ' +
            '(curs, grup, pack, regal, USOC, empresa/responsable o reclamació) prepari l’emissió fiscal. ' +
            'Quan correspongui emetre factura i cobrar alhora, el servidor haurà d’executar ' +
            '<code>issueInvoice()</code> amb <code>payment</code> dins la mateixa operació idempotent.' +
            '</div>'
        );
        return;
    }

    let html = '<div class="mb-3">' +
        '<strong>Resultats SIF:</strong> ' + results.length +
        '</div>';

    if (!searchComplete) {
        html += '<div class="alert alert-warning">' +
            'La consulta té més resultats dels mostrats. Afina el criteri de cerca abans de registrar cap cobrament.' +
            '</div>';
    }

    html += '<div class="row">';

    results.forEach(function (invoice) {
        const beforePayment = Number(invoice.emesa_abans_cobrament || 0) === 1;
        html += '<div class="col-12 mb-3">' +
            '<div class="card border">' +
            '<div class="card-body">' +
            '<div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start">' +
            '<div>' +
            '<h5 class="mb-2">' + sifEscape(invoice.num_visible || invoice.uuid_factura) + '</h5>' +
            '<div class="mb-2">' +
            '<span class="badge badge-success mr-2">Factura SIF existent: SÍ</span>' +
            '<span class="badge ' + (beforePayment ? 'badge-warning' : 'badge-info') + '">' +
            'Emesa abans del cobrament: ' + (beforePayment ? 'SÍ' : 'NO') +
            '</span>' +
            '</div>' +
            '<div>' +
            sifStatusBadge('Cobrament', invoice.estat_cobrament, ['PAID']) +
            sifStatusBadge('AEAT', invoice.estat_aeat, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'ACEPTADO', 'ACEPTADOCONERRORES']) +
            '</div>' +
            '<div class="mt-2"><strong>Total:</strong> ' +
            sifMoney(invoice.totals && invoice.totals.total) + '</div>' +
            '</div>' +
            (searchComplete
                ? '<button type="button" class="btn btn-primary mt-3 mt-lg-0 sif-payment-open" ' +
                  'data-uuid="' + sifEscape(invoice.uuid_factura) + '">' +
                  'Obrir situació econòmica</button>'
                : '<span class="badge badge-warning mt-3 mt-lg-0">' +
                  'Consulta incompleta: afina la cerca</span>') +
            '</div>' +
            '<div class="sif-payment-workspace mt-3" data-workspace="' +
            sifEscape(invoice.uuid_factura) + '"></div>' +
            '</div></div></div>';
    });

    html += '</div>';
    $target.html(html);
}

function paymentRowsHtml(payments, canNotify, uuidInvoice) {
    if (!Array.isArray(payments) || payments.length === 0) {
        return '<div class="text-muted">Encara no hi ha moviments assignats a aquesta factura.</div>';
    }

    let html = '<div class="table-responsive"><table class="table table-sm table-striped">' +
        '<thead><tr>' +
        '<th>Data</th><th>Moviment</th><th>Mètode</th><th>Banc</th><th>Import assignat</th><th>Assignació</th><th>Referència</th><th>Confirmació</th>' +
        '</tr></thead><tbody>';

    payments.forEach(function (payment) {
        const eligible = canNotify === true &&
            payment.ESTAT === 'CONFIRMED' && payment.TIPUS_MOVIMENT === 'CHARGE' &&
            payment.SOURCE_CHANNEL === 'INTRANET' &&
            ['MANUAL', 'TRANSFERENCIA'].indexOf(payment.METODE) !== -1 &&
            ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'].indexOf(payment.TIPUS_ASSIGNACIO) !== -1 &&
            /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i.test(String(payment.UUID_PAYMENT || ''));
        html += '<tr>' +
            '<td>' + sifEscape(payment.DATA_MOVIMENT || '—') + '</td>' +
            '<td>' + sifEscape(payment.TIPUS_MOVIMENT || '—') + '</td>' +
            '<td>' + sifEscape(payment.METODE || '—') + '</td>' +
            '<td>' + sifEscape(payment.BANK_NAME || '—') + '</td>' +
            '<td>' + sifMoney(payment.IMPORT_ASSIGNAT) + '</td>' +
            '<td>' + sifEscape(payment.TIPUS_ASSIGNACIO || '—') + '</td>' +
            '<td>' + sifEscape(payment.REFERENCIA_BANCARIA || payment.DS_ORDER || '—') + '</td>' +
            '<td>' + (eligible
                ? '<button type="button" class="btn btn-sm btn-outline-primary sif-manual-receipt-notice" ' +
                  'data-payment="' + sifEscape(payment.UUID_PAYMENT) + '" ' +
                  'data-invoice="' + sifEscape(uuidInvoice) + '">' +
                  (payment.TIPUS_ASSIGNACIO === 'INSTALLMENT_PAYMENT' ? 'Preparar avís de fracció' : 'Preparar avís de rebut') + '</button>'
                : '—') + '</td>' +
            '</tr>';
    });

    return html + '</tbody></table></div>';
}

function renderWorkspace($target, data) {
    if (!data || data.ok !== true || !data.invoice) {
        $target.html('<div class="alert alert-danger">No s’ha pogut carregar el detall SIF.</div>');
        return;
    }

    const beforePayment = data.invoice_before_payment === true;
    const financial = data.financial || {};
    // A truncated SIF view cannot authorize a payment, even in a draft UI.
    const readIntegrity = data.read_integrity === true;
    const flowVariant = String(data.flow_variant || '').toUpperCase();
    // No source relation is NOT proof of an independent fiscal origin.
    // Show the SIF facts without labeling the invoice as CURS by default.
    const withoutAcademicRelation = readIntegrity &&
        String(data.invoice.source_channel || '').toUpperCase() === 'INTRANET' &&
        Array.isArray(data.relations) && data.relations.length === 0 &&
        Array.isArray(data.enrollment_ids) && data.enrollment_ids.length === 0 &&
        Array.isArray(data.lines) && data.lines.length > 0 &&
        data.lines.every(function (line) {
            return line && !line.SOURCE_TYPE && !line.SOURCE_ID;
        });
    const flowLabel = withoutAcademicRelation
        ? 'Sense matrícula (pendent de validar al SIF)'
        : (data.flow_variant || 'CURS');
    const canRegister = data.can_register_payment === true && flowVariant === 'CURS';
    const uuid = data.invoice.uuid_factura;
    const outstandingCommand = sifUc002ExistingCommand(uuid);
    const commandId = outstandingCommand ? outstandingCommand.command : sifUuidV4();
    const today = sifTodayLocal();
    // Installments require a direct SIF fact_rels ORIGIN, not only a fiscal line.
    const enrollmentIds = Array.isArray(data.installment_enrollment_ids)
        ? data.installment_enrollment_ids.map(Number).filter(function (id) { return Number.isSafeInteger(id) && id > 0; })
        : [];

    let warning = '';
    if (beforePayment) {
        warning =
            '<div class="alert alert-warning">' +
            '<strong>Factura emesa abans del cobrament.</strong> Aquesta pantalla només pot registrar ' +
            'el cobrament contra <strong>aquesta mateixa factura</strong> mitjançant <code>registerPayment()</code>. ' +
            'No s’emetrà cap factura nova.' +
            '</div>';
    }
    if (!readIntegrity) {
        warning +=
            '<div class="alert alert-danger" role="alert">' +
            '<strong>Lectura SIF incompleta.</strong> No es pot registrar cap cobrament. ' +
            'Cal recuperar la cronologia i les línies fiscals abans de continuar.' +
            '</div>';
    }
    if (flowVariant !== 'CURS') {
        const dedicatedRoute = {
            PACK: 'UC-15', GRUP: 'UC-20', REGAL: 'UC-17',
            USOC: 'UC-13/UC-111', EMPRESA_RESPONSABLE: 'UC-22/UC-50',
            RECLAMACIO: 'UC-24'
        }[flowVariant] || 'revisió de font fiscal';
        warning +=
            '<div class="alert alert-warning" role="alert">' +
            '<strong>Consulta econòmica sense permís de cobrament genèric.</strong> ' +
            'El moviment pertany a ' + sifEscape(dedicatedRoute) +
            ' i ha de tramitar-se al seu circuit específic.' +
            '</div>';
    }

    const html =
        '<div class="border rounded p-3 bg-light">' +
        '<div class="d-flex flex-wrap mb-2">' +
        '<span class="badge badge-success mr-2 mb-1">Factura SIF existent: SÍ</span>' +
        '<span class="badge ' + (beforePayment ? 'badge-warning' : 'badge-info') + ' mb-1">' +
        'Emesa abans del cobrament: ' + (beforePayment ? 'SÍ' : 'NO') +
        '</span>' +
        '</div>' +
        warning +
        '<div class="row mb-3">' +
        '<div class="col-md-3"><strong>Total</strong><br>' + sifMoney(financial.total) + '</div>' +
        '<div class="col-md-3"><strong>Cobrat/compensat</strong><br>' + sifMoney(financial.paid) + '</div>' +
        '<div class="col-md-3"><strong>Pendent</strong><br>' + sifMoney(financial.outstanding) + '</div>' +
        '<div class="col-md-3"><strong>Flux</strong><br>' + sifEscape(flowLabel) + '</div>' +
        '</div>' +
        '<h6>Cronologia de moviments</h6>' +
        paymentRowsHtml(data.payments, readIntegrity && canRegister, uuid) +
        '<hr>' +
        '<form class="sif-payment-form" data-sif-can-register="' + (canRegister ? 'true' : 'false') + '" data-sif-read-integrity="' + (readIntegrity ? 'true' : 'false') + '" data-uuid="' + sifEscape(uuid) + '" data-command="' + sifEscape(commandId) + '">' +
        '<div class="form-row">' +
        '<div class="form-group col-md-2">' +
        '<label>Import</label>' +
        '<input type="number" min="0.01" step="0.01" class="form-control sif-amount" ' +
        'value="' + sifEscape(financial.outstanding || '') + '" required>' +
        '</div>' +
        '<div class="form-group col-md-2">' +
        '<label>Data</label>' +
        '<input type="date" class="form-control sif-date" value="' + today + '" required>' +
        '</div>' +
        '<div class="form-group col-md-3">' +
        '<label>Mètode</label>' +
        '<select class="form-control sif-method">' +
        '<option value="TRANSFERENCIA">Transferència</option>' +
        '<option value="MANUAL">Manual</option>' +
        '<option value="COMPENSACIO">Compensació / saldo</option>' +
        '</select>' +
        '</div>' +
        '<div class="form-group col-md-2">' +
        '<label>Banc</label>' +
        '<input type="text" class="form-control sif-bank" maxlength="120">' +
        '</div>' +
        '<div class="form-group col-md-3">' +
        '<label>Referència</label>' +
        '<input type="text" class="form-control sif-reference" maxlength="120">' +
        '</div>' +
        '</div>' +
        '<div class="form-row">' +
        '<div class="form-group col-md-12 form-check ml-1">' +
        '<input type="checkbox" class="form-check-input sif-bank-reviewed" id="bank-reviewed-' + sifEscape(uuid) + '">' +
        '<label class="form-check-label" for="bank-reviewed-' + sifEscape(uuid) + '">' +
        'He comprovat al banc (BBVA o CAIXA) que la transferència ja s’ha rebut per l’import, la data i la referència indicats. ' +
        'Aquesta comprovació és humana, no una signatura bancària.</label>' +
        '</div>' +
        '</div>' +
        '<div class="form-row">' +
        '<div class="form-group col-md-6 sif-credit-group" style="display:none">' +
        '<label>UUID del saldo SIF</label>' +
        '<input type="text" class="form-control sif-credit" maxlength="36" ' +
        'placeholder="Selecciona/indica el credit_balance a compensar">' +
        '</div>' +
        '<div class="form-group col-md-6">' +
        '<label>Observacions</label>' +
        '<input type="text" class="form-control sif-notes" maxlength="500">' +
        '</div>' +
        '</div>' +
        '<div class="form-row">' +
        '<div class="form-group col-md-3 form-check ml-1">' +
        '<input type="checkbox" class="form-check-input sif-installment" id="installment-' + sifEscape(uuid) + '"' +
        (enrollmentIds.length === 0 ? ' disabled' : '') + '>' +
        '<label class="form-check-label" for="installment-' + sifEscape(uuid) + '">Pagament parcial / fracció (UC-23)</label>' +
        (enrollmentIds.length === 0
            ? '<small class="form-text text-muted">No hi ha cap inscripció amb relació ORIGIN a SIF per al fraccionament.</small>'
            : '') +
        '</div>' +
        (enrollmentIds.length > 1
            ? '<div class="form-group col-md-3 sif-installment-enrollment-group" style="display:none">' +
              '<label>Inscripció del fraccionament</label>' +
              '<select class="form-control sif-installment-enrollment">' +
              '<option value="">Selecciona...</option>' +
              enrollmentIds.map(function (id) {
                  return '<option value="' + sifEscape(id) + '">#' + sifEscape(id) + '</option>';
              }).join('') +
              '</select></div>'
            : '') +
        '<div class="form-group col-md-3 form-check ml-1">' +
        '<input type="checkbox" class="form-check-input sif-claim" id="claim-' + sifEscape(uuid) + '">' +
        '<label class="form-check-label" for="claim-' + sifEscape(uuid) + '">Cobrament de reclamació (UC-24)</label>' +
        '</div>' +
        '</div>' +
        '<div class="alert alert-secondary small">' +
        'L’excés d’import es deriva a UC-104 i no s’imputa artificialment. ' +
        'La reassignació o repartiment d’un cobrament existent correspon a UC-105 i conserva el mateix <code>UUID_PAYMENT</code>.' +
        '</div>' +
        '<button type="submit" class="btn btn-success sif-register-payment"' +
        (readIntegrity && canRegister ? '' : ' disabled') + '>Registrar cobrament al SIF</button> ' +
        '<button type="button" class="btn btn-outline-secondary sif-route-reallocate">Reassignar/repartir (UC-105)</button>' +
        '</form>' +
        '<div class="sif-payment-result mt-3"></div>' +
        '</div>';

    $target.html(html);
    // UC-023 draft-only handoff: this list originates in a complete SIF
    // workspace read, not in an editable bank/receptor field. The selected
    // enrollment is STILL re-read from WEB and SIF before any use.
    if (readIntegrity && flowVariant === 'CURS' && enrollmentIds.length > 0
        && typeof window.dispatchEvent === 'function'
        && typeof window.CustomEvent === 'function') {
        window.dispatchEvent(new window.CustomEvent('prisma:uc023-sif-enrollments', {
            detail: {
                invoice_uuid: uuid,
                enrollment_ids: Array.from(new Set(enrollmentIds))
            }
        }));
    }
    if (outstandingCommand) {
        const $newForm = $target.find('.sif-payment-form');
        if (outstandingCommand.state === 'STORAGE_ERROR') {
            $newForm.data('sif-recovery-required', true);
            $newForm.find('input,select,button').prop('disabled', true);
            $newForm.siblings('.sif-payment-result').html(
                '<div class="alert alert-danger" role="alert">' +
                'No es pot validar el registre local de la comanda. Cal conciliació SIF manual; ' +
                'no enviïs cap altre cobrament des d’aquesta pestanya.</div>'
            );
        } else if (outstandingCommand.state === 'UNKNOWN') {
            sifUc002HoldUnknownPayment($newForm);
        } else {
            $newForm.data('sif-sending', true);
            $newForm.find('input,select,button').prop('disabled', true);
            $newForm.siblings('.sif-payment-result').html(
                '<div class="alert alert-warning" role="alert">' +
                'Ja hi ha una ordre de cobrament en curs per aquesta factura. ' +
                'No enviïs una altra ordre mentre no se’n conegui el resultat. ' +
                'Identificador original: <code>' + sifEscape(outstandingCommand.command) + '</code>.</div>'
            );
        }
    }
}

function loadWorkspace(uuid, $target) {
    return sifAjaxJson(path + "alumnes/mostrarModalInfoPag.php", {
        uuid_factura: uuid
    }).done(function (response) {
        renderWorkspace($target, response);
    }).fail(function (xhr) {
        const response = xhr.responseJSON || {};
        sifShowError(response.error || "No s'ha pogut carregar la situació econòmica.");
    });
}

// A status code alone is not proof of rollback once the command was sent.
function sifUc002DefinitiveNoMutation(response, httpStatus) {
    // Neither a numeric 4xx nor an unbound mutation_performed=false can prove
    // the command was never sent. Preserve the original command on uncertainty.
    if (!response || response.ok !== false
        || response.mutation_performed !== false
        || response.command_confirmed !== false
        || response.recovery_required !== false) return false;
    const status = Number(httpStatus);
    if (status === 503) {
        // The exact release barrier runs before session, SIF and any writer.
        return response.status === 'UNAVAILABLE'
            && response.boundary === 'UC002_PRE_DISPATCH_503';
    }
    if (status >= 400 && status < 500) {
        // Only our typed local controller catch, before dispatch, may free the
        // invoice's in-flight command for correction of invalid form input.
        return response.boundary === 'UC002_PRE_DISPATCH_NO_MUTATION';
    }
    if (status === 200) {
        // A SIF-view routing/review decision contains no economic dispatch.
        return response.boundary === 'UC002_READONLY_DECISION'
            && typeof response.resolution === 'string'
            && response.resolution.length > 0;
    }
    return false;
}

function sifUc002RequiresReconciliation(response, httpStatus) {
    // An untyped 403/409/422 could be returned after dispatch: keep the key.
    return !sifUc002DefinitiveNoMutation(response, httpStatus);
}

function sifUc002HasConfirmedPaymentAck(response, expectedInvoiceUuid) {
    return !!(response && response.ok === true
        && response.command_confirmed === true
        && response.recovery_required === false
        && typeof response.uuid_payment === 'string'
        && /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(response.uuid_payment)
        && typeof response.idempotency_reused === 'boolean'
        // The server's typed mutation verdict must agree with the replay bit.
        // Otherwise the receipt is not a definitive ACK and its command ID stays held.
        && response.mutation_performed === !response.idempotency_reused
        // A confirmed payment may not be attributed to an unrelated invoice.
        // registerPayment can omit uuid_factura, but if returned it is binding.
        && typeof expectedInvoiceUuid === 'string'
        && /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(expectedInvoiceUuid)
        && (!Object.prototype.hasOwnProperty.call(response, 'uuid_factura')
            || (typeof response.uuid_factura === 'string'
                && response.uuid_factura.toLowerCase() === expectedInvoiceUuid.toLowerCase())));
}

function sifUc002HoldUnknownPayment($form) {
    sifUc002MarkUnknown($form.data('uuid'), $form.data('command'));
    $form.data('sif-recovery-required', true);
    $form.find('input,select,button').prop('disabled', true);
    const commandId = String($form.data('command') || '');
    $form.siblings('.sif-payment-result').html(
        '<div class="alert alert-warning" role="alert"><strong>Resultat del cobrament no confirmat.</strong> ' +
        'No enviïs una altra ordre ni canviïs la referència. Revisa al SIF si el rebut ja existeix. ' +
        'Identificador original de comanda: <code>' + sifEscape(commandId) + '</code>.</div>'
    );
}

function registerWorkspacePayment($form) {
    if ($form.data('sif-recovery-required') === true) {
        sifShowError('Aquest cobrament necessita conciliació SIF abans de cap nou enviament.');
        return $.Deferred().reject().promise();
    }
    // A locally missing CSRF token must be rejected before reserving a command.
    // Preserve the prior UNKNOWN fence above: never allow a second CHARGE.
    if (!sifCsrfToken()) {
        sifShowError('Token CSRF de pagaments absent. No s’ha enviat cap cobrament.');
        return $.Deferred().reject().promise();
    }
    if ($form.attr('data-sif-read-integrity') !== 'true') {
        sifShowError('La lectura SIF és incompleta; cal rellegir la factura abans de cobrar.');
        return $.Deferred().reject().promise();
    }
    if ($form.attr('data-sif-can-register') !== 'true') {
        sifShowError('Només tens permís de consulta de pagaments.');
        return $.Deferred().reject().promise();
    }
    if ($form.data('sif-sending') === true) {
        return $.Deferred().reject().promise();
    }
    const uuid = $form.data('uuid');
    const method = $form.find('.sif-method').val();
    const payload = {
        action: 'REGISTER_PAYMENT',
        uuid_factura: uuid,
        command_id: $form.data('command'),
        amount: $form.find('.sif-amount').val(),
        movement_date: $form.find('.sif-date').val(),
        method: method,
        bank: $form.find('.sif-bank').val().trim(),
        reference: $form.find('.sif-reference').val().trim(),
        notes: $form.find('.sif-notes').val().trim(),
        is_installment: $form.find('.sif-installment').is(':checked'),
        is_claim: $form.find('.sif-claim').is(':checked')
    };

    if ($form.find('.sif-bank-reviewed').is(':checked')) {
        payload.bank_reviewed = true;
    }
    if (method === 'TRANSFERENCIA' && !payload.bank) {
        sifShowError('Cal indicar el banc de la transferència.');
        return $.Deferred().reject().promise();
    }
    if ((method === 'TRANSFERENCIA' || method === 'MANUAL') && !payload.reference) {
        sifShowError('Cal indicar una referència externa estable per evitar cobraments duplicats.');
        return $.Deferred().reject().promise();
    }

    if (payload.is_installment) {
        const $enrollment = $form.find('.sif-installment-enrollment');
        if ($enrollment.length > 0) {
            payload.inscription_id = Number($enrollment.val() || 0);
            if (!payload.inscription_id) {
                sifShowError('Selecciona la inscripció associada al pagament fraccionat.');
                return $.Deferred().reject().promise();
            }
        }
    }

    if (method === 'COMPENSACIO') {
        payload.uuid_credit = $form.find('.sif-credit').val().trim();
    }

    const sentCommand = String(payload.command_id || '');
    if (!sifUc002TrackInFlight(uuid, sentCommand)) {
        sifShowError('Ja existeix una ordre pendent o no confirmada per aquesta factura. Cal conciliació abans de tornar a cobrar.');
        return $.Deferred().reject().promise();
    }
    $form.data('sif-sending', true);
    return sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)
        .done(function (response) {
            const $result = $form.siblings('.sif-payment-result');

            if (response && response.ok !== true && response.mutation_performed === false
                && sifUc002DefinitiveNoMutation(response, 200)) {
                if (!sifUc002ClearKnown(uuid, sentCommand)) {
                    $form.data('sif-recovery-required', true);
                    $form.find('input,select,button').prop('disabled', true);
                    $result.html('<div class="alert alert-warning" role="alert">' +
                        'Operació sense mutació confirmada, però no es pot alliberar la reserva ' +
                        'local. Revisa la comanda amb Secretaria abans de tornar a intentar-ho.</div>');
                    return;
                }
                let text = '<div class="alert alert-warning"><strong>' +
                    sifEscape(response.route || response.resolution || 'Revisió requerida') +
                    '.</strong> ' + sifEscape(response.reason || '') + '</div>';

                if (response.details && response.details.excess) {
                    text += '<div class="alert alert-info">Excés detectat: <strong>' +
                        sifMoney(response.details.excess) + '</strong>. Cal resoldre’l pel flux UC-104.</div>';
                }
                $result.html(text);
                return;
            }

            // A successful HTTP/JSON response is not proof of a confirmed CHARGE.
            // Only the typed SIF acknowledgement may rotate the command ID.
            if (!sifUc002HasConfirmedPaymentAck(response, uuid)) {
                sifUc002HoldUnknownPayment($form);
                return;
            }

            // This specific command has a definitive SIF acknowledgement.
            if (!sifUc002ClearKnown(uuid, sentCommand)) {
                $form.data('sif-recovery-required', true);
                $form.find('input,select,button').prop('disabled', true);
                $result.html('<div class="alert alert-warning" role="alert">' +
                    'Rebut SIF confirmat: <strong>' + sifEscape(response.uuid_payment) +
                    '</strong>. No s’ha pogut alliberar el registre local; no tornis a cobrar ' +
                    'sense conciliació de Secretaria.</div>');
                return;
            }
            const projectionPending = response.web_projection &&
                response.web_projection.status === 'PENDING';
            // UC-023 historical replay: the CHARGE was already confirmed but
            // its per-enrollment fund provenance needs reconciliation. A
            // successful idempotent ACK is not an attribution verification.
            const fundReviewRequired = response.fund_attribution_status === 'REVIEW_REQUIRED';
            sifShowSuccess((
                response.idempotency_reused === true
                    ? 'El cobrament ja existia i s’ha reutilitzat idempotentment.'
                    : 'Cobrament registrat al ledger SIF.'
            ) + (projectionPending
                ? ' El resum de pagament WEB queda pendent de projecció o revisió. No tornis a registrar el rebut.'
                : ''));

            if (fundReviewRequired) {
                sifShowError('El rebut ja consta al SIF, però falta validar l’atribució de fons per matrícula (UC-023). Cal revisió de secretaria; no torneu a registrar aquest cobrament.');
            }

            $form.data('command', sifUuidV4());
            $form.find('input,select,button').prop('disabled', true);
            const $workspace = $form.closest('.sif-payment-workspace');
            if (response.workspace && response.workspace.read_integrity === true) {
                renderWorkspace($workspace, response.workspace);
            } else {
                $result.html('<div class="alert alert-success">Rebut confirmat al SIF: <strong>' +
                    sifEscape(response.uuid_payment || '') + '</strong>.</div>' +
                    '<div class="alert alert-warning">Cal tornar a obrir la situació econòmica per actualitzar el pendent. No tornis a registrar aquest rebut.</div>');
            }
        })
        .fail(function (xhr) {
            const response = xhr.responseJSON || {};
            if (sifUc002RequiresReconciliation(response, xhr.status)) {
                sifUc002HoldUnknownPayment($form);
                return;
            }
            if (!sifUc002ClearKnown(uuid, sentCommand)) {
                $form.data('sif-recovery-required', true);
                $form.find('input,select,button').prop('disabled', true);
                sifShowError('La petició no ha fet cap mutació, però no es pot alliberar la reserva local. Cal revisar la comanda amb Secretaria.');
                return;
            }
            sifShowError(response.error || "No s'ha pogut registrar el cobrament.");
        }).always(function () {
            $form.data('sif-sending', false);
        });
}

function renderReconciliation(response) {
    const $target = $('#pagaments-tpv');
    if (!response || response.ok !== true) {
        $target.html('<div class="alert alert-danger">No s’ha pogut conciliar el fitxer TPV.</div>').show();
        return;
    }

    const summary = response.summary || {};
    let html =
        '<div class="alert alert-info">' +
        '<strong>Conciliació SIF ' + sifEscape(response.uuid_run || '') + '</strong><br>' +
        'Coincidències: ' + sifEscape(summary.matched || 0) + ' · ' +
        'Pendents: ' + sifEscape(summary.pending || 0) + ' · ' +
        'Conflictes: ' + sifEscape(summary.conflicts || 0) + ' · ' +
        'Sense notificació Redsys: ' + sifEscape(summary.missing_source || 0) + '.<br>' +
        '<strong>Aquest procés no crea factures ni cobraments.</strong>' +
        '</div>';

    const items = Array.isArray(response.items) ? response.items : [];
    if (items.length > 0) {
        html += '<div class="table-responsive"><table class="table table-sm">' +
            '<thead><tr><th>DS_ORDER</th><th>Resultat</th><th>Diferència</th><th>Resolució</th></tr></thead><tbody>';

        items.forEach(function (item) {
            html += '<tr>' +
                '<td>' + sifEscape(item.SOURCE_REFERENCE || '—') + '</td>' +
                '<td>' + sifEscape(item.RESULT || '—') + '</td>' +
                '<td>' + sifEscape(item.DIFFERENCE_CODE || '—') + '</td>' +
                '<td>' + sifEscape(item.RESOLUTION_ACTION || '—') + '</td>' +
                '</tr>';
        });

        html += '</tbody></table></div>';
    }

    const ignored = Array.isArray(response.ignored_rows) ? response.ignored_rows : [];
    if (ignored.length > 0) {
        html += '<div class="alert alert-secondary">' + ignored.length +
            ' files s’han ignorat perquè no eren conciliables o no estaven autoritzades.</div>';
    }

    $target.html(html).show();
}

// Markup is rendered by the UC-002 page; never invoke the UC-001/legacy dispatcher.
$(function () {

    $('#pagaments').on('click', '.tipusInsc', function () {
        $('.tipusInsc').removeClass('marcat');
        $(this).addClass('marcat');
    });

    $('#pagaments').on('keyup', 'input', function (event) {
        if (event.keyCode === 13) {
            $('#cercar-pagament').trigger('click');
        }
    });

    $('#pagaments').on('click', '#cercar-pagament', function () {
        const payload = {
            dni: ($('#dni').val() || '').trim(),
            codi_regal: ($('#codi-regal').val() || '').trim(),
            num_fact: ($('#num-fact').val() || '').trim()
        };

        const count = [payload.dni, payload.codi_regal, payload.num_fact]
            .filter(function (value) { return value !== ''; }).length;

        if (count !== 1) {
            sifShowError(
                count === 0
                    ? 'Has d’indicar NIF, codi regal o número de factura.'
                    : 'Només pots utilitzar un criteri de cerca alhora.'
            );
            return;
        }

        sifAjaxJson(path + "alumnes/buscarInfomacioPagament.php", payload)
            .done(renderSearchResults)
            .fail(function (xhr) {
                const response = xhr.responseJSON || {};
                sifShowError(response.error || "No s'ha pogut fer la cerca.");
            });
    });

    $('#resultats-cerca').on('change', '.sif-installment', function () {
        const $form = $(this).closest('.sif-payment-form');
        $form.find('.sif-installment-enrollment-group').toggle($(this).is(':checked'));
    });

    $('#resultats-cerca').on('click', '.sif-payment-open', function () {
        const uuid = $(this).data('uuid');
        const $workspace = $('[data-workspace="' + uuid + '"]');
        loadWorkspace(uuid, $workspace);
    });

    $('#resultats-cerca').on('change', '.sif-method', function () {
        const $form = $(this).closest('.sif-payment-form');
        $form.find('.sif-credit-group').toggle($(this).val() === 'COMPENSACIO');
    });

    $('#resultats-cerca').on('submit', '.sif-payment-form', function (event) {
        event.preventDefault();
        registerWorkspacePayment($(this));
    });

    // Receipt notification is an independent, explicitly requested POST.
    // This action never calls registerPayment and never changes the CHARGE key.
    $('#resultats-cerca').on('click', '.sif-manual-receipt-notice', function () {
        const $button = $(this);
        if ($button.data('sif-sending') === true) return;
        const uuidPayment = String($button.attr('data-payment') || '');
        const uuidInvoice = String($button.attr('data-invoice') || '');
        $button.data('sif-sending', true).prop('disabled', true);
        sifAjaxJson(path + 'alumnes/enviarRebutManual.php', {
            uuid_payment: uuidPayment,
            uuid_factura: uuidInvoice
        }).done(function (reply) {
            if (reply && reply.ok === true && reply.notice_queued === true &&
                reply.mail_sent === false && reply.uuid_payment === uuidPayment) {
                const noticeStatus = String(reply.status || '').toUpperCase();
                if (noticeStatus === 'PENDING') {
                    sifShowSuccess('Avís del rebut preparat a la cua SIF. El correu encara no s’ha enviat. UUID: ' +
                        sifEscape(reply.uuid_notification || ''));
                } else if (noticeStatus === 'SENT') {
                    sifShowSuccess('Aquest rebut ja consta notificat. No s’ha tornat a enviar el missatge.');
                } else if (['SENDING', 'FAILED', 'CANCELLED'].indexOf(noticeStatus) !== -1) {
                    sifShowError('La confirmació del rebut ja existeix en estat ' +
                        sifEscape(noticeStatus) + '. Cal revisar-la; no reenvieu ni torneu a cobrar.');
                } else {
                    sifShowError('Estat de notificació SIF no reconegut; no repetiu el cobrament.');
                }
            } else {
                sifShowError('No es pot acreditar la cua del rebut. No repetiu el cobrament; reviseu només la notificació.');
            }
        }).fail(function (xhr) {
            const response = xhr.responseJSON || {};
            sifShowError((response.error || 'L’avís no s’ha pogut confirmar.') +
                ' El cobrament SIF no s’ha repetit. Reviseu la cua abans de reintentar només l’avís.');
        }).always(function () {
            $button.data('sif-sending', false).prop('disabled', false);
        });
    });

    $('#resultats-cerca').on('click', '.sif-route-reallocate', function () {
        const $form = $(this).closest('.sif-payment-form');
        const $result = $form.siblings('.sif-payment-result');
        $result.html(
            '<div class="alert alert-warning">' +
            '<strong>UC-105.</strong> La reassignació/repartiment no crea un nou cobrament: ' +
            'ha de conservar el mateix UUID_PAYMENT i generar la traça d’assignacions corresponent. ' +
            'La mutació queda bloquejada fins que el servei UC-105 estigui complet.' +
            '</div>'
        );
    });

    $('#analisis-tpv').on('submit', '#formTPV', function (event) {
        event.preventDefault();
        const input = $('#fitxer-tpv')[0];

        if (!input || !input.files || !input.files[0]) {
            sifShowError('No has seleccionat cap fitxer TPV.');
            return false;
        }

        const data = new FormData();
        data.append('fitxer-tpv', input.files[0]);

        const csrfToken = sifCsrfToken();
        if (!csrfToken) {
            sifShowError('Token CSRF de pagaments absent.');
            return false;
        }

        $.ajax({
            url: path + "alumnes/analitzarFitxerTPV.php",
            method: "POST",
            contentType: false,
            data: data,
            dataType: "json",
            processData: false,
            headers: {
                "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-Token": csrfToken
            }
        }).done(renderReconciliation).fail(function (xhr) {
            const response = xhr.responseJSON || {};
            sifShowError(response.error || "No s'ha pogut conciliar el fitxer TPV.");
        });

        return false;
    });
});

