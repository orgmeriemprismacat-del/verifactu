(function (root, factory) {
    'use strict';
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else if (root && root.document) api.mount(root);
})(typeof window !== 'undefined' ? window : null, function () {
    'use strict';

    const UUID = /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/;
    const COMMAND_ID = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
    const QA_SCOPE = 'DEV_QA_REDIRECT_ONLY';
    const FISCAL_SCOPE = 'CONFIRMED_FISCAL_CONTACT';
    const DELIVERY_STATES = ['PENDING', 'AMBIGUOUS_REVIEW', 'SENT', 'FAILED_REVIEW', 'CANCELLED'];
    const SENDABLE_STATES = ['NEW', 'NOT_REGISTERED', 'PENDING'];
    const SAFE_TERMINALS = ['SENT', 'CANCELLED'];
    // Only these two fixed routes exist. No address, arbitrary endpoint or
    // caller-selected recipient can enter the browser command contract.
    const MODES = Object.freeze({
        [QA_SCOPE]: Object.freeze({
            endpoints: Object.freeze({
                preview: '/intranet-dev/ajax/alumnes/sifUc049QaPreview.php',
                send: '/intranet-dev/ajax/alumnes/sifUc049QaSend.php',
                status: '/intranet-dev/ajax/alumnes/sifUc049QaStatus.php',
                cancel: '/intranet-dev/ajax/alumnes/sifUc049QaCancel.php'
            }),
            realRecipientAuthorized: false, recipientAuthorization: 'NOT_PROVEN', sendAllowed: false,
            sendConfirmation: 'SEND_DEV_TEST_ONLY', cancelConfirmation: 'CANCEL_UNSENT_DEV_QA',
            attachment: 'factura-dev-qa.pdf', journalPrefix: 'uc049.qa.v1.',
            title: 'Prova de correu', sendLabel: 'Enviar a la bústia de proves',
            newLabel: 'Preparar una altra prova'
        }),
        [FISCAL_SCOPE]: Object.freeze({
            endpoints: Object.freeze({
                preview: '/intranet-dev/ajax/alumnes/sifUc049InvoicePreview.php',
                send: '/intranet-dev/ajax/alumnes/sifUc049InvoiceSend.php',
                status: '/intranet-dev/ajax/alumnes/sifUc049InvoiceStatus.php',
                cancel: '/intranet-dev/ajax/alumnes/sifUc049InvoiceCancel.php'
            }),
            realRecipientAuthorized: true, recipientAuthorization: FISCAL_SCOPE, sendAllowed: true,
            sendConfirmation: 'SEND_CONFIRMED_FISCAL_CONTACT', cancelConfirmation: 'CANCEL_UNSENT_FISCAL_INVOICE',
            attachment: 'factura.pdf', journalPrefix: 'uc049.invoice.v1.',
            title: 'Enviar factura per correu', sendLabel: 'Confirmar enviament de la factura',
            newLabel: 'Preparar un altre enviament'
        })
    });
    const BASE_MESSAGES = Object.freeze({
        NEW: 'Previsualitza el missatge abans de confirmar l’enviament.',
        UNKNOWN: 'Cal consultar el resultat de la mateixa petició abans de continuar.',
        NOT_REGISTERED: 'Encara no consta cap enviament amb aquesta petició. Pots continuar-la amb la mateixa referència.',
        PENDING: 'Pendent d’enviament.',
        AMBIGUOUS_REVIEW: 'Hi ha un enviament iniciat pendent de conciliació. Consulta’n l’estat abans de repetir l’enviament.',
        SENT: 'El servidor de correu ha acceptat el missatge.',
        FAILED_REVIEW: 'L’intent ha fallat i requereix revisió abans de preparar un altre enviament.',
        CANCELLED: 'Petició cancel·lada abans d’enviar-se.'
    });

    class RequestError extends Error {
        constructor(status) {
            super('UC049 request unavailable');
            this.status = status;
        }
    }

    function validDocumentId(value) {
        return Number.isInteger(value) && value > 0 && value <= 2147483647;
    }

    function validPreview(response, scope = QA_SCOPE) {
        const mode = MODES[scope];
        if (!mode) return false;
        return response && response.ok === true && response.status === 'REVIEW_REQUIRED'
            && response.delivery_scope === scope
            && response.document_integrity_verified === true
            && response.recipient_authorization === mode.recipientAuthorization
            && response.send_allowed === mode.sendAllowed && response.outbox_queued === false
            && typeof response.subject_preview === 'string'
            && response.subject_preview.length > 0 && response.subject_preview.length <= 200
            && !/[\r\n\u0000]/.test(response.subject_preview)
            && typeof response.text_preview === 'string'
            && response.text_preview.length > 0 && response.text_preview.length <= 1500
            && !/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/.test(response.text_preview)
            && response.attachment_name === mode.attachment;
    }

    function validDelivery(response, action, scope = QA_SCOPE) {
        const mode = MODES[scope];
        if (!mode) return false;
        if (!response || response.ok !== true || typeof response.uuid_notification !== 'string'
            || !UUID.test(response.uuid_notification)
            || response.real_recipient_authorized !== mode.realRecipientAuthorized) return false;
        if (action === 'cancel') {
            return response.status === 'CANCELLED' && response.recipient_scope === scope
                && typeof response.idempotency_reused === 'boolean';
        }
        return DELIVERY_STATES.includes(response.status)
            && typeof response.smtp_accepted === 'boolean'
            && response.smtp_accepted === (response.status === 'SENT')
            && (action === 'send'
                ? response.delivery_scope === scope && typeof response.idempotency_reused === 'boolean'
                : response.recipient_scope === scope);
    }

    /**
     * One controller per actor/document in the current tab. The journal stores
     * identifiers only. An old cached state never authorizes a new operation:
     * every reload and every retry queries the same committed command first.
     */
    class MailController {
        constructor(options) {
            this.deliveryScope = options.deliveryScope || QA_SCOPE;
            if (!Object.hasOwn(MODES, this.deliveryScope)) throw new Error('Invalid UC049 delivery scope');
            this.mode = MODES[this.deliveryScope];
            this.development = options.development === true;
            if (!validDocumentId(options.documentId)
                || !/^[a-f0-9]{64}$/.test(options.storageScope || '')) {
                throw new Error('Invalid UC049 document context');
            }
            this.documentId = options.documentId;
            this.storage = options.storage;
            this.request = options.request;
            this.createCommandId = options.createCommandId;
            this.key = this.mode.journalPrefix + options.storageScope + '.' + this.documentId;
            this.record = null;
            this.previewResult = null;
            this.status = 'NEW';
            this.busy = false;
            this.error = '';
            this.storageBlocked = false;
            this.listeners = new Set();
            try {
                const raw = this.storage.getItem(this.key);
                if (raw !== null) {
                    if (typeof raw !== 'string' || raw.length > 500) throw new Error('Invalid journal');
                    const record = JSON.parse(raw);
                    const keys = Object.keys(record).sort().join(',');
                    if (!record || Array.isArray(record)
                        || keys !== 'command_id,document_id,uuid_notification,version'
                        || record.version !== 1 || record.document_id !== this.documentId
                        || typeof record.command_id !== 'string' || !COMMAND_ID.test(record.command_id)
                        || (record.uuid_notification !== null
                            && (typeof record.uuid_notification !== 'string' || !UUID.test(record.uuid_notification)))) {
                        throw new Error('Invalid journal');
                    }
                    this.record = record;
                    this.status = 'UNKNOWN';
                }
            } catch (_) {
                this.blockStorage();
            }
        }

        subscribe(listener) {
            this.listeners.add(listener);
            listener(this.snapshot());
            return () => this.listeners.delete(listener);
        }

        snapshot() {
            return {
                documentId: this.documentId,
                status: this.status,
                deliveryScope: this.deliveryScope,
                message: this.statusMessage(),
                busy: this.busy,
                error: this.error,
                preview: this.previewResult,
                hasCommand: this.record !== null,
                storageBlocked: this.storageBlocked,
                canSend: !this.busy && !this.storageBlocked && !!this.previewResult
                    && SENDABLE_STATES.includes(this.status),
                canCancel: !this.busy && !this.storageBlocked && !!this.record && this.status === 'PENDING',
                canStartNew: !this.busy && !this.storageBlocked && !!this.record
                    && SAFE_TERMINALS.includes(this.status)
            };
        }

        statusMessage() {
            const testDestination = this.deliveryScope === QA_SCOPE || this.development;
            if (this.status === 'PENDING') return testDestination
                ? 'Pendent d’enviament a la bústia de proves.'
                : 'Pendent d’enviament al contacte fiscal confirmat.';
            if (this.status === 'SENT') return testDestination
                ? 'El servidor de correu ha acceptat el missatge per a la bústia de proves.'
                : 'El servidor de correu ha acceptat la factura per al contacte fiscal confirmat.';
            return BASE_MESSAGES[this.status];
        }

        emit() { for (const listener of this.listeners) listener(this.snapshot()); }

        blockStorage() {
            this.storageBlocked = true;
            this.error = 'No es pot conservar la referència de la petició en aquesta pestanya. Revisa l’emmagatzematge del navegador abans d’enviar.';
        }

        saveRecord(record) {
            try {
                const value = JSON.stringify(record);
                this.storage.setItem(this.key, value);
                if (this.storage.getItem(this.key) !== value) throw new Error('Journal not durable');
                this.record = record;
            } catch (_) {
                this.blockStorage();
                throw new Error('UC049 journal unavailable');
            }
        }

        async preview() {
            if (this.busy) return false;
            this.busy = true;
            this.previewResult = null;
            if (!this.storageBlocked) this.error = '';
            this.emit();
            try {
                const result = await this.request('preview', { document_id: this.documentId });
                if (!validPreview(result, this.deliveryScope)) throw new RequestError(502);
                this.previewResult = Object.freeze({
                    subject: result.subject_preview,
                    text: result.text_preview,
                    attachment: result.attachment_name
                });
                return true;
            } catch (error) {
                this.error = this.deliveryScope === FISCAL_SCOPE && error instanceof RequestError
                    && error.status === 409
                    ? 'Revisa el document i confirma les dades de facturació abans d’enviar la factura per correu.'
                    : this.errorMessage(error, 'No s’ha pogut previsualitzar el correu d’aquesta factura.');
                return false;
            } finally { this.busy = false; this.emit(); }
        }

        acceptDelivery(response, action) {
            if (!validDelivery(response, action, this.deliveryScope)
                || (this.record.uuid_notification !== null
                    && this.record.uuid_notification !== response.uuid_notification)) {
                throw new RequestError(502);
            }
            this.saveRecord({ ...this.record, uuid_notification: response.uuid_notification });
            this.status = response.status;
        }

        async readStatus() {
            try {
                const response = await this.request('status', { command_id: this.record.command_id });
                this.acceptDelivery(response, 'status');
            } catch (error) {
                // A lost submit may still be running. A 404 permits a replay
                // of this very same key, never the creation of another key.
                if (error instanceof RequestError && error.status === 404
                    && this.record.uuid_notification === null) {
                    this.status = 'NOT_REGISTERED';
                    return;
                }
                this.status = 'UNKNOWN';
                throw error;
            }
        }

        async recover() {
            if (this.busy || !this.record || this.storageBlocked) return false;
            this.busy = true;
            this.error = '';
            this.emit();
            try {
                await this.readStatus();
                return true;
            } catch (error) {
                this.error = this.errorMessage(error, 'No s’ha pogut confirmar el resultat. Conserva aquesta petició i torna a consultar-ne l’estat.');
                return false;
            } finally { this.busy = false; this.emit(); }
        }

        async send(confirmed) {
            if (this.busy || this.storageBlocked || !this.previewResult || confirmed !== true
                || !SENDABLE_STATES.includes(this.status)) return false;
            this.busy = true;
            this.error = '';
            this.emit();
            try {
                if (this.record) {
                    // Revalidate immediately before replay, even if the UI's
                    // previous read said PENDING. A worker can have completed.
                    await this.readStatus();
                    if (!['PENDING', 'NOT_REGISTERED'].includes(this.status)) return false;
                } else {
                    const commandId = this.createCommandId();
                    if (typeof commandId !== 'string' || !COMMAND_ID.test(commandId)) {
                        throw new Error('Secure command identity unavailable');
                    }
                    this.saveRecord({ version: 1, document_id: this.documentId,
                        command_id: commandId, uuid_notification: null });
                }
                this.status = 'UNKNOWN';
                this.emit();
                const response = await this.request('send', {
                    document_id: this.documentId,
                    command_id: this.record.command_id,
                    confirmation: this.mode.sendConfirmation
                });
                this.acceptDelivery(response, 'send');
                return true;
            } catch (error) {
                if (this.record) this.status = 'UNKNOWN';
                if (!this.storageBlocked) this.error = this.errorMessage(error,
                    'No s’ha pogut confirmar l’enviament. Consulta l’estat d’aquesta mateixa petició.');
                return false;
            } finally { this.busy = false; this.emit(); }
        }

        async cancel(confirmed) {
            if (this.busy || this.storageBlocked || !this.record || this.status !== 'PENDING'
                || confirmed !== true) return false;
            this.busy = true;
            this.error = '';
            this.emit();
            try {
                await this.readStatus();
                if (this.status !== 'PENDING') return false;
                const response = await this.request('cancel', {
                    command_id: this.record.command_id,
                    confirmation: this.mode.cancelConfirmation
                });
                this.acceptDelivery(response, 'cancel');
                return true;
            } catch (error) {
                this.status = 'UNKNOWN';
                if (!this.storageBlocked) this.error = this.errorMessage(error,
                    'No s’ha pogut confirmar la cancel·lació. Consulta l’estat de la mateixa petició.');
                return false;
            } finally { this.busy = false; this.emit(); }
        }

        async startNew() {
            if (this.busy || this.storageBlocked || !this.record
                || !SAFE_TERMINALS.includes(this.status)) return false;
            this.busy = true;
            this.error = '';
            this.emit();
            try {
                await this.readStatus();
                if (!SAFE_TERMINALS.includes(this.status)) return false;
                try {
                    this.storage.removeItem(this.key);
                    if (this.storage.getItem(this.key) !== null) throw new Error('Journal not cleared');
                } catch (_) { this.blockStorage(); throw new Error('Journal unavailable'); }
                this.record = null;
                this.previewResult = null;
                this.status = 'NEW';
                return true;
            } catch (error) {
                if (!this.storageBlocked) this.error = this.errorMessage(error,
                    'Cal confirmar el resultat anterior abans de preparar un altre enviament.');
                return false;
            } finally { this.busy = false; this.emit(); }
        }

        errorMessage(error, fallback) {
            return error instanceof RequestError && [401, 403].includes(error.status)
                ? 'La sessió o els permisos han canviat. Recarrega la pàgina i recupera la mateixa petició.'
                : fallback;
        }
    }

    function browserRequest(win, csrf, scope) {
        const endpoints = MODES[scope].endpoints;
        return async (action, payload) => {
            if (!Object.hasOwn(endpoints, action)) throw new RequestError(422);
            const abort = new win.AbortController();
            const timeout = win.setTimeout(() => abort.abort(), 35000);
            try {
                const response = await win.fetch(endpoints[action], {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: { 'Content-Type': 'application/json; charset=utf-8',
                        'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(payload), signal: abort.signal
                });
                if (!response.ok) throw new RequestError(response.status);
                const raw = await response.text();
                if (raw.length > 16384) throw new RequestError(502);
                try { return JSON.parse(raw); } catch (_) { throw new RequestError(502); }
            } catch (error) {
                if (error instanceof RequestError) throw error;
                throw new RequestError(0);
            } finally { win.clearTimeout(timeout); }
        };
    }

    function newCommandId(crypto) {
        if (typeof crypto.randomUUID === 'function') return crypto.randomUUID().toLowerCase();
        const bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16)
            + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function mount(win) {
        const config = win.sifUc049InvoiceMailConfig;
        if (!config || config.enabled !== true || typeof config.csrf !== 'string'
            || !/^[a-f0-9]{64}$/.test(config.csrf)
            || typeof config.storage_scope !== 'string'
            || !/^[a-f0-9]{64}$/.test(config.storage_scope)
            || typeof config.qa_enabled !== 'boolean'
            || typeof config.development !== 'boolean') return;
        const modal = win.document.getElementById('modalConsultaInformacio');
        if (!modal || !win.fetch || !win.MutationObserver || !win.AbortController
            || !win.crypto || typeof win.crypto.getRandomValues !== 'function') return;
        const controllers = new Map();
        const mountedPanels = new Set();
        const scopes = [FISCAL_SCOPE];
        if (config.qa_enabled && config.development) scopes.push(QA_SCOPE);
        const doc = win.document;
        let instance = 0;
        function element(tag, className, text) {
            const node = doc.createElement(tag);
            if (className) node.className = className;
            if (text) node.textContent = text;
            return node;
        }
        function addPanel(anchor, id, scope) {
            const mode = MODES[scope];
            const controllerKey = scope + '|' + id;
            const testDestination = scope === QA_SCOPE || config.development;
            let controller = controllers.get(controllerKey);
            if (!controller) {
                let storage;
                try { storage = win.sessionStorage; }
                catch (_) { storage = { getItem() { throw new Error('Storage denied'); } }; }
                controller = new MailController({ documentId: id, storageScope: config.storage_scope,
                    deliveryScope: scope, development: config.development,
                    storage, request: browserRequest(win, config.csrf, scope),
                    createCommandId: () => newCommandId(win.crypto) });
                controllers.set(controllerKey, controller);
            }
            const panel = element('details', 'uc049-mail');
            panel.dataset.uc049Scope = scope;
            const summary = element('summary', '', mode.title);
            panel.append(summary);
            const content = element('div', 'uc049-mail-content');
            panel.append(content);
            const notice = scope === QA_SCOPE
                ? 'El PDF d’aquesta factura s’enviarà exclusivament a la bústia de proves configurada.'
                : config.development
                    ? 'La factura es prepara per al contacte fiscal confirmat. En DEV, el correu es redirigeix a la bústia de proves.'
                    : 'El PDF d’aquesta factura s’enviarà al seu contacte fiscal confirmat.';
            content.append(element('p', 'uc049-mail-notice', notice));
            const status = element('p', 'uc049-mail-status');
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            const error = element('p', 'uc049-mail-error');
            error.setAttribute('role', 'alert');
            content.append(status, error);
            const preview = element('dl', 'uc049-mail-preview');
            const subject = element('dd');
            const bodyItem = element('dd');
            const body = element('pre', 'uc049-mail-body');
            bodyItem.append(body);
            const attachment = element('dd');
            preview.append(element('dt', '', 'Assumpte'), subject,
                element('dt', '', 'Missatge'), bodyItem, element('dt', '', 'Adjunt'), attachment);
            content.append(preview);
            const label = element('label', 'uc049-mail-confirm');
            const confirm = element('input');
            confirm.type = 'checkbox';
            confirm.id = 'uc049-confirm-' + (++instance);
            label.htmlFor = confirm.id;
            label.append(confirm, doc.createTextNode(testDestination
                ? 'He revisat el missatge i confirmo l’enviament a la bústia de proves.'
                : 'He revisat el missatge i confirmo l’enviament al contacte fiscal confirmat.'));
            content.append(label);
            const actions = element('div', 'uc049-mail-actions');
            function action(caption, name) {
                const control = element('button', 'btn btn-sm btn-outline-primary', caption);
                control.type = 'button';
                control.dataset.uc049Action = name;
                actions.append(control);
                return control;
            }
            const previewButton = action('Previsualitzar correu', 'preview');
            const sendButton = action(mode.sendLabel, 'send');
            const recoverButton = action('Consultar estat', 'status');
            const cancelButton = action('Cancel·lar el pendent', 'cancel');
            const resetButton = action(mode.newLabel, 'new');
            content.append(actions);
            const cancelPrompt = element('div');
            cancelPrompt.hidden = true;
            cancelPrompt.append(element('p', '', 'Vols cancel·lar aquesta petició pendent d’enviament?'));
            const confirmCancel = element('button', 'btn btn-sm btn-outline-danger', 'Confirmar cancel·lació');
            const keepPending = element('button', 'btn btn-sm btn-outline-secondary', 'Mantenir pendent');
            confirmCancel.type = keepPending.type = 'button';
            cancelPrompt.append(confirmCancel, keepPending);
            content.append(cancelPrompt);
            let previousPreview = null;
            const unsubscribe = controller.subscribe(state => {
                content.setAttribute('aria-busy', state.busy ? 'true' : 'false');
                if (state.busy || previousPreview !== state.preview) confirm.checked = false;
                previousPreview = state.preview;
                status.textContent = state.busy ? 'Consultant el servei de correu…' : state.message;
                error.textContent = state.error;
                error.hidden = state.error === '';
                preview.hidden = !state.preview;
                subject.textContent = state.preview ? state.preview.subject : '';
                body.textContent = state.preview ? state.preview.text : '';
                attachment.textContent = state.preview ? 'PDF de la factura verificat' : '';
                label.hidden = !state.preview || !SENDABLE_STATES.includes(state.status);
                confirm.disabled = !state.canSend;
                previewButton.disabled = state.busy;
                previewButton.textContent = state.preview ? 'Tornar a previsualitzar' : 'Previsualitzar correu';
                sendButton.hidden = !SENDABLE_STATES.includes(state.status);
                sendButton.disabled = !state.canSend || !confirm.checked;
                sendButton.textContent = state.hasCommand ? 'Continuar el mateix enviament' : mode.sendLabel;
                recoverButton.hidden = !state.hasCommand;
                recoverButton.disabled = state.busy || state.storageBlocked;
                cancelButton.hidden = state.status !== 'PENDING';
                cancelButton.disabled = !state.canCancel;
                resetButton.hidden = !state.canStartNew;
                resetButton.disabled = state.busy;
                if (!state.canCancel) cancelPrompt.hidden = true;
            });
            confirm.addEventListener('change', () => {
                sendButton.disabled = !controller.snapshot().canSend || !confirm.checked;
            });
            previewButton.addEventListener('click', () => controller.preview());
            sendButton.addEventListener('click', () => controller.send(confirm.checked));
            recoverButton.addEventListener('click', () => controller.recover());
            cancelButton.addEventListener('click', () => {
                cancelPrompt.hidden = false;
                confirmCancel.focus();
            });
            confirmCancel.addEventListener('click', () => controller.cancel(true));
            keepPending.addEventListener('click', () => {
                cancelPrompt.hidden = true;
                cancelButton.focus();
            });
            resetButton.addEventListener('click', async () => {
                if (await controller.startNew()) await controller.preview();
            });
            let opened = false;
            panel.addEventListener('toggle', () => {
                if (!panel.open || opened) return;
                opened = true;
                if (controller.snapshot().hasCommand) controller.recover();
                else controller.preview();
            });
            anchor.insertAdjacentElement('afterend', panel);
            mountedPanels.add({ panel, unsubscribe });
            return panel;
        }
        function enhance() {
            for (const mounted of mountedPanels) {
                if (!mounted.panel.isConnected) {
                    mounted.unsubscribe();
                    mountedPanels.delete(mounted);
                }
            }
            modal.querySelectorAll('.uc007-sif-document-download[data-document-id]').forEach(button => {
                if (button.dataset.uc049Enhanced === '1') return;
                const raw = button.getAttribute('data-document-id');
                const id = Number(raw);
                if (!/^[1-9][0-9]{0,9}$/.test(raw || '') || !validDocumentId(id)) return;
                button.dataset.uc049Enhanced = '1';
                let anchor = button;
                for (const scope of scopes) anchor = addPanel(anchor, id, scope);
            });
        }
        // Preserve the pinned UC001/UC007 script. Its existing modal markup is
        // the integration seam, and it stays usable when this module is absent.
        new win.MutationObserver(enhance).observe(modal, { childList: true, subtree: true });
        enhance();
    }

    return { MailController, RequestError, validPreview, validDelivery, newCommandId, mount };
});
