'use strict';

// Dedicated UC-019 secretary screen. The old page dispatcher serves UC-001.
// No legacy AJAX or SMTP. Requests go through same-origin session/CSRF -> SIF HMAC.
(() => {
    const byId = id => document.getElementById(id);
    const actor = document.body.getAttribute('data-uc019-actor') || '';
    const csrf = document.querySelector('meta[name="csrf-token-validar-descomptes"]')?.content || '';
    const result = byId('uc019-resultat');
    const message = byId('uc019-missatge');
    const details = byId('uc019-decisio');
    const summary = byId('uc019-resum');
    const confirm = byId('uc019-confirmar');
    const form = byId('uc019-consulta');
    let enrollment = null;
    const memory = new Map();

    function storageKey(id) {
        return 'uc019:secretaria:' + actor + ':' + String(id);
    }
    function pending(id) {
        try {
            const raw = sessionStorage.getItem(storageKey(id));
            if (raw) return JSON.parse(raw);
        } catch (_) { /* Private mode: memory-only, never fabricate a replay. */ }
        return memory.get(String(id)) || null;
    }
    function save(id, data) {
        memory.set(String(id), data);
        try { sessionStorage.setItem(storageKey(id), JSON.stringify(data)); } catch (_) {}
    }
    function clear(id) {
        memory.delete(String(id));
        try { sessionStorage.removeItem(storageKey(id)); } catch (_) {}
    }
    function uuid() {
        if (!window.crypto?.getRandomValues) {
            throw new Error('Aquest navegador no ofereix identificadors segurs de reintent.');
        }
        if (typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
        const bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, x => x.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0,8),hex.slice(8,12),hex.slice(12,16),hex.slice(16,20),hex.slice(20)].join('-');
    }
    async function request(data) {
        const body = new URLSearchParams({ ...data, csrfToken: csrf });
        const response = await fetch('ajax/alumnes/sendMsgValidatCurosDescomptes.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
            body
        });
        let parsed = null;
        try { parsed = await response.json(); } catch (_) {}
        if (!response.ok || parsed?.ok !== true) {
            const error = new Error(parsed?.message || 'No s ha pogut confirmar l operacio. Conserva el mateix reintent.');
            error.status = response.status;
            throw error;
        }
        return parsed;
    }
    function show(text, error = false, target = result) {
        target.textContent = text;
        target.classList.toggle('error', error);
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        details.hidden = true;
        enrollment = null;
        const idInsc = byId('uc019-id').value.trim();
        if (!/^[1-9][0-9]{0,11}$/.test(idInsc)) {
            show('L identificador d inscripcio no es valid.', true);
            return;
        }
        show('Consultant el WEB...');
        try {
            const data = await request({ action: 'preview', idInsc });
            const row = data.enrollment;
            if (String(row.id_insc) !== idInsc || !['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'].includes(row.payment_model)) {
                throw new Error('La consulta no correspon a la inscripcio USOC esperada.');
            }
            enrollment = row;
            const modelLabel = row.payment_model === 'ENTITY_FINANCING'
                ? 'Curs financat per USOC' : 'Afiliacio ordinaria, sense deute USOC';
            const stateLabel = ({ 0: 'Pendent', 1: 'Aprovada', 2: 'Denegada' })[Number(row.valid_desc)] || 'Desconeguda';
            const deliveryState = row.notification_status || 'UNKNOWN';
            const linkState = row.payment_link_status === 'PENDING_SECURE_HANDOFF'
                ? 'Enllac segur de pagament pendent' : 'Sense enllac de pagament';
            summary.textContent = [
                row.name, 'Curs ' + row.course, 'Edicio ' + row.edition, modelLabel,
                'Estat ' + stateLabel, 'Avís ' + deliveryState, linkState
            ].join(' · ');
            const replay = pending(idInsc);
            if (Number(row.valid_desc) === 0 || (replay && [1, 2].includes(Number(row.valid_desc)))) {
                details.hidden = false;
                byId('uc019-sentit').value = replay?.decision ?? '1';
                byId('uc019-acreditacio').checked = false;
                show(replay ? 'Hi ha una decisio pendent: reintenta el mateix sentit.' : 'Revisa la resposta de FEUSOC abans de continuar.', false, message);
            }
            show('Inscripcio trobada. ' + summary.textContent);
        } catch (error) {
            show(error.message, true);
        }
    });

    confirm.addEventListener('click', async () => {
        if (!enrollment || !byId('uc019-acreditacio').checked) {
            show('Confirma abans que has comprovat la resposta de FEUSOC.', true, message);
            return;
        }
        const idInsc = String(enrollment.id_insc);
        const decision = byId('uc019-sentit').value;
        const former = pending(idInsc);
        if (former && former.decision !== decision) {
            show('Hi ha un reintent pendent en l altre sentit. Cal revisio abans de canviar-lo.', true, message);
            return;
        }
        const requestId = former?.requestId || uuid();
        if (!former) save(idInsc, { requestId, decision });
        confirm.disabled = true;
        show('Registrant i conciliant WEB / SIF...', false, message);
        try {
            const response = await request({ action: 'decide', idInsc, verificat: decision, requestId });
            if (response.requestId !== requestId || Number(response.idInsc) !== Number(idInsc)
                || !['APPLIED', 'ALREADY_APPLIED'].includes(response.status)) {
                throw new Error('Resposta incompleta: conserva el mateix identificador de reintent.');
            }
            if (response.notificationStatus !== 'PENDING'
                && response.notificationStatus !== 'SENDING'
                && response.notificationStatus !== 'SENT') {
                throw new Error('La decisio esta registrada, pero l estat de notificacio exigeix revisio.');
            }
            clear(idInsc);
            details.hidden = true;
            const notice = response.notificationStatus === 'PENDING'
                ? 'Avís enregistrat, encara no enviat.'
                : (response.notificationStatus === 'SENDING'
                    ? 'Avís en curs, sense confirmacio del servidor de correu.'
                    : 'Avís enregistrat com enviat al transport; confirmar destinatari.');
            const payment = response.paymentLinkCreated === false
                ? ' Enllac segur de pagament pendent de tramitacio.'
                : '';
            show((response.message || 'Decisio conciliada.') + ' ' + notice + payment, false, result);
        } catch (error) {
            // An uncertain timeout, 409 or 503 must reuse the same requestId.
            if ([401, 403, 405, 422].includes(Number(error.status))) clear(idInsc);
            show(error.message + ' No facis una nova decisio amb un identificador diferent.', true, message);
        } finally {
            confirm.disabled = false;
        }
    });
})();
