(function (window, document) {
    'use strict';

    // UC-002: note-only consumer. Loaded only for a server-authorized editor.
    // Economic legacy controls remain blocked; SAVE_SEND is not exposed.
    const endpoint = '/intranet-dev/ajax/alumnes/uc002ObservacionsPagament.php';
    const sha = /^[a-f0-9]{64}$/;
    const uuid4 = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;

    function exactId(value) {
        if (!Number.isInteger(value) || value < 1 || value > 2147483647) return null;
        return value;
    }
    // Match the PHP strlen() bound in UTF-8 bytes, not UTF-16 code units.
    // encodeURIComponent rejects unpaired surrogates. Each %HH is one byte.
    function validNote(value) {
        if (typeof value !== 'string' || value.length > 4000 ||
            /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value)) return false;
        try {
            const encoded = encodeURIComponent(value);
            let bytes = 0;
            for (let i = 0; i < encoded.length; i++) {
                if (encoded[i] === '%') i += 2;
                if (++bytes > 4000) return false;
            }
            return true;
        } catch (_) {
            return false; // Unpaired surrogate or non-encodable input.
        }
    }
    function previewValid(reply, id) {
        return !!reply && reply.ok === true && reply.id_insc === id &&
            reply.mutation_performed === false && validNote(reply.pagobs) &&
            validNote(reply.comfraccio) &&
            typeof reply.expected_notes_sha256 === 'string' &&
            sha.test(reply.expected_notes_sha256);
    }
    function saveValid(reply, id, command) {
        return !!reply && reply.ok === true && reply.id_insc === id &&
            reply.command_id === command && reply.persisted === true &&
            typeof reply.idempotency_reused === 'boolean' &&
            typeof reply.notes_sha256 === 'string' && sha.test(reply.notes_sha256) &&
            reply.notification_intent_saved === false &&
            reply.notification_status === null && reply.notification_queued === false &&
            reply.mail_sent === false && reply.economic_mutation_performed === false;
    }
    function inspectValid(reply, id, command) {
        if (!reply || reply.ok !== true || reply.id_insc !== id ||
            reply.command_id !== command || reply.retry_allowed !== false ||
            reply.mutation_performed !== false ||
            reply.economic_mutation_performed !== false ||
            reply.notification_queued !== false || reply.mail_sent !== false ||
            !['PERSISTED_CURRENT', 'PERSISTED_SUPERSEDED', 'UNCONFIRMED'].includes(reply.status)) {
            return false;
        }
        return reply.persisted === (reply.status !== 'UNCONFIRMED');
    }
    function element(tag, text) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        return node;
    }
    function mount(panel, modal, enrollmentId) {
        const id = exactId(enrollmentId);
        const meta = document.querySelector('meta[name="csrf-token-uc002-notes"]');
        const csrf = meta && meta.getAttribute('content');
        if (!id || typeof csrf !== 'string' || !sha.test(csrf) ||
            !panel || typeof panel.querySelector !== 'function' || !modal) return;
        if (panel.querySelector('#uc002-notes-editor')) return;

        const block = element('section');
        block.id = 'uc002-notes-editor';
        block.setAttribute('aria-label', 'Observacions de pagament, sense imports');
        block.appendChild(element('h4', 'Observacions · només text'));
        block.appendChild(element('p', 'No modifica cobraments, fraccions ni factures. Desar i enviar continua desactivat.'));
        const label1 = element('label', 'Observacions de pagament');
        const note = element('textarea');
        note.maxLength = 4000;
        note.disabled = true; // Locked until an authenticated PREVIEW returns.
        note.id = 'uc002-notes-pagobs';
        label1.appendChild(note);
        const label2 = element('label', 'Comentari de fraccionament');
        const fraction = element('textarea');
        fraction.maxLength = 4000;
        fraction.disabled = true;
        fraction.id = 'uc002-notes-comfraccio';
        label2.appendChild(fraction);
        const preview = element('button', 'Carregar observacions');
        preview.type = 'button';
        const save = element('button', 'Desar observacions');
        save.type = 'button';
        save.disabled = true;
        const inspect = element('button', 'Comprovar desament');
        inspect.type = 'button';
        inspect.disabled = true;
        const status = element('output');
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        block.appendChild(label1);
        block.appendChild(label2);
        block.appendChild(preview);
        block.appendChild(save);
        block.appendChild(inspect);
        block.appendChild(status);
        panel.appendChild(block);

        let version = null;
        let inFlight = false;
        let uncertain = false;
        let submitted = false;
        let pendingCommand = null;
        // This per-tab journal survives modal reconstruction and reload.
        // Store only the enrollment selector and command UUID; no note content.
        // It is a replay BLOCKER, not evidence of a persisted command or ACL.
        const storageKey = 'uc002-notes-save-v1:' + id;
        function readJournal() {
            try {
                const store = window.sessionStorage;
                if (!store || typeof store.getItem !== 'function'
                    || typeof store.setItem !== 'function'
                    || typeof store.removeItem !== 'function') {
                    return {state: 'UNAVAILABLE'};
                }
                const raw = store.getItem(storageKey);
                if (raw === null) return {state: 'EMPTY'};
                const record = JSON.parse(raw);
                if (!record || record.v !== 1 || record.id_insc !== id ||
                    typeof record.command_id !== 'string' ||
                    !uuid4.test(record.command_id) ||
                    Object.keys(record).sort().join(',') !== 'command_id,id_insc,v') {
                    return {state: 'INVALID'};
                }
                return {state: 'PENDING', command: record.command_id.toLowerCase()};
            } catch (_) {
                return {state: 'UNAVAILABLE'};
            }
        }
        function reserveCommand(command) {
            if (readJournal().state !== 'EMPTY') return false;
            try {
                const value = JSON.stringify({v: 1, id_insc: id, command_id: command});
                window.sessionStorage.setItem(storageKey, value);
                return window.sessionStorage.getItem(storageKey) === value;
            } catch (_) {
                return false;
            }
        }
        function clearCommand(command) {
            const record = readJournal();
            if (record.state !== 'PENDING' || record.command !== command) return false;
            try {
                window.sessionStorage.removeItem(storageKey);
                return readJournal().state === 'EMPTY';
            } catch (_) {
                return false;
            }
        }
        function blockForJournal(reason) {
            uncertain = true;
            submitted = true;
            version = null;
            save.disabled = true;
            preview.disabled = true;
            note.disabled = true;
            fraction.disabled = true;
            const record = readJournal();
            pendingCommand = record.state === 'PENDING' ? record.command : null;
            inspect.disabled = pendingCommand === null;
            status.textContent = reason;
        }
        const initialJournal = readJournal();
        if (initialJournal.state === 'PENDING') {
            blockForJournal('Hi ha un desament anterior sense confirmació en aquesta pestanya. Comprova la comanda; no facis un altre SAVE.');
        } else if (initialJournal.state !== 'EMPTY') {
            blockForJournal('No es pot verificar el registre local del desament. El formulari queda bloquejat per evitar duplicats.');
        }
        function isCurrent() {
            const current = modal.querySelector('#id-insc');
            const value = current ? String(current.textContent || '').trim() : '';
            const currentId = /^[1-9][0-9]*$/.test(value) ? Number(value) : null;
            return currentId === id && modal.querySelector('#uc002-legacy-modal-panel') === panel &&
                panel.querySelector('#uc002-notes-editor') === block;
        }
        async function post(payload) {
            const response = await window.fetch(endpoint, {
                method: 'POST', credentials: 'same-origin', redirect: 'error',
                cache: 'no-store', headers: {
                    'Content-Type': 'application/json; charset=utf-8',
                    'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest'
                }, body: JSON.stringify(payload)
            });
            if (!response || response.ok !== true) {
                throw new Error(response && response.status === 503
                    ? 'Desament de notes no disponible (validació pendent).'
                    : 'La petició de notes no ha estat confirmada.');
            }
            return response.json();
        }
        preview.addEventListener('click', async function () {
            if (inFlight || uncertain || !isCurrent()) return;
            if (readJournal().state !== 'EMPTY') {
                blockForJournal('Hi ha un desament pendent o un registre local no verificable. No es permet editar.');
                return;
            }
            inFlight = true;
            save.disabled = true;
            note.disabled = true;
            fraction.disabled = true;
            version = null;
            status.textContent = 'Consultant observacions…';
            try {
                const reply = await post({action: 'PREVIEW', id_insc: id});
                if (!isCurrent()) return;
                if (!previewValid(reply, id)) throw new Error('Resposta de notes incompleta o aliena.');
                if (readJournal().state !== 'EMPTY') {
                    blockForJournal('Una altra edició ha reservat aquest registre; cal reconciliar-la.');
                    return;
                }
                note.value = reply.pagobs;
                fraction.value = reply.comfraccio;
                version = reply.expected_notes_sha256;
                submitted = false;
                pendingCommand = null;
                inspect.disabled = true;
                save.disabled = false;
                note.disabled = false;
                fraction.disabled = false;
                status.textContent = 'Observacions carregades. Pots desar només els dos textos.';
            } catch (error) {
                if (isCurrent()) status.textContent = error.message || 'No es poden consultar les notes.';
            } finally {
                inFlight = false;
            }
        });
        save.addEventListener('click', async function () {
            if (inFlight || uncertain || submitted || !isCurrent() || !version ||
                !sha.test(version)) return;
            if (!validNote(note.value) || !validNote(fraction.value)) {
                status.textContent = 'Observacions invàlides: màxim 4.000 bytes UTF-8 per camp.';
                return;
            }
            // No weak UUID fallback: an untraceable command must never dispatch.
            const command = window.crypto && typeof window.crypto.randomUUID === 'function'
                ? window.crypto.randomUUID().toLowerCase() : null;
            if (!command || !uuid4.test(command)) {
                status.textContent = 'No hi ha identificador segur de desament.';
                return;
            }
            const frozen = {action: 'SAVE', id_insc: id, command_id: command,
                expected_notes_sha256: version, pagobs: note.value, comfraccio: fraction.value};
            // Reserve *before* dispatch so a reload between POST and ACK
            // cannot silently create a different UUID for the same intent.
            if (!reserveCommand(command)) {
                blockForJournal('No es pot reservar el desament de forma segura. No s’ha enviat cap SAVE.');
                return;
            }
            submitted = true;
            pendingCommand = command;
            inFlight = true;
            save.disabled = true;
            preview.disabled = true;
            // Freeze the exact submitted snapshot: no editable text may differ
            // from the confirmed server write while an ACK is outstanding.
            note.disabled = true;
            fraction.disabled = true;
            status.textContent = 'Desant observacions…';
            try {
                const reply = await post(frozen);
                if (!isCurrent()) return;
                if (!saveValid(reply, id, command)) throw new Error('Confirmació de notes incompleta.');
                if (!clearCommand(command)) {
                    throw new Error('SAVE confirmat però no es pot alliberar el registre local.');
                }
                version = null;
                pendingCommand = null;
                inspect.disabled = true;
                status.textContent = 'Observacions desades. No s’ha enviat cap correu ni registrat diners.';
                preview.disabled = false;
            } catch (error) {
                uncertain = true; // An ACK lost after dispatch is NOT proof of rollback.
                inspect.disabled = false; // Only the read-only inspection, never a second SAVE.
                if (isCurrent()) {
                    status.textContent = 'Resultat del desament no acreditat. No es reenvia la comanda: consulta Secretaria i rellegeix abans d’actuar.';
                }
            } finally {
                inFlight = false;
            }
        });
        inspect.addEventListener('click', async function () {
            if (inFlight || !uncertain || !pendingCommand || !isCurrent()) return;
            const record = readJournal();
            if (record.state !== 'PENDING' || record.command !== pendingCommand) {
                blockForJournal('La identitat local de la comanda ha canviat. No es pot verificar automàticament.');
                return;
            }
            inFlight = true;
            inspect.disabled = true;
            status.textContent = 'Comprovant la comanda original sense repetir el desament…';
            try {
                const reply = await post({
                    action: 'INSPECT_SAVE', id_insc: id, command_id: pendingCommand
                });
                if (!isCurrent()) return;
                if (!inspectValid(reply, id, pendingCommand)) {
                    throw new Error('Consulta de la comanda incompleta o aliena.');
                }
                if (reply.status === 'UNCONFIRMED') {
                    status.textContent = 'Desament no acreditat. No el repeteixis; cal conciliació.';
                    return;
                }
                if (!clearCommand(pendingCommand)) {
                    throw new Error('La comanda està confirmada però el registre local no es pot alliberar.');
                }
                uncertain = false;
                pendingCommand = null;
                version = null;
                preview.disabled = false;
                status.textContent = reply.status === 'PERSISTED_CURRENT'
                    ? 'Desament confirmat. Torna a carregar les observacions abans d’editar-les.'
                    : 'Desament anterior confirmat, però les notes han canviat. Torna a carregar.';
            } catch (error) {
                if (isCurrent()) {
                    status.textContent = 'No s’ha pogut verificar el desament. No es repeteix SAVE.';
                }
            } finally {
                inFlight = false;
                if (isCurrent()) inspect.disabled = !uncertain || !pendingCommand;
            }
        });
    }
    window.Uc002LegacyNoteEditor = Object.freeze({
        mount: mount, previewValid: previewValid, saveValid: saveValid,
        inspectValid: inspectValid
    });
}(window, document));
