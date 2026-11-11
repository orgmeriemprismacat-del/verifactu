'use strict';

// Metadata comes from WEB. Decisions keep the existing durable WEB/SIF coordinator.
(() => {
    const byId = id => document.getElementById(id);
    const panel = byId('uc111-secretaria');
    if (!panel) return;
    const actor = panel.getAttribute('data-actor-scope') || '';
    const csrf = document.querySelector('meta[name="csrf-token-validar-docent-novell"]')?.content || '';
    const canWrite = panel.getAttribute('data-can-write') === '1';
    const list = byId('uc111-cua');
    const queueStatus = byId('uc111-cua-estat');
    const reload = byId('uc111-carregar');
    const next = byId('uc111-seguents');
    const form = byId('uc111-consulta');
    const enrollmentInput = byId('uc111-id');
    const summary = byId('uc111-resum');
    const decisionPanel = byId('uc111-decisio');
    const decision = byId('uc111-sentit');
    const reviewed = byId('uc111-acreditacio');
    const confirm = byId('uc111-confirmar');
    const message = byId('uc111-missatge');
    const recoveries = byId('uc111-reintents');
    let selected = null;
    let busy = false;
    let queueBusy = false;
    let version = 0;
    let cursor = '0';
    const storageKey = 'uc111:secretaria:' + actor;
    let pending = Object.create(null);
    let storageProblem = false;
    const idValid = id => /^[1-9][0-9]{0,9}$/.test(String(id)) && Number(id) <= 2147483647;
    const requestValid = id => typeof id === 'string' && /^[A-Za-z0-9._:-]{1,120}$/.test(id);
    const stateLabel = state => ({ PENDING: 'Pendent', VALIDATED: 'Validat', REJECTED: 'Denegat',
        REVIEW_REQUIRED: 'Cal revisar les dades de la inscripció' })[state] || 'Estat desconegut';

    function show(target, text, error = false) {
        target.textContent = text;
        target.classList.toggle('error', error);
    }
    if (!/^[a-f0-9]{64}$/.test(actor) || !/^[a-f0-9]{64}$/.test(csrf)) {
        show(queueStatus, 'No es pot comprovar la sessió. Torna a entrar a la intranet.', true);
        reload.disabled = true;
        return;
    }
    try {
        const raw = sessionStorage.getItem(storageKey);
        if (raw) {
            const saved = JSON.parse(raw);
            if (!saved || Array.isArray(saved) || typeof saved !== 'object' || Object.keys(saved).length > 50) {
                throw new Error('Invalid recovery data');
            }
            for (const [id, item] of Object.entries(saved)) {
                if (!idValid(id) || !item || !requestValid(item.requestId) || !['0', '1'].includes(item.decision)) {
                    throw new Error('Invalid recovery entry');
                }
                pending[id] = { requestId: item.requestId, decision: item.decision };
            }
        }
    } catch (_) { storageProblem = true; }

    function savePending(id, item) {
        if (storageProblem || (!pending[id] && Object.keys(pending).length >= 50)) {
            throw new Error('No es pot conservar el reintent. Resol les peticions pendents abans de registrar-ne una altra.');
        }
        const saved = { ...pending, [id]: item };
        const encoded = JSON.stringify(saved);
        try {
            sessionStorage.setItem(storageKey, encoded);
            if (sessionStorage.getItem(storageKey) !== encoded) throw new Error('Storage unavailable');
        } catch (_) {
            throw new Error('El navegador no pot conservar aquesta petició. Habilita l’emmagatzematge de la sessió abans de continuar.');
        }
        pending = saved;
        renderRecoveries();
    }
    function clearPending(id) {
        delete pending[id];
        try { sessionStorage.setItem(storageKey, JSON.stringify(pending)); } catch (_) {}
        renderRecoveries();
    }
    function requestId() {
        if (!window.crypto?.getRandomValues) throw new Error('El navegador no pot preparar una petició segura.');
        if (typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        return 'novice-' + Array.from(bytes, n => n.toString(16).padStart(2, '0')).join('');
    }
    async function post(url, values) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams({ ...values, csrfToken: csrf })
        });
        let body;
        try { body = await response.json(); } catch (_) {}
        if (!response.ok || body?.ok !== true) {
            throw new Error('No s’ha pogut confirmar l’operació. Si has registrat una decisió, conserva el mateix reintent.');
        }
        return body;
    }
    function validEntry(row) {
        return row && idValid(row.id_insc) && row.course === 'JASOM'
            && typeof row.name === 'string' && typeof row.edition === 'string'
            && ['PENDING','VALIDATED','REJECTED','REVIEW_REQUIRED'].includes(row.state)
            && typeof row.record_unambiguous === 'boolean' && typeof row.can_start_decision === 'boolean'
            && [null,0,1,2].includes(row.legacy_status);
    }
    function renderRecoveries() {
        recoveries.replaceChildren();
        for (const [id, item] of Object.entries(pending)) {
            const li = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = 'Reprendre inscripció ' + id + ' · ' + (item.decision === '1' ? 'aprovar' : 'denegar');
            button.addEventListener('click', () => { if (!busy) { enrollmentInput.value = id; inspect(id); } });
            li.append(button);
            recoveries.append(li);
        }
        recoveries.hidden = Object.keys(pending).length === 0;
    }
    async function inspect(id) {
        if (busy) return;
        const current = ++version;
        selected = null;
        decisionPanel.hidden = true;
        if (!idValid(id)) { show(summary, 'L’identificador de la inscripció no és vàlid.', true); return; }
        show(summary, 'Consultant la inscripció…');
        try {
            const body = await post('/ajax/alumnes/uc111NoviceQueue.php', { action: 'detail', idInsc: String(id) });
            if (current !== version || busy) return;
            const row = body.result?.entry;
            if (!validEntry(row) || String(row.id_insc) !== String(id)) throw new Error('La resposta no correspon a la inscripció seleccionada.');
            show(summary, (row.name || 'Inscripció ' + id) + ' · JASOM · ' + row.edition + ' · ' + stateLabel(row.state));
            selected = row;
            const replay = pending[id];
            const matchingReplay = replay && row.record_unambiguous
                && [0, replay.decision === '1' ? 1 : 2].includes(row.legacy_status);
            if (canWrite && body.can_decide === true && (row.can_start_decision || matchingReplay)) {
                decisionPanel.hidden = false;
                decision.value = replay?.decision ?? '';
                decision.disabled = !!replay;
                reviewed.checked = false;
                confirm.disabled = false;
                confirm.textContent = replay ? 'Reintentar la mateixa decisió' : 'Registrar decisió';
                show(message, replay ? 'Petició pendent: ' + replay.requestId + '. Es reprendrà la mateixa decisió.'
                    : 'Revisa la titulació i selecciona la resolució abans de confirmar.');
            } else if (replay) {
                show(message, 'La petició ' + replay.requestId + ' continua pendent de conciliació. Cal revisar l’estat abans de continuar.', true);
            } else if (row.can_start_decision && canWrite && body.can_decide !== true) {
                show(message, 'La validació de docents novells encara no està habilitada en aquest entorn.');
            } else {
                show(message, row.record_unambiguous ? 'Consulta de l’estat registrat.' : 'Hi ha registres contradictoris. Revisa la inscripció abans de decidir.', !row.record_unambiguous);
            }
        } catch (error) {
            if (current === version) show(summary, error.message, true);
        }
    }
    async function loadQueue(reset) {
        if (queueBusy) return;
        queueBusy = true;
        reload.disabled = true;
        next.disabled = true;
        show(queueStatus, 'Consultant docents novells pendents…');
        try {
            const body = await post('/ajax/alumnes/uc111NoviceQueue.php', { action: 'pending', after: reset ? '0' : cursor });
            const page = body.result;
            if (!page || !Array.isArray(page.entries) || page.entries.length > 50
                || !page.entries.every(validEntry) || typeof page.has_more !== 'boolean'
                || (page.has_more && !idValid(page.next_after))) throw new Error('No s’ha pogut verificar el llistat de docents novells.');
            if (reset) list.replaceChildren();
            for (const row of page.entries) {
                const li = document.createElement('li');
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = 'Inscripció ' + row.id_insc + ' · ' + (row.name || 'Sense nom') + ' · ' + row.edition + ' · ' + stateLabel(row.state);
                button.addEventListener('click', () => { if (!busy) { enrollmentInput.value = row.id_insc; inspect(row.id_insc); } });
                li.append(button);
                list.append(li);
            }
            cursor = page.next_after || '0';
            next.hidden = !page.has_more;
            show(queueStatus, list.children.length ? 'Selecciona una inscripció per consultar-la.' : 'No hi ha docents novells pendents de validar.');
        } catch (error) { show(queueStatus, error.message, true); }
        finally { queueBusy = false; reload.disabled = false; next.disabled = false; }
    }
    form.addEventListener('submit', event => { event.preventDefault(); inspect(enrollmentInput.value.trim()); });
    reload.addEventListener('click', () => loadQueue(true));
    next.addEventListener('click', () => loadQueue(false));
    confirm.addEventListener('click', async () => {
        if (!canWrite || busy || !selected || decisionPanel.hidden) return;
        if (!reviewed.checked || !['0','1'].includes(decision.value)) {
            show(message, 'Confirma que has revisat la titulació i selecciona aprovar o denegar.', true); return;
        }
        const id = String(selected.id_insc);
        const previous = pending[id];
        if (previous && previous.decision !== decision.value) {
            show(message, 'Ja hi ha una decisió pendent. Reintenta el mateix sentit.', true); return;
        }
        let item;
        try {
            item = previous || { requestId: requestId(), decision: decision.value };
            savePending(id, item);
        } catch (error) { show(message, error.message, true); return; }
        busy = true;
        ++version;
        confirm.disabled = true;
        decision.disabled = true;
        show(message, 'Registrant la decisió… Petició: ' + item.requestId);
        try {
            const body = await post('/ajax/alumnes/sendMsgValidatProfessorNovell.php', {
                idInsc: id, verificat: item.decision, requestId: item.requestId, responseFormat: 'json'
            });
            if (String(body.idInsc) !== id || body.requestId !== item.requestId
                || !['APPLIED','ALREADY_APPLIED'].includes(body.status) || body.notification_queued !== true) {
                throw new Error('La confirmació rebuda és incompleta. Conserva el mateix reintent.');
            }
            clearPending(id);
            selected = null;
            decisionPanel.hidden = true;
            show(message, 'Decisió registrada i avisos preparats. L’enviament dels correus es comprova per separat.');
            show(summary, 'Inscripció ' + id + ' · ' + (item.decision === '1' ? 'Validada' : 'Denegada'));
            loadQueue(true);
        } catch (error) {
            show(message, error.message + ' Petició: ' + item.requestId, true);
            confirm.textContent = 'Reintentar la mateixa decisió';
        } finally { busy = false; confirm.disabled = false; }
    });
    renderRecoveries();
    if (storageProblem) show(message, 'No s’han pogut recuperar les peticions d’aquesta sessió. Revisa-les abans de registrar una nova decisió.', true);
    loadQueue(true);
})();
