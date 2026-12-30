(function () {
    'use strict';
    const get = id => document.getElementById(id);
    if (!get('usoc-change-fiscal')) return;
    const roles = ['student', 'entity'];
    const field = (role, name) => get('usoc-fiscal-' + role + '-' + name);
    const reference = get('usoc-change-request');
    const message = get('usoc-fiscal-message');
    const summary = get('usoc-fiscal-summary');
    const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
    const billingKeys = ['name', 'nif', 'address', 'cp', 'city', 'province', 'country', 'email'];
    const provinceFields=['cp','country','province'].map(key=>get('usoc-fiscal-billing-'+key));
    const provinceBinding = typeof window !== 'undefined' && provinceFields.every(Boolean)
        ? window.PrismaFiscalProvince?.bind(...provinceFields) : null;
    const storageKey = 'uc013-fiscal-recovery';
    let busy = false, current = null, pending = {};
    const identity = () => ({ id_insc: get('usoc-id-insc').value.trim(), idpag: get('usoc-idpag').value.trim(), request_id: reference.value.trim() });
    const context = () => JSON.stringify(identity());
    const pendingKey = (requestId, kind) => requestId + '|' + kind;
    function clearPending(requestId) { for (const key of Object.keys(pending)) if (pending[key] && pending[key].request_id === requestId) delete pending[key]; }
    const same = () => current && current.context === context();
    const positiveId = value => {
        if (typeof value === 'number' && (!Number.isSafeInteger(value) || value < 1)) throw new Error('Identificador de destinació no vàlid.');
        const text = String(value);
        if (!/^[1-9][0-9]{0,18}$/.test(text) || text.length === 19 && text > '9223372036854775807') throw new Error('Identificador de destinació no vàlid.');
        return text;
    };
    function save() {
        try { sessionStorage.setItem(storageKey, JSON.stringify(pending)); } catch (_) { /* Server status is always authoritative. */ }
    }
    function invalidate(clearFields = false) {
        current = null; get('usoc-fiscal-confirm').checked = false; summary.textContent = '';
        if (clearFields) {
            if (get('usoc-fiscal-notify')) get('usoc-fiscal-notify').checked = false;
            for (const role of roles) { for (const name of ['type', 'legal', 'facts', 'approval']) field(role, name).value = ''; field(role, 'ack').checked = false; }
            for (const key of billingKeys) get('usoc-fiscal-billing-' + key).value = '';
            provinceBinding?.reset();
            message.textContent = 'La selecció ha canviat. Carrega la proposta o consulta l’estat.';
        }
        refresh();
    }
    function refresh() {
        const valid = same();
        get('usoc-fiscal-load').disabled = busy;
        get('usoc-fiscal-status').disabled = busy;
        for (const role of roles) {
            const needed = valid && current.proposal.payers[role].requires_uc74_approval === true;
            const canApprove = needed && current.capabilities.approve_fiscal === true && !pending[pendingKey(current.identity.request_id, role)];
            for (const name of ['type', 'legal', 'facts', 'ack', 'approve']) field(role, name).disabled = busy || !canApprove;
            field(role, 'approve').disabled = busy || !canApprove || !field(role, 'ack').checked;
            field(role, 'approval').disabled = busy || !needed;
        }
        const needsBilling = valid && current.proposal.payers.entity.requires_uc74_approval === false;
        get('usoc-fiscal-entity-billing').hidden = !needsBilling;
        for (const key of billingKeys) get('usoc-fiscal-billing-' + key).disabled = busy || !needsBilling;
        get('usoc-fiscal-effective-at').disabled = busy || !valid || current.capabilities.submit_fiscal_execution !== true;
        get('usoc-fiscal-confirm').disabled = busy || !valid || current.capabilities.submit_fiscal_execution !== true;
        get('usoc-fiscal-execute').disabled = busy || !valid || current.capabilities.submit_fiscal_execution !== true || !get('usoc-fiscal-confirm').checked;
    }
    async function request(payload) {
        const token = document.querySelector('meta[name="csrf-token-alumnes-lifecycle"]');
        const response = await fetch('/ajax/alumnes/sifUsoc.php', { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': token ? token.content : '' }, body: JSON.stringify(payload) });
        const data = await response.json();
        if (!response.ok || data.ok !== true) throw new Error(data.error || 'No s’ha pogut confirmar l’operació.');
        return data;
    }
    function result(execution) {
        const value = execution.result || execution;
        const lines = ['Canvi fiscal completat · referència ' + (execution.request_id || value.request_id)];
        for (const role of roles) {
            const payer = value[role];
            if (!payer) continue;
            lines.push((role === 'student' ? 'Alumne' : 'USOC') + ': factura ' + payer.target_num_visible + ' · estat ' + payer.payment_status);
            if (payer.economic) lines.push('Compensat: ' + payer.economic.compensate_amount + ' € · pendent: ' + payer.economic.amount_due + ' € · excés: ' + payer.economic.excess_amount + ' €');
        }
        if (value.notifications?.length) lines.push('Avís del canvi preparat a la cua; el lliurament es comprova per separat.');
        if (value.requires_follow_up) lines.push('L’excés requereix una resolució expressa de crèdit o devolució.');
        summary.textContent = lines.join('\n');
    }
    async function load(proposalWanted) {
        if (busy) return;
        const selected = identity(), selectedContext = context();
        if (!/^[A-Za-z0-9._:-]{1,120}$/.test(selected.request_id)) { message.textContent = 'Indica una referència de preparació vàlida.'; return; }
        invalidate(); busy = true; refresh();
        try {
            const data = await request({ action: 'course_change_execution_status', request_id: selected.request_id });
            if (context() !== selectedContext) throw new Error('La matrícula o la referència han canviat. Torna a carregar la proposta.');
            const execution = data.execution;
            if (!execution || String(execution.id_insc) !== selected.id_insc || String(execution.idpag) !== selected.idpag || execution.request_id !== selected.request_id) throw new Error('La preparació no correspon a la matrícula seleccionada.');
            if (execution.state === 'COMPLETED') {
                result(execution); clearPending(selected.request_id); save(); message.textContent = 'Operació completada. No la tornis a executar.'; return;
            }
            if (execution.state !== 'REQUESTED' || execution.phase !== 'LEGACY_COMPLETED') {
                message.textContent = execution.state === 'REVIEW_REQUIRED' || execution.phase === 'FISCAL_EXECUTING'
                    ? 'L’operació necessita revisió o encara s’està executant. Consulta l’estat; no repeteixis l’emissió.'
                    : 'Cal completar i confirmar el canvi acadèmic abans del pas fiscal.';
                return;
            }
            delete pending[pendingKey(selected.request_id, 'execution')];
            if (!proposalWanted) { message.textContent = 'No consta cap emissió iniciada. Carrega i revisa la proposta abans de confirmar.'; save(); return; }
            if (!execution.capabilities || execution.capabilities.fiscal_proposal !== true) throw new Error('La proposta fiscal no està disponible.');
            const response = await request({ action: 'course_change_fiscal_proposal', request_id: selected.request_id });
            if (context() !== selectedContext) throw new Error('La matrícula o la referència han canviat. Torna a carregar.');
            const proposal = response.proposal;
            if (!proposal || proposal.read_only !== true || proposal.request_id !== selected.request_id || !proposal.payers) throw new Error('La proposta fiscal rebuda no és vàlida.');
            const lines = [];
            for (const role of roles) {
                const payer = proposal.payers[role];
                if (!payer || typeof payer.requires_uc74_approval !== 'boolean') throw new Error('Falta la proposta d’un pagador.');
                field(role, 'approval').value = ''; field(role, 'ack').checked = false;
                if (payer.requires_uc74_approval) {
                    if (!uuid.test(payer.invoice_uuid) || !/^[a-f0-9]{64}$/.test(payer.proposal_fingerprint) || !payer.correction) throw new Error('Falta la identificació fiscal del pagador.');
                    lines.push((role === 'student' ? 'Alumne' : 'USOC') + ': factura origen ' + payer.invoice_uuid + ' · rectificació ' + payer.correction.amount + ' € · ' + payer.correction.mode);
                } else lines.push('USOC: no hi ha factura origen; no cal una aprovació de rectificació per aquest pagador.');
            }
            const target = positiveId(execution.result && execution.result.destination_id_insc);
            if (target === selected.id_insc) throw new Error('La destinació no pot coincidir amb l’origen.');
            current = { context: selectedContext, identity: selected, target, proposal, capabilities: execution.capabilities };
            summary.textContent = lines.join('\n');
            let staleApproval = false;
            for (const role of roles) {
                const key = pendingKey(selected.request_id, role);
                if (!pending[key]) continue;
                const recovered = await request({ action: 'course_change_fiscal_approval_status', request_id: selected.request_id,
                    payer_role: role, approval_request_id: pending[key].approval_request_id });
                if (!same()) throw new Error('La selecció ha canviat durant la recuperació.');
                if (recovered.review_required === true) {
                    staleApproval = true;
                    for (const name of ['type', 'legal', 'facts', 'approval']) field(role, name).value = '';
                    field(role, 'ack').checked = false;
                }
                if (recovered.approval && uuid.test(recovered.approval.decision_event_uuid)) {
                    field(role, 'approval').value = recovered.approval.decision_event_uuid;
                    if (['R1', 'R3', 'R4'].includes(recovered.approval.invoice_type)) field(role, 'type').value = recovered.approval.invoice_type;
                }
                delete pending[key];
            }
            save();
            message.textContent = staleApproval ? 'Una aprovació anterior ha quedat desactualitzada. Revisa i justifica novament la classificació del pagador.' : current.capabilities.submit_fiscal_execution === true ? 'Revisa la proposta i les aprovacions de cada pagador abans d’emetre.' : 'Proposta carregada. L’execució fiscal no està habilitada per a aquest entorn o rol.';
        } catch (error) { invalidate(); message.textContent = error.message; }
        finally { busy = false; refresh(); }
    }
    for (const role of roles) field(role, 'approve').addEventListener('click', async () => {
        if (busy || !same() || current.capabilities.approve_fiscal !== true || pending[pendingKey(current.identity.request_id, role)] || !field(role, 'ack').checked) return;
        const payer = current.proposal.payers[role];
        const invoiceType = field(role, 'type').value;
        const legal = field(role, 'legal').value.trim(), facts = field(role, 'facts').value.trim();
        if (!payer.requires_uc74_approval || !['R1', 'R3', 'R4'].includes(invoiceType) || Array.from(legal).length < 12 || Array.from(facts).length < 12) { message.textContent = 'Selecciona i justifica expressament el criteri fiscal d’aquest pagador.'; return; }
        if (!window.crypto || typeof window.crypto.randomUUID !== 'function') { message.textContent = 'No es pot generar una referència segura d’aprovació.'; return; }
        get('usoc-fiscal-confirm').checked = false;
        const selectedContext = current.context;
        const payload = { action: 'course_change_approve_fiscal', request_id: current.identity.request_id, payer_role: role,
            approval_request_id: 'uc013-tax-' + window.crypto.randomUUID(), proposal_fingerprint: payer.proposal_fingerprint,
            invoice_type: invoiceType, legal_basis: legal, business_facts: facts };
        const key = pendingKey(payload.request_id, role);
        pending[key] = { request_id: payload.request_id, approval_request_id: payload.approval_request_id }; save();
        busy = true; refresh();
        try {
            const response = await request(payload);
            if (context() !== selectedContext || !same()) throw new Error('La selecció ha canviat. Recupera l’aprovació amb la mateixa referència.');
            if (!response.approval || !uuid.test(response.approval.decision_event_uuid)) throw new Error('No s’ha confirmat la referència d’aprovació.');
            field(role, 'approval').value = response.approval.decision_event_uuid; field(role, 'ack').checked = false;
            delete pending[key]; save(); message.textContent = 'Aprovació fiscal registrada per a ' + (role === 'student' ? 'l’alumne.' : 'l’entitat.');
        } catch (error) { invalidate(); message.textContent = error.message + ' Torna a carregar la proposta per recuperar l’estat de l’aprovació.'; }
        finally { busy = false; refresh(); }
    });
    get('usoc-fiscal-form').addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !same() || current.capabilities.submit_fiscal_execution !== true || !get('usoc-fiscal-confirm').checked) return;
        const approvals = {};
        for (const role of roles) if (current.proposal.payers[role].requires_uc74_approval) {
            const value = field(role, 'approval').value.trim().toLowerCase();
            if (!uuid.test(value)) { message.textContent = 'Falta una aprovació fiscal vàlida per a cada factura origen.'; return; }
            approvals[role] = value;
        }
        if (approvals.entity && approvals.student === approvals.entity) { message.textContent = 'Les aprovacions dels dos pagadors han de ser independents.'; return; }
        const raw = get('usoc-fiscal-effective-at').value;
        const iso = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/.test(raw) ? (raw.length === 16 ? raw + ':00' : raw) : '';
        const date = new Date(iso + 'Z');
        if (!iso || !Number.isFinite(date.getTime()) || date.toISOString().slice(0, 19) !== iso) { message.textContent = 'Indica una data i hora UTC vàlides, incloent-hi els segons.'; return; }
        let entityBilling = null;
        if (!current.proposal.payers.entity.requires_uc74_approval) {
            entityBilling = Object.fromEntries(billingKeys.map(key => [key, get('usoc-fiscal-billing-' + key).value.trim()]));
            if (['name', 'nif', 'address', 'cp', 'city', 'country'].some(key => !entityBilling[key]) || !/^[A-Z]{2}$/.test(entityBilling.country)
                || entityBilling.country === 'ES' && !entityBilling.province) { message.textContent = 'Completa les dades fiscals i postals del destinatari USOC.'; return; }
        }
        const selected = current;
        const notify = get('usoc-fiscal-notify')?.checked === true;
        pending[pendingKey(selected.identity.request_id, 'execution')] = { request_id: selected.identity.request_id }; save();
        current = null; busy = true; refresh();
        try {
            let recipients = [];
            if (notify) {
                const resolved = await request({action:'course_change_notification_recipient',request_id:selected.identity.request_id});
                if (resolved.recipient?.recipient_type !== 'STUDENT' || !/^[a-f0-9]{64}$/.test(resolved.recipient.recipient_hash)) throw new Error('Destinatari no verificat.');
                recipients = [resolved.recipient];
            }
            if (context() !== selected.context) throw new Error('La selecció ha canviat.');
            const response = await request({ action: 'execute_course_change', request_id: selected.identity.request_id,
                destination_id_insc: selected.target, input: { effective_at: iso.replace('T', ' '), fiscal_approvals: approvals, ...(notify ? {notification_recipients:recipients} : {}), ...(entityBilling ? { entity_billing: entityBilling } : {}) } });
            if (!response.execution || response.execution.state !== 'COMPLETED') throw new Error('No s’ha confirmat el resultat final.');
            if (context() !== selected.context) throw new Error('La selecció ha canviat; consulta el resultat de ' + selected.identity.request_id + '.');
            result(response.execution); clearPending(selected.identity.request_id); save(); message.textContent = 'Documents i compensacions confirmats. No s’han ordenat nous moviments bancaris.';
        } catch (error) { message.textContent = error.message + ' Consulta el resultat amb la mateixa referència abans de repetir cap operació.'; }
        finally { get('usoc-fiscal-confirm').checked = false; busy = false; refresh(); }
    });
    get('usoc-fiscal-load').addEventListener('click', () => load(true));
    get('usoc-fiscal-status').addEventListener('click', () => load(false));
    get('usoc-fiscal-confirm').addEventListener('change', refresh);
    for (const role of roles) {
        field(role, 'ack').addEventListener('change', refresh);
        for (const name of ['type', 'legal', 'facts']) field(role, name).addEventListener('input', () => { field(role, 'ack').checked = false; field(role, 'approval').value = ''; get('usoc-fiscal-confirm').checked = false; refresh(); });
        field(role, 'approval').addEventListener('input', () => { for (const name of ['type', 'legal', 'facts']) field(role, name).value = ''; field(role, 'ack').checked = false; get('usoc-fiscal-confirm').checked = false; refresh(); });
    }
    for (const key of billingKeys) get('usoc-fiscal-billing-' + key).addEventListener('input', () => { get('usoc-fiscal-confirm').checked = false; refresh(); });
    get('usoc-fiscal-notify')?.addEventListener('change', () => { get('usoc-fiscal-confirm').checked = false; });
    get('usoc-fiscal-effective-at').addEventListener('input', () => { get('usoc-fiscal-confirm').checked = false; refresh(); });
    for (const id of ['usoc-id-insc', 'usoc-idpag', 'usoc-change-request']) get(id).addEventListener('input', () => invalidate(true));
    try {
        const stored = JSON.parse(sessionStorage.getItem(storageKey));
        if (stored && typeof stored === 'object' && !Array.isArray(stored)) pending = stored;
        const item = Object.values(pending).find(value => value && typeof value.request_id === 'string');
        if (item && typeof item.request_id === 'string') message.textContent = 'Hi ha una petició anterior: ' + item.request_id + '. Consulta’n l’estat abans de confirmar.';
    } catch (_) { /* No saved recovery reference. */ }
    refresh();
})();
