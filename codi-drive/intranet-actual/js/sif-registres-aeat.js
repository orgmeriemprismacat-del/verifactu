(() => {
    'use strict';

    const endpoint = '/ajax/sif/sifAeat.php';
    const app = document.getElementById('sif-aeat-app');
    if (!app) return;

    const csrf = document.querySelector('.mainpanel')?.dataset.csrf || '';
    const queueBody = document.getElementById('sif-aeat-queue');
    const summary = document.getElementById('sif-aeat-summary');
    const detailCard = document.getElementById('sif-aeat-detail');
    const alertBox = document.getElementById('sif-aeat-alert');
    let currentQueueId = null;
    let currentInvoiceUuid = null;
    let canManageRecords = false;

    const esc = (value) => {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    };

    const badge = (status) => {
        const value = String(status || '—').toUpperCase();
        const cls = {
            SENT: 'text-bg-success',
            ACCEPTED: 'text-bg-success',
            ACCEPTED_WITH_ERRORS: 'text-bg-warning',
            REJECTED: 'text-bg-danger',
            REVIEW: 'text-bg-warning',
            DEAD_LETTER: 'text-bg-danger',
            RETRY: 'text-bg-info',
            PROCESSING: 'text-bg-primary',
            PENDING: 'text-bg-secondary',
            UNCERTAIN: 'text-bg-warning',
            FAILED: 'text-bg-danger',
            RESOLVED: 'text-bg-success',
            OPEN: 'text-bg-danger'
        }[value] || 'text-bg-secondary';
        return '<span class="badge ' + cls + '">' + esc(value) + '</span>';
    };

    async function call(payload) {
        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        });
        const json = await response.json().catch(() => ({ok: false, error: 'Resposta JSON no vàlida'}));
        if (!response.ok || json.ok === false) {
            const error = new Error(json.error || 'Operació AEAT fallida');
            error.status = response.status;
            throw error;
        }
        return json;
    }

    function showAlert(message, type = 'danger') {
        alertBox.className = 'alert alert-' + type;
        alertBox.textContent = message;
        alertBox.classList.remove('d-none');
    }

    function hideAlert() {
        alertBox.classList.add('d-none');
        alertBox.textContent = '';
    }

    async function loadSummary() {
        const response = await call({action: 'summary'});
        const data = response.data || {};
        const counts = data.queue?.counts || {};
        const metrics = [
            ['PENDING', counts.PENDING || 0],
            ['PROCESSING', counts.PROCESSING || 0],
            ['RETRY', counts.RETRY || 0],
            ['REVIEW', counts.REVIEW || 0],
            ['DEAD_LETTER', counts.DEAD_LETTER || 0],
            ['SENT', counts.SENT || 0],
            ['Incidències obertes', data.open_incidents || 0]
        ];
        summary.innerHTML = metrics.map(([label, value]) =>
            '<div class="col-6 col-md-4 col-xl">' +
            '<div class="card sif-metric shadow-sm h-100"><div class="card-body py-2">' +
            '<div class="small text-muted">' + esc(label) + '</div>' +
            '<div class="value">' + esc(value) + '</div>' +
            '</div></div></div>'
        ).join('');
    }

    async function loadQueue() {
        const status = document.getElementById('sif-aeat-status').value;
        const response = await call({action: 'list', status: status || null, limit: 100});
        const rows = Array.isArray(response.data) ? response.data : [];
        queueBody.innerHTML = rows.length ? rows.map(row => {
            const error = row.AEAT_CSV || row.AEAT_ERROR_CODE || row.AEAT_ERROR_MESSAGE || row.LAST_ERROR || '—';
            const date = row.SENT_AT || row.NEXT_RETRY_AT || row.LOCKED_AT || row.CREATED_AT || '—';
            return '<tr>' +
                '<td>' + esc(row.ID) + '</td>' +
                '<td><strong>' + esc(row.NUM_VISIBLE || row.UUID_FACTURA) + '</strong><br><small class="text-muted">' +
                    esc(row.UUID_FACTURA) + '</small></td>' +
                '<td>' + badge(row.STATUS) + '</td>' +
                '<td>' + esc(row.ATTEMPTS) + '</td>' +
                '<td>' + esc(error) + '</td>' +
                '<td>' + esc(date) + '</td>' +
                '<td class="text-end"><button class="btn btn-sm btn-outline-primary sif-aeat-detail-btn" data-id="' +
                    esc(row.ID) + '">Veure</button></td>' +
                '</tr>';
        }).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">No hi ha registres.</td></tr>';
    }

    async function loadDetail(queueId) {
        hideAlert();
        const response = await call({action: 'detail', queue_id: Number(queueId)});
        const data = response.data || {};
        const queue = data.queue || {};
        const record = data.record || {};
        const invoice = data.invoice || {};
        const canReconcile = response.capabilities?.reconcile === true;
        canManageRecords = response.capabilities?.record_manage === true;
        currentQueueId = Number(queueId);
        currentInvoiceUuid = String(queue.UUID_FACTURA || invoice.UUID_FACTURA || '');

        document.getElementById('sif-aeat-detail-summary').innerHTML = [
            ['Queue', queue.ID],
            ['Factura', queue.NUM_VISIBLE || queue.UUID_FACTURA],
            ['Estat cua', badge(queue.STATUS), true],
            ['Ordre fiscal', queue.FISCAL_ORDER],
            ['Estat AEAT', badge(record.ESTAT_AEAT), true],
            ['Hash registre', record.HASH_FACT],
            ['Error operatiu', queue.LAST_ERROR]
        ].map(([label, value, html]) =>
            '<div class="col-md-4"><div class="small text-muted">' + esc(label) + '</div><div>' +
            (html ? value : '<code>' + esc(value || '—') + '</code>') + '</div></div>'
        ).join('');

        const history = Array.isArray(data.fiscal_records) ? data.fiscal_records : [];
        document.getElementById('sif-aeat-fiscal-history').innerHTML = history.length ? history.map(item =>
            '<tr>' +
            '<td>' + esc(item.FISCAL_ORDER) + '</td>' +
            '<td><strong>' + esc(item.TIPUS_REGISTRE) + '</strong></td>' +
            '<td>' + badge(item.ESTAT_AEAT) + '</td>' +
            '<td><code>' + esc(item.HASH_FACT || '—') + '</code></td>' +
            '<td>' + esc(item.DATE_CREATED || '—') + '</td>' +
            '</tr>'
        ).join('') : '<tr><td colspan="5" class="text-muted">No hi ha historial fiscal.</td></tr>';

        const documents = Array.isArray(data.documents) ? data.documents : [];
        document.getElementById('sif-aeat-documents').innerHTML = documents.length ? documents.map(item =>
            '<tr>' +
            '<td><strong>' + esc(item.DOCUMENT_TYPE) + '</strong></td>' +
            '<td>' + badge(item.STATUS) + '</td>' +
            '<td>' + badge(item.DOCUMENT_STATUS || 'PENDING') + '</td>' +
            '<td>' + esc(item.ATTEMPTS || 0) + '</td>' +
            '<td>' + esc(item.LAST_ERROR || '—') + '</td>' +
            '</tr>'
        ).join('') : '<tr><td colspan="5" class="text-muted">No hi ha jobs documentals per aquesta factura.</td></tr>';

        const actions = document.getElementById('sif-aeat-correction-actions');
        const rectificationHint =
            '<span class="small text-muted align-self-center">' +
            'Si la factura emesa és incorrecta, correspon UC-005 (factura rectificativa), no una subsanació.' +
            '</span>';
        actions.innerHTML = canManageRecords
            ? '<button type="button" class="btn btn-sm btn-warning" id="sif-aeat-open-subsanation">' +
                'Subsanar registre</button>' +
              '<button type="button" class="btn btn-sm btn-outline-danger" id="sif-aeat-open-cancellation">' +
                'Anul·lar registre</button>' + rectificationHint
            : rectificationHint;

        if (canManageRecords) {
            document.getElementById('sif-aeat-open-subsanation')?.addEventListener('click', () => {
                bootstrap.Modal.getOrCreateInstance(
                    document.getElementById('sif-aeat-subsanation-modal')
                ).show();
            });
            document.getElementById('sif-aeat-open-cancellation')?.addEventListener('click', () => {
                bootstrap.Modal.getOrCreateInstance(
                    document.getElementById('sif-aeat-cancellation-modal')
                ).show();
            });
        }

        const attempts = Array.isArray(data.attempts) ? data.attempts : [];
        const latestAttemptNo = attempts.reduce((max, attempt) => Math.max(max, Number(attempt.ATTEMPT_NO) || 0), 0);
        document.getElementById('sif-aeat-attempts').innerHTML = attempts.length ? attempts.map(attempt => {
            const terminal = ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'].includes(String(attempt.STATUS));
            const isLatest = Number(attempt.ATTEMPT_NO) === latestAttemptNo;
            const reconcile = canReconcile
                && String(queue.STATUS) === 'REVIEW' && terminal && isLatest
                ? '<button class="btn btn-sm btn-warning sif-aeat-reconcile" data-attempt="' +
                    esc(attempt.UUID_ATTEMPT) + '">Conciliar resultat guardat</button>'
                : '';
            const reconcileEvidence = canReconcile
                && String(queue.STATUS) === 'REVIEW'
                && String(attempt.STATUS) === 'UNCERTAIN'
                && isLatest
                && String(attempt.EVIDENCE_ID || '') !== ''
                && Number(attempt.EVIDENCE_RECONCILABLE || 0) === 1
                ? '<button class="btn btn-sm btn-outline-warning sif-aeat-reconcile-evidence ms-1" data-attempt="' +
                    esc(attempt.UUID_ATTEMPT) + '">Validar evidència i conciliar</button>'
                : '';
            const reconcileActions = reconcile || reconcileEvidence
                ? reconcile + reconcileEvidence
                : '—';
            return '<tr>' +
                '<td><code>' + esc(attempt.UUID_ATTEMPT) + '</code></td>' +
                '<td>' + esc(attempt.ATTEMPT_NO) + '</td>' +
                '<td>' + badge(attempt.STATUS) + '</td>' +
                '<td>' + esc(attempt.RESPONSE_CSV || '—') + '</td>' +
                '<td>' + esc(attempt.STARTED_AT || '—') + '</td>' +
                '<td>' + esc(attempt.FINISHED_AT || '—') + '</td>' +
                '<td class="text-end">' + reconcileActions + '</td>' +
                '</tr>';
        }).join('') : '<tr><td colspan="7" class="text-muted">No hi ha intents registrats.</td></tr>';

        const incidents = Array.isArray(data.incidents) ? data.incidents : [];
        document.getElementById('sif-aeat-incidents').innerHTML = incidents.length ? incidents.map(incident =>
            '<div class="incident" data-state="' + esc(incident.ESTAT) + '">' +
            '<div class="d-flex gap-2 align-items-center">' + badge(incident.ESTAT) +
            '<strong>' + esc(incident.TIPUS_INCIDENCIA) + '</strong></div>' +
            '<div class="small mt-1">' + esc(incident.DETAILS) + '</div>' +
            '<div class="small text-muted">' + esc(incident.CREATED_AT) + '</div></div>'
        ).join('') : '<p class="text-muted mb-0">No hi ha incidències AEAT per aquesta factura.</p>';

        detailCard.classList.remove('d-none');
        detailCard.scrollIntoView({behavior: 'smooth', block: 'start'});
    }

    async function reconcile(attemptUuid) {
        if (!currentQueueId) return;
        if (!window.confirm(
            'Aquesta acció NO tornarà a enviar el registre. ' +
            'Persistirà el resultat remot ja guardat per aquest intent. Vols continuar?'
        )) return;

        hideAlert();
        const response = await call({
            action: 'reconcile',
            queue_id: currentQueueId,
            attempt_uuid: attemptUuid,
            csrf_token: csrf
        });
        showAlert(
            'Reconciliació completada sense reenviament. Estat AEAT: ' + (response.aeat_status || '—'),
            'success'
        );
        await Promise.all([loadSummary(), loadQueue()]);
        await loadDetail(currentQueueId);
    }


    async function reconcileEvidence(attemptUuid) {
        if (!currentQueueId) return;
        if (!window.confirm(
            'Aquesta acció NO reenviarà el registre a AEAT. ' +
            'Verificarà la integritat de request/response privats, comprovarà que el request coincideix ' +
            'amb el snapshot fiscal immutable i només conciliarà si la resposta AEAT és vàlida. Vols continuar?'
        )) return;

        hideAlert();
        const response = await call({
            action: 'reconcile_evidence',
            queue_id: currentQueueId,
            attempt_uuid: attemptUuid,
            csrf_token: csrf
        });
        showAlert(
            'Evidència verificada i conciliada sense reenviament. Estat AEAT: ' +
                (response.aeat_status || '—'),
            'success'
        );
        await Promise.all([loadSummary(), loadQueue()]);
        await loadDetail(currentQueueId);
    }

    async function subsanateRecord() {
        if (!currentInvoiceUuid || !canManageRecords) return;
        const kind = document.getElementById('sif-subsanation-kind').value;
        const reason = document.getElementById('sif-subsanation-reason').value.trim();
        const summary = document.getElementById('sif-subsanation-summary').value.trim();
        if (!reason) {
            showAlert('Cal indicar el motiu de la subsanació.');
            return;
        }
        if (!window.confirm(
            'Es crearà un NOU registre fiscal de subsanació a partir del snapshot immutable de la factura. ' +
            'No s’editarà el registre anterior. Vols continuar?'
        )) return;

        const response = await call({
            action: 'subsanate_record',
            uuid_factura: currentInvoiceUuid,
            subsanation_kind: kind,
            reason,
            correction_summary: summary || null,
            csrf_token: csrf
        });
        bootstrap.Modal.getInstance(document.getElementById('sif-aeat-subsanation-modal'))?.hide();
        showAlert(
            'Nou registre de subsanació creat. Ordre fiscal: ' + esc(response.fiscal_order || '—'),
            'success'
        );
        document.getElementById('sif-aeat-subsanation-form').reset();
        await Promise.all([loadSummary(), loadQueue()]);
        await loadDetail(currentQueueId);
    }

    async function cancelRecord() {
        if (!currentInvoiceUuid || !canManageRecords) return;
        const mode = document.getElementById('sif-cancellation-mode').value;
        const reason = document.getElementById('sif-cancellation-reason').value.trim();
        if (!reason) {
            showAlert('Cal indicar el motiu de l’anul·lació.');
            return;
        }
        if (!window.confirm(
            'Es crearà un NOU registre fiscal d’anul·lació. Aquesta acció no crea una factura rectificativa. ' +
            'Confirma que el cas ha estat classificat correctament.'
        )) return;

        const response = await call({
            action: 'cancel_record',
            uuid_factura: currentInvoiceUuid,
            cancellation_mode: mode,
            reason,
            csrf_token: csrf
        });
        bootstrap.Modal.getInstance(document.getElementById('sif-aeat-cancellation-modal'))?.hide();
        showAlert(
            'Registre d’anul·lació creat. Ordre fiscal: ' + esc(response.fiscal_order || '—'),
            'success'
        );
        document.getElementById('sif-aeat-cancellation-form').reset();
        await Promise.all([loadSummary(), loadQueue()]);
        await loadDetail(currentQueueId);
    }

    async function showPreflight() {
        hideAlert();
        const response = await call({action: 'preflight'});
        const data = response.data || {};
        const checks = data.checks || {};
        const rows = Object.entries(checks).map(([key, value]) =>
            '<tr><td><code>' + esc(key) + '</code></td><td>' +
            (value === true ? badge('ACCEPTED') : badge('REJECTED')) + '</td></tr>'
        ).join('');
        document.getElementById('sif-aeat-preflight-body').innerHTML =
            '<div class="mb-3">' + (data.ready === true
                ? '<div class="alert alert-success">Preflight preparat.</div>'
                : '<div class="alert alert-warning">Preflight no preparat. No s\'ha de forçar cap enviament.</div>') +
            '</div><div class="table-responsive"><table class="table table-sm"><tbody>' + rows + '</tbody></table></div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('sif-aeat-preflight-modal')).show();
    }

    async function refreshAll() {
        hideAlert();
        try {
            await Promise.all([loadSummary(), loadQueue()]);
        } catch (error) {
            showAlert(error.message || 'No s’ha pogut carregar el panell AEAT');
        }
    }

    queueBody.addEventListener('click', event => {
        const button = event.target.closest('.sif-aeat-detail-btn');
        if (button) loadDetail(button.dataset.id).catch(error => showAlert(error.message));
    });

    document.getElementById('sif-aeat-attempts').addEventListener('click', event => {
        const evidenceButton = event.target.closest('.sif-aeat-reconcile-evidence');
        if (evidenceButton) {
            reconcileEvidence(evidenceButton.dataset.attempt).catch(error => showAlert(error.message));
            return;
        }
        const button = event.target.closest('.sif-aeat-reconcile');
        if (button) reconcile(button.dataset.attempt).catch(error => showAlert(error.message));
    });

    document.getElementById('sif-aeat-subsanation-form').addEventListener('submit', event => {
        event.preventDefault();
        subsanateRecord().catch(error => showAlert(error.message));
    });
    document.getElementById('sif-aeat-cancellation-form').addEventListener('submit', event => {
        event.preventDefault();
        cancelRecord().catch(error => showAlert(error.message));
    });

    document.getElementById('sif-aeat-status').addEventListener('change', () => {
        loadQueue().catch(error => showAlert(error.message));
    });
    document.getElementById('sif-aeat-refresh').addEventListener('click', refreshAll);
    document.getElementById('sif-aeat-preflight').addEventListener('click', () => {
        showPreflight().catch(error => showAlert(error.message));
    });
    document.getElementById('sif-aeat-close-detail').addEventListener('click', () => {
        detailCard.classList.add('d-none');
        currentQueueId = null;
        currentInvoiceUuid = null;
        canManageRecords = false;
    });

    refreshAll();

    const deepQueueId = new URLSearchParams(window.location.search).get('queue_id') || '';
    if (/^\d+$/.test(deepQueueId) && Number(deepQueueId) > 0) {
        loadDetail(Number(deepQueueId)).catch(error => showAlert(error.message));
    }
})();
