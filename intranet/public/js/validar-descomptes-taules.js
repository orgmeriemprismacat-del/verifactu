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
    const alternative = root.dataset.layout === 'alternative';
    let canWrite = root.dataset.canWrite === '1';
    let documentaryRead = root.dataset.documentaryRead === '1';
    let documentaryWrite = root.dataset.documentaryWrite === '1';
    let noviceRead = root.dataset.noviceRead === '1';
    let unavailableReasons = Object.create(null);
    let documentaryReadReason = null;
    let noviceReadReason = null;
    const uuidPattern = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
    const hashPattern = /^[a-f0-9]{64}$/;
    const idValid = id => typeof id === 'string' && /^[1-9][0-9]{0,9}$/.test(id) && Number(id) <= 2147483647;
    const kinds = ['novices', 'discounts'];
    const storageKey = 'discount-validation-tables:v1:' + actor;
    const reviewKey = 'discount-validation-review:v1:' + actor;
    // The 24h limit disables automatic recovery, NOT the original idempotency key.
    const activeRetryTtlMs = 24 * 60 * 60 * 1000;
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
    let recoveryReview = Object.create(null);
    let storageProblem = false;
    let reviewStorageProblem = false;
    let viewer = null;
    let queueAuthorityEpoch = 0;
    const documentAccessEpoch = {novices:0,discounts:0};

    const reasonMessages = {
        READ_ONLY: 'Només consulta. Cal permís d’edició a Validar descomptes per aplicar una decisió.',
        ENVIRONMENT_UNAVAILABLE: 'Aquest circuit no està habilitat en aquest entorn. Cal revisar-ne la configuració.',
        NOVICE_DECISION_DISABLED: 'La validació de docents novells està desactivada a la configuració.',
        NOVICE_CUTOVER_PENDING: 'Falta completar l’habilitació del circuit de docents novells.',
        NOVICE_PRODUCTION_DISABLED: 'La validació de docents novells no està habilitada en aquest entorn.',
        USOC_DISABLED: 'La validació d’afiliació USOC està desactivada a la configuració.',
        DOCUMENTARY_LOOKUP_DISABLED: 'La consulta dels justificants està desactivada a la configuració.',
        DOCUMENTARY_REVIEW_DISABLED: 'La revisió dels justificants està desactivada a la configuració.',
        DOCUMENTARY_PROJECTION_DISABLED: 'Pots revisar el justificant, però l’aplicació del descompte està desactivada a la configuració.',
        ENROLLMENT_NOT_ACTIVE: 'La inscripció no està activa. Cal revisar-ne l’estat abans de validar.',
        AMBIGUOUS_RECORD: 'Hi ha registres duplicats o incoherents. Cal revisar la inscripció abans de validar.',
        UNSUPPORTED_NOVICE_COURSE: 'La validació d’aquest curs encara no està habilitada.',
        UNSUPPORTED_DISCOUNT: 'Aquest tipus de descompte requereix revisió de Secretaria.',
        NOT_PENDING: 'Aquesta sol·licitud ja no està pendent de validar.',
        RUNTIME_UNAVAILABLE: 'No s’ha pogut comprovar la disponibilitat. Prem «Actualitzar pendents»; si persisteix, cal revisar la configuració.'
    };
    const reasonMessage = code => reasonMessages[code] || reasonMessages.RUNTIME_UNAVAILABLE;
    const runtimeReasons = new Set(['READ_ONLY','ENVIRONMENT_UNAVAILABLE','NOVICE_DECISION_DISABLED',
        'NOVICE_CUTOVER_PENDING','NOVICE_PRODUCTION_DISABLED','USOC_DISABLED','DOCUMENTARY_LOOKUP_DISABLED',
        'DOCUMENTARY_REVIEW_DISABLED','DOCUMENTARY_PROJECTION_DISABLED','RUNTIME_UNAVAILABLE','DECISION_UNAVAILABLE']);

    function show(node, message, error = false) {
        node.textContent = message;
        node.classList.toggle('validation-error', error);
        if (node.__feedbackRow) syncFeedback(node.__feedbackRow);
    }
    function syncFeedback(row) {
        // The seven original columns stay action-only; contextual messages
        // belong to a clearly identified block BELOW the corresponding table.
        if (!row.feedback || !row.panel.feedbackArea) return;
        row.feedback.hidden = !(row.status.textContent.trim()
            || (!row.availability.hidden && row.availability.textContent.trim())
            || !row.mailStatus.hidden);
        row.panel.feedbackArea.hidden = !Array.from(row.panel.feedbackList.children)
            .some(item => !item.hidden);
    }
    function icon(name) {
        const el = document.createElement('i');
        el.className = 'material-icons';
        el.setAttribute('aria-hidden', 'true');
        el.textContent = name;
        return el;
    }
    function closeDocumentViewer(restoreFocus = true) {
        if (!viewer) return;
        const current = viewer;
        viewer = null;
        document.removeEventListener('keydown', current.onKey);
        current.dialog.remove();
        current.backdrop?.remove();
        document.body.classList.remove('validation-document-open');
        URL.revokeObjectURL(current.url);
        if (restoreFocus && current.trigger?.isConnected) current.trigger.focus();
    }
    function viewDocument(row, bytes, mime, qualification = false) {
        closeDocumentViewer(false);
        if (typeof URL.createObjectURL !== 'function') {
            throw new Error('El navegador no pot obrir el visor de documents. Prova-ho amb un navegador actualitzat.');
        }
        // Only verified bytes reach this viewer. No private URL, filename, DNI,
        // document content or blob URL is written to session/local storage.
        const url = URL.createObjectURL(new Blob([bytes], {type:mime}));
        const dialog = document.createElement('dialog');
        dialog.id = 'validation-document-viewer';
        dialog.className = 'validation-document-viewer';
        dialog.setAttribute('aria-labelledby', 'validation-document-title');
        dialog.setAttribute('aria-describedby', 'validation-document-help');
        dialog.setAttribute('aria-modal', 'true');
        const header = document.createElement('header');
        header.className = 'validation-document-header';
        const title = document.createElement('h2');
        title.id = 'validation-document-title';
        title.textContent = (qualification ? 'Resguard de titulació' : 'Justificant')
            + ' · ' + row.entry.name + ' ' + row.entry.surname;
        const heading = document.createElement('div');
        heading.className = 'validation-document-heading';
        heading.append(icon('description'), title);
        const close = document.createElement('button');
        close.type = 'button'; close.dataset.action = 'close-document';
        close.className = 'validation-document-close';
        close.append(icon('close'), document.createTextNode('Tancar'));
        close.addEventListener('click', () => closeDocumentViewer());
        header.append(heading, close);
        const help = document.createElement('p');
        help.id = 'validation-document-help';
        help.textContent = 'Inscripció ' + row.entry.id_insc
            + '. Revisa el document abans de validar. Si no es visualitza, obre’l en una pestanya o descarrega’l.';
        const actions = document.createElement('div');
        actions.className = 'validation-document-toolbar';
        const open = document.createElement('a');
        open.href = url; open.target = '_blank'; open.rel = 'noopener noreferrer';
        open.className = 'validation-document-link validation-document-link-primary';
        open.append(icon('open_in_new'), document.createTextNode('Obrir en una pestanya'));
        open.dataset.action = 'open-document-tab';
        const download = document.createElement('a');
        download.href = url; download.rel = 'noopener noreferrer';
        download.download = (qualification ? 'titulacio.' : 'justificant.')
            + ({'application/pdf':'pdf','image/jpeg':'jpg','image/png':'png'})[mime];
        download.className = 'validation-document-link';
        download.append(icon('download'), document.createTextNode('Descarregar'));
        download.dataset.action = 'download-document';
        actions.append(open, download);
        const content = document.createElement('div');
        content.className = 'validation-document-content';
        const documentView = document.createElement(mime === 'application/pdf' ? 'iframe' : 'img');
        documentView.tabIndex = -1;
        if (mime === 'application/pdf') {
            documentView.title = title.textContent;
            documentView.referrerPolicy = 'no-referrer';
        } else {
            documentView.alt = title.textContent;
        }
        documentView.src = url;
        content.append(documentView);
        dialog.append(header, help, actions, content);
        const onKey = event => {
            if (event.key === 'Escape') { event.preventDefault(); closeDocumentViewer(); }
            if (event.key === 'Tab') {
                const items = [close, open, download];
                if (event.shiftKey && document.activeElement === close) {
                    event.preventDefault(); download.focus();
                } else if (!event.shiftKey && document.activeElement === download) {
                    event.preventDefault(); close.focus();
                } else if (!dialog.contains(document.activeElement)) {
                    event.preventDefault(); items[0].focus();
                }
            }
        };
        viewer = {dialog, url, trigger:row.documentButton, onKey, kind:row.panel.kind};
        document.addEventListener('keydown', onKey);
        dialog.addEventListener('cancel', event => { event.preventDefault(); closeDocumentViewer(); });
        dialog.addEventListener('close', () => { if (viewer?.dialog === dialog) closeDocumentViewer(); });
        document.body.append(dialog);
        document.body.classList.add('validation-document-open');
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else {
            const backdrop = document.createElement('div');
            backdrop.className = 'validation-document-backdrop';
            backdrop.setAttribute('aria-hidden', 'true');
            document.body.insertBefore(backdrop, dialog);
            viewer.backdrop = backdrop;
            dialog.setAttribute('open', '');
            dialog.setAttribute('role', 'dialog');
        }
        close.focus();
    }
    window.addEventListener('pagehide', () => closeDocumentViewer(false));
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
        if (item.createdAt !== undefined) {
            expected.push('createdAt');
            if (!Number.isSafeInteger(item.createdAt) || item.createdAt <= 0
                || item.createdAt > Date.now() + 300000) return false;
        }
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
    const retryExpired = memo => Number.isSafeInteger(memo?.createdAt)
        && Date.now() - memo.createdAt >= activeRetryTtlMs;
    function reviewReason(key) {
        const memo = pending[key];
        if (!memo) return null;
        const recorded = recoveryReview[key];
        if (recorded?.requestId === memo.requestId) return recorded.reason;
        return retryExpired(memo) ? 'EXPIRED' : null;
    }
    function saveReview(next) {
        try {
            const encoded = JSON.stringify(next);
            sessionStorage.setItem(reviewKey, encoded);
            if (sessionStorage.getItem(reviewKey) !== encoded) throw new Error('Storage failed');
            recoveryReview = next;
            return true;
        } catch (_) {
            reviewStorageProblem = true;
            return false;
        }
    }
    function markReview(key, reason, reference = null) {
        const memo = pending[key];
        if (!memo || !['EXPIRED','ENTRY_UNAVAILABLE'].includes(reason)) return false;
        const ref = typeof reference === 'string' && /^[a-f0-9]{16}$/.test(reference) ? reference : null;
        if (recoveryReview[key]?.requestId === memo.requestId
            && recoveryReview[key]?.reason === reason && (recoveryReview[key]?.ref || null) === ref) return true;
        const note = {requestId:memo.requestId,reason};
        if (ref) note.ref = ref;
        return saveReview({...recoveryReview,[key]:note});
    }
    function clearReview(key) {
        if (!Object.hasOwn(recoveryReview,key)) return true;
        const next = {...recoveryReview};
        delete next[key];
        return saveReview(next);
    }
    function storePending(next) {
        try {
            const encoded = JSON.stringify(next);
            sessionStorage.setItem(storageKey, encoded);
            if (sessionStorage.getItem(storageKey) !== encoded) throw new Error('Storage failed');
            pending = next;
            return true;
        } catch (_) { return false; }
    }
    try {
        const raw = sessionStorage.getItem(storageKey);
        if (raw) {
            const saved = JSON.parse(raw);
            if (!saved || Array.isArray(saved) || typeof saved !== 'object' || Object.keys(saved).length > 50
                || !Object.entries(saved).every(([key, item]) => validMemo(key, item))) throw new Error('Invalid recovery');
            // Old v1 memos must not disappear on upgrade; their 24h clock
            // starts at first load of the new code, with the SAME requestId.
            const migrated = Object.fromEntries(Object.entries(saved).map(([key,item]) =>
                [key, item.createdAt === undefined ? {...item,createdAt:Date.now()} : item]));
            if (Object.values(saved).some(item => item.createdAt === undefined)
                && !storePending(migrated)) throw new Error('Cannot preserve legacy retry');
            pending = migrated;
        }
        const storedReview = sessionStorage.getItem(reviewKey);
        if (storedReview) {
            const saved = JSON.parse(storedReview);
            if (!saved || Array.isArray(saved) || typeof saved !== 'object'
                || Object.keys(saved).length > 50) throw new Error('Invalid review state');
            for (const [key, note] of Object.entries(saved)) {
                if (pending[key] && note && note.requestId === pending[key].requestId
                    && ['EXPIRED','ENTRY_UNAVAILABLE'].includes(note.reason)
                    && ((Object.keys(note).sort().join(',') === 'reason,requestId')
                        || (Object.keys(note).sort().join(',') === 'reason,ref,requestId'
                            && typeof note.ref === 'string' && /^[a-f0-9]{16}$/.test(note.ref)))) {
                    recoveryReview[key] = note;
                }
            }
        }
        for (const key of Object.keys(pending)) {
            if (retryExpired(pending[key]) && recoveryReview[key]?.requestId !== pending[key].requestId
                && !markReview(key,'EXPIRED')) {
                throw new Error('Cannot preserve expired retry');
            }
        }
    } catch (_) { storageProblem = true; }
    function persist(key, memo) {
        const existing = pending[key];
        const prepared = {...memo,createdAt:existing?.createdAt ?? Date.now()};
        if (storageProblem || (!existing && Object.keys(pending).length >= 50) || !validMemo(key, prepared)
            || (existing && existing.requestId !== prepared.requestId)) {
            throw new Error('No es pot conservar el reintent. Resol les validacions pendents abans de continuar.');
        }
        if (!storePending({...pending, [key]: prepared})) {
            throw new Error('El navegador no pot conservar aquesta validació. Habilita l’emmagatzematge de sessió i torna-ho a provar.');
        }
        if (!existing) clearReview(key);
        return pending[key];
    }
    function renewPending(key) {
        if (!pending[key] || storageProblem) return false;
        return storePending({...pending, [key]: {...pending[key],createdAt:Date.now()}});
    }
    function clearPending(key) {
        const next = {...pending};
        delete next[key];
        // Never lose an uncertain original ID if browser storage is unavailable.
        if (!storePending(next)) return false;
        clearReview(key);
        for (const panel of panels.values()) renderRecoveryReview(panel);
        return true;
    }
    async function request(url, values, binary = false) {
        const controller = new AbortController();
        let timeout;
        const deadline = new Promise((_, reject) => {
            timeout = window.setTimeout(() => {
                controller.abort();
                reject(new Error('La petició ha superat el temps d’espera.'));
            }, 45000);
        });
        try {
            const response = await Promise.race([fetch(url, {
                method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
                headers: {'Accept':'application/json', 'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With':'XMLHttpRequest'},
                body: new URLSearchParams(values), signal: controller.signal
            }), deadline]);
            // The timeout includes the body, not just response headers. A stalled
            // PDF or JSON body must release the UI while retaining any retry ID.
            let body, bodyError;
            try {
                body = await Promise.race([binary ? response.arrayBuffer() : response.json(), deadline]);
            } catch (error) {
                if (controller.signal.aborted) throw error;
                bodyError = error;
            }
            const consume = async () => { if (bodyError) throw bodyError; return body; };
            return {ok:response.ok,status:response.status,headers:response.headers,
                json:consume,arrayBuffer:consume};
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
                    ? 'No s’ha pogut autoritzar la petició (403). Conservem el mateix reintent; cal revisar-ne el motiu.'
                    : failureMessage);
        }
        return body;
    }
    function documentFailure(status, qualification = false, code = null) {
        const subject = qualification ? 'el resguard de titulació' : 'el justificant';
        if (status === 401) return 'La sessió ha caducat. Torna a entrar per obrir ' + subject + '.';
        if (status === 403) return 'No tens accés a aquest expedient. Cal revisar el permís de consulta i l’accés al document.';
        if (status === 409) {
            if (code === 'UC116_CASE_RESOLVED') return 'La validació ja està resolta. No es pot tornar a obrir el justificant des d’aquesta pantalla.';
            if (code === 'UC116_DOCUMENT_ABSENT') return 'No consta cap justificant disponible per revisar en aquesta inscripció. Cal revisar l’expedient.';
            if (code === 'UC116_DOCUMENT_INTEGRITY') return 'No s’ha pogut verificar la integritat del justificant. Cal revisar l’expedient; no s’ha aplicat cap decisió.';
            return 'No s’ha pogut verificar l’estat del justificant (conflicte 409). Cal revisar l’expedient sense repetir la validació.';
        }
        if (status === 503) return 'El servei de justificants no està disponible. Cal revisar-ne la connexió i la configuració.';
        return 'No s’ha pogut obrir ' + subject + '. Torna-ho a provar; la validació no s’ha modificat.';
    }
    async function documentPost(url, fields) {
        let response;
        try { response = await request(url, fields); }
        catch (_) { throw new Error(documentFailure(0)); }
        let body;
        try { body = await response.json(); } catch (_) {}
        if (!response.ok || body?.ok !== true) {
            const failure = new Error(documentFailure(response.status, false, body?.code));
            failure.publicCode = body?.code || null;
            failure.httpStatus = response.status;
            throw failure;
        }
        return body;
    }
    function assertCurrentDocumentAccess(row, epoch) {
        if (documentAccessEpoch[row.panel.kind] !== epoch
            || !(row.panel.kind === 'novices' ? noviceRead : documentaryRead)
            || row.panel.rows.get(row.entry.id_insc) !== row || !row.tr.isConnected) {
            throw new Error('Els permisos de consulta han canviat. Actualitza els pendents abans de tornar a obrir el document.');
        }
    }
    function showMailStatus(row, deliveries) {
        const descriptions = {
            NOT_QUEUED:'No hi ha avís a la cua', PENDING:'Pendent d’enviament', SENDING:'Enviament en curs',
            SENT:'Acceptat pel servidor de correu', FAILED:'Enviament fallit', CANCELLED:'Avís cancel·lat',
            RECORDED:'Avís registrat; enviament no consultat', UNKNOWN:'Estat d’enviament no disponible'
        };
        row.mailStatus.replaceChildren();
        for (const [recipient, label] of [['ALUMNE','Alumne'],['SECRETARIA','Secretaria']]) {
            const value = deliveries?.[recipient];
            const state = typeof value === 'string' && Object.hasOwn(descriptions, value) ? value : 'UNKNOWN';
            const line = document.createElement('p');
            line.dataset.recipient = recipient;
            line.dataset.mailStatus = state;
            line.textContent = label + ': ' + descriptions[state] + '.';
            row.mailStatus.append(line);
        }
        row.mailStatus.hidden = false;
        syncFeedback(row);
    }
    async function readQueue(values) {
        const authorityEpoch = queueAuthorityEpoch;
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
            const detail = values.action === 'detail';
            const reference = typeof body?.ref === 'string' && /^[a-f0-9]{16}$/.test(body.ref)
                ? ' Referència tècnica: ' + body.ref + '.' : '';
            const reason = response.status === 401
                ? 'La sessió ha caducat. Torna a entrar per consultar les inscripcions; els reintents es conserven.'
                : response.status === 403
                    ? 'No tens permís per consultar les inscripcions pendents o el token de sessió no és vàlid.'
                    : detail && response.status === 409 && body?.code === 'DISCOUNT_QUEUE_ENTRY_UNAVAILABLE'
                        ? 'Una inscripció amb reintent conservat ja no es pot identificar de manera única a WEB. Cal contrastar l’estat a WEB i SIF abans de continuar; no s’ha repetit cap validació.'
                        : detail && response.status === 503
                            ? 'No s’ha pogut consultar l’estat de la inscripció a WEB (503). El reintent es conserva i no es repetirà automàticament la validació.'
                            : detail && response.status === 422
                                ? 'Les dades de recuperació d’aquesta inscripció no són vàlides. Cal revisar el reintent abans de continuar.'
                                : message;
            const error = new Error(reason + reference);
            error.httpStatus = response.status;
            error.publicCode = body?.code;
            error.reference = typeof body?.ref === 'string' && /^[a-f0-9]{16}$/.test(body.ref)
                ? body.ref : null;
            error.stopQueueRecovery = response.status === 401 || response.status === 403;
            if (error.stopQueueRecovery) {
                queueAuthorityEpoch++;
                documentAccessEpoch.novices++;
                documentAccessEpoch.discounts++;
                canWrite = documentaryRead = documentaryWrite = noviceRead = false;
                closeDocumentViewer();
                for (const current of panels.values()) {
                    current.availabilityKnown = false;
                    current.canNovice = current.canUsoc = current.canDocumentary = false;
                    for (const row of current.rows.values()) refreshRow(row);
                }
            }
            throw error;
        }
        if (authorityEpoch !== queueAuthorityEpoch) {
            const error = new Error('La sessió o els permisos han canviat. Torna a prémer «Actualitzar pendents».');
            error.stopQueueRecovery = true;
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
        const flags = ['can_write','documentary_read','documentary_write','novice_read',
            'can_decide_novice','can_decide_usoc','can_decide_documentary'];
        const reasons = body.decision_unavailable_reasons;
        const validReason = value => value === null || (typeof value === 'string' && Object.hasOwn(reasonMessages, value));
        if (!flags.every(flag => typeof body[flag] === 'boolean')
            || !reasons || !['NOVICE','USOC','DOCUMENTARY'].every(channel => validReason(reasons[channel]))
            || !validReason(body.documentary_read_unavailable_reason) || !validReason(body.novice_read_unavailable_reason)
            || (body.documentary_write && (!body.can_write || !body.documentary_read))
            || body.can_decide_documentary !== body.documentary_write
            || (body.can_decide_novice && (!body.can_write || !body.novice_read))
            || (body.can_decide_usoc && !body.can_write)) {
            throw new Error('No s’han pogut comprovar els permisos de validació.');
        }
        if (documentaryRead && !body.documentary_read) documentAccessEpoch.discounts++;
        if (noviceRead && !body.novice_read) documentAccessEpoch.novices++;
        canWrite = body.can_write;
        documentaryRead = body.documentary_read;
        documentaryWrite = body.documentary_write;
        noviceRead = body.novice_read;
        unavailableReasons = {...reasons};
        documentaryReadReason = body.documentary_read_unavailable_reason;
        noviceReadReason = body.novice_read_unavailable_reason;
        panel.availabilityKnown = true;
        root.dataset.canWrite = canWrite ? '1' : '0';
        root.dataset.documentaryRead = documentaryRead ? '1' : '0';
        root.dataset.documentaryWrite = documentaryWrite ? '1' : '0';
        root.dataset.noviceRead = noviceRead ? '1' : '0';
        const readonly = root.querySelector('.validation-readonly');
        if (readonly) readonly.hidden = canWrite;
        if (viewer && !(viewer.kind === 'novices' ? noviceRead : documentaryRead)) closeDocumentViewer();
        // Each response is a complete current snapshot for both circuits. A
        // refresh may revoke WRITE or re-enable evidence without a page reload.
        for (const current of panels.values()) {
            current.canNovice = body.can_decide_novice;
            current.canUsoc = body.can_decide_usoc;
            current.canDocumentary = body.can_decide_documentary;
            for (const row of current.rows.values()) {
                // Refreshing either table updates the shared runtime gates, but
                // never turns an inactive, duplicate or final record actionable.
                const entry = row.entry;
                if (entry.record_unambiguous && entry.state === 'PENDING' && entry.legacy_status === 0
                    && ['NOVICE','USOC','DOCUMENTARY'].includes(entry.decision_channel)
                    && (entry.can_start_decision || runtimeReasons.has(entry.decision_unavailable_reason))) {
                    const ready = entry.decision_channel === 'NOVICE' ? current.canNovice
                        : entry.decision_channel === 'USOC' ? current.canUsoc : current.canDocumentary;
                    entry.can_start_decision = ready;
                    entry.decision_unavailable_reason = ready ? null : unavailableReasons[entry.decision_channel] || 'RUNTIME_UNAVAILABLE';
                }
                refreshRow(row);
            }
        }
    }
    function canAct(row) {
        const memo = pending[row.key];
        const channel = memo?.channel || row.entry.decision_channel;
        const expected = memo?.decision === '1' ? 1 : 2;
        const recoverable = memo && row.entry.record_unambiguous && [0, expected].includes(row.entry.legacy_status);
        const eligible = memo ? recoverable : row.entry.can_start_decision;
        if (!canWrite || !row.panel.availabilityKnown || storageProblem || reviewReason(row.key) || row.busy || row.panel.busy
            || row.done || !eligible || !row.entry.record_unambiguous || !['0','1'].includes(row.decision)) return false;
        if (channel === 'NOVICE') return row.panel.canNovice;
        if (channel === 'USOC') return row.panel.canUsoc;
        if (channel === 'DOCUMENTARY') return documentaryWrite && row.panel.canDocumentary
            && !!(memo || (!row.needsCaseAccess && (row.reviewed || (row.decision === '0' && row.noEvidence))));
        return false;
    }
    function refreshRow(row) {
        const memo = pending[row.key];
        if (memo) row.decision = memo.decision;
        if (alternative) row.toggle.value = row.decision;
        else row.toggle.replaceChildren(document.createTextNode(row.decision === '1' ? 'SÍ' : 'NO'),
            icon(row.decision === '1' ? 'sentiment_satisfied_alt' : 'sentiment_very_dissatisfied'));
        row.toggle.classList.toggle('lightGreen', row.decision === '1');
        row.toggle.classList.toggle('lightRed', row.decision === '0');
        if (!alternative) row.toggle.setAttribute('aria-pressed', row.decision === '1' ? 'true' : 'false');
        row.toggle.disabled = !!memo || !canWrite || !row.panel.availabilityKnown || row.panel.busy
            || row.busy || row.done || !row.entry.can_start_decision || !!row.noEvidence;
        row.send.disabled = !canAct(row);
        row.send.replaceChildren(document.createTextNode(row.done ? 'APLICAT ' : memo && reviewReason(row.key) ? 'REVISIÓ ' : memo ? 'REPRÈN ' : 'ENVIA '), icon('verified'));
        if (row.documentButton) {
            const readable = row.panel.kind === 'novices' ? noviceRead : documentaryRead;
            const finalized = row.done || row.documentFinalized === true
                || row.entry.state !== 'PENDING' || row.entry.legacy_status !== 0;
            row.documentButton.disabled = row.busy || row.panel.busy || !row.panel.availabilityKnown || !readable || finalized;
            row.documentButton.classList.toggle('validation-document-finalized', finalized);
            row.documentButton.title = finalized ? 'Validació resolta: no es pot tornar a consultar el document'
                : readable ? (row.panel.kind === 'novices' ? 'Obrir el resguard de titulació' : 'Obrir el justificant')
                : reasonMessage(row.panel.kind === 'novices' ? noviceReadReason : documentaryReadReason);
            row.documentButton.setAttribute('aria-label', finalized
                ? 'Validació resolta: consulta del document no disponible'
                : row.documentOpenLabel);
        }
        if (row.documentStatus) {
            const readable = row.panel.kind === 'novices' ? noviceRead : documentaryRead;
            row.documentStatus.textContent = row.entry.decision_channel === 'USOC' ? 'Confirmació d’afiliació'
                : row.needsCaseAccess ? (row.reviewed ? 'Document obert; falta accés per validar' : 'Cal habilitar l’accés a l’expedient')
                : row.noEvidence ? 'Sense justificant disponible'
                : !readable ? reasonMessage(row.panel.kind === 'novices' ? noviceReadReason : documentaryReadReason)
                : row.reviewed || row.qualificationReviewed ? 'Document obert per revisar' : 'Pendent de revisió';
        }
        row.paymentButton.hidden = !row.done;
        row.paymentButton.disabled = row.busy || !canWrite;
        // Current apartats ACL is the staff authority: no per-case grant button.
        row.grantButton.hidden = true;
        row.grantButton.disabled = true;
        const channel = memo?.channel || row.entry.decision_channel;
        const channelReady = channel === 'NOVICE' ? row.panel.canNovice
            : channel === 'USOC' ? row.panel.canUsoc : row.panel.canDocumentary;
        row.availability.textContent = row.done ? '' : !row.panel.availabilityKnown
            ? 'Cal actualitzar els pendents per comprovar la disponibilitat.'
            : !canWrite ? reasonMessage('READ_ONLY')
            : !channelReady ? reasonMessage(unavailableReasons[channel] || row.entry.decision_unavailable_reason)
            : !row.entry.can_start_decision && !memo ? unavailable(row.entry) : '';
        row.availability.hidden = !row.availability.textContent;
        syncFeedback(row);
        row.panel.refresh.disabled = row.panel.busy || [...row.panel.rows.values()].some(item => item.busy);
        row.panel.next.disabled = row.panel.refresh.disabled;
    }
    function cell(label, content) {
        const td = document.createElement('td');
        td.dataset.label = label;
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
        if (!entry.record_unambiguous) return reasonMessage('AMBIGUOUS_RECORD');
        if (['ENROLLMENT_NOT_ACTIVE','UNSUPPORTED_NOVICE_COURSE','UNSUPPORTED_DISCOUNT'].includes(entry.decision_unavailable_reason)) {
            return reasonMessage(entry.decision_unavailable_reason);
        }
        if (!canWrite) return reasonMessage('READ_ONLY');
        if (entry.state !== 'PENDING') return reasonMessage('NOT_PENDING');
        return reasonMessage(unavailableReasons[entry.decision_channel] || entry.decision_unavailable_reason);
    }
    function renderRow(panel, entry) {
        const old = panel.rows.get(entry.id_insc);
        if (old) return old;
        const tr = document.createElement('tr');
        tr.dataset.enrollmentId = entry.id_insc;
        const key = panel.kind + ':' + entry.id_insc;
        const row = {key, panel, entry, tr, decision: pending[key]?.decision || (alternative ? '' : '1'), busy:false, done:false,
            reviewed:null, noEvidence:null, needsCaseAccess:false, canManageCaseAccess:false, validation:null};
        const [colour, symbol, label] = types[entry.discount_type] || ['lightGray','help_outline','Tipus pendent de revisar'];
        const isDocument = panel.kind === 'discounts' && (entry.decision_channel === 'DOCUMENTARY' || pending[key]?.channel === 'DOCUMENTARY');
        const isNovice = panel.kind === 'novices';
        const badge = document.createElement(!alternative && (isDocument || isNovice) ? 'button' : 'span');
        badge.className = 'label tipus-desc ' + colour + (alternative ? ' validation-discount-tag' : '');
        badge.title = isNovice ? 'Obrir resguard de titulació: ' + label
            : isDocument ? 'Obrir justificant: ' + label : label;
        badge.setAttribute('aria-label', isDocument ? 'Obrir justificant: ' + label : isNovice ? 'Obrir resguard de titulació' : label);
        badge.append(icon(symbol));
        if (alternative) badge.append(document.createTextNode(label));
        if (isDocument || isNovice) {
            row.documentButton = alternative ? document.createElement('button') : badge;
            row.documentButton.type = 'button';
            row.documentButton.dataset.action = 'document';
            if (alternative) {
                row.documentButton.className = 'validation-document-action';
                row.documentButton.append(icon('description'), document.createTextNode('Revisar'));
                row.documentButton.setAttribute('aria-label', (isNovice ? 'Revisar resguard de titulació' : 'Revisar justificant')
                    + ' de ' + entry.name + ' ' + entry.surname);
            }
            row.documentOpenLabel = row.documentButton.getAttribute('aria-label')
                || badge.getAttribute('aria-label');
            row.documentButton.addEventListener('click', () => void (isNovice ? openNoviceDocument(row) : openDocument(row)));
        }
        row.toggle = document.createElement(alternative ? 'select' : 'button');
        if (!alternative) row.toggle.type = 'button';
        row.toggle.className = alternative ? 'validation-decision-select' : 'label descompte-valid pointer lightGreen';
        row.toggle.dataset.action = 'verify';
        row.toggle.setAttribute('aria-label', 'Descompte verificat de ' + entry.name + ' ' + entry.surname);
        if (alternative) for (const [value, label] of [['','Tria…'],['1','Sí'],['0','No']]) {
            const option = document.createElement('option'); option.value = value; option.textContent = label;
            row.toggle.append(option);
        }
        row.toggle.addEventListener(alternative ? 'change' : 'click', () => {
            if (row.toggle.disabled || !canWrite || row.busy || pending[key]) return;
            row.decision = alternative ? row.toggle.value : row.decision === '1' ? '0' : '1';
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
        row.availability = document.createElement('p');
        row.availability.className = 'validation-availability-status';
        row.availability.hidden = true;
        row.mailStatus = document.createElement('div');
        row.mailStatus.className = 'validation-mail-status';
        row.mailStatus.hidden = true;
        row.mailStatus.setAttribute('aria-label', 'Estat dels correus');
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
        // No case-grant click handler: staff rights follow current intra_dev ACL.
        const action = document.createElement('div');
        action.append(row.send, row.grantButton, row.paymentButton, row.paymentLink);
        row.feedback = document.createElement('div');
        row.feedback.className = 'validation-feedback-entry';
        row.feedback.dataset.feedbackId = entry.id_insc;
        row.feedback.hidden = true;
        const feedbackHeading = document.createElement('strong');
        feedbackHeading.className = 'validation-feedback-heading';
        feedbackHeading.textContent = 'Inscripció ' + entry.id_insc + ' · ' + entry.name + ' ' + entry.surname;
        row.feedback.append(feedbackHeading, row.status, row.availability, row.mailStatus);
        row.status.__feedbackRow = row;
        let columns = [['Tipus descompte',badge],['Nom',entry.name],['Cognoms',entry.surname],
            ['DNI',entry.dni],['E-mail',entry.email],['Verificat',row.toggle],['Aplicar i enviar',action]];
        if (alternative) {
            const student = document.createElement('div');
            for (const [className, value] of [['validation-student-name',entry.name + ' ' + entry.surname],
                ['validation-student-meta',entry.dni],['validation-student-meta',entry.email]]) {
                const line = document.createElement('span'); line.className = className; line.textContent = value;
                student.append(line);
            }
            const course = document.createElement('div');
            for (const [className, value] of [['validation-course-name',entry.course],['validation-course-meta',entry.edition]]) {
                const line = document.createElement('span'); line.className = className; line.textContent = value;
                course.append(line);
            }
            const proof = document.createElement('div');
            row.documentStatus = document.createElement('span');
            row.documentStatus.className = 'validation-document-status';
            if (row.documentButton) proof.append(row.documentButton);
            proof.append(row.documentStatus);
            columns = [['ID',entry.id_insc],['Alumne/a',student],['Curs',course],['Descompte',badge],
                ['Justificant',proof],['Validar',row.toggle],['Acció',action]];
        }
        for (const [heading, content] of columns) {
            tr.append(cell(heading, content));
        }
        panel.rows.set(entry.id_insc, row);
        panel.tbody.append(tr);
        panel.feedbackList.append(row.feedback);
        if (pending[key]) show(row.status, reviewReason(key)
            ? 'Reintent local en revisió. No es repetirà l’operació automàticament.'
            : 'Validació pendent de confirmació. Reprèn la mateixa petició.');
        else if (storageProblem) show(row.status, 'No es pot recuperar l’estat de la sessió. Cal revisar-lo abans de validar.', true);
        // Generic help is above the table; the lower feedback list is reserved
        // for actions, incidents, access limits and delivery states.
        refreshRow(row);
        return row;
    }
    function renderRecoveryReview(panel) {
        if (!panel.review) return;
        panel.review.replaceChildren();
        const items = Object.keys(pending).filter(key =>
            key.startsWith(panel.kind + ':') && reviewReason(key));
        panel.review.hidden = items.length === 0;
        if (!items.length) return;
        const heading = document.createElement('p');
        heading.className = 'validation-review-heading';
        heading.textContent = items.length + ' reintent(s) locals pendents de revisió. Les altres inscripcions continuen disponibles.';
        panel.review.append(heading);
        const help = document.createElement('p');
        help.textContent = 'La caducitat de 24 hores atura la recuperació automàtica, però conserva la petició original fins a conciliar-la amb WEB i SIF.';
        panel.review.append(help);
        const list = document.createElement('ul');
        for (const key of items) {
            const id = key.split(':')[1], reason = reviewReason(key);
            const item = document.createElement('li');
            item.className = 'validation-review-item';
            const description = document.createElement('span');
            description.textContent = 'Inscripció ' + id + ': ' + (reason === 'ENTRY_UNAVAILABLE'
                ? 'WEB no permet identificar-la de manera única (409). '
                : 'reintent actiu caducat (24 h). ')
                + 'No s’ha perdut la petició original.'
                + (recoveryReview[key]?.ref ? ' Referència tècnica: ' + recoveryReview[key].ref + '.' : '');
            const recheck = document.createElement('button');
            recheck.type = 'button';
            recheck.className = 'validation-review-action';
            recheck.textContent = 'Recomprovar';
            recheck.addEventListener('click', () => void recheckRecovery(panel,key));
            const discard = document.createElement('button');
            discard.type = 'button';
            discard.className = 'validation-review-action';
            discard.textContent = 'Descartar reintent local';
            discard.addEventListener('click', () => {
                if (!window.confirm('Confirma que has contrastat WEB i el journal SIF i que no hi ha cap decisió pendent o incerta per a la inscripció ' + id + '. Només s’eliminarà la còpia del navegador; no es modificarà WEB ni SIF. Vols continuar?')) return;
                if (!clearPending(key)) {
                    show(panel.status,'No s’ha pogut conservar la retirada del reintent; no iniciïs una validació nova.',true);
                } else {
                    show(panel.status,'Reintent local de la inscripció ' + id + ' descartat. No s’ha modificat WEB ni SIF.');
                }
            });
            item.append(description,recheck,discard);
            list.append(item);
        }
        panel.review.append(list);
    }
    async function recheckRecovery(panel, key) {
        if (!pending[key] || panel.busy || [...panel.rows.values()].some(row => row.busy)) return;
        const [kind,id] = key.split(':');
        if (kind !== panel.kind) return;
        panel.busy = true;
        panel.refresh.disabled = true;
        panel.next.disabled = true;
        for (const row of panel.rows.values()) refreshRow(row);
        try {
            const body = await readQueue({action:'detail',kind,idInsc:id,csrfToken:csrf.pending});
            if (body.result?.kind !== kind || !validEntry(body.result.entry)
                || body.result.entry.id_insc !== id) throw new Error('La matrícula no es pot verificar.');
            capabilities(panel,body);
            if (!renewPending(key)) throw new Error('No s’ha pogut conservar el mateix identificador de reintent.');
            if (!clearReview(key)) throw new Error('No s’ha pogut netejar la revisió local. Torna-ho a provar.');
            const row = panel.rows.get(id);
            if (row) {
                row.entry = body.result.entry;
            } else {
                renderRow(panel, body.result.entry);
            }
            show(panel.status, 'Inscripció ' + id + ' recuperada. Si correspon, fes servir REPRÈN amb l’identificador original.');
        } catch (error) {
            if (error?.httpStatus === 409 && error.publicCode === 'DISCOUNT_QUEUE_ENTRY_UNAVAILABLE') {
                markReview(key,'ENTRY_UNAVAILABLE',error.reference);
                show(panel.status,'Inscripció ' + id + ': continua pendent de revisió; no s’ha repetit cap decisió.');
            } else {
                show(panel.status,error instanceof Error ? error.message : 'No s’ha pogut tornar a comprovar.',true);
            }
        } finally {
            panel.busy = false;
            panel.refresh.disabled = false;
            panel.next.disabled = false;
            for (const row of panel.rows.values()) refreshRow(row);
            renderRecoveryReview(panel);
        }
    }
    async function recoverMissing(panel) {
        let failure = null;
        for (const key of Object.keys(pending)) {
            const [kind, id] = key.split(':');
            if (kind !== panel.kind || panel.rows.has(id)) continue;
            // One known 409 or expired retry must not generate infinite 409s.
            if (reviewReason(key)) continue;
            try {
                const body = await readQueue({action:'detail',kind,idInsc:id,csrfToken:csrf.pending});
                capabilities(panel, body);
                if (body.result?.kind !== kind || !validEntry(body.result.entry) || body.result.entry.id_insc !== id) {
                    throw new Error('No s’ha pogut recuperar una validació pendent de confirmació.');
                }
                renderRow(panel, body.result.entry);
            } catch (error) {
                if (error?.httpStatus === 409 && error.publicCode === 'DISCOUNT_QUEUE_ENTRY_UNAVAILABLE'
                    && markReview(key,'ENTRY_UNAVAILABLE',error.reference)) {
                    // Isolate this orphan/ambiguous enrollment from the normal list.
                    continue;
                }
                failure ||= 'Inscripció ' + id + ': ' + (error instanceof Error
                    ? error.message : 'No s’ha pogut consultar una validació pendent de confirmació.');
                if (error?.stopQueueRecovery === true) break;
            }
        }
        return failure;
    }
    async function loadQueue(panel, reset) {
        if (panel.busy || [...panel.rows.values()].some(row => row.busy)) return;
        panel.busy = true;
        panel.availabilityKnown = false;
        panel.refresh.disabled = true;
        panel.next.disabled = true;
        for (const row of panel.rows.values()) refreshRow(row);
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
            if (reset) {
                panel.tbody.replaceChildren(); panel.rows.clear();
                panel.feedbackList.replaceChildren(); panel.feedbackArea.hidden = true;
            }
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
            renderRecoveryReview(panel);
        }
    }
    async function openDocument(row) {
        if (row.done || row.documentFinalized === true
            || row.entry.state !== 'PENDING' || row.entry.legacy_status !== 0
            || row.busy || row.panel.busy || !row.panel.availabilityKnown || !documentaryRead) return;
        row.busy = true;
        row.reviewed = null;
        row.noEvidence = null;
        row.needsCaseAccess = false;
        row.canManageCaseAccess = false;
        const readEpoch = documentAccessEpoch.discounts;
        refreshRow(row);
        show(row.status, 'Obrint el justificant…');
        try {
            // Read-only lookup first, for READ and WRITE users alike. Viewing
            // must never create an enrollment or depend on projection setup.
            const lookup = await documentPost('/ajax/uc116-justificants.php', {
                action:'lookup',idInsc:row.entry.id_insc,csrf:csrf.lookup
            });
            assertCurrentDocumentAccess(row, readEpoch);
            const binding = {...lookup.lookup,needs_case_access:false,
                can_manage_case_access:false,allowed_actions:['preview','download']};
            const validation = binding?.uuid_validation;
            if (String(binding?.id_insc) !== row.entry.id_insc || !uuidPattern.test(validation)) {
                throw new Error('El justificant no correspon a aquesta inscripció.');
            }
            row.validation = validation;
            // Missing decision/projection grants do not revoke an existing
            // READ_EVIDENCE grant. Keep that mutation block while allowing the
            // independently authorized preview and download to check it again.
            if (row.needsCaseAccess
                && !(binding.allowed_actions.includes('preview') && binding.allowed_actions.includes('download'))) {
                show(row.status, row.canManageCaseAccess
                    ? 'L’expedient està preparat. Habilita’n l’accés per poder revisar i validar.'
                    : 'L’expedient està preparat. La responsable ha d’habilitar l’accés a aquest cas.');
                return;
            }
            if (pending[row.key]?.mode === 'WITHOUT_EVIDENCE') {
                show(row.status, 'Hi ha una denegació pendent de confirmar. Prem REPRÈN per continuar amb la mateixa validació.');
                return;
            }
            if (canWrite && documentaryWrite && !row.needsCaseAccess && !pending[row.key]) {
                const state = await documentPost(evidenceUrl, {action:'review-state',uuid_validation:validation,csrfToken:csrf.evidence});
                assertCurrentDocumentAccess(row, readEpoch);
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
            const preview = await documentPost(evidenceUrl, {action:'preview',uuid_validation:validation,csrfToken:csrf.evidence});
            assertCurrentDocumentAccess(row, readEpoch);
            if (preview.uuid_validation !== validation || !hashPattern.test(preview.content_hash)
                || !['application/pdf','image/jpeg','image/png'].includes(preview.mime_type)
                || !Number.isInteger(preview.size_bytes) || preview.size_bytes < 1 || preview.size_bytes > 2097152) {
                throw new Error('No es pot comprovar el justificant d’aquesta inscripció.');
            }
            const memo = pending[row.key];
            if (memo && (memo.validation !== validation || memo.hash !== preview.content_hash)) {
                throw new Error('El justificant ha canviat. Cal revisar la validació pendent abans de continuar.');
            }
            const response = await request(evidenceUrl, {action:'download',uuid_validation:validation,csrfToken:csrf.evidence}, true);
            assertCurrentDocumentAccess(row, readEpoch);
            const mime = (response.headers.get('Content-Type') || '').split(';')[0].trim();
            const hash = response.headers.get('X-UC020B-Content-SHA256');
            if (!response.ok) {
                let failure = null;
                if (response.status === 409) {
                    try { failure = await response.json(); } catch (_) {}
                }
                const error = new Error(documentFailure(response.status, false, failure?.code));
                error.publicCode = failure?.code || null;
                error.httpStatus = response.status;
                throw error;
            }
            if (hash !== preview.content_hash || mime !== preview.mime_type) throw new Error('No s’ha pogut verificar el justificant rebut. Torna a obrir-lo.');
            const bytes = await response.arrayBuffer();
            assertCurrentDocumentAccess(row, readEpoch);
            if (bytes.byteLength !== preview.size_bytes || bytes.byteLength > 2097152 || !window.crypto?.subtle) {
                throw new Error('No es pot verificar la integritat del justificant.');
            }
            const computed = Array.from(new Uint8Array(await window.crypto.subtle.digest('SHA-256', bytes)), n => n.toString(16).padStart(2,'0')).join('');
            assertCurrentDocumentAccess(row, readEpoch);
            if (computed !== hash) throw new Error('El justificant rebut no coincideix amb el document verificat.');
            viewDocument(row, bytes, mime);
            row.reviewed = {validation, hash};
            // The visible modal is the confirmation; no repetitive row message.
            show(row.status, '');
        } catch (error) {
            row.reviewed = null;
            // A stale WEB pending row must not repeatedly query an already
            // resolved SIF case after its authoritative 409.
            if (error?.publicCode === 'UC116_CASE_RESOLVED') row.documentFinalized = true;
            show(row.status, error instanceof Error ? error.message : 'No es pot obrir el justificant.', true);
        } finally { row.busy = false; refreshRow(row); }
    }

    async function openNoviceDocument(row) {
        if (row.done || row.entry.state !== 'PENDING' || row.entry.legacy_status !== 0
            || row.busy || row.panel.busy || !row.panel.availabilityKnown || !noviceRead) return;
        row.busy = true; refreshRow(row);
        const readEpoch = documentAccessEpoch.novices;
        show(row.status, 'Obrint el resguard de titulació…');
        try {
            const response = await request('/ajax/alumnes/reviewNoviceQualification.php', {
                idInsc:row.entry.id_insc,csrfToken:csrf.novice
            }, true);
            assertCurrentDocumentAccess(row, readEpoch);
            const mime = (response.headers.get('Content-Type') || '').split(';')[0].trim();
            const hash = response.headers.get('X-UC111-Content-SHA256');
            if (!response.ok) throw new Error(documentFailure(response.status, true));
            if (!hashPattern.test(hash || '') || !['application/pdf','image/jpeg','image/png'].includes(mime)) throw new Error('No s’ha pogut verificar el resguard de titulació rebut.');
            const bytes = await response.arrayBuffer();
            assertCurrentDocumentAccess(row, readEpoch);
            if (!bytes.byteLength || bytes.byteLength > 5242880 || !window.crypto?.subtle) {
                throw new Error('No es pot comprovar el resguard de titulació.');
            }
            const actual = Array.from(new Uint8Array(await window.crypto.subtle.digest('SHA-256',bytes)), n=>n.toString(16).padStart(2,'0')).join('');
            assertCurrentDocumentAccess(row, readEpoch);
            if (actual !== hash) throw new Error('El resguard de titulació no coincideix amb el document verificat.');
            viewDocument(row, bytes, mime, true);
            row.qualificationReviewed = true;
            show(row.status,'Resguard obert al visor. Revisa’l abans de prémer ENVIA.');
        } catch(error) {
            show(row.status,error instanceof Error?error.message:'No es pot obrir el resguard de titulació.',true);
        } finally { row.busy=false; refreshRow(row); }
    }

    async function paymentAccess(row) {
        if (row.busy || !canWrite || !row.done) return;
        row.busy=true;row.paymentLink.hidden=true;refreshRow(row);
        try {
            let result;
            const unavailable='No s’ha pogut obtenir l’enllaç. Comprova que totes les validacions estiguin resoltes i torna-ho a provar.';
            const channel = row.confirmedChannel || row.entry.decision_channel;
            if(channel==='NOVICE'){
                result=await post('/ajax/alumnes/novicePaymentAccess.php',{idInsc:row.entry.id_insc,csrfToken:csrf.novice},unavailable);
            }else if(channel==='USOC'){
                const body=await post('/ajax/alumnes/sendMsgValidatCurosDescomptes.php',{
                    action:'payment-access',idInsc:row.entry.id_insc,csrfToken:csrf.usoc
                },unavailable);
                const access=body.access;
                if(body.status!=='ACCESS_CREATED'||access?.purpose!=='ENROLLMENT_ACCESS_ONLY')throw new Error('No s’ha pogut verificar l’enllaç USOC.');
                result={...access,available:true};
            }else if(channel==='DOCUMENTARY'){
                result=await post(evidenceUrl,{action:'payment-access',id_insc:row.entry.id_insc,csrfToken:csrf.evidence},unavailable);
            }else throw new Error('No s’ha pogut verificar el circuit de pagament d’aquesta inscripció.');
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
        // Rebind with a READ-only query. Each subsequent signed WRITE action
        // rechecks the live apartats ACL and immutable SIF case association.
        const lookup = await documentPost('/ajax/uc116-justificants.php', {
            action:'lookup',idInsc:row.entry.id_insc,csrf:csrf.lookup
        });
        if (String(lookup.lookup?.id_insc) !== row.entry.id_insc
            || lookup.lookup?.uuid_validation !== memo.validation) {
            throw new Error('La validació pendent no correspon a aquesta inscripció. Cal revisar-la abans de continuar.');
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
                const result = await project('reconcile-notification', memo);
                showMailStatus(row, result.notification_deliveries);
                return 'Validació aplicada. Avisos a l’alumne i a Secretaria registrats per enviar.';
            }
        }
    }
    async function submit(row) {
        if (!canAct(row)) {
            if (pending[row.key] && reviewReason(row.key)) {
                markReview(row.key,reviewReason(row.key));
                refreshRow(row);
                renderRecoveryReview(row.panel);
                show(row.status,'Aquest reintent requereix revisió abans de continuar; la petició original es conserva.');
            }
            return;
        }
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
                        || !['PENDING','SENDING','SENT','FAILED','CANCELLED','NOT_QUEUED','UNKNOWN'].includes(body.notificationStatus)))) {
                    throw new Error('La resposta no confirma aquesta validació.');
                }
                showMailStatus(row, body.notification_deliveries);
                message = isNovice ? 'Validació aplicada. Avisos a l’alumne i a Secretaria registrats per enviar.'
                    : body.notificationStatus === 'PENDING' ? 'Validació aplicada. Avisos a l’alumne i a Secretaria pendents d’enviament.'
                    : body.notificationStatus === 'SENT' ? 'Validació aplicada. Els dos avisos consten acceptats pel servidor de correu.'
                    : body.notificationStatus === 'SENDING' ? 'Validació aplicada. Avisos en procés; enviament pendent de confirmar.'
                        : 'Validació aplicada. L’enviament dels avisos requereix revisió.';
            }
            row.confirmedChannel = memo.channel;
            const localCleared = clearPending(row.key);
            row.done = true;
            show(row.status, localCleared ? message
                : message + ' La còpia local no s’ha pogut esborrar; el reintent original continua conservat.');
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
            next:el.querySelector('[data-action="next"]'),review:null,rows:new Map(),busy:false,cursor:'',availabilityKnown:false,
            canNovice:false,canUsoc:false,canDocumentary:false};
        const feedbackArea = document.createElement('section');
        feedbackArea.className = 'validation-feedback-panel';
        feedbackArea.hidden = true;
        feedbackArea.setAttribute('aria-label', 'Resultats de les validacions');
        const heading = document.createElement('h3');
        heading.textContent = 'Resultats i incidències';
        const feedbackList = document.createElement('div');
        feedbackList.className = 'validation-feedback-list';
        feedbackArea.append(heading, feedbackList);
        el.querySelector('table').after(feedbackArea);
        panel.feedbackArea = feedbackArea;
        panel.feedbackList = feedbackList;
        const review = document.createElement('div');
        review.className = 'validation-recovery-review';
        review.hidden = true;
        panel.status.parentElement.after(review);
        panel.review = review;
        panels.set(kind, panel);
        panel.refresh.addEventListener('click', () => void loadQueue(panel, true));
        panel.next.addEventListener('click', () => void loadQueue(panel, false));
        if (!hashPattern.test(actor) || !Object.values(csrf).every(value => hashPattern.test(value))) {
            show(panel.status, 'No es pot comprovar la sessió. Torna a entrar a la intranet.', true);
            panel.refresh.disabled = true;
        } else void loadQueue(panel, true);
    }
})();
