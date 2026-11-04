'use strict';
(() => {
  const el = id => document.getElementById(id);
  const fields = ['f-intake', 'f-grant', 'f-invoice', 'f-decision', 'f-correction'];
  let reviewed = false;
  let busy = false;
  let settlementReviewed = false;
  const settlementEnabled = el('f-settlement').dataset.enabled === '1';
  const clear = () => {
    reviewed = false;
    el('f-ack').checked = false;
    el('f-confirm').disabled = true;
    el('f-review').hidden = true;
    settlementReviewed = false;
    el('f-open-ack').checked = false;
    el('f-open-choice').disabled = true;
    el('f-settlement-review').hidden = true;
  };
  for (const id of fields) el(id).addEventListener('input', clear);
  el('f-ack').addEventListener('change', () => {
    el('f-confirm').disabled = busy || !reviewed || !el('f-ack').checked;
  });
  el('f-open-ack').addEventListener('change', () => {
    el('f-open-choice').disabled = busy || !settlementEnabled || !settlementReviewed || !el('f-open-ack').checked;
  });
  el('f-settlement-preview').disabled = !settlementEnabled;
  const money = cents => {
    if (!Number.isSafeInteger(cents)) throw new Error('Import fiscal invàlid.');
    const n = BigInt(cents);
    const a = n < 0n ? -n : n;
    return `${n < 0n ? '-' : ''}${a / 100n},${String(a % 100n).padStart(2, '0')} €`;
  };
  async function run(action) {
    if (busy || (action === 'confirm' && (!reviewed || !el('f-ack').checked))
      || (['settlement-preview','open-choice'].includes(action) && !settlementEnabled)
      || (action === 'open-choice' && (!settlementReviewed || !el('f-open-ack').checked))) return;
    busy = true;
    for (const id of ['f-preview','f-status','f-confirm','f-settlement-preview','f-open-choice']) el(id).disabled = true;
    const body = new URLSearchParams({
      csrf: document.querySelector('meta[name="uc090-fiscal-csrf"]').content,
      action, intake_request_id: el('f-intake').value.trim(), approval_id: el('f-grant').value.trim(),
      invoice_uuid: el('f-invoice').value.trim(), classification_event_uuid: el('f-decision').value.trim(),
      correction_json: el('f-correction').value, confirm_fiscal: action === 'confirm' ? '1' : '0',
      open_choice: action === 'open-choice' ? '1' : '0'
    });
    // Capture inputs; changes during an in-flight preview cannot authorize a different form.
    const submitted = fields.map(id => el(id).value).join('\u0000');
    el('f-message').textContent = 'Consultant el SIF…';
    try {
      const response = await fetch('/intranet-dev/ajax/uc090-correccio-fiscal.php', {
        method: 'POST', body, credentials: 'same-origin', cache: 'no-store', redirect: 'error'
      });
      const json = await response.json();
      if (!response.ok || json.ok !== true || !json.result) throw new Error('Revisió fiscal o consulta de resultat necessària.');
      if (submitted !== fields.map(id => el(id).value).join('\u0000')) {
        throw new Error('Les dades han canviat durant la consulta. Torneu a previsualitzar.');
      }
      const r = json.result;
      if (action === 'settlement-preview') {
        clear();
        el('f-message').textContent = `Cobrat: ${money(r.paid_cents)}. Preu corregit: ${money(r.after_net_cents)}. Deute pendent: ${money(r.remaining_debt_cents)}.`;
        if (r.status === 'SURPLUS_VERIFIED_CHOICE_PREVIEW' && r.available_surplus_cents > 0) {
          if (r.choice_status === 'CHOICE_RECORDED_PENDING_SETTLEMENT') {
            el('f-message').textContent += ' Ja consta una elecció registrada pendent de liquidació.';
          } else {
            el('f-settlement-summary').textContent = `Import a favor verificat: ${money(r.available_surplus_cents)}. ${r.choice_case_exists ? 'Ja existeix una petició pendent; el reintent no la duplicarà.' : 'Encara no hi ha cap petició d’elecció registrada.'}`;
            settlementReviewed = true; el('f-settlement-review').hidden = false;
          }
        } else if (r.status === 'FISCAL_CORRECTION_RECORDED_NO_SURPLUS') {
          el('f-message').textContent += ' No hi ha superàvit: no es crea cap elecció, saldo ni devolució.';
        } else throw new Error('Resposta de conciliació no reconeguda.');
      } else if (action === 'open-choice') {
        clear();
        if (!['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'].includes(r.status)) {
          throw new Error('Obertura no confirmada. Torneu a conciliar.');
        }
        el('f-message').textContent = r.status === 'AWAITING_CHOICE'
          ? `Petició d'elecció pendent registrada per ${money(r.available_surplus_cents)}. Intenció de notificació: ${r.notification_status}. Aquesta acció no ha enviat cap correu ni mogut diners.`
          : 'Ja consta una elecció registrada pendent de liquidació. No s’ha repetit cap notificació ni moviment de diners.';
      } else if (action === 'preview' && r.status === 'FISCAL_PREVIEW_PENDING_REVIEW') {
        el('f-summary').textContent = `${r.invoice_type} · ${r.mode} · reducció fiscal ${money(r.approved_reduction_cents)}. No és una devolució.`;
        reviewed = true; el('f-ack').checked = false; el('f-review').hidden = false;
        el('f-message').textContent = 'Previsualització vinculada a la concessió i a la decisió fiscal.';
      } else {
        clear();
        el('f-message').textContent = r.status === 'FISCAL_CORRECTION_RECORDED'
          ? `Rectificativa registrada: ${r.rectification_uuid}. Efecte fiscal ${money(r.fiscal_effect_cents)}. AEAT: ${r.aeat_status || 'pendent de consulta'}. No s'han mogut diners.`
          : 'No consta un resultat fiscal confirmat per a aquesta concessió. No pressuposeu que un timeout equival a un rollback.';
      }
    } catch (error) {
      clear();
      el('f-message').textContent = `${error.message || 'Resposta incerta.'} Consulteu el resultat abans de confirmar de nou.`;
    } finally {
      busy = false; el('f-preview').disabled = false; el('f-status').disabled = false;
      el('f-confirm').disabled = !reviewed || !el('f-ack').checked;
      el('f-settlement-preview').disabled = !settlementEnabled;
      el('f-open-choice').disabled = !settlementEnabled || !settlementReviewed || !el('f-open-ack').checked;
    }
  }
  el('f-preview').addEventListener('click', () => run('preview'));
  el('f-status').addEventListener('click', () => run('status'));
  el('f-settlement-preview').addEventListener('click', () => run('settlement-preview'));
  el('f-open-choice').addEventListener('click', () => run('open-choice'));
  el('f-confirm').addEventListener('click', () => run('confirm'));
})();
