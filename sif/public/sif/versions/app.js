(() => {
    'use strict';

    const root = document.getElementById('version-app');
    if (!root) return;

    const csrf = root.dataset.csrf || '';
    const intranetBaseUrl = String(root.dataset.intranetBase || '').replace(/\/+$/, '');
    const canManage = root.dataset.canManage === '1';
    const alertBox = document.getElementById('alert');
    const rows = document.getElementById('version-rows');
    const detail = document.getElementById('detail');
    let currentVersion = null;
    let detailRequest = 0;
    let preflightRequest = 0;
    const activeMutations = new WeakSet();
    const pendingPayloads = new WeakMap();
    const confirmedWithoutRefresh = new WeakSet();
    // A confirmed declaration may be unlocked only after its exact record
    // is visible in a fresh read of the same version, not another version.
    const confirmedDeclarationState = new WeakMap();
    const confirmedActivationState = new WeakMap();
    let lastViewedDeclarationId = null;
    let lastViewedActivationIds = [];
    let runtimeRequest = 0;
    let listRequest = 0;
    let refreshRequest = 0;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[ch]));

    function uid() {
        const provider = window.crypto;
        if (provider && typeof provider.randomUUID === 'function') {
            return provider.randomUUID();
        }
        if (!provider || typeof provider.getRandomValues !== 'function') {
            throw new Error('Aquest navegador no ofereix identificadors criptogràficament segurs.');
        }
        const bytes = new Uint8Array(16);
        provider.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }

    async function call(payload) {
        const response = await fetch('./actions.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
            body: JSON.stringify(payload)
        });
        const json = await response.json().catch(() => null);
        const isObject = json !== null && typeof json === 'object' && !Array.isArray(json);
        if (!response.ok || !isObject || json.ok !== true) {
            // Only an explicit SIF rejection can release a mutation id on 4xx.
            // An ambiguous response may follow a committed mutation: keep its id.
            const rejected = isObject && json.ok === false;
            const error = new Error(rejected && typeof json.error === 'string'
                ? json.error : 'Resposta SIF no confirmada');
            error.status = rejected ? response.status : 0;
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

    function shortHash(value) {
        const text = String(value || '');
        return text.length > 16 ? text.slice(0, 12) + '…' : text || '—';
    }

    function operationId(form) {
        if (!form.dataset.operationId) form.dataset.operationId = uid();
        return form.dataset.operationId;
    }

    function clearOperationId(form) {
        delete form.dataset.operationId;
        pendingPayloads.delete(form);
    }

    // An uncertain response may have committed on the server. A replay must
    // have exactly the original payload, including the selected UUID and
    // backup evidence. Never silently reuse an id for a changed operation.
    function assertSamePayload(form, payload) {
        const encoded = JSON.stringify(payload);
        const recorded = pendingPayloads.get(form);
        if (recorded !== undefined && recorded !== encoded) {
            throw new Error('Operació anterior no confirmada: restaura exactament les dades originals abans de reintentar. Consulta el SIF abans de crear una altra operació.');
        }
        if (recorded === undefined) pendingPayloads.set(form, encoded);
        return payload;
    }

    // An HTTP 200 carrying only {ok:true} is not a sufficient ACK. Keep the
    // original replay key unless the SIF confirms the intended resource.
    function assertMutationAck(result, payload) {
        const type = payload.action === 'register_current' ? 'version'
            : payload.action === 'attach_declaration' ? 'declaration' : 'activation';
        const id = type === 'version' ? 'UUID_VERSION'
            : type === 'declaration' ? 'UUID_DECLARATION' : 'UUID_ACTIVATION';
        const item = result[type];
        if (!item || typeof item !== 'object' || Array.isArray(item)
            || typeof item[id] !== 'string' || item[id].trim() === '') {
            throw new Error('Resposta SIF sense identificador verificable: mantén el mateix reintent.');
        }
        if (type === 'version' && item.VERSION_CODE !== payload.version_code) {
            throw new Error('Resposta SIF amb codi de versió diferent: mantén el mateix reintent.');
        }
        if (type === 'declaration'
            && (item.UUID_VERSION !== payload.uuid_version
                || item.DECLARATION_VERSION !== payload.declaration_version)) {
            throw new Error('Resposta SIF de declaració diferent: mantén el mateix reintent.');
        }
        if (type === 'activation' && item.UUID_VERSION !== payload.uuid_version) {
            throw new Error('Resposta SIF d’activació diferent: mantén el mateix reintent.');
        }
        return result;
    }

    async function submitMutation(form, buildPayload, confirmedMessage, refreshView) {
        if (activeMutations.has(form)) return;
        if (confirmedWithoutRefresh.has(form)) {
            showAlert('L’operació anterior ja està confirmada, però no s’ha actualitzat la consulta. Actualitza i verifica l’estat abans d’una altra operació.');
            return;
        }
        activeMutations.add(form);
        try {
            const payload = assertSamePayload(form, buildPayload());
            const result = assertMutationAck(await call(payload), payload);
            // At this point the SIF has explicitly confirmed the mutation.
            // No subsequent read failure can turn it into an unknown outcome.
            clearOperationId(form);
            const message = confirmedMessage(result);
            try {
                const refreshed = await refreshView(result, payload);
                if (refreshed === false) throw new Error('Refresh incomplete');
                showAlert(message, 'success');
            } catch (_) {
                confirmedWithoutRefresh.add(form);
                if (payload.action === 'attach_declaration') {
                    confirmedDeclarationState.set(form, {
                        version: payload.uuid_version,
                        declarationId: result.declaration.UUID_DECLARATION
                    });
                }
                if (payload.action === 'activate') {
                    confirmedActivationState.set(form, {
                        version: payload.uuid_version,
                        activationId: result.activation.UUID_ACTIVATION
                    });
                }
                showAlert(message + ' La consulta posterior no s’ha pogut actualitzar; revisa l’estat abans de continuar.', 'success');
            }
        } catch (error) {
            handleMutationError(form, error);
        } finally {
            activeMutations.delete(form);
        }
    }

    function operationBase(action, reasonCode, form) {
        const id = operationId(form);
        return {
            action,
            uuid_version: currentVersion,
            request_id: id,
            correlation_id: id,
            idempotency_key: 'UC010|' + action.toUpperCase() + '|' + id,
            reason_code: reasonCode
        };
    }

    function handleMutationError(form, error) {
        // An explicit SIF 4xx rejection can use a new operation id after
        // the user corrects the input. For network/5xx failures we retain the
        // id because the server may already have committed the mutation.
        if (Number(error.status || 0) >= 400 && Number(error.status || 0) < 500) {
            clearOperationId(form);
        }
        showAlert(error.message || 'Operació SIF fallida');
    }

    async function loadRuntime() {
        const request = ++runtimeRequest;
        const response = await call({action: 'runtime'});
        if (request !== runtimeRequest) return false;
        const r = response.runtime;
        if (!r || typeof r !== 'object' || Array.isArray(r)) {
            throw new Error('La consulta del runtime no ha retornat un objecte vàlid.');
        }
        const manifest = r.manifest || {};
        // Expose the read-only NO-GO details already reported by the SIF,
        // without guessing that a missing ledger entry can safely be applied.
        const schema = r.schema_checks && typeof r.schema_checks === 'object'
            && !Array.isArray(r.schema_checks) ? r.schema_checks : null;
        const failedSchema = schema ? Object.keys(schema).filter(key => schema[key] !== true) : null;
        const migrationIssues = failedSchema === null ? null
            : failedSchema.filter(key => key.startsWith('migration:'));
        const governanceIssues = failedSchema === null ? null
            : failedSchema.filter(key => key.startsWith('uc010_'));
        const firstMigration = migrationIssues && migrationIssues.length
            ? migrationIssues[0].slice('migration:'.length) : '—';
        const fields = [
            ['Entorn', r.environment || '—'],
            ['Evidència completa', r.complete === true ? 'SÍ' : 'NO'],
            ['Git revision', r.git_revision || '—'],
            ['Git manifest', manifest.git_revision || '—'],
            ['Artifact hash', r.artifact_hash || '—'],
            ['Config hash', r.config_hash || '—'],
            ['Versió BD requerida pel codi', r.database_version || '—'],
            ['Esquema físic verificat', r.schema_verified === true ? 'SÍ' : 'NO'],
            ['Controls d’esquema fallits', failedSchema === null ? 'No disponible' : failedSchema.length],
            ['Migracions no verificades (pendents o divergents)', migrationIssues === null ? 'No disponible' : migrationIssues.length],
            ['Primera migració no verificada', firstMigration],
            ['Controls UC-010 no verificats', governanceIssues === null ? 'No disponible' : governanceIssues.length],
            ['Fitxers manifest', (manifest.verified_count || 0) + '/' + (manifest.file_count || 0)]
        ];
        document.getElementById('runtime').innerHTML = fields.map(([label, value]) =>
            '<div><span class="label">' + esc(label) + '</span><div><code>' + esc(value) + '</code></div></div>'
        ).join('');
        return true;
    }

    async function loadList() {
        const request = ++listRequest;
        const response = await call({action: 'list', limit: 100});
        if (request !== listRequest) return false;
        if (!Array.isArray(response.versions)) {
            throw new Error('La llista de versions no ha retornat un array vàlid.');
        }
        const versions = response.versions;
        rows.innerHTML = versions.length ? versions.map(v =>
            '<tr>' +
            '<td><strong>' + esc(v.VERSION_CODE) + '</strong><br><code>' + esc(v.UUID_VERSION) + '</code></td>' +
            '<td>' + esc(v.STATUS) + '</td>' +
            '<td><code>' + esc(shortHash(v.GIT_REVISION)) + '</code></td>' +
            '<td>' + esc(v.DATABASE_VERSION) + '</td>' +
            '<td>' + esc(v.ACTIVATED_AT || '—') + '</td>' +
            '<td><button class="button small view" data-uuid="' + esc(v.UUID_VERSION) + '">Veure</button></td>' +
            '</tr>'
        ).join('') : '<tr><td colspan="6" class="empty-cell">No hi ha versions registrades.</td></tr>';
        return true;
    }

    function invalidatePreflight() {
        preflightRequest++;
        hideAlert();
        const output = document.getElementById('preflight-result');
        if (output) output.textContent = '';
    }

    async function loadDetail(uuid) {
        const request = ++detailRequest;
        invalidatePreflight();
        currentVersion = null;
        lastViewedDeclarationId = null;
        lastViewedActivationIds = [];
        detail.classList.add('hidden');
        document.getElementById('detail-uuid').textContent = '';
        document.getElementById('detail-code').textContent = '';
        const response = await call({action: 'view', uuid_version: uuid});
        if (request !== detailRequest) return false;
        const v = response.version;
        if (!v || typeof v !== 'object' || Array.isArray(v)
            || String(v.UUID_VERSION || '').toLowerCase() !== String(uuid).toLowerCase()) {
            throw new Error('La resposta no identifica la versió sol·licitada.');
        }
        if (response.declaration !== null && response.declaration !== undefined
            && (typeof response.declaration !== 'object' || Array.isArray(response.declaration))) {
            throw new Error('La declaració retornada no és vàlida.');
        }
        if (!Array.isArray(response.activations)) {
            throw new Error('L’historial d’activacions retornat no és vàlid.');
        }
        const d = response.declaration || null;
        const activations = response.activations;
        currentVersion = String(v.UUID_VERSION || uuid);
        lastViewedDeclarationId = d && typeof d.UUID_DECLARATION === 'string'
            ? d.UUID_DECLARATION : null;
        lastViewedActivationIds = activations.map(a => a.UUID_ACTIVATION)
            .filter(id => typeof id === 'string' && id !== '');

        document.getElementById('detail-code').textContent = v.VERSION_CODE || '';
        document.getElementById('detail-uuid').textContent = currentVersion;
        const fields = [
            ['Estat', v.STATUS || '—'],
            ['Git revision', v.GIT_REVISION || '—'],
            ['Artifact hash', v.ARTIFACT_HASH || '—'],
            ['Config hash', v.CONFIG_HASH || '—'],
            ['Versió BD', v.DATABASE_VERSION || '—'],
            ['Creat per', v.CREATED_BY || '—'],
            ['Creat', v.CREATED_AT || '—'],
            ['Activat', v.ACTIVATED_AT || '—']
        ];
        document.getElementById('detail-fields').innerHTML = fields.map(([label, value]) =>
            '<div><span class="label">' + esc(label) + '</span><div><code>' + esc(value) + '</code></div></div>'
        ).join('');

        document.getElementById('declaration').innerHTML = d ? [
            ['UUID', d.UUID_DECLARATION],
            ['Versió', d.DECLARATION_VERSION],
            ['Hash document', d.DOCUMENT_HASH],
            ['Storage key', d.STORAGE_KEY],
            ['Aprovat per', d.APPROVED_BY],
            ['Aprovat', d.APPROVED_AT],
            ['Estat', d.STATUS]
        ].map(([label, value]) =>
            '<div><span class="label">' + esc(label) + '</span><div><code>' + esc(value || '—') + '</code></div></div>'
        ).join('') : '<p class="muted">No hi ha cap declaració APPROVED vinculada.</p>';

        document.getElementById('activations').innerHTML = activations.length ? activations.map(a =>
            '<article class="timeline-item"><div><strong>' + esc(a.STATUS) + '</strong> · ' +
            esc(a.CREATED_AT) + '</div><div class="muted">' +
            esc(a.ENVIRONMENT) + ' · ' + esc(a.ACTOR_ID) + ' / ' + esc(a.ACTOR_ROLE) +
            '</div><code>' + esc(a.UUID_ACTIVATION) + '</code></article>'
        ).join('') : '<p class="muted">Encara no hi ha activacions registrades.</p>';

        const preflight = document.getElementById('preflight-result');
        if (preflight) preflight.textContent = '';
        detail.classList.remove('hidden');
        if (canManage) {
            const form = document.getElementById('declaration-form');
            const pending = confirmedDeclarationState.get(form);
            if (pending && pending.version === currentVersion
                && pending.declarationId === lastViewedDeclarationId) {
                confirmedWithoutRefresh.delete(form);
                confirmedDeclarationState.delete(form);
            }
            const activationForm = document.getElementById('activate-form');
            const activation = confirmedActivationState.get(activationForm);
            if (activation && activation.version === currentVersion
                && lastViewedActivationIds.includes(activation.activationId)) {
                confirmedWithoutRefresh.delete(activationForm);
                confirmedActivationState.delete(activationForm);
            }
        }
        detail.scrollIntoView({behavior: 'smooth', block: 'start'});
        return true;
    }

    async function refreshAll() {
        const generation = ++refreshRequest;
        invalidatePreflight();
        hideAlert();
        try {
            const [freshRuntime, freshList] = await Promise.all([loadRuntime(), loadList()]);
            if (generation !== refreshRequest || freshRuntime !== true || freshList !== true) {
                return false;
            }
            if (currentVersion) {
                const freshDetail = await loadDetail(currentVersion);
                if (generation !== refreshRequest || freshDetail !== true) {
                    return false;
                }
            }
            // An old refresh cannot certify the screen after a later request failed.
            if (generation !== refreshRequest) return false;
            if (canManage) {
                confirmedWithoutRefresh.delete(document.getElementById('register-form'));
                // A successful list/runtime request does not prove that the
                // exact activation was persisted; only its journal view does.
                const activationForm = document.getElementById('activate-form');
                if (!confirmedActivationState.has(activationForm)) {
                    confirmedWithoutRefresh.delete(activationForm);
                }
            }
            return true;
        } catch (error) {
            if (generation === refreshRequest) showAlert(error.message);
            return false;
        }
    }

    rows.addEventListener('click', event => {
        const button = event.target.closest('.view');
        if (button) {
            const request = detailRequest + 1;
            loadDetail(button.dataset.uuid).catch(error => {
                if (request === detailRequest) showAlert(error.message);
            });
        }
    });

    document.getElementById('refresh').addEventListener('click', refreshAll);
    document.getElementById('close-detail').addEventListener('click', () => {
        ++detailRequest;
        detail.classList.add('hidden');
        currentVersion = null;
        invalidatePreflight();
    });

    if (canManage) {
        document.getElementById('register-form').addEventListener('submit', async event => {
            event.preventDefault();
            const form = event.currentTarget;
            const data = new FormData(form);
            await submitMutation(form, () => {
                const id = operationId(form);
                return {
                    action: 'register_current',
                    version_code: String(data.get('version_code') || '').trim(),
                    reason_code: String(data.get('reason_code') || '').trim(),
                    request_id: id,
                    correlation_id: id,
                    idempotency_key: 'UC010|REGISTER|' + id
                };
            }, response => response.reused ? 'Candidata reutilitzada.' :
                'Candidata registrada des del runtime verificat.', refreshAll);
        });

        document.getElementById('declaration-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentVersion) return;
            const form = event.currentTarget;
            const data = new FormData(form);
            const version = currentVersion;
            await submitMutation(form, () => {
                const payload = operationBase('attach_declaration', String(data.get('reason_code') || 'DECLARATION_APPROVAL'), form);
                payload.declaration_version = String(data.get('declaration_version') || '').trim();
                payload.storage_key = String(data.get('storage_key') || '').trim();
                return payload;
            }, response => response.reused ? 'Declaració ja vinculada.' :
                'Declaració verificada i vinculada.', async () => {
                if (currentVersion !== version) return false;
                const refreshed = await loadDetail(version);
                return refreshed === true
                    && lastViewedDeclarationId === response.declaration.UUID_DECLARATION;
            });
        });

        document.getElementById('preflight-form').addEventListener('input', () => {
            invalidatePreflight();
            hideAlert();
        });
        document.getElementById('preflight-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentVersion) return;
            const version = currentVersion;
            const request = ++preflightRequest;
            const data = new FormData(event.currentTarget);
            const requestedBackup = String(data.get('backup_evidence_uuid') || '').trim();
            const output = document.getElementById('preflight-result');
            output.textContent = 'Comprovant el gate; resultat anterior invalidat.';
            hideAlert();
            try {
                const response = await call({
                    action: 'preflight',
                    uuid_version: version,
                    backup_evidence_uuid: requestedBackup
                });
                // A late reply must not certify a different version or evidence.
                if (request !== preflightRequest || version !== currentVersion) return;
                const p = response.preflight;
                const identity = value => String(value || '').trim().toLowerCase();
                const validSuccess = p && p.ok === true
                    && p.version && typeof p.version === 'object' && !Array.isArray(p.version)
                    && identity(p.version.UUID_VERSION) === identity(version)
                    && String(p.version.STATUS || '').toUpperCase() === 'DRAFT'
                    && p.runtime && typeof p.runtime === 'object' && !Array.isArray(p.runtime)
                    && p.runtime.complete === true && p.runtime.schema_verified === true
                    && p.declaration && typeof p.declaration === 'object'
                    && !Array.isArray(p.declaration)
                    && identity(p.declaration.UUID_VERSION) === identity(version)
                    && String(p.declaration.STATUS || '').toUpperCase() === 'APPROVED'
                    && typeof p.backup_required === 'boolean'
                    && (requestedBackup === ''
                        ? p.backup === null && p.backup_required === false
                        : p.backup && typeof p.backup === 'object' && !Array.isArray(p.backup)
                            && identity(p.backup.UUID_EVIDENCE) === identity(requestedBackup));
                if (!p || typeof p !== 'object' || Array.isArray(p)
                    || typeof p.ok !== 'boolean' || !Array.isArray(p.failed)
                    || (p.ok === true && (p.failed.length !== 0
                        || !p.checks || typeof p.checks !== 'object' || Array.isArray(p.checks)
                        || Object.keys(p.checks).length === 0
                        || !Object.values(p.checks).every(value => value === true)
                        || !validSuccess))) {
                    throw new Error('Resposta de preflight incompleta, inconsistent o d’una altra versió');
                }
                output.textContent = p.ok === true ? 'GO tècnic: totes les comprovacions són correctes.' :
                    'NO-GO: ' + (p.failed.join(', ') || 'gate incomplet');
                showAlert(p.ok === true ? 'Preflight UC-010 superat.' : 'Preflight UC-010 no superat.',
                    p.ok === true ? 'success' : 'error');
            } catch (error) {
                if (request !== preflightRequest || version !== currentVersion) return;
                output.textContent = 'NO-GO: no s’ha pogut confirmar el preflight.';
                showAlert(error.message || 'Preflight UC-010 no disponible');
            }
        });

        document.getElementById('activate-form').addEventListener('submit', async event => {
            event.preventDefault();
            if (!currentVersion) return;
            const form = event.currentTarget;
            if (activeMutations.has(form)) return;
            if (confirmedWithoutRefresh.has(form)) {
                showAlert('L’activació anterior està confirmada. Actualitza la consulta abans d’intentar-ne una altra.');
                return;
            }
            if (!window.confirm('Confirmes que vols registrar com a activa aquesta versió ja desplegada i verificada?')) return;
            const data = new FormData(form);
            await submitMutation(form, () => {
                const payload = operationBase('activate', String(data.get('reason_code') || 'APPROVED_RELEASE'), form);
                payload.backup_evidence_uuid = String(data.get('backup_evidence_uuid') || '').trim();
                return payload;
            }, response => response.already_active ? 'La versió ja era activa.' :
                (response.reused ? 'Activació reutilitzada idempotentment.' : 'Activació registrada.'),
            async (result, payload) => {
                const refreshed = await refreshAll();
                return refreshed === true && currentVersion === payload.uuid_version
                    && lastViewedActivationIds.includes(result.activation.UUID_ACTIVATION);
            });
        });
    }

    document.getElementById('logout').addEventListener('click', async () => {
        try {
            await call({action: 'logout'});
            if (!intranetBaseUrl) {
                showAlert('Sessió tancada. No hi ha adreça de retorn per a aquest entorn.');
                return;
            }
            window.location.href = intranetBaseUrl + '/sif-verifactu.php';
        } catch (error) {
            showAlert('No s’ha confirmat el tancament de sessió. Torna-ho a provar.');
        }
    });

    refreshAll();
})();
