(function () {
    'use strict';
    const byId = id => document.getElementById(id);
    const form = byId('usoc-change-form');
    if (!form) return;
    const message = byId('usoc-change-message');
    const summary = byId('usoc-change-summary');
    const reference = byId('usoc-change-request');
    const prepareButton = byId('usoc-change-prepare');
    const storageKey = 'uc013-course-change-preparation';
    let draft = null;
    let busy = false;

    const identity = () => ({
        id_insc: byId('usoc-id-insc').value.trim(),
        idpag: byId('usoc-idpag').value.trim()
    });
    const target = () => ({
        year: byId('usoc-change-year').value.trim(),
        month: byId('usoc-change-month').value.trim(),
        course: byId('usoc-change-course').value.trim(),
        change_number: byId('usoc-change-fee').checked ? 4 : 0
    });
    const academicButton = byId('usoc-change-academic');
    let academicRequest = null;
    let academicSource = null;
    const canConfirmAcademic = () => academicRequest && academicRequest === reference.value.trim() && academicSource === JSON.stringify(identity());
    const contextKey = () => JSON.stringify({ ...identity(), target: target() });
    function setBusy(value) {
        busy = value;
        if (academicButton) academicButton.disabled = value || !canConfirmAcademic();
        ['usoc-change-preview', 'usoc-change-status'].forEach(id => { byId(id).disabled = value; });
        prepareButton.disabled = value || !draft || draft.context !== contextKey() || draft.prepared;
    }
    async function request(payload) {
        const token = document.querySelector('meta[name="csrf-token-alumnes-lifecycle"]');
        const response = await fetch('/intranet-dev/ajax/alumnes/sifUsoc.php', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': token ? token.content : '' },
            body: JSON.stringify(payload)
        });
        const data = await response.json();
        if (!response.ok || data.ok !== true) throw new Error(data.error || 'No s’ha pogut completar la petició.');
        return data;
    }
    function render(pricing, plan) {
        const quote = pricing && pricing.contract_quote;
        const payers = plan && plan.fund_plan && plan.fund_plan.payers;
        if (!quote || !payers) {
            summary.textContent = 'El canvi requereix revisió abans de preparar-lo.';
            return;
        }
        summary.textContent = [
            'Preu original: ' + quote.base_amount + ' €',
            'Descompte de conveni: ' + quote.discount_amount + ' €',
            'Preu contractual: ' + quote.contract_amount + ' €',
            'Alumne: ' + quote.student_amount + ' € + ' + pricing.management_fee + ' € de gestió',
            'USOC: ' + quote.entity_amount + ' €',
            ...['student', 'entity'].map(role => {
                const payer = payers[role];
                return (role === 'student' ? 'Alumne' : 'USOC') + ': compensació ' + payer.compensate_amount
                    + ' € · pendent ' + payer.amount_due + ' € · excés per resoldre ' + payer.excess_amount + ' €';
            })
        ].join('\n');
    }
    function saveDraft() {
        try { sessionStorage.setItem(storageKey, JSON.stringify(draft)); } catch (_) { /* The visible reference still permits status lookup. */ }
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        draft = null;
        summary.textContent = '';
        setBusy(true);
        const context = contextKey();
        const payload = { action: 'course_change_preview', ...identity(), target: target() };
        try {
            const data = await request(payload);
            if (context !== contextKey()) throw new Error('La matrícula o el curs han canviat. Torna a calcular.');
            render(data.pricing, data.preview);
            if (data.preview.requires_review === true) {
                message.textContent = 'El cas requereix revisió; no es pot preparar.';
                return;
            }
            if (!window.crypto || typeof window.crypto.randomUUID !== 'function') {
                throw new Error('No es pot generar una referència segura de preparació.');
            }
            draft = { context, payload, request_id: 'uc013-change-' + window.crypto.randomUUID(),
                fingerprint: data.pricing_fingerprint, prepared: false };
            reference.value = draft.request_id;
            saveDraft();
            message.textContent = 'Revisa els imports abans de guardar la preparació.';
        } catch (error) { message.textContent = error.message; }
        finally { setBusy(false); }
    });
    prepareButton.addEventListener('click', async () => {
        if (busy || !draft || draft.context !== contextKey() || draft.prepared) return;
        setBusy(true);
        // Preserve the exact request and fingerprint after an uncertain response.
        saveDraft();
        try {
            const data = await request({ ...draft.payload, action: 'prepare_course_change',
                request_id: draft.request_id, expected_pricing_fingerprint: draft.fingerprint });
            draft.prepared = true;
            saveDraft();
            render(data.pricing, data.preparation.preview);
            message.textContent = 'Preparació guardada. La matrícula i els documents fiscals encara no s’han modificat.';
        } catch (error) { message.textContent = error.message + ' Consulta l’estat amb aquesta referència abans de crear una preparació nova.'; }
        finally { setBusy(false); }
    });
    byId('usoc-change-status').addEventListener('click', async () => {
        if (busy || !reference.value.trim()) return;
        setBusy(true);
        try {
            const data = await request({ action: 'course_change_execution_status', request_id: reference.value.trim() });
            const execution = data.execution;
            const sameSource = String(execution.id_insc) === identity().id_insc && String(execution.idpag) === identity().idpag;
            academicSource = sameSource ? JSON.stringify(identity()) : null;
            academicRequest = sameSource && execution.state === 'REQUESTED' && ['REQUESTED','DESTINATION_RESERVED','LEGACY_COMPLETED'].includes(execution.phase) ? execution.request_id : null;
            render(execution.pricing, execution.preview);
            if (draft && draft.request_id === execution.request_id) { draft.prepared = true; saveDraft(); }
            message.textContent = 'Estat: ' + execution.state + ' · fase: ' + execution.phase
                + (execution.review_reason ? ' · ' + execution.review_reason : '')
                + (!sameSource ? ' · Aquesta referència correspon a una altra matrícula o IDPAG; selecciona l’origen correcte abans de confirmar.' : '');
        } catch (error) { message.textContent = error.message; }
        finally { setBusy(false); }
    });
    if (academicButton) {
        reference.addEventListener('input', () => { academicRequest = null; if (!busy) setBusy(false); });
        academicButton.addEventListener('click', async () => {
            if (busy || !canConfirmAcademic()) return;
            const reason = byId('usoc-change-reason').value.trim();
            if (!reason) { message.textContent = 'Indica el motiu del canvi acadèmic.'; return; }
            setBusy(true);
            try {
                const data = await request({ action: 'complete_course_change_academic', request_id: academicRequest, reason });
                if (data.academic_completed !== true) throw new Error('El canvi acadèmic encara no està confirmat.');
                academicRequest = null;
                message.textContent = 'Canvi acadèmic i baixa Moodle confirmats. El pas fiscal continua separat; no s’han fet nous càrrecs bancaris.';
            } catch (error) {
                message.textContent = error.message + ' Consulta l’estat i reprèn amb aquesta mateixa referència.';
                academicRequest = null;
            } finally { setBusy(false); }
        });
    }
    ['usoc-id-insc', 'usoc-idpag', 'usoc-change-year', 'usoc-change-month', 'usoc-change-course', 'usoc-change-fee'].forEach(id => {
        byId(id).addEventListener('input', () => { if (!busy) setBusy(false); });
    });
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (saved && typeof saved.request_id === 'string') {
            reference.value = saved.request_id;
            message.textContent = 'Hi ha una referència anterior. Consulta’n l’estat abans de crear una preparació nova.';
        }
    } catch (_) { /* No stored preparation. */ }
})();
