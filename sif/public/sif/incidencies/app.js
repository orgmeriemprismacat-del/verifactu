(() => {
    'use strict';

    const app = document.getElementById('incident-app');
    if (!app) return;

    const csrf = app.dataset.csrf || '';
    const canManage = app.dataset.canManage === '1';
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
    let currentIncidentVersion = null;
    let detailLoadSerial = 0;
    const atomicRecovery = app.dataset.atomicRecovery === '1';
    let commandBlocked = atomicRecovery;
    let atomicPending = null;
    let cancellableCommand = null;
    let commandStatusSerial = 0;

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

    async function call(payload) {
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
        if (!response.ok || !json || typeof json !== 'object' || json.ok !== true) {
            const error = new Error((json && typeof json.error === 'string' && json.error) || 'Operació SIF fallida');
            error.status = response.status;
            throw error;
        }
        return json;
    }

    function showAlert(message, type = 'error') {
        alertBox.textContent = message;
        alertBox.className = 'alert ' + type;
    }

    function hideAlert() {
        alertBox.textContent = '';
        alertBox.className = 'alert hidden';
    }

    async function loadSummary() {
        const response = await call({action: 'summary'});
        const data = response.summary || {};
        const statuses = data.by_status || {};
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
        const incidents = Array.isArray(response.incidents) ? response.incidents : [];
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
        const serial = ++detailLoadSerial;
        currentIncidentVersion = null;
        const response = await call({action: 'view', incident_id: Number(id)});
        if (serial !== detailLoadSerial) return;
        if (Number(response.incident?.ID) !== Number(id)
            || !/^[a-f0-9]{64}$/.test(response.version || '')) {
            throw new Error('No s’ha pogut verificar la versió de la incidència. Torna-la a carregar.');
        }
        currentIncidentVersion = response.version;
        const incident = response.incident || {};
        const actions = Array.isArray(response.actions) ? response.actions : [];
        currentIncidentId = Number(id);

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

        if (canManage) {
            const closed = ['RESOLVED', 'DISMISSED'].includes(incident.ESTAT);
            ['assign-form', 'evidence-form', 'close-form', 'reopen-form'].forEach(id => {
                document.getElementById(id).classList.toggle('hidden', id === 'reopen-form' ? !closed : closed);
            });
        }

        detail.classList.remove('hidden');
        detail.scrollIntoView({behavior: 'smooth', block: 'start'});
    }

    function operationBase(action) {
        if (action !== 'open' && !currentIncidentVersion) {
            throw new Error('Torna a carregar la incidència abans de fer una acció.');
        }
        const operationId = uid();
        return {
            ...(action === 'open' ? {} : {expected_version: currentIncidentVersion}),
            action,
            incident_id: currentIncidentId,
            correlation_id: operationId,
            idempotency_key: 'PANEL|' + action.toUpperCase() + '|' + currentIncidentId + '|' + operationId
        };
    }

    async function refreshAll() {
        hideAlert();
        try {
            await Promise.all([loadSummary(), loadList()]);
            if (currentIncidentId) await loadDetail(currentIncidentId);
        } catch (error) {
            showAlert(error.message);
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
        detail.classList.add('hidden');
        currentIncidentId = null;
        currentIncidentVersion = null;
        ++detailLoadSerial;
    });

    async function checkAtomicStatus(announce = true) {
        if (!atomicRecovery || !canManage) return true;
        const serial = ++commandStatusSerial;
        commandBlocked = true;
        try {
            const result = await call({action: 'command_status', command: atomicPending ? atomicPending.request : null});
            if (serial !== commandStatusSerial) return false;
            const status = result.command_status;
            cancellableCommand = status === 'REVIEW_REQUIRED' && result.cancel_authorized === true
                ? result.command_id : null;
            document.getElementById('cancel-command').classList.toggle('hidden', !cancellableCommand);
            if (status === 'RECORDED') {
                if (!/^[0-9a-f-]{36}$/i.test(String(result.uuid_action || '')) || !Number.isInteger(result.incident_id) || result.incident_id < 1) {
                    throw new Error('No s’ha pogut acreditar el resultat de l’acció.');
                }
                if (atomicPending && (result.correlation_id !== atomicPending.request.correlation_id
                    || result.command_action !== atomicPending.request.action
                    || (atomicPending.commandId && result.command_id !== atomicPending.commandId))) {
                    showAlert('L’acció pendent encara necessita revisió.');
                    return false;
                }
                if (atomicPending) {
                    atomicPending.clear(true);
                    atomicPending = null;
                    currentIncidentId = result.incident_id;
                }
                commandBlocked = result.new_command_authorized !== true;
                if (announce) showAlert('L’acció consta registrada. Consulta l’estat actual de la incidència.', 'success');
                return commandBlocked ? 'RECORDED_BLOCKED' : 'RECORDED';
            }
            if (status === 'READY' && result.new_command_authorized === true && (!atomicPending || (result.cancelled === true && result.command_id === atomicPending.commandId))) {
                if (atomicPending) atomicPending.clear(false);
                atomicPending = null;
                commandBlocked = false;
                if (announce) showAlert('Ja pots iniciar una acció nova.', 'success');
                return 'READY';
            }
            showAlert(cancellableCommand
                ? 'Hi ha una acció preparada que no s’ha enviat. Pots cancel·lar-la explícitament abans de continuar.'
                : 'No es pot confirmar l’acció pendent. Cal revisar-la abans de fer-ne una altra.');
            return false;
        } catch (error) {
            if (serial !== commandStatusSerial) return false;
            commandBlocked = true;
            showAlert('No s’ha pogut comprovar l’acció pendent. ' + error.message);
            return false;
        }
    }

    if (atomicRecovery && canManage) {
        document.getElementById('check-command').addEventListener('click', async () => {
            if (await checkAtomicStatus()) {
                await refreshAll();
                showAlert('Comprovació completada. Consulta l’estat actual de la incidència.', 'success');
            }
        });
        document.getElementById('cancel-command').addEventListener('click', async () => {
            if (!cancellableCommand) return;
            try {
                await call({action:'command_cancel', command_id:cancellableCommand, reason_code:'USER_NOT_SENT'});
                if (atomicPending) atomicPending.clear(false);
                atomicPending = null;
                await checkAtomicStatus();
            } catch (error) {
                commandBlocked = true;
                showAlert('No s’ha pogut confirmar la cancel·lació. ' + error.message);
            }
        });
        checkAtomicStatus();
    }

    // Keep an uncertain request in memory so a retry uses exactly the same
    // payload and key. Editing the form starts a different operation.
    function bindMutation(formId, actionFor, payloadFor, message, reset = false) {
        const form = document.getElementById(formId);
        let pending = null;
        let busy = false;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy) return;
            if (atomicRecovery && commandBlocked) {
                showAlert('Comprova l’acció pendent abans de fer-ne una altra.');
                return;
            }
            const data = new FormData(form);
            const action = actionFor(data);
            const incidentId = action === 'open' ? null : currentIncidentId;
            if (action !== 'open' && !incidentId) return;
            let payload;
            try {
                payload = payloadFor(data);
            } catch (error) {
                showAlert(error.message);
                return;
            }
            const fingerprint = JSON.stringify({action, incidentId, payload});
            try {
                if (!pending || pending.fingerprint !== fingerprint) {
                    pending = {fingerprint, request: {...operationBase(action), incident_id: incidentId, ...payload}};
                }
            } catch (error) {
                showAlert(error.message);
                return;
            }
            busy = true;
            const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
            buttons.forEach(button => { button.disabled = true; });
            let result;
            let preparedCommandId = null;
            let atomicEntry = null;
            const request = pending.request;
            try {
                if (atomicRecovery) {
                    commandBlocked = true;
                    const snapshot = JSON.stringify(Array.from(new FormData(form).entries()));
                    atomicEntry = {request, commandId:null, outcome:null, clear:recorded => {
                        atomicEntry.outcome = recorded ? 'RECORDED' : 'CANCELLED';
                        pending = null;
                        if (recorded && reset && JSON.stringify(Array.from(new FormData(form).entries())) === snapshot) form.reset();
                    }};
                    atomicPending = atomicEntry;
                    const prepared = await call({action:'command_prepare', command:request});
                    if (atomicPending !== atomicEntry) throw new Error('L’acció ja s’ha comprovat o cancel·lat.');
                    preparedCommandId = prepared.command_id;
                    atomicEntry.commandId = preparedCommandId;
                    if (prepared.prepared !== true || prepared.reused !== false || prepared.dispatch_authorized !== true) {
                        throw new Error('L’acció ja està preparada o necessita comprovació.');
                    }
                }
                result = await call(request);
                if (atomicRecovery && (result.command_recorded !== true || !/^[0-9a-f-]{36}$/i.test(String(result.uuid_action || ''))
                    || result.command_id !== preparedCommandId || result.command_action !== request.action
                    || result.correlation_id !== request.correlation_id || !Number.isInteger(result.incident_id) || result.incident_id < 1
                    || (request.action !== 'open' && result.incident_id !== request.incident_id))) {
                    result = null;
                    throw new Error('No s’ha pogut acreditar el rebut de l’acció.');
                }
            } catch (error) {
                if (atomicRecovery) {
                    if (atomicEntry && atomicEntry.outcome) {
                        showAlert(atomicEntry.outcome === 'RECORDED' ? 'L’acció ja consta registrada.' : 'L’acció preparada s’ha cancel·lat sense enviar-la.',
                            atomicEntry.outcome === 'RECORDED' ? 'success' : 'error');
                        return;
                    }
                    const checked = await checkAtomicStatus();
                    if (checked === 'RECORDED' || checked === 'RECORDED_BLOCKED') {
                        await refreshAll();
                        showAlert(checked === 'RECORDED'
                            ? 'L’acció consta registrada. Consulta l’estat actual de la incidència.'
                            : 'L’acció consta registrada, però hi ha una altra acció pendent de revisió.',
                        checked === 'RECORDED' ? 'success' : 'error');
                    }
                    return;
                }
                // A transport or server failure may happen after commit.
                const definitive = error.status >= 400 && error.status < 500;
                if (definitive) pending = null;
                showAlert(definitive ? error.message :
                    'No es pot confirmar si l’operació s’ha registrat. Si la tornes a enviar sense canvis, es reutilitzarà la mateixa clau. ' + error.message);
                return;
            } finally {
                if (!result) {
                    busy = false;
                    buttons.forEach(button => { button.disabled = false; });
                }
            }
            pending = null;
            if (atomicRecovery) {
                if (atomicPending === atomicEntry) {
                    atomicEntry.clear(true);
                    atomicPending = null;
                }
                await checkAtomicStatus(false);
            } else if (reset) form.reset();
            if (action === 'open') currentIncidentId = Number(result.incident_id);
            try {
                await refreshAll();
                if (atomicRecovery && commandBlocked) {
                    showAlert(message + ' Hi ha una acció pendent de comprovació.');
                } else if (alertBox.classList.contains('hidden')) {
                    showAlert(message, 'success');
                } else {
                    showAlert(message + ' No s’ha pogut actualitzar la consulta: ' + alertBox.textContent);
                }
            } finally {
                busy = false;
                buttons.forEach(button => { button.disabled = false; });
            }
        });
    }

    if (canManage) {
        bindMutation('open-form', () => 'open', data => {
            const resourceType = String(data.get('resource_type') || '').trim();
            const resourceId = String(data.get('resource_id') || '').trim();
            if (Boolean(resourceType) !== Boolean(resourceId)) {
                throw new Error('Indica el tipus i l’identificador del recurs conjuntament.');
            }
            return {
                type: String(data.get('type') || '').trim(),
                severity: data.get('severity'), reason_code: data.get('reason_code'),
                message: String(data.get('message') || '').trim(),
                uuid_factura: String(data.get('uuid_factura') || '').trim() || null,
                uuid_payment: String(data.get('uuid_payment') || '').trim() || null,
                resource_type: resourceType || null, resource_id: resourceId || null
            };
        }, 'Incidència oberta.', true);
        bindMutation('assign-form', () => 'assign', data => ({
            assignee_id: data.get('assignee_id'), severity: data.get('severity'),
            reason_code: data.get('reason_code'), details: data.get('details') || null
        }), 'Assignació registrada.');
        bindMutation('evidence-form', () => 'evidence', data => ({
            reason_code: data.get('reason_code'), details: data.get('details') || null,
            evidence: {reference: String(data.get('evidence_ref') || '')}
        }), 'Evidència registrada.', true);
        bindMutation('close-form', data => String(data.get('close_action') || 'resolve'), data => {
            const action = String(data.get('close_action') || 'resolve');
            const evidenceRef = String(data.get('evidence_ref') || '').trim();
            if (action === 'resolve' && !evidenceRef) {
                throw new Error('RESOLVED exigeix evidència de verificació.');
            }
            return {
                reason_code: data.get('reason_code'), closure_criteria: data.get('closure_criteria'),
                resolution_notes: data.get('resolution_notes'), evidence: evidenceRef ? {reference: evidenceRef} : null
            };
        }, 'Expedient tancat.');
        bindMutation('reopen-form', () => 'reopen', data => ({
            reason_code: data.get('reason_code'), details: data.get('details') || null
        }), 'Incidència reoberta.');
    }

    document.getElementById('logout').addEventListener('click', async () => {
        try { await call({action: 'logout'}); } catch (_) {}
        window.location.href = intranetUrl('/sif-verifactu.php');
    });

    refreshAll();
})();
