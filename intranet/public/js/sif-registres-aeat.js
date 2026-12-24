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

    const esc = (value) => {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    };

    const badge = (status) => {
        const value = String(status || '—').toUpperCase();
        const cls = {
            SENT: 'text-bg-secondary',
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

    // La cua SENT indica remissió processada, no acceptació fiscal.
    // L'acceptació es consulta separadament a ESTAT_AEAT.
    const queueBadge = (status) => {
        const rendered = badge(status);
        if (String(status || '').toUpperCase() !== 'SENT') return rendered;
        return rendered + '<small class="text-muted d-block">Tramesa processada; no implica acceptació AEAT.</small>';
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
                '<td>' + queueBadge(row.STATUS) + '</td>' +
                '<td>' + esc(row.ATTEMPTS) + '</td>' +
                '<td>' + esc(error) + '</td>' +
                '<td>' + esc(date) + '</td>' +
                '<td class="text-end"><button class="btn btn-sm btn-outline-primary sif-aeat-detail-btn" data-id="' +
                    esc(row.ID) + '">Veure</button></td>' +
                '</tr>';
        }).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">No hi ha registres.</td></tr>';
    }

    // Signed MySQL BIGINT IDs must never be passed through an imprecise JS Number.
    const queueIdText = value => {
        if (typeof value === 'number') {
            if (!Number.isSafeInteger(value) || value < 1) return null;
            return String(value);
        }
        if (typeof value !== 'string') return null;
        const raw = value.trim();
        if (!/^[0-9]+$/.test(raw)) return null;
        const digits = raw.replace(/^0+/, '');
        const mysqlBigIntMax = '9223372036854775807';
        if (digits === '' || digits.length > mysqlBigIntMax.length
            || (digits.length === mysqlBigIntMax.length && digits > mysqlBigIntMax)
        ) return null;
        return digits;
    };

    async function loadDetail(queueId) {
        const exactQueueId = queueIdText(queueId);
        if (exactQueueId === null) {
            currentQueueId = null;
            showAlert('Identificador de cua AEAT invàlid.', 'warning');
            return;
        }
        hideAlert();
        const response = await call({action: 'detail', queue_id: exactQueueId});
        const data = response.data || {};
        const queue = data.queue || {};
        const record = data.record || {};
        const canReconcile = response.capabilities?.reconcile === true;
        currentQueueId = exactQueueId;

        document.getElementById('sif-aeat-detail-summary').innerHTML = [
            ['Queue', queue.ID],
            ['Factura', queue.NUM_VISIBLE || queue.UUID_FACTURA],
            ['Estat cua', queueBadge(queue.STATUS), true],
            ['Ordre fiscal', queue.FISCAL_ORDER],
            ['Estat AEAT', badge(record.ESTAT_AEAT), true],
            ['Hash registre', record.HASH_FACT],
            ['Error operatiu', queue.LAST_ERROR]
        ].map(([label, value, html]) =>
            '<div class="col-md-4"><div class="small text-muted">' + esc(label) + '</div><div>' +
            (html ? value : '<code>' + esc(value || '—') + '</code>') + '</div></div>'
        ).join('');

        const attempts = Array.isArray(data.attempts) ? data.attempts : [];
        // Match the PHP fail-closed contract: MySQL INT can arrive as a decimal
        // string or JS integer. Number('2e0'), Number('2.0') and Number(null)
        // must never authorize an operator action on ambiguous fiscal data.
        const validAttemptNo = value => {
            if (typeof value !== 'string' && !(typeof value === 'number' && Number.isSafeInteger(value))) {
                return null;
            }
            const text = String(value).trim();
            if (!/^[0-9]+$/.test(text)) return null;
            const number = Number(text);
            return Number.isSafeInteger(number) && number > 0 ? number : null;
        };
        const attemptNumbers = attempts.map(attempt => validAttemptNo(attempt.ATTEMPT_NO));
        const malformedAttempt = attemptNumbers.some(no => no === null);
        const latestAttemptNo = !malformedAttempt && attemptNumbers.length
            ? Math.max(...attemptNumbers) : null;
        // Never expose reconciliation buttons for corrupt attempts or a tie
        // on the maximum. The backend independently enforces this under lock.
        const latestMatches = malformedAttempt ? [] : attemptNumbers.filter(no => no === latestAttemptNo);
        const uniqueLatest = latestAttemptNo !== null && latestMatches.length === 1;
        if (malformedAttempt) {
            showAlert('Hi ha números d’intent AEAT invàlids. Cal revisar el ledger abans de conciliar.', 'warning');
        } else if (latestMatches.length > 1) {
            showAlert('Hi ha més d’un intent amb el número màxim. Cal revisar el ledger abans de conciliar.', 'warning');
        }
        document.getElementById('sif-aeat-attempts').innerHTML = attempts.length ? attempts.map(attempt => {
            const terminal = ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'].includes(String(attempt.STATUS));
            const isLatest = uniqueLatest && validAttemptNo(attempt.ATTEMPT_NO) === latestAttemptNo;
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
                '<td><code>' + esc(attempt.ENVIRONMENT || '—') + '</code></td>' +
                '<td><code>' + esc(attempt.RELEASE_ID || '—') + '</code></td>' +
                '<td>' + esc(attempt.RESPONSE_CSV || '—') + '</td>' +
                '<td>' + esc(attempt.STARTED_AT || '—') + '</td>' +
                '<td>' + esc(attempt.FINISHED_AT || '—') + '</td>' +
                '<td class="text-end">' + reconcileActions + '</td>' +
                '</tr>';
        }).join('') : '<tr><td colspan="9" class="text-muted">No hi ha intents registrats.</td></tr>';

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

    async function showPreflight() {
        hideAlert();
        const response = await call({action: 'preflight'});
        const data = response.data || {};
        const checks = data.checks || {};
        const requiredChecks = new Set(Array.isArray(data.required_checks) ? data.required_checks : []);
        const rows = Object.entries(checks).map(([key, value]) => {
            const state = value === true ? 'ACCEPTED' : (requiredChecks.has(key) ? 'REJECTED' : 'N/A');
            return '<tr><td><code>' + esc(key) + '</code></td><td>' +
                badge(state) + '</td></tr>';
        }).join('');
        // queue_alerts and queue_head are read-only, redacted API projections.
        // Never treat readiness as AEAT acceptance or permission to resend.
        const queueAlerts = Array.isArray(data.queue_alerts) ? data.queue_alerts : null;
        const alertItems = queueAlerts === null
            ? '<p class="text-muted">Diagnòstic operatiu de la cua no disponible.</p>'
            : queueAlerts.length
                ? '<ul class="list-group mb-3">' + queueAlerts.map(code =>
                    '<li class="list-group-item list-group-item-warning"><code>' + esc(code) + '</code></li>'
                ).join('') + '</ul>'
                : '<p class="text-muted">No hi ha alertes operatives retornades.</p>';
        const head = data.queue_head && typeof data.queue_head === 'object'
            && !Array.isArray(data.queue_head) ? data.queue_head : null;
        const headDetail = head
            ? '<p>Capçal de cua: <strong>' + badge(head.status) +
                '</strong> · ID <code>' + esc(head.queue_id) +
                '</code> · Intents <code>' + esc(head.attempts) +
                '</code></p>'
            : '<p class="text-muted">Cap capçal pendent informat.</p>';
        const pausedNotice = data.aeat_send_enabled === false
            ? '<div class="alert alert-info">Enviament AEAT pausat voluntàriament. Els registres pendents es conserven; les incidències i conciliacions continuen visibles.</div>'
            : '';
        document.getElementById('sif-aeat-preflight-body').innerHTML =
            '<div class="mb-3">' + (data.technical_ready === true
                ? '<div class="alert alert-success">Preparació tècnica correcta.</div>'
                : '<div class="alert alert-warning">Preparació tècnica no confirmada.</div>') +
            (data.aeat_send_enabled === false
                ? pausedNotice
                : data.aeat_send_enabled === true
                    ? '<div class="alert alert-info">Flag d’enviament fiscal activat. No autoritza cap remissió per si sol.</div>'
                    : '<div class="alert alert-warning">Estat del flag d’enviament fiscal desconegut.</div>') +
            (data.ready_to_send === true && data.technical_ready === true && data.aeat_send_enabled === true
                ? '<p>Preflight satisfet; no implica acceptació AEAT ni autoritza reenviaments.</p>'
                : '<p>No es pot considerar el sistema preparat per enviar.</p>') +
            '</div><div class="table-responsive"><table class="table table-sm"><tbody>' + rows +
            '</tbody></table></div><h3 class="h6 mt-3">Bloquejos de cua AEAT</h3>' +
            alertItems + headDetail;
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
    });

    refreshAll();

    const deepQueueId = new URLSearchParams(window.location.search).get('queue_id') || '';
    if (deepQueueId !== '') {
        loadDetail(deepQueueId).catch(error => showAlert(error.message));
    }
})();
