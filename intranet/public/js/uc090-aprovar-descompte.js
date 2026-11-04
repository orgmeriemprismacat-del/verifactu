(() => {
  'use strict';
  const byId = id => document.getElementById(id);
  const csrf = document.querySelector('meta[name="uc090-approval-csrf"]')?.content;
  const intake = byId('uc090-intake-id');
  const approval = byId('uc090-approval-id');
  const request = byId('uc090-approval-request-id');
  const previewButton = byId('uc090-approval-preview');
  const readinessButton = byId('uc090-approval-readiness');
  const economicButton = byId('uc090-economic-review');
  const submit = byId('uc090-approval-submit');
  const confirmed = byId('uc090-approval-confirmed');
  const section = byId('uc090-approval-review');
  const status = byId('uc090-approval-status');
  const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i;
  let acceptedScope = null;
  let busy = false;
  const scope = () => [intake.value.trim().toLowerCase(), approval.value.trim().toLowerCase(), request.value.trim().toLowerCase()].join('|');
  const cents = n => {
    if (!Number.isSafeInteger(n) || n < 0) throw new Error('BAD_MONEY');
    const c = BigInt(n);
    return String(c / 100n) + ',' + String(c % 100n).padStart(2, '0') + ' €';
  };
  function invalidate() {
    acceptedScope = null;
    section.hidden = true;
    confirmed.checked = false;
    submit.disabled = true;
  }
  [intake, approval, request].forEach(x => x?.addEventListener('input', invalidate));
  confirmed?.addEventListener('change', () => {
    submit.disabled = busy || !confirmed.checked || acceptedScope !== scope();
  });
  async function call(action) {
    if (!csrf || busy) return;
    if (action === 'reviewed-preview' || action === 'readiness' || action === 'economic-review') {
      if (!approval.value.trim()) approval.value = crypto.randomUUID();
      if (!request.value.trim()) request.value = crypto.randomUUID();
      invalidate();
    }
    const ids = [intake.value.trim(), approval.value.trim(), request.value.trim()];
    const expectedScope = scope();
    if (!ids.every(id => uuid.test(id))) {
      status.textContent = 'Calen els tres UUIDv4 de la sol·licitud i la concessió.';
      return;
    }
    if (action === 'prepare-and-approve' && (acceptedScope !== scope() || !confirmed.checked)) return;
    busy = true;
    submit.disabled = true;
    previewButton.disabled = true;
    readinessButton.disabled = true;
    economicButton.disabled = true;
    status.textContent = 'Revalidant l’expedient al SIF…';
    try {
      const body = new URLSearchParams({
        csrf, action, intake_request_id: ids[0], approval_id: ids[1], approval_request_id: ids[2]
      });
      const response = await fetch('/intranet-dev/ajax/uc090-aprovar-descompte.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
        body: body.toString()
      });
      const data = await response.json();
      if (!response.ok || data?.ok !== true || !data?.result) throw new Error('UNKNOWN_RESPONSE');
      const value = data.result;
      if (action === 'economic-review') {
        if (scope() !== expectedScope || value.status !== 'PAYER_AND_FISCAL_REVIEW_REQUIRED'
            || value.customer_choice_authorized !== false) throw new Error('BAD_ECONOMIC_PREVIEW');
        invalidate();
        const shared = value.candidate_status === 'SHARED_LINE_PAYER_ALLOCATION_REVIEW';
        status.textContent = 'Reducció comercial: ' + cents(value.approved_reduction_cents)
          + ' · Deute candidat pendent: ' + cents(value.remaining_debt_cents)
          + ' · Superàvit candidat NO liquidable: ' + cents(value.candidate_surplus_cents)
          + (shared ? ' · Línia amb diversos pagadors; requereix assignació independent.' : '')
          + ' Cal verificar el titular bancari, la correcció fiscal i el consentiment del pagador. No es pot fer cap devolució ni saldo.';
      } else if (action === 'readiness') {
        if (scope() !== expectedScope) throw new Error('STALE_READINESS');
        const labels = {
          RULE_REVIEW_REQUIRED: 'Cal revisar o registrar la norma retroactiva aprovada.',
          FISCAL_SOURCE_REVIEW_REQUIRED: 'Cal revisar l’origen fiscal de la factura; aquest recorregut només accepta F1 simple.',
          PRICE_REVIEW_REQUIRED: 'Falta una decisió de preu autoritzada i vinculada a la factura original.',
          PRIVATE_EVIDENCE_REVIEW_REQUIRED: 'Falta la revisió privada verificable del justificant.',
          SOURCES_VERIFIED_NOT_GRANTED: 'Les fonts del SIF es poden verificar. Cal consultar la previsualització abans de confirmar.'
        };
        if (typeof labels[value.status] !== 'string') throw new Error('UNKNOWN_READINESS');
        invalidate();
        status.textContent = labels[value.status] + ' No s’ha concedit cap descompte.';
      } else if (action === 'reviewed-preview') {
        if (value.status !== 'COMMERCIAL_PREVIEW_REVIEW_ONLY' || scope() !== expectedScope) {
          throw new Error('INVALID_OR_STALE_PREVIEW');
        }
        byId('uc090-approval-amount').textContent =
          'Preu original: ' + cents(value.before_net_cents) +
          ' · Nou preu proposat: ' + cents(value.after_net_cents) +
          ' · Reducció: ' + cents(value.candidate_reduction_cents);
        byId('uc090-approval-rule').textContent =
          'Norma: ' + value.rule_ref + ' · Versió: ' + value.rule_version +
          ' · Revisió privada validada al SIF.';
        section.hidden = false;
        acceptedScope = expectedScope;
        status.textContent = 'Previsualització consultada. Encara no hi ha concessió registrada.';
      } else {
        if (value.status !== 'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW') throw new Error('INVALID_ACK');
        section.hidden = true;
        acceptedScope = null;
        status.textContent = 'Concessió comercial registrada al SIF, pendent de classificació i correcció fiscal. No s’ha efectuat cap devolució ni crèdit.';
      }
    } catch (_) {
      status.textContent = 'Resposta no confirmada. Conserva els tres identificadors: pots reconsultar la previsualització i reintentar amb els mateixos IDs, sense inventar una segona concessió.';
    } finally {
      busy = false;
      previewButton.disabled = false;
      readinessButton.disabled = false;
      economicButton.disabled = false;
      submit.disabled = !confirmed.checked || acceptedScope !== scope();
    }
  }
  readinessButton?.addEventListener('click', () => void call('readiness'));
  economicButton?.addEventListener('click', () => void call('economic-review'));
  previewButton?.addEventListener('click', () => void call('reviewed-preview'));
  submit?.addEventListener('click', () => void call('prepare-and-approve'));
})();
