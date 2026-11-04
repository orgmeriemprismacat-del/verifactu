/* Back-office-only V1 preview. No token redemption, amount or payment action. */
(function () {
  'use strict';
  const root = document.getElementById('legacy-payment-review');
  if (!root) return;
  const form = document.getElementById('legacy-review-form');
  const id = document.getElementById('legacy-id');
  const type = document.getElementById('legacy-id-type');
  const button = document.getElementById('legacy-submit');
  const status = document.getElementById('legacy-review-status');
  const result = document.getElementById('legacy-review-result');
  const evidence = document.getElementById('legacy-review-evidence');
  const reasons = document.getElementById('legacy-review-reasons');
  const fields = {
    enrollments: 'Inscripcions associades',
    pack_entries: 'Inscripcions de pack',
    legacy_invoice_refs: 'Referències històriques a factures',
    unexpected_legacy_statuses: 'Estats històrics per revisar',
    sif_intents: 'Intencions Redsys SIF',
    sif_notifications: 'Notificacions Redsys SIF',
    validated_signed_notifications: 'Notificacions signades validades',
    sif_invoice_relations: 'Relacions de factura SIF',
    sif_payment_transactions: 'Moviments SIF',
    sif_callback_jobs: 'Feines de callback SIF',
    sif_before_payment_claims: 'Cobertures de factura prèvia',
    sif_enrollment_fund_movements: 'Moviments de fons de les inscripcions',
    sif_enrollment_cancellation_cases: 'Casos de baixa associats a les inscripcions'
  };
  let busy = false;
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (busy) return;
    const value = id.value.trim();
    result.hidden = true;
    evidence.replaceChildren();
    reasons.textContent = '';
    if (!/^[1-9][0-9]{0,9}$/.test(value) ||
        Number(value) > 2147483647 ||
        !['ENROLLMENT_ID', 'LEGACY_IDPAG'].includes(type.value)) {
      status.textContent = 'Introdueix un identificador intern vàlid.';
      return;
    }
    busy = true;
    button.disabled = true;
    status.textContent = 'Consultant evidències internes…';
    try {
      const response = await fetch('/intranet-dev/ajax/alumnes/sifRecuperacioPagamentV1.php', {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        redirect: 'error',
        referrerPolicy: 'no-referrer',
        headers: {
          'Content-Type': 'application/json; charset=utf-8',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': root.dataset.csrf
        },
        body: JSON.stringify({identity_type: type.value, id: value})
      });
      const data = await response.json();
      if (!response.ok || !data || data.ok !== true ||
          data.status !== 'REVIEW_REQUIRED' ||
          data.payment_authorized !== false ||
          data.billing_confirmed !== false ||
          data.may_create_intent !== false ||
          !data.evidence || typeof data.evidence !== 'object') {
        throw new Error('No s’ha pogut confirmar una revisió segura.');
      }
      for (const [key, label] of Object.entries(fields)) {
        const value = data.evidence[key];
        if (!Number.isSafeInteger(value) || value < 0) {
          throw new Error('La resposta de conciliació no és completa.');
        }
        const term = document.createElement('dt');
        term.textContent = label;
        const detail = document.createElement('dd');
        detail.textContent = String(value);
        evidence.append(term, detail);
      }
      if (!Array.isArray(data.reason_codes) ||
          !data.reason_codes.every(x => typeof x === 'string' && /^[A-Z_]{2,80}$/.test(x))) {
        throw new Error('La resposta de conciliació no és completa.');
      }
      reasons.textContent = 'Motius per revisar: ' + data.reason_codes.join(', ');
      result.hidden = false;
      status.textContent = 'Evidències recuperades. Cal revisió manual; cobrament no disponible.';
    } catch (error) {
      result.hidden = true;
      evidence.replaceChildren();
      reasons.textContent = '';
      status.textContent = 'No es poden mostrar les evidències. No s’ha efectuat cap cobrament.';
    } finally {
      busy = false;
      button.disabled = false;
    }
  });
}());
