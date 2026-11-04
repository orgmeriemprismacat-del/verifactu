'use strict';
(() => {
    const root = document.getElementById('uc075');
    if (!root) return;
    const form = document.getElementById('uc075-prepare');
    const review = document.getElementById('uc075-review');
    const message = document.getElementById('uc075-status');
    const summary = document.getElementById('uc075-summary');
    const approve = document.getElementById('uc075-approve');
    const execute = document.getElementById('uc075-execute');
    const reset = document.getElementById('uc075-reset');
    const confirmation = document.getElementById('uc075-confirmed');
    const importForm = document.getElementById('uc075-import');
    const handoffPanel = document.getElementById('uc075-handoff');
    const handoffValue = document.getElementById('uc075-handoff-value');
    let workspace = null;
    let busy = false;
    const labels = {PREPARED: 'Revisa les dades abans d’aprovar.', APPROVED: 'Classificació aprovada. Encara no s’ha creat el registre.', READY_FOR_EXECUTION: 'Revisa els fets aprovats recuperats de SIF abans de confirmar.', APPROVAL_UNKNOWN: 'Resultat d’aprovació incert. Recupera’l repetint la mateixa operació.', EXECUTION_UNKNOWN: 'Resultat de confirmació incert. Consulta SIF o recupera la mateixa confirmació.', REJECTED: 'Operació rebutjada. Revisa les dades i la classificació.', QUEUED: 'Registre creat i en cua. Això no acredita l’acceptació de l’AEAT.', DELIVERED: 'Enviament completat. Revisa separadament el resultat AEAT mostrat.', REQUIRES_REVIEW: 'El registre necessita revisió. Conserva la mateixa referència; no preparis cap reenviament nou.'};
    function render(current) {
        workspace = current;
        confirmation.checked = false;
        review.hidden = !current;
        form.hidden = Boolean(current) || root.dataset.canApprove !== '1';
        importForm.hidden = Boolean(current) || (root.dataset.canExecute !== '1' && root.dataset.canApprove !== '1');
        handoffPanel.hidden = !current || !['PREPARED', 'APPROVAL_UNKNOWN', 'APPROVED', 'READY_FOR_EXECUTION', 'EXECUTION_UNKNOWN', 'QUEUED', 'DELIVERED', 'REQUIRES_REVIEW'].includes(current.state);
        const approvalStage = current && ['PREPARED', 'APPROVAL_UNKNOWN'].includes(current.state);
        handoffValue.value = handoffPanel.hidden ? '' : JSON.stringify(approvalStage
            ? {stage: 'approval', uuid_factura: current.uuid_factura, input: current.input, approval_request_id: current.approval_request_id, approval_evidence: current.approval_evidence, approval_actor_id: current.actor_id}
            : {stage: 'execution', uuid_factura: current.uuid_factura, classification_event_uuid: current.classification_event_uuid}, null, 2);
        summary.replaceChildren();
        message.textContent = current ? (labels[current.state] || 'Estat desconegut; consulta abans de continuar.') : 'Prepara una anul·lació per revisar-la.';
        approve.hidden = !current || root.dataset.canApprove !== '1' || !['PREPARED', 'APPROVAL_UNKNOWN'].includes(current.state);
        execute.hidden = !current || root.dataset.canExecute !== '1' || current.approved_review_verified !== true || !['APPROVED', 'READY_FOR_EXECUTION', 'EXECUTION_UNKNOWN'].includes(current.state);
        approve.textContent = current?.state === 'APPROVAL_UNKNOWN' ? 'Recuperar la mateixa aprovació' : 'Aprovar la classificació';
        execute.textContent = current?.state === 'EXECUTION_UNKNOWN' ? 'Recuperar la mateixa confirmació' : 'Confirmar el registre d’anul·lació';
        reset.hidden = Boolean(current && ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN', 'APPROVED', 'READY_FOR_EXECUTION'].includes(current.state));
        if (!current) return;
        const fields = [['Factura', current.invoice_summary?.num_visible], ['UUID', current.uuid_factura], ['Total', current.invoice_summary?.total], ['Tipus de factura', current.invoice_summary?.tipus_factura], ['Data d’emissió', current.invoice_summary?.data_emissio], ['Estat de factura', current.invoice_summary?.estat_factura], ['Estat del registre AEAT', current.invoice_summary?.estat_aeat_registre], ['Motiu', current.input?.reason], ['Modalitat', current.input?.cancellation_mode], ['Detall', current.input?.detail], ['Base jurídica', current.approval_evidence?.legal_basis], ['Fets', current.approval_evidence?.business_facts], ['Aprovat per', current.approved_by], ['Referència estable', current.input?.reference], ['Aprovació', current.classification_event_uuid], ['Ordre fiscal', current.result?.fiscal_order], ['Estat de la cua', current.result?.delivery_status], ['Resposta AEAT', current.result?.aeat_status]];
        fields.forEach(([name, value]) => {
            if (value === null || value === undefined || value === '') return;
            const dt = document.createElement('dt'); const dd = document.createElement('dd');
            dt.textContent = name; dd.textContent = String(value); summary.append(dt, dd);
        });
    }
    async function request(body) {
        if (busy) return;
        busy = true;
        root.querySelectorAll('button').forEach(button => { button.disabled = true; });
        try {
            const response = await fetch('/intranet-dev/ajax/alumnes/uc075-registre-anullacio.php', {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': root.dataset.csrf},
                body: JSON.stringify(body)
            });
            const result = await response.json();
            if (Object.prototype.hasOwnProperty.call(result, 'workspace')) render(result.workspace);
            if (result.ok !== true) message.textContent = result.error || 'No s’ha pogut confirmar el resultat. Consulta la mateixa operació abans de continuar.';
        } catch (error) {
            // Never generate another approval or fiscal reference in the browser.
            message.textContent = 'No es pot confirmar el resultat. Consulta l’operació abans de tornar a intentar-la.';
        } finally {
            busy = false;
            root.querySelectorAll('button').forEach(button => { button.disabled = false; });
        }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        request(Object.assign({action: 'prepare'}, Object.fromEntries(new FormData(form))));
    });
    importForm.addEventListener('submit', event => {
        event.preventDefault();
        try { request({action: 'import', handoff: JSON.parse(new FormData(importForm).get('handoff'))}); }
        catch (error) { message.textContent = 'El paquet de continuació no és JSON vàlid.'; }
    });
    approve.addEventListener('click', () => workspace && request({action: 'approve', operation_id: workspace.operation_id, confirmed: confirmation.checked}));
    execute.addEventListener('click', () => workspace && request({action: 'execute', operation_id: workspace.operation_id, confirmed: confirmation.checked}));
    reset.addEventListener('click', () => request({action: 'reset'}));
    document.getElementById('uc075-refresh').addEventListener('click', () => request(workspace?.classification_event_uuid
        ? {action: 'refresh', operation_id: workspace.operation_id} : {action: 'status'}));
    if (root.dataset.canApprove !== '1') form.hidden = true;
    request({action: 'status'});
})();
