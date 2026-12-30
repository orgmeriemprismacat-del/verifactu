(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root && root.document) {
        root.InvoiceFiscalCase = api;
        if (root.document.readyState === 'loading') root.document.addEventListener('DOMContentLoaded', function () { api.mount(root.document); });
        else api.mount(root.document);
    }
}(typeof window === 'object' ? window : null, function () {
    'use strict';
    var ENDPOINT = '/ajax/alumnes/sifCasFiscal.php';
    var UUID = /^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
    var SHA256 = /^[a-f0-9]{64}$/;
    var mounted = typeof WeakMap === 'function' ? new WeakMap() : null;
    var CAUSES = [
        ['RECIPIENT_CORRECTION', 'Dades del receptor incorrectes'],
        ['RECTIFICATION', 'Rectificació fiscal amb criteri justificat'],
        ['REGISTRATION_CANCELLATION', 'Revisió d’un registre fiscal que no correspon'],
        ['REGISTRATION_SUBSANATION', 'Subsanació de remissió amb les dades immutables de la factura'],
        ['NO_CHANGE_REVIEW', 'Revisió documental sense cap canvi'],
        ['NEW_ORDINARY', 'Nova operació comercial pendent de facturar'],
        ['BEFORE_PAYMENT', 'Operació que requereix facturació abans del cobrament'],
        ['OTHER', 'Altres fets que requereixen revisió']
    ];
    var DECISIONS = {RECTIFICATION: 'Factura rectificativa', ANULACIO: 'Registre d’anul·lació',
        SUBSANACIO: 'Registre de subsanació', NO_FISCAL_EFFECT: 'Cap efecte fiscal acreditat',
        NEW_INVOICE: 'Nova factura ordinària', REVIEW_REQUIRED: 'Revisió requerida'};
    var STATES = {PROPOSED: 'Proposta pendent de confirmació', REVIEW_REQUIRED: 'Revisió requerida',
        CONFIRMED: 'Confirmació registrada', EXECUTION_STARTED: 'Execució iniciada',
        EXECUTION_UNCERTAIN: 'Cal recuperar el resultat', COMPLETED: 'Tractament completat'};
    var RESULTS = {FISCAL_COMMITTED: 'Registre fiscal creat o reutilitzat',
        NO_FISCAL_EFFECT_APPROVED: 'Revisió sense efecte fiscal aprovada'};
    var DISPLAY = {invoice_number: 'Factura', description: 'Descripció', amount: 'Import del document proposat',
        currency: 'Moneda', mode: 'Mode', invoice_type: 'Tipus fiscal', original_total: 'Total original',
        target_total: 'Total resultant', difference: 'Efecte fiscal net sobre l’original', base: 'Base', tax_rate: 'Tipus impositiu', tax_amount: 'Quota',
        concept: 'Concepte proposat', quantity: 'Quantitat', unit_price: 'Preu unitari', discount_amount: 'Descompte',
        billing_name: 'Receptor proposat', billing_nif: 'NIF proposat', billing_address: 'Adreça fiscal proposada',
        billing_cp: 'Codi postal proposat', billing_city: 'Població proposada', billing_province: 'Província proposada', billing_country: 'País proposat'};

    function mount(doc, options) {
        options = options || {};
        function meta(name) { var node = doc.querySelector('meta[name="' + name + '"]'); return node ? node.content : ''; }
        if (meta('uc074-workflow-enabled') !== '1' || !/^[a-f0-9]{64}$/.test(meta('uc074-workflow-csrf'))
            || meta('uc074-workflow-endpoint') !== ENDPOINT) return null;
        if (mounted && mounted.has(doc)) return mounted.get(doc);
        var win = doc.defaultView, fetcher = options.fetch || win.fetch.bind(win);
        var csrf = meta('uc074-workflow-csrf'), generation = 0, pending = null, invoice = null;
        var currentCase = null, requestId = null, requestSignature = null, area = null, controls = null, unresolved = false;
        var proposalButton = null, confirmButton = null, acknowledgment = null, message = null, summary = null, recoveryButton = null, renewButton = null;
        var expiryTimer = null;
        var storage = options.storage;
        if (storage === undefined) { try { storage = win.sessionStorage; } catch (ignored) { storage = null; } }
        var STORAGE_KEY = 'prisma.uc074.case.';

        function node(tag, text) { var item = doc.createElement(tag); if (text !== undefined) item.textContent = text; return item; }
        function text(value) { return typeof value === 'string' && value.length <= 4000 ? value : ''; }
        function say(value, state) { if (message) { message.textContent = value; message.dataset.state = state || 'ready'; } }
        function saveCase(value) {
            if (!storage) return;
            try {
                if (value) storage.setItem(STORAGE_KEY + invoice, JSON.stringify({case_uuid: value.case_uuid, uuid_factura: invoice}));
                else storage.removeItem(STORAGE_KEY + invoice);
            } catch (ignored) { /* Recovery is still available during the current page session. */ }
        }
        function recoverCase() {
            if (!storage) return null;
            try { var item = JSON.parse(storage.getItem(STORAGE_KEY + invoice));
                return item && item.uuid_factura === invoice && UUID.test(item.case_uuid) ? item.case_uuid : null;
            } catch (ignored) { return null; }
        }
        function stop() { generation++; if (pending) pending.abort(); pending = null; }
        function dirty(value) { doc.dispatchEvent(new win.CustomEvent('invoice-treatment-draft-state', {detail: {dirty: value}})); }
        function expired() { return currentCase && Number.isSafeInteger(currentCase.expires_at) && currentCase.expires_at <= Math.floor(Date.now() / 1000); }
        function canConfirm() { return currentCase && currentCase.capabilities.confirm === true && !expired(); }
        function renewable() {
            return currentCase && !unresolved && ['PROPOSED', 'REVIEW_REQUIRED'].indexOf(currentCase.state) !== -1
                && (currentCase.capabilities.confirm === false || expired());
        }
        function cancelExpiryTimer() { if (expiryTimer !== null) win.clearTimeout(expiryTimer); expiryTimer = null; }
        function scheduleExpiry() {
            cancelExpiryTimer();
            if (!currentCase || !Number.isSafeInteger(currentCase.expires_at) || expired()
                || ['PROPOSED', 'REVIEW_REQUIRED'].indexOf(currentCase.state) === -1) return;
            expiryTimer = win.setTimeout(function () {
                expiryTimer = null;
                if (!area || !expired()) return;
                acknowledgment.checked = false; busy(!!pending);
                if (!pending) say('La proposta ha caducat. Pots preparar-ne una de nova i tornar-la a revisar.');
            }, Math.min(2147483647, Math.max(1, currentCase.expires_at * 1000 - Date.now() + 1)));
        }
        function busy(value) {
            if (!area) return;
            area.setAttribute('aria-busy', value ? 'true' : 'false');
            proposalButton.disabled = value || unresolved;
            confirmButton.disabled = value || !canConfirm() || !acknowledgment.checked;
            acknowledgment.disabled = value || !canConfirm();
            recoveryButton.disabled = value || !currentCase;
            renewButton.hidden = !renewable(); renewButton.disabled = value || !renewable();
            area.querySelectorAll('input:not(#uc074-confirm-reviewed),textarea,select,#treatment-discard').forEach(function (input) {
                input.disabled = value || unresolved;
            });
        }
        function invalidate() {
            if (unresolved) return;
            cancelExpiryTimer();
            stop(); currentCase = null; requestId = requestSignature = null; saveCase(null);
            if (!area) return;
            acknowledgment.checked = false; summary.replaceChildren(); recoveryButton.hidden = true;
            say('Els fets han canviat. Cal sol·licitar i revisar una proposta nova.'); dirty(true); busy(false);
        }
        function clear() { stop(); cancelExpiryTimer(); invoice = null; currentCase = null; area = controls = null; unresolved = false; }
        function field(parent, id, label, type, maximum, choices) {
            var labelNode = node('label', label); labelNode.htmlFor = id;
            var input = node(choices ? 'select' : (type === 'textarea' ? 'textarea' : 'input'));
            input.id = id;
            if (choices) choices.forEach(function (choice) { var option = node('option', choice[1]); option.value = choice[0]; input.appendChild(option); });
            else if (type !== 'textarea') input.type = type || 'text';
            if (maximum) input.maxLength = maximum;
            input.autocomplete = 'off';
            parent.append(labelNode, input); return input;
        }
        function billing(parent) {
            var fields = {};
            [['name', 'Nom fiscal', 120], ['nif', 'NIF', 9], ['address', 'Adreça', 180], ['cp', 'Codi postal', 10],
                ['city', 'Població', 120], ['province', 'Província', 120], ['country', 'País (codi de dues lletres)', 2], ['email', 'Correu del receptor', 180]]
                .forEach(function (spec) { fields[spec[0]] = field(parent, 'uc074-billing-' + spec[0], spec[1], 'text', spec[2]); });
            if (typeof window !== 'undefined' && window.PrismaFiscalProvince) {
                window.PrismaFiscalProvince.bind(fields.cp, fields.country, fields.province);
            }
            return fields;
        }
        function rebuildDetails() {
            controls.details.replaceChildren(); controls.fields = {};
            var cause = controls.cause.value, fields = controls.fields;
            if (cause === 'RECIPIENT_CORRECTION' || cause === 'RECTIFICATION') {
                if (cause === 'RECTIFICATION') {
                    controls.details.appendChild(node('p', 'El criteri fiscal ha d’estar justificat per la persona autoritzada; SIF el comprova abans de proposar-ne l’execució.'));
                    fields.invoice_type = field(controls.details, 'uc074-invoice-type', 'Tipus de rectificació justificat', null, null,
                        [['R1', 'R1'], ['R3', 'R3'], ['R4', 'R4']]);
                    fields.mode = field(controls.details, 'uc074-mode', 'Mode justificat', null, null,
                        [['DIFERENCIES', 'Per diferències'], ['SUBSTITUCIO', 'Per substitució']]);
                    fields.amount = field(controls.details, 'uc074-amount', 'Import exacte proposat (amb punt decimal)', 'text', 24);
                    fields.concept = field(controls.details, 'uc074-concept', 'Concepte', 'text', 180);
                    controls.details.appendChild(node('p', 'Omple les dades següents només si també cal corregir el receptor.'));
                }
                fields.billing = billing(controls.details);
            } else if (cause === 'REGISTRATION_CANCELLATION') {
                fields.detail = field(controls.details, 'uc074-detail', 'Detall del registre improcedent', 'textarea', 1000);
            } else if (cause === 'REGISTRATION_SUBSANATION') {
                fields.correction_summary = field(controls.details, 'uc074-correction-summary', 'Motiu del nou registre de subsanació', 'textarea', 1000);
                controls.details.appendChild(node('p', 'Aquest recorregut conserva el contingut de la factura i del registre d’alta. Si cal corregir dades comercials o fiscals, cal revisar el tractament corresponent.'));
            } else if (cause === 'NO_CHANGE_REVIEW') {
                controls.details.appendChild(node('p', 'Aquesta opció acredita únicament una revisió documental sense canvi. No resol una baixa, un canvi de curs ni una devolució.'));
            } else if (cause === 'NEW_ORDINARY') {
                fields.operation_uuid = field(controls.details, 'uc074-operation-uuid', 'UUID de l’operació comercial', 'text', 36);
                controls.details.appendChild(node('p', 'Cal una operació autoritativa sense cobertura fiscal. L’import de la factura consultada no determina el de l’operació nova.'));
            }
        }
        function values() {
            var output = {}, fields = controls.fields;
            Object.keys(fields).forEach(function (name) {
                if (name === 'billing') {
                    var recipient = {};
                    Object.keys(fields.billing).forEach(function (key) { var value = fields.billing[key].value.trim(); if (value) recipient[key] = value; });
                    if (Object.keys(recipient).length) output.billing = recipient;
                } else { var value = fields[name].value.trim(); if (value) output[name] = value; }
            });
            if (controls.cause.value === 'RECTIFICATION') {
                return {invoice_type: output.invoice_type, correction: {mode: output.mode, amount: output.amount || '',
                    ...(output.concept ? {concept: output.concept} : {}), ...(output.billing ? {billing: output.billing} : {})}};
            }
            return output;
        }
        function request() {
            var facts = doc.getElementById('treatment-facts').value.trim(), legal = controls.legal.value.trim();
            if (Array.from(facts).length < 12 || Array.from(facts).length > 4000 || Array.from(legal).length < 12 || Array.from(legal).length > 2000)
                throw new Error('Descriu els fets i la justificació amb un mínim de 12 caràcters en cada camp.');
            var value = {action: 'propose_case', uuid_factura: invoice, cause: controls.cause.value,
                business_facts: facts, legal_basis: legal, details: values()};
            var signature = JSON.stringify(value);
            if (signature !== requestSignature) { requestId = win.crypto.randomUUID(); requestSignature = signature; }
            value.operation_request_id = requestId; return value;
        }
        function validated(value) {
            return value && value.ok === true && value.uuid_factura === invoice && UUID.test(value.case_uuid)
                && typeof value.state === 'string' && value.state.length < 80 && SHA256.test(value.proposal_fingerprint)
                && typeof value.policy_version === 'string' && value.policy_version.length <= 120
                && value.proposal && typeof value.proposal.decision === 'string' && value.capabilities && typeof value.capabilities.confirm === 'boolean';
        }
        function pair(list, label, value) {
            if (typeof value !== 'string' && typeof value !== 'number') return;
            if (String(value).length > 4000) return;
            list.append(node('dt', label), node('dd', String(value)));
        }
        function render(value) {
            currentCase = value; saveCase(value); acknowledgment.checked = false;
            unresolved = ['CONFIRMED', 'EXECUTION_STARTED', 'EXECUTION_UNCERTAIN'].indexOf(value.state) !== -1;
            scheduleExpiry();
            dirty(false);
            summary.replaceChildren();
            summary.appendChild(node('h3', 'Proposta i seguiment del cas'));
            var list = node('dl'); list.className = 'treatment-details';
            pair(list, 'Cas', value.case_uuid); pair(list, 'Estat', STATES[value.state] || 'Estat pendent de revisió');
            pair(list, 'Tractament proposat', DECISIONS[value.proposal.decision] || 'Revisió requerida');
            pair(list, 'Circuit responsable', text(value.proposal.target_uc)); pair(list, 'Política', value.policy_version);
            pair(list, 'Justificació', text(value.proposal.justification));
            Object.keys(DISPLAY).forEach(function (key) { pair(list, DISPLAY[key], (value.proposal.display || {})[key]); });
            if (value.result && typeof value.result === 'object') {
                pair(list, 'Resultat registrat', RESULTS[value.result.status] || 'Estat pendent de revisió');
                pair(list, 'Document creat o reutilitzat', text(value.result.uuid_factura));
                pair(list, 'Registre fiscal', text(value.result.uuid_registre_fiscal));
                pair(list, 'Decisió registrada', text(value.result.decision_event_uuid));
            }
            summary.appendChild(list);
            summary.appendChild(node('p', 'El tractament fiscal no executa cap devolució bancària. Un registre creat no acredita acceptació per l’AEAT.'));
            recoveryButton.hidden = false;
            say(value.state === 'COMPLETED' ? 'Resultat recuperable registrat a SIF.'
                : (expired() && value.state === 'PROPOSED' ? 'La proposta ha caducat. Pots preparar-ne una de nova i tornar-la a revisar.'
                    : (value.capabilities.confirm === true ? 'Revisa la proposta i marca la confirmació expressa per executar-la.'
                    : 'Aquest cas requereix revisió o seguiment; no es pot executar des d’aquesta proposta.')));
        }
        function failure(status) {
            if (status === 401) return 'La sessió ha caducat. Torna a iniciar sessió.';
            if (status === 403) return 'No tens el permís necessari per a aquesta acció fiscal.';
            if (status === 409) return 'El cas, la política o la font han canviat. Consulta el resultat i revisa el cas abans de continuar.';
            if (status === 422 || status === 413) return 'Les dades del cas no són vàlides. Revisa els camps de la proposta.';
            return 'No s’ha pogut confirmar la resposta de SIF. Recupera l’estat del mateix cas o torna a sol·licitar la mateixa proposta.';
        }
        async function send(payload) {
            stop(); var version = generation; pending = new win.AbortController(); busy(true);
            say(payload.action === 'confirm_case' ? 'Registrant la confirmació i el tractament…' : 'Consultant el cas a SIF…', 'loading');
            try {
                var response = await fetcher(ENDPOINT, {method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf},
                    body: JSON.stringify(payload), signal: pending.signal});
                if (version !== generation) return;
                if (!response.ok) { var error = new Error(failure(response.status)); error.httpStatus = response.status; throw error; }
                var body = await response.text();
                if (body.length > 131072) throw new Error(failure(502));
                var value = JSON.parse(body);
                if (version !== generation) return;
                if (!validated(value)) throw new Error(failure(502));
                render(value);
            } catch (error) {
                if (version !== generation) return;
                acknowledgment.checked = false;
                // A conflict invalidates any prior authorization, while retaining the case ID for a status-only recovery.
                if (currentCase) currentCase.capabilities.confirm = false;
                say(error.httpStatus ? failure(error.httpStatus) : failure(502), 'error');
                if (currentCase) recoveryButton.hidden = false;
            } finally { if (version === generation) { pending = null; busy(false); } }
        }
        function loaded(event) {
            clear(); var id = event && event.detail && event.detail.uuid_factura;
            if (typeof id !== 'string' || !UUID.test(id)) return;
            invoice = id; area = doc.querySelector('.treatment-draft');
            proposalButton = doc.getElementById('treatment-request-proposal'); confirmButton = doc.getElementById('treatment-confirm-classification');
            if (!area || !proposalButton || !confirmButton) { clear(); return; }
            confirmButton.textContent = 'Confirmar i executar el tractament';
            var unavailable = doc.getElementById('treatment-unavailable');
            if (unavailable) unavailable.textContent = 'La proposta es calcula i es desa a SIF. Cal revisar-la i confirmar-la expressament abans de qualsevol execució fiscal.';
            var draftNotice = area.querySelector('p');
            if (draftNotice) draftNotice.textContent = 'En sol·licitar una proposta, els fets i la justificació es registren al cas de SIF. Els canvis posteriors requereixen una proposta nova.';
            controls = {};
            var operation = doc.getElementById('treatment-operation');
            if (operation) { operation.remove(); var operationLabel = area.querySelector('label[for="treatment-operation"]'); if (operationLabel) operationLabel.remove(); }
            controls.cause = field(area, 'uc074-cause', 'Causa real del cas', null, null, CAUSES);
            controls.legal = field(area, 'uc074-legal-basis', 'Justificació del tractament a revisar', 'textarea', 2000);
            controls.details = node('div'); controls.details.id = 'uc074-case-details'; area.appendChild(controls.details);
            rebuildDetails();
            controls.cause.addEventListener('change', function () { invalidate(); rebuildDetails(); });
            area.addEventListener('input', function (inputEvent) { if (inputEvent.target !== acknowledgment) invalidate(); });
            area.addEventListener('change', function (inputEvent) { if (inputEvent.target !== acknowledgment && inputEvent.target !== controls.cause) invalidate(); });
            var confirmationLabel = node('label', 'He revisat els fets, els imports i el tractament proposat i en confirmo l’execució.');
            acknowledgment = node('input'); acknowledgment.type = 'checkbox'; acknowledgment.id = 'uc074-confirm-reviewed'; acknowledgment.checked = false;
            confirmationLabel.htmlFor = acknowledgment.id; area.append(acknowledgment, confirmationLabel);
            acknowledgment.addEventListener('change', function () { busy(!!pending); });
            message = node('p'); message.id = 'uc074-case-status'; message.setAttribute('role', 'status'); message.setAttribute('aria-live', 'polite');
            summary = node('section'); summary.id = 'uc074-case-summary';
            recoveryButton = node('button', 'Recuperar l’estat del mateix cas'); recoveryButton.id = 'uc074-case-recover'; recoveryButton.type = 'button'; recoveryButton.hidden = true;
            renewButton = node('button', 'Preparar una proposta nova'); renewButton.id = 'uc074-case-renew'; renewButton.type = 'button'; renewButton.hidden = true;
            area.append(proposalButton, message, summary, acknowledgment, confirmationLabel, confirmButton, recoveryButton, renewButton);
            var discard = doc.getElementById('treatment-discard'); if (discard) area.appendChild(discard);
            proposalButton.addEventListener('click', function () { try { send(request()); } catch (error) { say(error.message, 'error'); } });
            confirmButton.addEventListener('click', function () {
                if (!canConfirm() || !acknowledgment.checked || pending) return;
                unresolved = true;
                send({action: 'confirm_case', case_uuid: currentCase.case_uuid, proposal_fingerprint: currentCase.proposal_fingerprint, confirmed: true});
            });
            recoveryButton.addEventListener('click', function () { if (currentCase) send({action: 'case_status', case_uuid: currentCase.case_uuid}); });
            renewButton.addEventListener('click', function () {
                if (pending || !renewable()) return;
                invalidate();
                say('Prepara i sol·licita una proposta nova amb aquests fets. Caldrà revisar-la i confirmar-la expressament.');
            });
            busy(false); say('Descriu els fets i la justificació per sol·licitar una proposta.');
            var saved = recoverCase();
            if (saved) {
                currentCase = {case_uuid: saved, capabilities: {confirm: false}};
                unresolved = true;
                recoveryButton.hidden = false; busy(false); send({action: 'case_status', case_uuid: saved});
            }
        }
        doc.addEventListener('invoice-treatment-loaded', loaded);
        doc.addEventListener('invoice-treatment-cleared', clear);
        doc.addEventListener('invoice-treatment-draft-discarded', function () {
            if (!controls || unresolved) return;
            controls.legal.value = ''; invalidate(); rebuildDetails(); dirty(false);
        });
        win.addEventListener('beforeunload', function (event) {
            if (!unresolved) return;
            event.preventDefault(); event.returnValue = '';
        });
        // A pending proposal may be cancelled; an uncertain execution must be recovered.
        var api = {clear: clear, canLeave: function () { return !unresolved; }};
        if (mounted) mounted.set(doc, api); return api;
    }
    return {mount: mount};
}));
