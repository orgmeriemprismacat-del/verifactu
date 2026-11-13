(() => {
    'use strict';
    const root = document.getElementById('validar-descomptes');
    if (!root) return;
    const token = name => document.querySelector('meta[name="' + name + '"]')?.content || '';
    const csrf = {
        pending: token('csrf-token-validation-pending'),
        usoc: token('csrf-token-validar-descomptes'),
        novice: token('csrf-token-validar-docent-novell'),
        lookup: token('csrf-token-validation-lookup'),
        evidence: token('csrf-token-validation-evidence')
    };
    const actor = root.dataset.actorScope || '';
    const canWrite = root.dataset.canWrite === '1';
    const documentaryRead = root.dataset.documentaryRead === '1';
    const documentaryWrite = root.dataset.documentaryWrite === '1';
    const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
    const hashPattern = /^[a-f0-9]{64}$/;
    const idValid = id => typeof id === 'string' && /^[1-9][0-9]{0,9}$/.test(id) && Number(id) <= 2147483647;
    const kinds = ['novices', 'discounts'];
    const storageKey = 'discount-validation-tables:v1:' + actor;
    const queueUrl = '/ajax/alumnes/discountValidationQueue.php';
    const evidenceUrl = '/ajax/alumnes/manageSensitiveDiscountEvidence.php';
    const projectionUrl = '/ajax/alumnes/projectSensitiveDiscountPrice.php';
    const types = {
        0: ['lightGray', 'person_add_alt_1', 'Nou alumne'],
        1: ['lightBlue', 'face', 'Alumne PrisMa'],
        2: ['lightRose', 'contact_mail', 'Carnet Jove'],
        4: ['lightGreen', 'corporate_fare', 'Afiliat USOC'],
        5: ['lightPurple', 'accessible', 'Discapacitat > 33%'],
        6: ['lightRed', 'groups', 'Família nombrosa'],
        7: ['lightOrange', 'child_care', 'Família monoparental'],
        8: ['lightPurple', 'shield', 'Víctima de violència de gènere']
    };
    const panels = new Map();
    let pending = Object.create(null);
    let storageProblem = false;

    function show(node, message, error = false) {
        node.textContent = message;
        node.classList.toggle('validation-error', error);
    }
    function icon(name) {
        const el = document.createElement('i');
        el.className = 'material-icons';
        el.setAttribute('aria-hidden', 'true');
        el.textContent = name;
        return el;
    }
    function uuid() {
        if (!window.crypto?.getRandomValues) throw new Error('El navegador no pot preparar la validació.');
        if (typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, n => n.toString(16).padStart(2, '0')).join('');
        return hex.slice(0,8) + '-' + hex.slice(8,12) + '-' + hex.slice(12,16) + '-' + hex.slice(16,20) + '-' + hex.slice(20);
    }
    function validMemo(key, item) {
        const [kind, id] = key.split(':');
        if (key !== kind + ':' + id || !kinds.includes(kind) || !idValid(id) || !item
            || !uuidPattern.test(item.requestId) || !['0','1'].includes(item.decision)
            || !['NOVICE','USOC','DOCUMENTARY'].includes(item.channel)
            || (kind === 'novices') !== (item.channel === 'NOVICE')) return false;
        const expected = ['channel','decision','requestId','stage'];
        if (item.channel === 'DOCUMENTARY') {
            expected.push('hash','projectionId','validation');
            if (!uuidPattern.test(item.validation) || !uuidPattern.test(item.projectionId)
                || !hashPattern.test(item.hash)
                || !['resolve','bind','inspect','prepare','complete','reconcile','notify'].includes(item.stage)) return false;
            if (item.mode !== undefined) {
                expected.push('mode','reason');
                if (item.mode !== 'WITHOUT_EVIDENCE' || item.decision !== '0'
                    || !['NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED'].includes(item.reason)) return false;
            }
        } else if (item.stage !== 'decide') return false;
        return Object.keys(item).sort().join(',') === expected.sort().join(',');
    }
    try {
        const raw = sessionStorage.getItem(storageKey);
        if (raw) {
            const saved = JSON.parse(raw);
            if (!saved || Array.isArray(saved) || typeof saved !== 'object' || Object.keys(saved).length > 50
                || !Object.entries(saved).every(([key, item]) => validMemo(key, item))) throw new Error('Invalid recovery');
            pending = saved;
        }
    } catch (_) { storageProblem = true; }
    function persist(key, memo) {
        if (storageProblem || (!pending[key] && Object.keys(pending).length >= 50) || !validMemo(key, memo)) {
            throw new Error('No es pot conservar el reintent. Resol les validacions pendents abans de continuar.');
        }
        const next = {...pending, [key]: {...memo}};
        const encoded = JSON.stringify(next);
        try {
            sessionStorage.setItem(storageKey, encoded);
            if (sessionStorage.getItem(storageKey) !== encoded) throw new Error('Storage failed');
        } catch (_) {
            throw new Error('El navegador no pot conservar aquesta validació. Habilita l’emmagatzematge de sessió i torna-ho a provar.');
        }
        pending = next;
        return pending[key];
    }
    function clearPending(key) {
        const next = {...pending};
        delete next[key];
        try {
            const encoded = JSON.stringify(next);
            sessionStorage.setItem(storageKey, encoded);
            if (sessionStorage.getItem(storageKey) !== encoded) return;
            pending = next;
        } catch (_) { /* A retained confirmed request is safe to replay. */ }
    }
    async function request(url, values) {
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 45000);
        try {
            return await fetch(url, {
                method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
                headers: {'Accept':'application/json', 'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With':'XMLHttpRequest'},
                body: new URLSearchParams(values), signal: controller.signal
            });
        } finally { window.clearTimeout(timeout); }
    }
    async function post(url, values, failureMessage = 'No s’ha pogut confirmar l’operació. Torna-ho a provar amb la mateixa validació.') {
        let response;
        try { response = await request(url, values); }
        catch (_) { throw new Error(failureMessage); }
        let body;
        try { body = await response.json(); } catch (_) {}
        if (!response.ok || body?.ok !== true) {
            throw new Error(response.status === 401
                ? 'La sessió ha caducat. Torna a entrar; la validació pendent es conserva.'
                : response.status === 403
                    ? 'No tens permís per completar aquesta acció.'
                    : failureMessage);
        }
        return body;
    }
    async function readQueue(values) {
        const message = values.action === 'detail'
            ? 'No s’ha pogut consultar una validació pendent de confirmació. El reintent es conserva. Torna a prémer «Actualitzar pendents».'
            : 'No s’han pogut carregar les inscripcions pendents. Torna a prémer «Actualitzar pendents».';
        let response;
        try { response = await request(queueUrl, values); }
        catch (_) {
            const error = new Error(message);
            error.stopQueueRecovery = true;
            throw error;
        }
        let body;
        try { body = await response.json(); } catch (_) {}
        if (!response.ok || body?.ok !== true) {
            const error = new Error(response.status === 401
                ? 'La sessió ha caducat. Torna a entrar per consultar les inscripcions; els reintents es conserven.'
                : response.status === 403
                    ? 'No tens permís per consultar les inscripcions pendents.'
                    : message);
            error.stopQueueRecovery = response.status === 401 || response.status === 403;
            throw error;
        }
        return body;
    }
    function validEntry(entry) {
        return entry && idValid(entry.id_insc)
            && ['name','surname','dni','email','course','edition','state']
                .every(key => typeof entry[key] === 'string')
            && (entry.decision_unavailable_reason === null || typeof entry.decision_unavailable_reason === 'string')
            && [null,'NOVICE','USOC','DOCUMENTARY'].includes(entry.decision_channel)
            && [null,0,1,2].includes(entry.legacy_status)
            && (entry.discount_type === null || Number.isInteger(entry.discount_type))
            && typeof entry.record_unambiguous === 'boolean' && typeof entry.can_start_decision === 'boolean';
    }
    function capabilities(panel, body) {
        if (typeof body.can_decide_novice !== 'boolean' || typeof body.can_decide_usoc !== 'boolean'
            || typeof body.can_decide_documentary !== 'boolean') {
            throw new Error('No s’han pogut comprovar els permisos de validació.');
        }
        panel.canNovice = body.can_decide_novice;
        panel.canUsoc = body.can_decide_usoc;
        panel.canDocumentary = body.can_decide_documentary;
    }
    function canAct(row) {
        const memo = pending[row.key];
        const channel = memo?.channel || row.entry.decision_channel;
        const expected = memo?.decision === '1' ? 1 : 2;
        const recoverable = memo && row.entry.record_unambiguous && [0, expected].includes(row.entry.legacy_status);
        const eligible = memo ? recoverable : row.entry.can_start_decision;
        if (!canWrite || storageProblem || row.busy || row.done || !eligible || !row.entry.record_unambiguous) return false;
        if (channel === 'NOVICE') return row.panel.canNovice;
        if (channel === 'USOC') return row.panel.canUsoc;
        if (channel === 'DOCUMENTARY') return documentaryWrite && row.panel.canDocumentary
            && !!(memo || (!row.needsCaseAccess && (row.reviewed || (row.decision === '0' && row.noEvidence))));
        return false;
    }
    function refreshRow(row) {
        const memo = pending[row.key];
        if (memo) row.decision = memo.decision;
        row.toggle.replaceChildren(document.createTextNode(row.decision === '1' ? 'SÍ' : 'NO'),
            icon(row.decision === '1' ? 'sentiment_satisfied_alt' : 'sentiment_very_dissatisfied'));
        row.toggle.classList.toggle('lightGreen', row.decision === '1');
        row.toggle.classList.toggle('lightRed', row.decision === '0');
        row.toggle.setAttribute('aria-pressed', row.decision === '1' ? 'true' : 'false');
        row.toggle.disabled = !!memo || !canWrite || row.busy || row.done || !row.entry.can_start_decision || !!row.noEvidence;
        row.send.disabled = !canAct(row);
        row.send.replaceChildren(document.createTextNode(row.done ? 'APLICAT ' : memo ? 'REPRÈN ' : 'ENVIA '), icon('verified'));
        if (row.documentButton) row.documentButton.disabled = row.busy || (row.panel.kind === 'discounts' && !documentaryRead);
        row.paymentButton.hidden = !row.done;
        row.paymentButton.disabled = row.busy || !canWrite;
        row.grantButton.hidden = !(row.needsCaseAccess && row.canManageCaseAccess);
        row.grantButton.disabled = row.busy || !canWrite;
        row.panel.refresh.disabled = row.panel.busy || [...row.panel.rows.values()].some(item => item.busy);
        row.panel.next.disabled = row.panel.refresh.disabled;
    }
    function cell(label, content) {
        const td = document.createElement('td');
        const wrap = document.createElement('div');
        wrap.className = 'd-flex justify-content-center align-items-center w-100';
        const heading = document.createElement('div');
        heading.className = 'titol-fila';
        heading.textContent = label;
        const description = document.createElement('div');
        description.className = 'desc-fila';
        if (typeof content === 'string') description.textContent = content;
        else description.append(content);
        wrap.append(heading, description);
        td.append(wrap);
        return td;
    }
    function unavailable(entry) {
        if (!entry.record_unambiguous) return 'Cal revisar els registres d’aquesta inscripció abans de validar.';
        if (!canWrite) return 'Només consulta.';
        if (entry.decision_unavailable_reason === 'UNSUPPORTED_NOVICE_COURSE') return 'La validació d’aquest curs encara no està habilitada.';
        if (entry.decision_unavailable_reason === 'UNSUPPORTED_DISCOUNT') return 'Aquest tipus de descompte requereix revisió de Secretaria.';
        if (entry.state !== 'PENDING') return 'Aquesta sol·licitud ja no està pendent de validar.';
        return 'La validació d’aquesta inscripció encara no està disponible.';
    }
    function renderRow(panel, entry) {
        const old = panel.rows.get(entry.id_insc);
        if (old) return old;
        const tr = document.createElement('tr');
        tr.dataset.enrollmentId = entry.id_insc;
        const key = panel.kind + ':' + entry.id_insc;
        const row = {key, panel, entry, tr, decision: pending[key]?.decision || '1', busy:false, done:false,
            reviewed:null, noEvidence:null, needsCaseAccess:false, canManageCaseAccess:false, validation:null};
        const [colour, symbol, label] = types[entry.discount_type] || ['lightGray','help_outline','Tipus pendent de revisar'];
        const isDocument = panel.kind === 'discounts' && (entry.decision_channel === 'DOCUMENTARY' || pending[key]?.channel === 'DOCUMENTARY');
        const isNovice = panel.kind === 'novices';
        const badge = document.createElement(isDocument || isNovice ? 'button' : 'span');
        badge.className = 'label tipus-desc ' + colour;
        badge.title = isNovice ? 'Obrir resguard de titulació: ' + label
            : isDocument ? 'Obrir justificant: ' + label : label;
        badge.setAttribute('aria-label', isDocument ? 'Obrir justificant: ' + label : isNovice ? 'Obrir resguard de titulació' : label);
        badge.append(icon(symbol));
        if (isDocument || isNovice) {
            badge.type = 'button';
            badge.dataset.action = 'document';
            row.documentButton = badge;
            badge.addEventListener('click', () => void (isNovice ? openNoviceDocument(row) : openDocument(row)));
        }
        row.toggle = document.createElement('button');
        row.toggle.type = 'button';
        row.toggle.className = 'label descompte-valid pointer lightGreen';
        row.toggle.dataset.action = 'verify';
        row.toggle.setAttribute('aria-label', 'Descompte verificat de ' + entry.name + ' ' + entry.surname);
        row.toggle.addEventListener('click', () => {
            if (row.toggle.disabled || !canWrite || row.busy || pending[key]) return;
            row.decision = row.decision === '1' ? '0' : '1';
            refreshRow(row);
        });
        row.send = document.createElement('button');
        row.send.type = 'button';
        row.send.className = 'boto boto-blau validat w-100';
        row.send.dataset.action = 'send';
        row.send.addEventListener('click', () => void submit(row));
        row.status = document.createElement('output');
        row.status.className = 'validation-row-status';
        row.status.setAttribute('role', 'status');
        row.status.setAttribute('aria-live', 'polite');
        row.paymentButton = document.createElement('button');
        row.paymentButton.type = 'button';
        row.paymentButton.className = 'validation-secondary-action';
        row.paymentButton.dataset.action = 'payment';
        row.paymentButton.textContent = 'Obtenir enllaç de pagament';
        row.paymentButton.addEventListener('click', () => void paymentAccess(row));
        row.paymentLink = document.createElement('a');
        row.paymentLink.hidden = true;
        row.paymentLink.target = '_blank';
        row.paymentLink.rel = 'noopener noreferrer';
        row.paymentLink.textContent = 'Obrir pagament';
        row.grantButton = document.createElement('button');
        row.grantButton.type = 'button';
        row.grantButton.className = 'validation-secondary-action';
        row.grantButton.dataset.action = 'grant';
        row.grantButton.textContent = 'Habilita l’accés a aquest expedient';
        row.grantButton.addEventListener('click', () => void grantCaseAccess(row));
        const action = document.createElement('div');
        action.append(row.send, row.status, row.grantButton, row.paymentButton, row.paymentLink);
        for (const [heading, content] of [['Tipus descompte',badge],['Nom',entry.name],['Cognoms',entry.surname],
            ['DNI',entry.dni],['E-mail',entry.email],['Verificat',row.toggle],['Aplicar i enviar',action]]) {
            tr.append(cell(heading, content));
        }
        panel.rows.set(entry.id_insc, row);
        panel.tbody.append(tr);
        if (pending[key]) show(row.status, 'Validació pendent de confirmació. Reprèn la mateixa petició.');
        else if (storageProblem) show(row.status, 'No es pot recuperar l’estat de la sessió. Cal revisar-lo abans de validar.', true);
        else if (!entry.can_start_decision) show(row.status, unavailable(entry));
        else if (isDocument) show(row.status, documentaryRead ? 'Obre el justificant abans de validar.' : 'El justificant encara no està disponible.');
        refreshRow(row);
        return row;
    }
    async function recoverMissing(panel) {
        let failure = null;
        for (const key of Object.keys(pending)) {
            const [kind, id] = key.split(':');
            if (kind !== panel.kind || panel.rows.has(id)) continue;
            try {
                const body = await readQueue({action:'detail',kind,idInsc:id,csrfToken:csrf.pending});
                capabilities(panel, body);
                if (body.result?.kind !== kind || !validEntry(body.result.entry) || body.result.entry.id_insc !== id) {
                    throw new Error('No s’ha pogut recuperar una validació pendent de confirmació.');
                }
                renderRow(panel, body.result.entry);
            } catch (error) {
                // One unavailable enrollment must not hide the other saved
                // requests. Keep every memo unchanged until its write is confirmed.
                failure ||= error instanceof Error ? error.message : 'No s’ha pogut consultar una validació pendent de confirmació.';
                // Lost transport or session/READ permission affects the whole
                // recovery batch; avoid a timeout for each remaining memo.
                if (error?.stopQueueRecovery === true) break;
            }
        }
        return failure;
    }
    async function loadQueue(panel, reset) {
        if (panel.busy || [...panel.rows.values()].some(row => row.busy)) return;
        panel.busy = true;
        panel.refresh.disabled = true;
        panel.next.disabled = true;
        // An earlier empty response is no longer authoritative while refreshing.
        panel.empty.hidden = true;
        show(panel.status, 'Carregant inscripcions…');
        try {
            const fields = {action:'pending',kind:panel.kind,csrfToken:csrf.pending};
            if (!reset && panel.cursor) fields.cursor = panel.cursor;
            const body = await readQueue(fields);
            const result = body.result;
            if (result?.kind !== panel.kind || !Array.isArray(result.entries) || result.entries.length > 50
                || !result.entries.every(validEntry) || typeof result.has_more !== 'boolean'
                || (result.has_more && (typeof result.next_cursor !== 'string' || result.next_cursor.length > 4096 || !result.next_cursor))) {
                throw new Error('No s’ha pogut verificar el llistat d’inscripcions pendents.');
            }
            capabilities(panel, body);
            if (reset) { panel.tbody.replaceChildren(); panel.rows.clear(); }
            for (const entry of result.entries) renderRow(panel, entry);
            panel.cursor = result.next_cursor || '';
            panel.next.hidden = !result.has_more;
            const recoveryFailure = await recoverMissing(panel);
            panel.empty.hidden = panel.rows.size > 0 || recoveryFailure !== null;
            show(panel.status, recoveryFailure || (panel.rows.size ? panel.rows.size + ' inscripcions carregades.' : ''), recoveryFailure !== null);
        } catch (error) {
            show(panel.status, error instanceof Error ? error.message : 'No es poden carregar les inscripcions.', true);
        } finally {
            panel.busy = false;
            panel.refresh.disabled = false;
            panel.next.disabled = false;
            for (const row of panel.rows.values()) refreshRow(row);
        }
    }
    async function openDocument(row) {
        if (row.busy || !documentaryRead) return;
        row.busy = true;
        row.reviewed = null;
        row.noEvidence = null;
        refreshRow(row);
        show(row.status, 'Obrint el justificant…');
        try {
            let binding;
            if (canWrite && documentaryWrite) {
                binding = await post(evidenceUrl, {action:'prepare-enrollment',id_insc:row.entry.id_insc,csrfToken:csrf.evidence});
                if (typeof binding.needs_case_access !== 'boolean' || typeof binding.can_manage_case_access !== 'boolean'
                    || !Array.isArray(binding.allowed_actions)) throw new Error('No s’ha pogut comprovar l’accés a l’expedient.');
                row.needsCaseAccess = binding.needs_case_access;
                row.canManageCaseAccess = binding.can_manage_case_access;
            } else {
                const lookup = await post('/ajax/uc116-justificants.php', {action:'lookup',idInsc:row.entry.id_insc,csrf:csrf.lookup});
                binding = lookup.lookup;
            }
            const validation = binding?.uuid_validation;
            if (String(binding?.id_insc) !== row.entry.id_insc || !uuidPattern.test(validation)) {
                throw new Error('El justificant no correspon a aquesta inscripció.');
            }
            row.validation = validation;
            if (row.needsCaseAccess) {
                show(row.status, row.canManageCaseAccess
                    ? 'L’expedient està preparat. Habilita’n l’accés per poder revisar i validar.'
                    : 'L’expedient està preparat. La responsable ha d’habilitar l’accés a aquest cas.');
                return;
            }
            if (pending[row.key]?.mode === 'WITHOUT_EVIDENCE') {
                show(row.status, 'Hi ha una denegació pendent de confirmar. Prem REPRÈN per continuar amb la mateixa validació.');
                return;
            }
            if (canWrite && documentaryWrite && !pending[row.key]) {
                const state = await post(evidenceUrl, {action:'review-state',uuid_validation:validation,csrfToken:csrf.evidence});
                if (state.uuid_validation !== validation || !hashPattern.test(state.evidence_state_hash)
                    || !Array.isArray(state.allowed_decisions)) throw new Error('No s’ha pogut comprovar l’estat del justificant.');
                if (state.evidence_state !== 'REVIEWABLE') {
                    row.reviewed = null;
                    if (['NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED'].includes(state.evidence_state)
                        && state.allowed_decisions.length === 1 && state.allowed_decisions[0] === 'REJECTED') {
                        row.noEvidence = {validation,hash:state.evidence_state_hash,reason:state.evidence_state};
                        row.decision = '0';
                        show(row.status, 'No hi ha un justificant disponible per revisar. Pots denegar el descompte o tornar a comprovar el document.');
                    } else {
                        row.noEvidence = null;
                        show(row.status, 'El justificant encara s’està preparant. Torna a comprovar-lo abans de validar.');
                    }
                    return;
                }
                if (!binding.allowed_actions.includes('preview') || !binding.allowed_actions.includes('download')) {
                    row.needsCaseAccess = true;
                    show(row.status, row.canManageCaseAccess
                        ? 'El justificant està disponible. Habilita l’accés a aquest expedient per revisar-lo.'
                        : 'El justificant està disponible. La responsable ha d’habilitar-ne l’accés de lectura.');
                    return;
                }
            }
            row.noEvidence = null;
            const preview = await post(evidenceUrl, {action:'preview',uuid_validation:validation,csrfToken:csrf.evidence});
            if (preview.uuid_validation !== validation || !hashPattern.test(preview.content_hash)
                || !['application/pdf','image/jpeg','image/png'].includes(preview.mime_type)
                || !Number.isInteger(preview.size_bytes) || preview.size_bytes < 1 || preview.size_bytes > 2097152) {
                throw new Error('No es pot comprovar el justificant d’aquesta inscripció.');
            }
            const memo = pending[row.key];
            if (memo && (memo.validation !== validation || memo.hash !== preview.content_hash)) {
                throw new Error('El justificant ha canviat. Cal revisar la validació pendent abans de continuar.');
            }
            const response = await request(evidenceUrl, {action:'download',uuid_validation:validation,csrfToken:csrf.evidence});
            const mime = (response.headers.get('Content-Type') || '').split(';')[0].trim();
            const hash = response.headers.get('X-UC020B-Content-SHA256');
            if (!response.ok || hash !== preview.content_hash || mime !== preview.mime_type) {
                throw new Error('El justificant no està disponible o no tens permís per obrir-lo.');
            }
            const bytes = await response.arrayBuffer();
            if (bytes.byteLength !== preview.size_bytes || bytes.byteLength > 2097152 || !window.crypto?.subtle) {
                throw new Error('No es pot verificar la integritat del justificant.');
            }
            const computed = Array.from(new Uint8Array(await window.crypto.subtle.digest('SHA-256', bytes)), n => n.toString(16).padStart(2,'0')).join('');
            if (computed !== hash) throw new Error('El justificant rebut no coincideix amb el document verificat.');
            const url = URL.createObjectURL(new Blob([bytes], {type:mime}));
            const link = document.createElement('a');
            link.href = url;
            link.download = 'justificant.' + ({'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'})[mime];
            link.rel = 'noreferrer noopener';
            document.body.append(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
            row.reviewed = {validation, hash};
            show(row.status, 'Justificant descarregat. Revisa’l abans de prémer ENVIA.');
        } catch (error) {
            row.reviewed = null;
            show(row.status, error instanceof Error ? error.message : 'No es pot obrir el justificant.', true);
        } finally { row.busy = false; refreshRow(row); }
    }

    async function openNoviceDocument(row) {
        if (row.busy) return;
        row.busy = true; refreshRow(row);
        show(row.status, 'Obrint el resguard de titulació…');
        try {
            const response = await request('/ajax/alumnes/reviewNoviceQualification.php', {
                idInsc:row.entry.id_insc,csrfToken:csrf.novice
            });
            const mime = (response.headers.get('Content-Type') || '').split(';')[0].trim();
            const hash = response.headers.get('X-UC111-Content-SHA256');
            if (!response.ok || !hashPattern.test(hash || '') || !['application/pdf','image/jpeg','image/png'].includes(mime)) {
                throw new Error('El resguard de titulació no està disponible o no tens accés a aquest expedient.');
            }
            const bytes = await response.arrayBuffer();
            if (!bytes.byteLength || bytes.byteLength > 5242880 || !window.crypto?.subtle) {
                throw new Error('No es pot comprovar el resguard de titulació.');
            }
            const actual = Array.from(new Uint8Array(await window.crypto.subtle.digest('SHA-256',bytes)), n=>n.toString(16).padStart(2,'0')).join('');
            if (actual !== hash) throw new Error('El resguard de titulació no coincideix amb el document verificat.');
            const url=URL.createObjectURL(new Blob([bytes],{type:mime}));
            const link=document.createElement('a');
            link.href=url; link.download='titulacio.'+({'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'})[mime];
            link.rel='noreferrer noopener'; document.body.append(link); link.click(); link.remove();
            window.setTimeout(()=>URL.revokeObjectURL(url),30000);
            show(row.status,'Resguard descarregat. Revisa’l abans de prémer ENVIA.');
        } catch(error) {
            show(row.status,error instanceof Error?error.message:'No es pot obrir el resguard de titulació.',true);
        } finally { row.busy=false; refreshRow(row); }
    }

    async function grantCaseAccess(row) {
        if (row.busy || !row.canManageCaseAccess || !row.needsCaseAccess || !uuidPattern.test(row.validation)) return;
        if (!window.confirm('Habilitar el teu accés a aquest expedient durant 24 hores per revisar-lo i completar-ne la validació?')) return;
        row.busy=true;refreshRow(row);
        try {
            const result=await post('/ajax/alumnes/manageSensitiveDiscountGrants.php',{
                action:'grant-current-case',id_insc:row.entry.id_insc,uuid_validation:row.validation,csrfToken:csrf.evidence
            });
            if (String(result.result?.id_insc)!==row.entry.id_insc || result.result?.uuid_validation!==row.validation
                || result.result?.access_prepared!==true) throw new Error('No s’ha confirmat l’accés a aquest expedient.');
            row.needsCaseAccess=false;
        }catch(error){
            show(row.status,error instanceof Error?error.message:'No s’ha pogut habilitar l’accés.',true);
        }finally{row.busy=false;refreshRow(row);}
        if (!row.needsCaseAccess) await openDocument(row);
    }

    async function paymentAccess(row) {
        if (row.busy || !canWrite || !row.done) return;
        row.busy=true;row.paymentLink.hidden=true;refreshRow(row);
        try {
            let result;
            const unavailable='No s’ha pogut obtenir l’enllaç. Comprova que totes les validacions estiguin resoltes i torna-ho a provar.';
            if(row.entry.decision_channel==='NOVICE'){
                result=await post('/ajax/alumnes/novicePaymentAccess.php',{idInsc:row.entry.id_insc,csrfToken:csrf.novice},unavailable);
            }else if(row.entry.decision_channel==='USOC'){
                const body=await post('/ajax/alumnes/sendMsgValidatCurosDescomptes.php',{
                    action:'payment-access',idInsc:row.entry.id_insc,csrfToken:csrf.usoc
                },unavailable);
                const access=body.access;
                if(body.status!=='ACCESS_CREATED'||access?.purpose!=='ENROLLMENT_ACCESS_ONLY')throw new Error('No s’ha pogut verificar l’enllaç USOC.');
                result={...access,available:true};
            }else{
                result=await post(evidenceUrl,{action:'payment-access',id_insc:row.entry.id_insc,csrfToken:csrf.evidence},unavailable);
            }
            if (String(result.id_insc)!==row.entry.id_insc || typeof result.available!=='boolean'
                || result.payment_created!==false || result.notification_sent!==false) throw new Error('No s’ha pogut verificar l’enllaç de pagament.');
            if (!result.available) {
                if (!['VALIDATION_PENDING','NO_PENDING_AMOUNT'].includes(result.reason)) throw new Error('No s’ha pogut verificar la disponibilitat del pagament.');
                show(row.status,result.reason==='VALIDATION_PENDING'
                    ? 'Validació aplicada. Falta resoldre l’altra validació abans de poder pagar.'
                    : 'Validació aplicada. Aquesta matrícula no té cap import pendent.');
                return;
            }
            const url=new URL(result.url);
            if (url.origin!=='https://pay-dev.prisma.cat' || url.username || url.password) throw new Error('L’enllaç de pagament no correspon a aquest entorn.');
            row.paymentLink.href=url.href;row.paymentLink.hidden=false;
            show(row.status,'Enllaç de pagament disponible. Obtenir-lo no inicia cap cobrament.');
        }catch(error){
            row.paymentLink.removeAttribute('href');
            show(row.status,error instanceof Error?error.message:'No s’ha pogut obtenir l’enllaç.',true);
        }finally{row.busy=false;refreshRow(row);}
    }
    async function project(action, memo) {
        const body = await post(projectionUrl, {action,uuid_validation:memo.validation,request_id:memo.projectionId,csrfToken:csrf.evidence});
        const statuses = {'bind-approved-amount':'APPROVED_AMOUNT_BOUND',inspect:'QUOTE_PREVIEW',prepare:'READY_FOR_WEB',complete:'DONE',reconcile:'DONE','reconcile-notification':'NOTIFICATION_RECORDED'};
        if (body.uuid_validation !== memo.validation || body.payment_enabled !== false || body.status !== statuses[action]
            || (action !== 'inspect' && body.request_id !== memo.projectionId)) {
            throw new Error('No s’ha pogut comprovar el resultat d’aquesta validació.');
        }
        if (action === 'inspect') {
            if (body.requires_reconfirmation !== false || body.commercial_applied !== false
                || !/^[0-9]{1,10}\.[0-9]{2}$/.test(body.proposed_net || '') || Number(body.proposed_net) <= 0
                || !/^[A-Za-z0-9._:-]{2,80}$/.test(body.quote_revision || '')) throw new Error('La tarifa no s’ha pogut verificar.');
        } else if (action === 'reconcile-notification') {
            if (body.notification_recorded !== true || body.notification_sent !== false) throw new Error('L’avís encara no s’ha pogut registrar.');
        } else {
            if (typeof body.idempotency_reused !== 'boolean') throw new Error('No s’ha confirmat el registre de la validació.');
            if (action === 'bind-approved-amount' && body.commercial_applied !== false) throw new Error('No s’ha verificat la tarifa.');
            if (action === 'prepare' && (body.web_applied !== false || body.requires_reconfirmation !== false)) throw new Error('No s’ha confirmat la preparació de la validació.');
            if (['complete','reconcile'].includes(action) && (body.web_applied !== true || body.notification_sent !== false)) throw new Error('No s’ha confirmat l’aplicació de la validació.');
        }
        return body;
    }
    async function documentary(row, memo) {
        // Rebind every attempt through the current WRITE-authorized case
        // preparation. An explicit no-proof denial has DECIDE permission,
        // never a fabricated READ_EVIDENCE grant merely to look up metadata.
        const binding = await post(evidenceUrl, {
            action:'prepare-enrollment',id_insc:row.entry.id_insc,csrfToken:csrf.evidence
        });
        if (String(binding.id_insc) !== row.entry.id_insc || binding.uuid_validation !== memo.validation) {
            throw new Error('La validació pendent no correspon a aquesta inscripció. Cal revisar-la abans de continuar.');
        }
        if (binding.needs_case_access !== false) {
            row.validation=memo.validation;row.needsCaseAccess=true;
            row.canManageCaseAccess=binding.can_manage_case_access===true;
            throw new Error('Cal habilitar l’accés a aquest expedient abans de reprendre la validació.');
        }
        // Persist each next phase before starting it. A possibly committed WEB
        // write can only be reconciled with its original request, never repeated.
        while (true) {
            if (memo.stage === 'resolve') {
                show(row.status, 'Registrant la validació…');
                const fields={action:memo.mode==='WITHOUT_EVIDENCE'?'resolve-without-evidence':'resolve',
                    uuid_validation:memo.validation,request_id:memo.requestId,
                    decision:memo.decision==='1'?'APPROVED':'REJECTED',csrfToken:csrf.evidence};
                if (memo.mode==='WITHOUT_EVIDENCE') {
                    fields.reason=memo.reason;fields.evidence_state_hash=memo.hash;
                } else fields.content_hash=memo.hash;
                const result = await post(evidenceUrl,fields);
                if (result.uuid_validation !== memo.validation || result.status !== (memo.decision === '1' ? 'APPROVED':'REJECTED')
                    || !['PENDING_PROJECTION','DONE'].includes(result.projection_status)
                    || typeof result.idempotency_reused !== 'boolean' || result.payment_enabled !== false || result.notification_sent !== false) {
                    throw new Error('No s’ha confirmat la resolució del justificant.');
                }
                memo = persist(row.key, {...memo,stage:memo.decision === '1' ? 'bind':'inspect'});
            } else if (memo.stage === 'bind') {
                await project('bind-approved-amount', memo);
                memo = persist(row.key, {...memo,stage:'inspect'});
            } else if (memo.stage === 'inspect') {
                await project('inspect', memo);
                memo = persist(row.key, {...memo,stage:'prepare'});
            } else if (memo.stage === 'prepare') {
                show(row.status, 'Aplicant la validació…');
                await project('prepare', memo);
                memo = persist(row.key, {...memo,stage:'complete'});
            } else if (memo.stage === 'complete') {
                memo = persist(row.key, {...memo,stage:'reconcile'});
                await project('complete', memo);
                memo = persist(row.key, {...memo,stage:'notify'});
            } else if (memo.stage === 'reconcile') {
                show(row.status, 'Comprovant l’aplicació de la validació…');
                await project('reconcile', memo);
                memo = persist(row.key, {...memo,stage:'notify'});
            } else if (memo.stage === 'notify') {
                show(row.status, 'Validació aplicada. Registrant l’avís…');
                await project('reconcile-notification', memo);
                return 'Validació aplicada. Avisos a l’alumne i a Secretaria pendents d’enviament.';
            }
        }
    }
    async function submit(row) {
        if (!canAct(row)) return;
        let memo = pending[row.key];
        if (!memo) {
            const review = row.entry.decision_channel === 'USOC' ? 'la confirmació d’afiliació USOC'
                : row.entry.decision_channel === 'NOVICE' ? 'el resguard de titulació' : 'el justificant';
            const question = row.noEvidence
                ? 'No hi ha un justificant disponible per revisar de ' + row.entry.name + ' ' + row.entry.surname + '.\n\nDenegar el descompte i preparar els avisos a l’alumne i a Secretaria?'
                : 'Has revisat ' + review + ' de ' + row.entry.name + ' ' + row.entry.surname
                    + '?\n\n' + (row.decision === '1' ? 'Aprovar' : 'Denegar') + ' la validació, aplicar-la i preparar els avisos a l’alumne i a Secretaria?';
            if (!window.confirm(question)) return;
            memo = {requestId:uuid(),decision:row.decision,channel:row.entry.decision_channel,stage:'decide'};
            if (memo.channel === 'DOCUMENTARY') {
                const source=row.noEvidence || row.reviewed;
                if (!source) return;
                memo = {...memo,stage:'resolve',validation:source.validation,hash:source.hash,projectionId:uuid()};
                if (row.noEvidence) memo={...memo,mode:'WITHOUT_EVIDENCE',reason:source.reason};
            }
        }
        try { memo = persist(row.key, memo); }
        catch (error) { show(row.status, error.message, true); refreshRow(row); return; }
        row.busy = true;
        refreshRow(row);
        show(row.status, 'Aplicant la validació…');
        try {
            let message;
            if (memo.channel === 'DOCUMENTARY') {
                message = await documentary(row, memo);
            } else {
                const isNovice = memo.channel === 'NOVICE';
                const fields = {idInsc:row.entry.id_insc,verificat:memo.decision,requestId:memo.requestId,
                    csrfToken:isNovice ? csrf.novice : csrf.usoc};
                if (isNovice) fields.responseFormat = 'json';
                else fields.action = 'decide';
                const body = await post(isNovice ? '/ajax/alumnes/sendMsgValidatProfessorNovell.php' : '/ajax/alumnes/sendMsgValidatCurosDescomptes.php', fields);
                if (String(body.idInsc) !== row.entry.id_insc || body.requestId !== memo.requestId || !['APPLIED','ALREADY_APPLIED'].includes(body.status)
                    || (isNovice && body.notification_queued !== true)
                    || (!isNovice && (body.validDesc !== (memo.decision === '1' ? 1:2) || body.notificationSent !== false
                        || !['PENDING','SENDING','SENT','FAILED','CANCELLED','NOT_QUEUED'].includes(body.notificationStatus)))) {
                    throw new Error('La resposta no confirma aquesta validació.');
                }
                message = isNovice ? 'Validació aplicada. Avisos a l’alumne i a Secretaria registrats per enviar.'
                    : body.notificationStatus === 'PENDING' ? 'Validació aplicada. Avisos a l’alumne i a Secretaria pendents d’enviament.'
                    : body.notificationStatus === 'SENT' ? 'Validació aplicada. Avisos a l’alumne i a Secretaria enviats.'
                    : body.notificationStatus === 'SENDING' ? 'Validació aplicada. Avisos en procés; enviament pendent de confirmar.'
                        : 'Validació aplicada. L’enviament dels avisos requereix revisió.';
            }
            clearPending(row.key);
            row.done = true;
            show(row.status, message);
        } catch (error) {
            const saved = pending[row.key];
            const prefix = saved?.stage === 'notify' ? 'Validació aplicada; avís pendent de confirmar. '
                : 'Validació pendent de confirmació. ';
            show(row.status, prefix + (error instanceof Error ? error.message : 'Prem REPRÈN per continuar.'), true);
        } finally { row.busy = false; refreshRow(row); }
    }

    for (const kind of kinds) {
        const el = root.querySelector('[data-validation-kind="' + kind + '"]');
        if (!el) return;
        const panel = {kind,el,tbody:el.querySelector('[data-role="rows"]'),status:el.querySelector('[data-role="queue-status"]'),
            empty:el.querySelector('[data-role="empty"]'),refresh:el.querySelector('[data-action="refresh"]'),
            next:el.querySelector('[data-action="next"]'),rows:new Map(),busy:false,cursor:'',canNovice:false,canUsoc:false,canDocumentary:false};
        panels.set(kind, panel);
        panel.refresh.addEventListener('click', () => void loadQueue(panel, true));
        panel.next.addEventListener('click', () => void loadQueue(panel, false));
        if (!hashPattern.test(actor) || !Object.values(csrf).every(value => hashPattern.test(value))) {
            show(panel.status, 'No es pot comprovar la sessió. Torna a entrar a la intranet.', true);
            panel.refresh.disabled = true;
        } else void loadQueue(panel, true);
    }
})();
