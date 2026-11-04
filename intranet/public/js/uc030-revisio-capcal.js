'use strict';

// UC030 registers a human review; only the existing SIF worker sends to AEAT.
(() => {
    const root = document.getElementById('uc030-head-review');
    if (!root) return;
    const ids = ['discover', 'identities', 'head', 'successor', 'attempt', 'preview', 'status-head', 'review',
        'summary', 'reason', 'confirmed', 'confirm', 'refresh', 'reset', 'recovery', 'status'];
    const ui = Object.fromEntries(ids.map(id => [id, document.getElementById('uc030-' + id)]));
    const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const uuid4 = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const sha = /^[a-f0-9]{64}$/;
    const endpoint = '/intranet-dev/ajax/alumnes/uc030-revisio-capcal.php';
    const storageKey = 'uc030_head_review:' + root.dataset.actorContext;
    let pending = null, prepared = null, result = null, state = 'EMPTY', busy = false;
    let replayChecked = false, storageReady = false, recoveryCorrupt = false;
    const positiveId = value => Number.isSafeInteger(value) && value > 0;
    const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);
    const isUuid = value => typeof value === 'string' && uuid.test(value);
    const isSha = value => typeof value === 'string' && sha.test(value);
    const message = text => { ui.status.textContent = text; };

    function inputId(element) {
        const value = element.value.trim();
        const number = Number(value);
        if (!/^[0-9]+$/.test(value) || !positiveId(number)) throw new Error('Introdueix un identificador de cua enter, positiu i exacte.');
        return number;
    }
    function identities() {
        const head = inputId(ui.head), successor = inputId(ui.successor);
        const attempt = ui.attempt.value.trim().toLowerCase();
        if (successor <= head || !uuid.test(attempt)) throw new Error('Revisa l’ordre de les cues i l’UUID de l’últim intent rebutjat.');
        return {head_queue_id: head, successor_queue_id: successor, attempt_uuid: attempt};
    }
    function validCommand(command) {
        return object(command) && command.action === 'confirm' && positiveId(command.head_queue_id)
            && positiveId(command.successor_queue_id) && command.successor_queue_id > command.head_queue_id
            && typeof command.attempt_uuid === 'string' && uuid.test(command.attempt_uuid)
            && typeof command.command_id === 'string' && uuid4.test(command.command_id)
            && typeof command.expected_fingerprint === 'string' && sha.test(command.expected_fingerprint)
            && typeof command.reason === 'string' && command.reason.trim().length >= 12
            && new TextEncoder().encode(command.reason).length <= 2000
            && !/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/.test(command.reason)
            && command.confirmed === true
            && Object.keys(command).every(key => ['action', 'head_queue_id', 'successor_queue_id', 'attempt_uuid',
                'command_id', 'expected_fingerprint', 'reason', 'confirmed'].includes(key));
    }
    function validReview(review) {
        if (!object(review) || !isUuid(review.invoice_uuid)
            || !isUuid(review.approval_event_uuid) || !isUuid(review.execution_event_uuid)
            || typeof review.evidence_id !== 'string' || review.evidence_id.length < 1 || review.evidence_id.length > 80
            || !isSha(review.response_sha256)
            || !['local', 'test', 'development', 'preproduction', 'production'].includes(review.source_environment)
            || !['preproduction', 'production'].includes(review.submission_environment)
            || !(review.historical_release_id === null || typeof review.historical_release_id === 'string'
                && review.historical_release_id.length <= 128)) return false;
        return ['predecessor', 'successor'].every(key => {
            const record = review[key];
            return object(record) && positiveId(record.record_id) && positiveId(record.fiscal_order)
                && (key === 'successor' ? record.record_type === 'ANULACIO' : ['ALTA', 'SUBSANACIO', 'ANULACIO'].includes(record.record_type))
                && isSha(record.record_hash);
        }) && review.successor.record_id !== review.predecessor.record_id
            && review.successor.fiscal_order > review.predecessor.fiscal_order;
    }
    function validObservation(value) {
        return object(value) && value.observation_only === true && value.legacy_preflight_uses_physical_head === false
            && value.preflight_uses_effective_head === true && value.scheduling_contract === 'UC030_UC031_TERMINAL_V1'
            && typeof value.flow_control_hold === 'boolean'
            && (value.physical_head_id === null || positiveId(value.physical_head_id))
            && (value.effective_head_id === null || positiveId(value.effective_head_id))
            && (value.effective_head_id === null ? value.effective_head_status === null
                : ['PENDING', 'RETRY', 'PROCESSING', 'REVIEW', 'DEAD_LETTER'].includes(value.effective_head_status));
    }
    function validateResponse(value, request) {
        if (request.action === 'discover' && object(value) && value.ok === true && value.state === 'NO_REVIEWABLE_HEAD') {
            const empty = value.reason_code === 'EMPTY';
            if (!['EMPTY', 'HEAD_NOT_TERMINAL', 'NO_APPROVED_SUCCESSOR'].includes(value.reason_code)
                || !validObservation(value.queue_observation)
                || (empty ? value.head_queue_id !== null || value.head_status !== null
                    : !positiveId(value.head_queue_id) || !['PENDING', 'RETRY', 'PROCESSING', 'REVIEW', 'DEAD_LETTER'].includes(value.head_status))
                || value.queue_observation.effective_head_id !== value.head_queue_id
                || value.queue_observation.effective_head_status !== value.head_status) {
                throw new Error('La localització del capçal ha retornat un estat incoherent. No s’ha preparat cap revisió.');
            }
            return value;
        }
        if (!object(value) || value.ok !== true
            || request.action !== 'discover' && value.head_queue_id !== request.head_queue_id
            || !positiveId(value.head_queue_id)) throw new Error('La resposta no identifica el capçal consultat. Conserva la referència i consulta’n l’estat.');
        if (request.action === 'discover' && (value.state !== 'READY_FOR_REVIEW'
            || !validObservation(value.queue_observation)
            || value.queue_observation.effective_head_id !== value.head_queue_id
            || value.queue_observation.effective_head_status !== 'DEAD_LETTER')) {
            throw new Error('La localització no acredita un capçal rebutjat revisable.');
        }
        if (value.state === 'NOT_REVIEWED') {
            if (request.action !== 'status' || value.receipt_event_uuid !== null) throw new Error('Resposta de revisió incoherent.');
            return value;
        }
        if (!positiveId(value.successor_queue_id) || value.successor_queue_id <= value.head_queue_id
            || !isUuid(value.attempt_uuid) || !validReview(value.review) || !validObservation(value.queue_observation)) {
            throw new Error('La resposta de revisió o la seva evidència és incompleta. Consulta l’estat abans de continuar.');
        }
        if (request.action !== 'status' && request.action !== 'discover'
            && (value.successor_queue_id !== request.successor_queue_id || value.attempt_uuid !== request.attempt_uuid)) {
            throw new Error('La resposta correspon a unes altres referències.');
        }
        if (value.state === 'READY_FOR_REVIEW') {
            if (!['preview', 'discover'].includes(request.action) || !isSha(value.proof_fingerprint)) throw new Error('Prova de revisió invàlida.');
        } else if (value.state === 'REVIEWED_FOR_CONTINUATION') {
            if (!isUuid(value.receipt_event_uuid) || typeof value.command_id !== 'string' || !uuid4.test(value.command_id)
                || typeof value.idempotency_reused !== 'boolean'
                || request.command_id && value.command_id !== request.command_id
                || pending && (value.command_id !== pending.command_id
                    || value.successor_queue_id !== pending.successor_queue_id || value.attempt_uuid !== pending.attempt_uuid)) {
                throw new Error('El rebut no correspon a la mateixa petició. Conserva la referència per revisar el conflicte.');
            }
        } else throw new Error('Estat de revisió desconegut.');
        return value;
    }
    async function request(payload) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', mode: 'same-origin',
                cache: 'no-store', redirect: 'error', signal: controller.signal,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': root.dataset.csrf}, body: JSON.stringify(payload)});
            const bytes = await response.text();
            if (bytes.length > 1048576) throw new Error('La resposta supera la mida permesa.');
            let value;
            try { value = JSON.parse(bytes); } catch (_) { throw new Error('No s’ha pogut llegir el resultat. Consulta l’estat abans de repetir la revisió.'); }
            if (!response.ok || !object(value) || value.ok !== true) {
                throw new Error(object(value) && typeof value.error === 'string' && value.error.length <= 500
                    ? value.error : 'La revisió no està disponible. Consulta l’estat abans de repetir-la.');
            }
            return validateResponse(value, payload);
        } finally { clearTimeout(timer); }
    }
    function row(label, value) {
        const term = document.createElement('dt'), detail = document.createElement('dd');
        term.textContent = label;
        detail.textContent = value === null || value === undefined ? 'No disponible' : String(value);
        ui.summary.append(term, detail);
    }
    function render() {
        const locked = !!pending || state === 'REVIEWED';
        ui.discover.disabled = busy || locked || recoveryCorrupt;
        for (const name of ['head', 'successor', 'attempt']) ui[name].disabled = busy || locked || recoveryCorrupt;
        ui.preview.disabled = busy || locked || recoveryCorrupt;
        ui['status-head'].disabled = busy || recoveryCorrupt;
        ui.review.hidden = !prepared && !pending && !result;
        ui.confirm.hidden = !prepared && !pending || state === 'REVIEWED' || recoveryCorrupt;
        ui.confirm.disabled = busy || !storageReady || !ui.confirmed.checked || !!pending && !replayChecked;
        ui.confirm.textContent = pending ? 'Repetir la mateixa revisió' : 'Registra revisió';
        ui.refresh.disabled = busy || recoveryCorrupt;
        ui.reset.hidden = !!pending && state !== 'REVIEWED' || recoveryCorrupt;
        ui.reset.disabled = busy;
        ui.reason.disabled = busy || locked;
        ui.confirmed.disabled = busy || state === 'REVIEWED' || recoveryCorrupt;
        ui.summary.replaceChildren();
        const current = result || prepared || pending;
        if (current) {
            row('Capçal rebutjat · cua', current.head_queue_id);
            row('Anul·lació successora · cua', current.successor_queue_id);
            row('Últim intent rebutjat', current.attempt_uuid);
            if (prepared) row('Empremta de la prova revisada', prepared.proof_fingerprint);
            if (current.review) {
                const review = current.review;
                row('Factura', review.invoice_uuid);
                row('Registre predecessor', review.predecessor.record_type + ' · ' + review.predecessor.record_id + ' · ordre ' + review.predecessor.fiscal_order);
                row('Hash del predecessor', review.predecessor.record_hash);
                row('Registre successor', 'ANULACIO · ' + review.successor.record_id + ' · ordre ' + review.successor.fiscal_order);
                row('Hash del successor', review.successor.record_hash);
                row('Modalitat comprovada del successor', 'RECHAZO_PREVIO');
                row('Aprovació fiscal', review.approval_event_uuid);
                row('Execució de l’anul·lació', review.execution_event_uuid);
                row('Evidència del rebuig', review.evidence_id);
                row('Empremta de la resposta', review.response_sha256);
                row('Entorn', review.source_environment + ' / ' + review.submission_environment);
                if (review.historical_release_id !== null) row('Versió de remissió original', review.historical_release_id);
            }
            if (current.receipt_event_uuid) row('Rebut de la revisió', current.receipt_event_uuid);
            if (current.command_id || pending) row('Identificador de petició', current.command_id || pending.command_id);
            if (current.queue_observation) {
                const observation = current.queue_observation;
                row('Capçal físic observat', observation.physical_head_id === null ? 'Cap' : observation.physical_head_id);
                row('Capçal efectiu observat', observation.effective_head_id === null ? 'Cap' : observation.effective_head_id);
                row('Estat del capçal efectiu', observation.effective_head_status);
                row('HOLD global', observation.flow_control_hold ? 'Actiu: la revisió no l’allibera' : 'No observat; no acredita disponibilitat global');
            }
        }
        ui.recovery.value = current ? 'Capçal: ' + current.head_queue_id
            + ((pending || current.command_id) ? '\nPetició: ' + (pending ? pending.command_id : current.command_id) : '')
            + (current.receipt_event_uuid ? '\nRebut: ' + current.receipt_event_uuid : '') : '';
    }
    function reviewed(value) {
        result = value; state = 'REVIEWED'; replayChecked = false; ui.confirmed.checked = false;
        message('Revisió registrada. El rebuig i la incidència es conserven. Aquest rebut no acredita enviament ni acceptació de l’AEAT i no allibera el HOLD.');
    }
    async function status() {
        const payload = {action: 'status', head_queue_id: pending ? pending.head_queue_id : inputId(ui.head)};
        if (pending) payload.command_id = pending.command_id;
        replayChecked = false;
        const value = await request(payload);
        if (value.state === 'REVIEWED_FOR_CONTINUATION') { reviewed(value); return; }
        if (!pending) {
            prepared = null; result = null; state = 'EMPTY';
            message('No consta cap revisió d’aquest capçal. Consulta les proves abans de preparar una confirmació.');
            return;
        }
        // A read may race with the first command. Preserve its identity and recheck
        // the same proof before offering an exact replay; never generate a new ID.
        const fresh = await request({action: 'preview', head_queue_id: pending.head_queue_id,
            successor_queue_id: pending.successor_queue_id, attempt_uuid: pending.attempt_uuid});
        if (fresh.state === 'REVIEWED_FOR_CONTINUATION') { reviewed(fresh); return; }
        if (fresh.proof_fingerprint !== pending.expected_fingerprint) throw new Error('Les proves han canviat. La petició conservada requereix revisió; no es pot substituir automàticament.');
        prepared = fresh; result = null; state = 'RETRY_READY'; replayChecked = true; ui.confirmed.checked = false;
        message('No consta el rebut i les mateixes proves continuen vigents. Revisa-les i confirma si vols repetir exactament la petició conservada.');
    }
    async function work(callback) {
        if (busy) return;
        busy = true; render();
        try { await callback(); }
        catch (error) {
            if (pending && state !== 'REVIEWED') { state = 'UNKNOWN'; replayChecked = false; }
            message((error && typeof error.message === 'string' ? error.message : 'No s’ha pogut confirmar el resultat.')
                + (pending && state !== 'REVIEWED' ? ' Conserva la petició. Consulta el resultat abans de repetir-la.' : ''));
        } finally { busy = false; render(); }
    }
    function showPrepared(value) {
        prepared = value; result = null; state = 'READY';
        ui.head.value = String(value.head_queue_id); ui.successor.value = String(value.successor_queue_id);
        ui.attempt.value = value.attempt_uuid;
        message('Revisa les referències i l’evidència. El successor ANULACIO / RECHAZO_PREVIO ja està aprovat; ara només registraràs la revisió del capçal.');
    }
    ui.discover.addEventListener('click', () => {
        if (pending || recoveryCorrupt || state === 'REVIEWED') return;
        void work(async () => {
            prepared = null; result = null; state = 'EMPTY'; ui.confirmed.checked = false;
            const value = await request({action: 'discover'});
            if (value.state === 'READY_FOR_REVIEW') { showPrepared(value); return; }
            ui.head.value = value.head_queue_id === null ? '' : String(value.head_queue_id);
            ui.successor.value = ''; ui.attempt.value = '';
            const messages = {
                EMPTY: 'No hi ha cap capçal pendent que requereixi aquesta revisió.',
                HEAD_NOT_TERMINAL: 'El capçal actual no és un rebuig terminal revisable. Aquesta acció no el pot saltar.',
                NO_APPROVED_SUCCESSOR: 'No s’ha trobat una anul·lació successora aprovada. Prepara o consulta el registre d’anul·lació i torna a localitzar el capçal.'
            };
            const observation = value.queue_observation;
            message(messages[value.reason_code] + ' Capçal físic: ' + (observation.physical_head_id === null ? 'cap' : observation.physical_head_id)
                + '. Capçal efectiu: ' + (observation.effective_head_id === null ? 'cap' : observation.effective_head_id)
                + (value.head_status === null ? '' : ' (' + value.head_status + ')')
                + (observation.flow_control_hold ? '. HOLD actiu; aquesta revisió no l’allibera.' : '. És una observació, no una autorització global d’enviament.'));
        });
    });
    ui.identities.addEventListener('submit', event => {
        event.preventDefault();
        if (pending || recoveryCorrupt || state === 'REVIEWED') return;
        void work(async () => {
            prepared = null; result = null; ui.confirmed.checked = false;
            const value = await request({action: 'preview', ...identities()});
            if (value.state === 'REVIEWED_FOR_CONTINUATION') reviewed(value);
            else showPrepared(value);
        });
    });
    ui.confirm.addEventListener('click', () => {
        if (!ui.confirmed.checked || !storageReady || recoveryCorrupt || state === 'REVIEWED' || pending && !replayChecked) return;
        void work(async () => {
            if (!pending) {
                if (!prepared) throw new Error('Consulta les proves abans de confirmar.');
                if (typeof crypto === 'undefined' || typeof crypto.randomUUID !== 'function') {
                    throw new Error('El navegador no pot generar una referència segura. No s’ha enviat cap revisió.');
                }
                const command = {action: 'confirm', head_queue_id: prepared.head_queue_id,
                    successor_queue_id: prepared.successor_queue_id, attempt_uuid: prepared.attempt_uuid,
                    command_id: crypto.randomUUID(), expected_fingerprint: prepared.proof_fingerprint,
                    reason: ui.reason.value.trim(), confirmed: true};
                if (!validCommand(command)) throw new Error('Indica un motiu de 12 caràcters com a mínim i 2000 bytes com a màxim.');
                // Persist before HTTP, including page reload or a lost acknowledgement.
                sessionStorage.setItem(storageKey, JSON.stringify(command));
                pending = Object.freeze(command);
            }
            replayChecked = false; state = 'UNKNOWN';
            const value = await request(pending);
            if (value.state !== 'REVIEWED_FOR_CONTINUATION') throw new Error('La confirmació no ha retornat un rebut coherent.');
            reviewed(value);
        });
    });
    for (const name of ['status-head', 'refresh']) ui[name].addEventListener('click', () => {
        if (!recoveryCorrupt) void work(status);
    });
    ui.confirmed.addEventListener('change', render);
    ui.reason.addEventListener('input', () => { if (!pending) { ui.confirmed.checked = false; render(); } });
    for (const name of ['head', 'successor', 'attempt']) ui[name].addEventListener('input', () => {
        if (!pending) { prepared = null; result = null; state = 'EMPTY'; ui.confirmed.checked = false; render(); }
    });
    ui.reset.addEventListener('click', () => {
        if (busy || recoveryCorrupt || pending && state !== 'REVIEWED') return;
        try {
            sessionStorage.removeItem(storageKey);
            pending = prepared = result = null; state = 'EMPTY'; replayChecked = false;
            for (const name of ['head', 'successor', 'attempt', 'reason']) ui[name].value = '';
            ui.confirmed.checked = false; message('Introdueix el capçal que vols consultar.'); render();
        } catch (_) { message('No s’ha pogut conservar el canvi de context. Mantén la referència de la revisió.'); }
    });
    if (!sha.test(root.dataset.csrf || '') || !sha.test(root.dataset.actorContext || '')) {
        recoveryCorrupt = true; message('Context de revisió invàlid. Torna a iniciar sessió.'); render(); return;
    }
    let hadStoredValue = false;
    try {
        const stored = sessionStorage.getItem(storageKey);
        if (stored !== null) {
            hadStoredValue = true;
            if (stored.length > 8192) throw new Error('Recovery snapshot too large');
            const command = JSON.parse(stored);
            if (!validCommand(command)) throw new Error('Invalid recovery snapshot');
            pending = Object.freeze(command); state = 'UNKNOWN';
            ui.head.value = String(command.head_queue_id); ui.successor.value = String(command.successor_queue_id);
            ui.attempt.value = command.attempt_uuid; ui.reason.value = command.reason;
        }
        sessionStorage.setItem(storageKey + ':probe', '1'); sessionStorage.removeItem(storageKey + ':probe');
        storageReady = true;
    } catch (_) {
        if (pending === null && hadStoredValue) recoveryCorrupt = true;
        message('No es pot garantir la recuperació de la petició en aquesta pestanya. No es registrarà cap revisió.');
    }
    render();
    if (pending) void work(status);
})();
