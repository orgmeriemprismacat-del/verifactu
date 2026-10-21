(() => {
    'use strict';

    const app = document.getElementById('incident-app');
    if (!app) return;

    const csrf = app.dataset.csrf || '';
    const canManage = app.dataset.canManage === '1';
    const durablePrepare = app.dataset.durablePrepare === '1';
    const endpoint = './actions.php';
    const intranetBaseUrl = String(app.dataset.intranetBase || '').replace(/\/+$/, '');
    const intranetUrl = path => {
        if (!intranetBaseUrl) throw new Error('No hi ha una intranet configurada per aquest entorn.');
        const normalizedPath = String(path || '').startsWith('/') ? String(path) : '/' + String(path || '');
        return intranetBaseUrl + normalizedPath;
    };
    const rows = document.getElementById('incident-rows');
    const summaryBox = document.getElementById('summary');
    const detail = document.getElementById('detail');
    const alertBox = document.getElementById('alert');
    let currentIncidentId = null;
    let detailRequestSerial = 0;
    let mutationInFlight = false;
    // Never permit a new command before a successful actor-bound server check.
    let durableServerBlocked = durablePrepare && canManage;
    let durableStatusSerial = 0;
    let mutationNeedsReview = durableServerBlocked;
    let reviewIncidentId = null;
    // Only opaque command identity is stored, never notes, evidence or payload.
    // This guard survives reloads within the same authenticated panel session.
    const pendingScope = String(app.dataset.pendingScope || '');
    const pendingKey = /^[a-f0-9]{32}$/.test(pendingScope)
        ? 'sif:incident:pending:v1:' + pendingScope : null;
    let pendingOperation = null;
    let pendingStorageError = null;
    const commandTypes = {
        assign: 'ASSIGN', evidence: 'ADD_EVIDENCE',
        resolve: 'RESOLVE', dismiss: 'DISMISS', reopen: 'REOPEN'
    };
    const pendingNamespace = 'sif:incident:pending:v1:';

    function foreignPendingKeys() {
        // Do not interpret another session's pending command as an empty tab.
        // Enumerate only names: contents are parsed only during a read-only,
        // actor-authorized recovery through the SIF journal.
        try {
            const length = sessionStorage.length;
            if (!Number.isSafeInteger(length) || length < 0
                || typeof sessionStorage.key !== 'function') {
                throw new Error('Storage inventory unsupported');
            }
            const keys = [];
            for (let i = 0; i < length; i++) {
                const key = sessionStorage.key(i);
                if (typeof key !== 'string') throw new Error('Invalid storage inventory');
                if (key.startsWith(pendingNamespace) && key !== pendingKey) keys.push(key);
            }
            return keys;
        } catch (_) {
            throw new Error('No es pot revisar l’emmagatzematge de comandes SIF.');
        }
    }

    function assertNoOtherSessionPending() {
        if (foreignPendingKeys().length > 0) {
            throw new Error('Hi ha una operació d’una altra sessió SIF pendent de conciliar. '
                + 'No es poden enviar comandes noves.');
        }
    }

    function parsePendingOperation(value) {
        let record;
        try { record = JSON.parse(value); }
        catch (_) { throw new Error('Estat de recuperació corrupte: cal revisió manual.'); }
        if (!record || record.version !== 1
            || !Number.isSafeInteger(record.incident_id) || record.incident_id < 1
            || !Object.hasOwn(commandTypes, record.action)
            || typeof record.correlation_id !== 'string'
            || !/^[0-9a-f-]{36}$/i.test(record.correlation_id)
            || typeof record.idempotency_key !== 'string'
            || record.idempotency_key !==
                'PANEL|' + record.action.toUpperCase() + '|' + record.incident_id
                    + '|' + record.correlation_id) {
            throw new Error('Estat de recuperació invàlid: no es pot repetir l’operació.');
        }
        return record;
    }

    function readPendingOperation() {
        if (!canManage) return null;
        if (pendingKey === null) throw new Error('No es pot verificar la sessió de recuperació.');
        assertNoOtherSessionPending();
        let value;
        try { value = sessionStorage.getItem(pendingKey); }
        catch (_) { throw new Error('No es pot accedir a l’estat local de recuperació.'); }
        if (value === null) return null;
        return parsePendingOperation(value);
    }

    function persistPendingOperation(operation) {
        if (!pendingKey) throw new Error('La recuperació segura no està disponible per a aquesta sessió.');
        assertNoOtherSessionPending();
        const record = {
            version: 1,
            incident_id: operation.incident_id,
            action: operation.action,
            correlation_id: operation.correlation_id,
            idempotency_key: operation.idempotency_key
        };
        const encoded = JSON.stringify(record);
        try {
            if (sessionStorage.getItem(pendingKey) !== null) {
                throw new Error('Ja hi ha una operació pendent de revisió.');
            }
            sessionStorage.setItem(pendingKey, encoded);
            if (sessionStorage.getItem(pendingKey) !== encoded) {
                throw new Error('No es pot acreditar la persistència de la comanda.');
            }
        } catch (_) {
            throw new Error('No s’ha desat la identitat de la comanda. No s’ha enviat cap mutació.');
        }
        pendingOperation = record;
        mutationNeedsReview = true;
        reviewIncidentId = record.incident_id;
    }

    function clearPendingOperation() {
        if (!pendingOperation || !pendingKey) return false;
        try {
            // An unrelated unresolved session must never cause us to erase
            // this session's forensic marker before confirming its custody.
            assertNoOtherSessionPending();
            sessionStorage.removeItem(pendingKey);
            if (sessionStorage.getItem(pendingKey) !== null) return false;
            assertNoOtherSessionPending();
        } catch (_) { return false; }
        pendingOperation = null;
        // A local journal receipt must not release an unrelated server-side
        // PREPARED command that is still awaiting independent reconciliation.
        mutationNeedsReview = durableServerBlocked;
        if (!durableServerBlocked) reviewIncidentId = null;
        return true;
    }

    function confirmedRecovery(record, status) {
        return status && status.ok === true
            && status.recovery_status === 'RECORDED'
            && status.retry_authorized === false
            && status.incident_id === record.incident_id
            && status.command_action === record.action
            && typeof status.uuid_action === 'string'
            && status.uuid_action.trim() !== '';
    }

    async function recoverReadOnly(record) {
        return call({
            action: 'recover',
            incident_id: record.incident_id,
            command_action: record.action,
            correlation_id: record.correlation_id,
            idempotency_key: record.idempotency_key
        });
    }

    async function reconcilePendingOperation() {
        if (!pendingOperation) return false;
        const record = pendingOperation;
        const status = await recoverReadOnly(record);
        return confirmedRecovery(record, status) && clearPendingOperation();
    }

    async function reconcilePreviousSessionPending() {
        // Called ONLY when a new session saw another scope's marker.
        // Another actor's command cannot be confirmed by the server; a
        // missing/unconfirmed row is NEVER grounds to create a fresh key.
        if (!canManage || pendingKey === null) return false;
        const foreign = foreignPendingKeys();
        if (foreign.length === 0) return false;
        for (const key of foreign) {
            const raw = sessionStorage.getItem(key);
            if (typeof raw !== 'string') return false;
            const record = parsePendingOperation(raw);
            const response = await recoverReadOnly(record);
            if (!confirmedRecovery(record, response)) return false;
            // Clear exactly the confirmed old marker, never a different
            // actor's or an unconfirmed marker. No mutation POST is sent.
            sessionStorage.removeItem(key);
            if (sessionStorage.getItem(key) !== null) return false;
        }
        // Do not unlock unless a fresh inventory AND the current scope can
        // both be read successfully after old markers were confirmed.
        const owned = readPendingOperation();
        pendingOperation = owned;
        if (owned) reviewIncidentId = owned.incident_id;
        else if (!durableServerBlocked) reviewIncidentId = null;
        mutationNeedsReview = owned !== null || durableServerBlocked;
        pendingStorageError = null;
        return true;
    }

    if (canManage) {
        try {
            pendingOperation = readPendingOperation();
            if (pendingOperation) {
                mutationNeedsReview = true;
                reviewIncidentId = pendingOperation.incident_id;
            }
        } catch (error) {
            mutationNeedsReview = true;
            pendingStorageError = error;
        }
    }

    const esc = value => {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    };

    const uid = () => {
        if (!window.crypto || typeof crypto.getRandomValues !== 'function') {
            throw new Error('Aquest navegador no disposa d’un generador criptogràfic segur.');
        }
        if (typeof crypto.randomUUID === 'function') {
            return crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [
            hex.slice(0, 8),
            hex.slice(8, 12),
            hex.slice(12, 16),
            hex.slice(16, 20),
            hex.slice(20)
        ].join('-');
    };

    const badge = (value, kind = 'status') => {
        const text = String(value || '—').toUpperCase();
        const cls = kind === 'severity'
            ? ({CRITICAL: 'critical', HIGH: 'high', MEDIUM: 'medium', LOW: 'low'}[text] || 'neutral')
            : ({OPEN: 'open', IN_PROGRESS: 'progress', RESOLVED: 'resolved', DISMISSED: 'dismissed'}[text] || 'neutral');
        return '<span class="badge ' + cls + '">' + esc(text) + '</span>';
    };

    async function rawCall(payload) {
        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrf
            },
            body: JSON.stringify(payload)
        });
        const json = await response.json().catch(() => ({ok: false, error: 'Resposta JSON no vàlida'}));
        if (!response.ok || !json || Array.isArray(json) || json.ok !== true) {
            const message = json && typeof json.error === 'string' ? json.error : 'Operació SIF fallida';
            const error = new Error(message);
            error.status = response.status;
            throw error;
        }
        return json;
    }

    async function call(payload) {
        if (durablePrepare && Object.hasOwn(commandTypes, payload.action)) {
            // Same immutable payload: reserve it durably before sending the
            // mutation. No automatic replay; failures keep the local marker.
            const receipt = await rawCall({action: 'prepare', command: payload});
            // A duplicate reservation is NOT proof that the previous command
            // was never dispatched or is not still committing. Even an exact
            // byte-for-byte replay may not issue a second mutation POST.
            if (receipt.prepared !== true || receipt.reused !== false
                || receipt.retry_authorized !== false) {
                throw new Error('La preparació durable no és nova ni inequívoca. '
                    + 'No s’ha enviat la mutació; reviseu la comanda anterior.');
            }
        }
        return rawCall(payload);
    }

    function showAlert(message, type = 'error') {
        alertBox.textContent = message;
        alertBox.className = 'alert ' + type;
    }

    function hideAlert() {
        alertBox.textContent = '';
        alertBox.className = 'alert hidden';
    }

    // Selectively adapted from PR #236: capture form before asynchronous dispatch,
    // retain backend errors and distinguish an accepted write from a failed refresh.
    // The acknowledgement must be visible in the append-only journal of the
    // exact incident submitted, not merely on the currently selected detail.
    async function verifyMutationReceipt(incidentId, actionUuid) {
        const view = await call({action: 'view', incident_id: incidentId});
        if (!view || !view.incident || Number(view.incident.ID) !== incidentId
            || !Array.isArray(view.actions) || !view.actions.some(action =>
                action && typeof action.UUID_ACTION === 'string'
                && action.UUID_ACTION.toLowerCase() === actionUuid.toLowerCase()
                && (!pendingOperation || (
                    pendingOperation.incident_id === incidentId
                    && action.CORRELATION_ID === pendingOperation.correlation_id
                    && action.ACTION_TYPE === commandTypes[pendingOperation.action]
                )))) {
            throw new Error('L’acció no es pot confirmar a l’historial de la incidència original.');
        }
        return true;
    }

    async function runMutation(task, successMessage, resetForm = null) {
        // Do not send parallel mutations with fresh idempotency keys from a
        // double click; after an ambiguous result the operator must reload
        // authoritative state before creating another command.
        if (mutationInFlight) return;
        if (mutationNeedsReview) {
            showAlert(pendingStorageError
                ? pendingStorageError.message
                : 'Hi ha una operació amb resultat pendent de comprovar. Actualitzeu el panell; no genereu una clau nova.');
            return;
        }
        mutationInFlight = true;
        const requestedIncidentId = currentIncidentId;
        let writeAcknowledged = false;
        let requestStarted = false;
        hideAlert();
        try {
            // The task constructs/persists the command synchronously before
            // creating the fetch promise. A local exception before that point
            // (e.g. missing crypto) is NOT an uncertain server-side mutation.
            const request = task();
            requestStarted = true;
            const result = await request;
            // A successful HTTP envelope alone is not a committed journal
            // acknowledgement. UC-081 returns the action UUID and incident ID.
            if (!result || !Number.isSafeInteger(Number(result.incident_id))
                || Number(result.incident_id) !== requestedIncidentId
                || typeof result.uuid_action !== 'string' || result.uuid_action.trim() === '') {
                throw new Error('La resposta SIF no acredita l’acció registrada.');
            }
            writeAcknowledged = true;
            await verifyMutationReceipt(requestedIncidentId, result.uuid_action);
            if (await refreshAll()) {
                if (pendingOperation && !clearPendingOperation()) {
                    throw new Error('L’acció consta al journal, però no es pot alliberar el bloqueig de recuperació.');
                }
                // Never treat a local receipt as authority to clear another
                // unresolved actor-scoped server reservation.
                if (durableServerBlocked) {
                    throw new Error('El journal confirma l’acció local, però el servidor conserva una comanda pendent de conciliació.');
                }
                if (resetForm) resetForm.reset();
                mutationNeedsReview = false;
                reviewIncidentId = null;
                const notice = currentIncidentId !== requestedIncidentId
                    ? 'Operació de la incidència #' + requestedIncidentId
                        + ' confirmada al journal; ara esteu consultant una altra incidència.'
                    : successMessage;
                showAlert(notice, 'success');
            } else {
                mutationNeedsReview = true;
                reviewIncidentId = requestedIncidentId;
                showAlert('Operació registrada, però no s’ha pogut actualitzar el panell. Refresqueu aquesta incidència abans de repetir cap acció.');
            }
        } catch (error) {
            // 409 = stale lifecycle; 5xx, malformed success, JSON errors and
            // transport failures may be post-commit. No automatic retry.
            // A readback 401/403 after a successful write is NOT evidence
            // that the write was denied. Only a denial from the write phase
            // can safely bypass the mandatory review of the original incident.
            const definiteDenial = !writeAcknowledged
                && [400, 401, 403, 404, 422].includes(error?.status);
            // Once prepared durably, even a 4xx does not justify erasing the
            // original identity. Only server reconciliation can free it.
            if (definiteDenial && pendingOperation && !durablePrepare) {
                if (!clearPendingOperation()) mutationNeedsReview = true;
            } else if (!definiteDenial
                && (requestStarted || pendingOperation || pendingStorageError)) {
                mutationNeedsReview = true;
                reviewIncidentId = requestedIncidentId;
            }
            showAlert((error instanceof Error ? error.message : 'Operació SIF fallida.')
                + (mutationNeedsReview ? ' Cal actualitzar el panell i revisar l’estat abans de repetir-la.' : ''));
        } finally {
            mutationInFlight = false;
        }
    }

    // Summary and list shapes are authoritative SIF contracts, not optional
    // presentation hints. Missing fields must never turn into a fake zero.
    function validSummary(data) {
        const count = value => Number.isSafeInteger(value) && value >= 0;
        if (!data || typeof data !== 'object' || Array.isArray(data)
            || !count(data.total) || !count(data.open_total)
            || !count(data.critical_open) || data.critical_open > data.open_total
            || !data.by_status || typeof data.by_status !== 'object'
            || Array.isArray(data.by_status)) return false;
        const counts = Object.values(data.by_status);
        const sum = counts.reduce((total, value) => total + value, 0);
        return counts.every(count)
            && Number.isSafeInteger(sum) && sum === data.total
            && (data.by_status.OPEN ?? 0) + (data.by_status.IN_PROGRESS ?? 0) === data.open_total;
    }

    function validList(response) {
        return response && Number.isSafeInteger(response.count)
            && Array.isArray(response.incidents)
            && response.count === response.incidents.length
            && response.incidents.every(row => row !== null
                && typeof row === 'object' && !Array.isArray(row)
                && Number.isSafeInteger(Number(row.ID)) && Number(row.ID) > 0);
    }

    async function loadSummary() {
        const response = await call({action: 'summary'});
        const data = response.summary;
        if (!validSummary(data)) throw new Error('Resum d’incidències SIF incomplet o incoherent.');
        const statuses = data.by_status;
        const metrics = [
            ['Obertes', data.open_total || 0],
            ['Crítiques obertes', data.critical_open || 0],
            ['OPEN', statuses.OPEN || 0],
            ['IN_PROGRESS', statuses.IN_PROGRESS || 0],
            ['RESOLVED', statuses.RESOLVED || 0],
            ['DISMISSED', statuses.DISMISSED || 0]
        ];
        summaryBox.innerHTML = metrics.map(([label, value]) =>
            '<article class="metric"><span>' + esc(label) + '</span><strong>' + esc(value) + '</strong></article>'
        ).join('');
    }

    async function loadList() {
        const filters = {
            status: document.getElementById('filter-status').value || null,
            severity: document.getElementById('filter-severity').value || null,
            type: document.getElementById('filter-type').value.trim() || null,
            assignee_id: document.getElementById('filter-assignee').value.trim() || null
        };
        const response = await call({action: 'list', filters, limit: 100});
        if (!validList(response)) throw new Error('Llistat d’incidències SIF incomplet o incoherent.');
        const incidents = response.incidents;
        rows.innerHTML = incidents.length ? incidents.map(item => {
            const resource = item.RESOURCE_TYPE
                ? esc(item.RESOURCE_TYPE) + '<br><code>' + esc(item.RESOURCE_ID || '—') + '</code>'
                : (item.UUID_FACTURA ? 'INVOICE<br><code>' + esc(item.UUID_FACTURA) + '</code>' : '—');
            return '<tr>' +
                '<td><strong>#' + esc(item.ID) + '</strong></td>' +
                '<td>' + badge(item.SEVERITY, 'severity') + '</td>' +
                '<td>' + badge(item.ESTAT) + '</td>' +
                '<td>' + esc(item.TIPUS_INCIDENCIA) + '</td>' +
                '<td>' + resource + '</td>' +
                '<td>' + esc(item.ASSIGNED_TO || '—') + '</td>' +
                '<td>' + esc(item.UPDATED_AT || item.CREATED_AT || '—') + '</td>' +
                '<td><button class="button small view" data-id="' + esc(item.ID) + '">Veure</button></td>' +
                '</tr>';
        }).join('') : '<tr><td colspan="8" class="empty-cell">No hi ha incidències amb aquests filtres.</td></tr>';
    }

    async function loadDetail(id) {
        const requestedId = Number(id);
        if (!Number.isSafeInteger(requestedId) || requestedId < 1) {
            throw new Error('Identificador d’incidència invàlid.');
        }
        const serial = ++detailRequestSerial;
        if (currentIncidentId !== requestedId) {
            // A new selection is not active until SIF confirms its identity.
            // Otherwise the prior incident could be mutated while loading.
            currentIncidentId = null;
            detail.classList.add('hidden');
        }
        const response = await call({action: 'view', incident_id: requestedId});
        // A slow response to a previous selection may not replace the active
        // incident, since the next mutation uses currentIncidentId.
        if (serial !== detailRequestSerial) return false;
        const incident = response.incident;
        if (!incident || Number(incident.ID) !== requestedId
            || !Array.isArray(response.actions)) {
            throw new Error('Detall d’incidència SIF incomplet o incoherent.');
        }
        const actions = response.actions;
        currentIncidentId = requestedId;

        document.getElementById('detail-id').textContent = '#' + currentIncidentId;
        document.getElementById('detail-meta').textContent =
            (incident.UUID_INCIDENT || '') + ' · ' + (incident.CORRELATION_ID || 'sense correlació');

        const fields = [
            ['Estat', badge(incident.ESTAT), true],
            ['Prioritat', badge(incident.SEVERITY, 'severity'), true],
            ['Tipus', incident.TIPUS_INCIDENCIA],
            ['Responsable', incident.ASSIGNED_TO || '—'],
            ['Origen', [incident.SOURCE_TYPE, incident.SOURCE_ID].filter(Boolean).join(' / ') || '—'],
            ['Recurs', [incident.RESOURCE_TYPE, incident.RESOURCE_ID].filter(Boolean).join(' / ') || incident.UUID_FACTURA || '—'],
            ['Creat', incident.CREATED_AT || '—'],
            ['Actualitzat', incident.UPDATED_AT || '—'],
            ['Detall', incident.DETAILS || '—'],
            ['Criteri tancament', incident.CLOSURE_CRITERIA || '—'],
            ['Resolució', incident.RESOLUTION_NOTES || '—']
        ];
        document.getElementById('detail-fields').innerHTML = fields.map(([label, value, html]) =>
            '<div><span class="label">' + esc(label) + '</span><div>' + (html ? value : esc(value)) + '</div></div>'
        ).join('');

        const repairLinks = [];
        const uuidFactura = String(incident.UUID_FACTURA || '');
        if (/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(uuidFactura)) {
            repairLinks.push(
                '<a class="button ghost" target="_blank" rel="noopener noreferrer" href="' +
                intranetUrl('/alumnes-factura.php?uuid_factura=' + encodeURIComponent(uuidFactura)) +
                '">Obrir factura SIF</a>'
            );
        }

        const resourceType = String(incident.RESOURCE_TYPE || '').toUpperCase();
        const resourceId = String(incident.RESOURCE_ID || '');
        if (resourceType === 'FISCAL_QUEUE' && /^\d+$/.test(resourceId) && Number(resourceId) > 0) {
            repairLinks.push(
                '<a class="button ghost" target="_blank" rel="noopener noreferrer" href="' +
                intranetUrl('/sif-registres-aeat.php?queue_id=' + encodeURIComponent(resourceId)) +
                '">Obrir registre AEAT</a>'
            );
        }

        const repairContainer = document.getElementById('repair-links');
        repairContainer.innerHTML = repairLinks.length
            ? '<div class="muted">Accés al cas corrector</div><div class="repair-actions">' + repairLinks.join('') + '</div>'
            : '';

        document.getElementById('timeline').innerHTML = actions.length ? actions.map(action => {
            let evidence = '—';
            if (action.EVIDENCE_JSON) {
                try { evidence = JSON.stringify(JSON.parse(action.EVIDENCE_JSON)); } catch (_) { evidence = action.EVIDENCE_JSON; }
            }
            return '<article class="timeline-item">' +
                '<div><strong>' + esc(action.ACTION_TYPE) + '</strong> ' + badge(action.NEW_STATUS) + '</div>' +
                '<div class="muted">' + esc(action.CREATED_AT) + ' · ' + esc(action.ACTOR_ID || 'sistema') + '</div>' +
                '<div>' + esc(action.DETAILS || '') + '</div>' +
                '<code>' + esc(evidence) + '</code>' +
                '</article>';
        }).join('') : '<p class="muted">Encara no hi ha accions registrades.</p>';

        if (canManage) {
            const assignee = document.querySelector('#assign-form [name="assignee_id"]');
            const severity = document.querySelector('#assign-form [name="severity"]');
            if (assignee) assignee.value = incident.ASSIGNED_TO || '';
            if (severity && incident.SEVERITY) severity.value = incident.SEVERITY;
        }

        detail.classList.remove('hidden');
        detail.scrollIntoView({behavior: 'smooth', block: 'start'});
        return true;
    }

    function operationBase(action) {
        const operationId = uid();
        const command = {
            action,
            incident_id: currentIncidentId,
            correlation_id: operationId,
            idempotency_key: 'PANEL|' + action.toUpperCase() + '|' + currentIncidentId + '|' + operationId
        };
        // Persist before fetch; if storage is unavailable, do not send.
        persistPendingOperation(command);
        return command;
    }

    async function refreshAll() {
        hideAlert();
        let statusSerial = null;
        try {
            if (durablePrepare && canManage) {
                statusSerial = ++durableStatusSerial;
                // Fail closed on failed, malformed or unavailable status.
                durableServerBlocked = true;
                mutationNeedsReview = true;
                const durable = await rawCall({action: 'prepared_status'});
                // A previous read finishing after a newer one cannot reset
                // the current server review lock to an obsolete READY.
                if (statusSerial !== durableStatusSerial) return false;
                if (durable.retry_authorized !== false
                    || !['READY', 'REVIEW_REQUIRED'].includes(durable.status)) {
                    throw new Error('La revisió durable del SIF no és concloent.');
                }
                durableServerBlocked = durable.status === 'REVIEW_REQUIRED';
                mutationNeedsReview = durableServerBlocked || pendingOperation !== null || pendingStorageError !== null;
                if (durableServerBlocked) {
                    reviewIncidentId = durable.incident_id || reviewIncidentId;
                    showAlert('Hi ha una comanda registrada al servidor sense confirmació final. '
                        + 'No es permet cap ordre nova fins a la conciliació.');
                } else if (!pendingOperation && !pendingStorageError) {
                    reviewIncidentId = null;
                }
            }
            await Promise.all([loadSummary(), loadList()]);
            let detailConfirmed = false;
            if (currentIncidentId) detailConfirmed = await loadDetail(currentIncidentId);
            // After an ambiguous mutation, re-reading a different incident
            // (or no detail) cannot clear the review gate.
            if (pendingStorageError) {
                // This can clear a *recorded* command from a previous login
                // by asking the SIF as the current authenticated actor.
                // Never unlock an unrecorded or another actor's command.
                if (await reconcilePreviousSessionPending()) {
                    if (pendingOperation) {
                        showAlert('Les comandes de la sessió anterior consten al SIF, '
                            + 'però encara hi ha una comanda pendent de la sessió actual. '
                            + 'Continueu la conciliació abans d’actuar.');
                    } else if (durableServerBlocked) {
                        showAlert('S’ha confirmat l’acció anterior, però una altra reserva del servidor '
                            + 'continua pendent de revisió. Les mutacions segueixen bloquejades.');
                    } else {
                        showAlert('Operacions de la sessió anterior confirmades al SIF. '
                            + 'No s’ha repetit cap comanda.', 'success');
                    }
                } else {
                    showAlert('No s’ha pogut confirmar la comanda de la sessió anterior. '
                        + 'Les mutacions continuen bloquejades.');
                }
            } else if (!mutationInFlight && pendingOperation) {
                const pendingIncidentId = pendingOperation.incident_id;
                if (await reconcilePendingOperation()) {
                    showAlert(durableServerBlocked
                        ? 'La comanda local consta al journal, però hi ha una altra reserva del servidor pendent de revisió.'
                        : 'Operació pendent confirmada a l’historial de la incidència #'
                            + pendingIncidentId + '. No s’ha repetit cap mutació.',
                        durableServerBlocked ? 'error' : 'success');
                } else {
                    showAlert('Encara no es pot confirmar l’operació pendent a l’expedient original. No repetiu-la.');
                }
            }
            // If persistent storage failed, a successful read alone never
            // authorizes a new idempotency key.
            return true;
        } catch (error) {
            // Ignore obsolete transport failures too; only the latest status
            // attempt may publish a review state or error message.
            if (statusSerial !== null && statusSerial !== durableStatusSerial) return false;
            showAlert(error.message);
            return false;
        }
    }

    rows.addEventListener('click', event => {
        const button = event.target.closest('.view');
        if (button) loadDetail(button.dataset.id).catch(error => showAlert(error.message));
    });

    ['filter-status', 'filter-severity'].forEach(id => {
        document.getElementById(id).addEventListener('change', () => loadList().catch(error => showAlert(error.message)));
    });
    document.getElementById('filter-type').addEventListener('change', () => loadList().catch(error => showAlert(error.message)));
    document.getElementById('filter-assignee').addEventListener('change', () => loadList().catch(error => showAlert(error.message)));
    document.getElementById('refresh').addEventListener('click', refreshAll);
    document.getElementById('close-detail').addEventListener('click', () => {
        ++detailRequestSerial; // invalidate a pending view before hiding
        detail.classList.add('hidden');
        currentIncidentId = null;
    });

    if (canManage) {
        document.getElementById('assign-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentIncidentId) return;
            const data = new FormData(event.currentTarget);
            await runMutation(
                () => call({...operationBase('assign'), assignee_id: data.get('assignee_id'), severity: data.get('severity'),
                    reason_code: data.get('reason_code'), details: data.get('details') || null}),
                'Assignació registrada.'
            );
        });

        document.getElementById('evidence-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentIncidentId) return;
            const data = new FormData(event.currentTarget);
            await runMutation(
                () => call({...operationBase('evidence'), reason_code: data.get('reason_code'),
                    details: data.get('details') || null, evidence: {reference: String(data.get('evidence_ref') || '')}}),
                'Evidència registrada.',
                event.currentTarget
            );
        });

        document.getElementById('close-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentIncidentId) return;
            const data = new FormData(event.currentTarget);
            const action = String(data.get('close_action') || 'resolve');
            const evidenceRef = String(data.get('evidence_ref') || '').trim();
            if (action === 'resolve' && !evidenceRef) {
                showAlert('RESOLVED exigeix evidència de verificació.');
                return;
            }
            await runMutation(
                () => call({...operationBase(action), reason_code: data.get('reason_code'),
                    closure_criteria: data.get('closure_criteria'), resolution_notes: data.get('resolution_notes'),
                    evidence: evidenceRef ? {reference: evidenceRef} : null}),
                'Expedient tancat.'
            );
        });

        document.getElementById('reopen-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentIncidentId) return;
            const data = new FormData(event.currentTarget);
            await runMutation(
                () => call({...operationBase('reopen'), reason_code: data.get('reason_code'), details: data.get('details') || null}),
                'Incidència reoberta.'
            );
        });
    }

    document.getElementById('logout').addEventListener('click', async () => {
        if (mutationInFlight || mutationNeedsReview || pendingOperation) {
            // Signing out does not cancel an in-flight operation or remove its
            // pending marker. Without a confirmation dialog, do not silently
            // discard the user's opportunity to review that warning.
            const warning = 'Hi ha una operació sense confirmar. Sortir no la cancel·la i una sessió nova pot no recuperar-ne la referència. Voleu sortir igualment?';
            if (typeof window.confirm !== 'function') {
                showAlert('No es pot confirmar la sortida amb una operació pendent.');
                return;
            }
            if (!window.confirm(warning)) return;
        }
        try {
            await call({action: 'logout'});
        } catch (_) {
            // A failed logout must not look successful: the authenticated SIF
            // session may still exist. No redirect until the server confirms.
            showAlert('No s’ha confirmat el tancament de sessió SIF. Torneu-ho a provar.');
            return;
        }
        window.location.href = intranetUrl('/sif-verifactu.php');
    });

    refreshAll();
})();
