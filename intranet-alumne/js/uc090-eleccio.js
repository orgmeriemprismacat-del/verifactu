'use strict';

(() => {
  const el = id => document.getElementById(id);
  let busy = false;
  let reviewed = null;
  const chosen = () => el('c-refund').checked ? 'REFUND'
    : (el('c-credit').checked ? 'CREDIT_BALANCE' : null);
  const reset = () => {
    reviewed = null;
    el('c-choice').hidden = true;
    for (const id of ['c-refund', 'c-credit', 'c-confirmed']) el(id).checked = false;
    el('c-submit').disabled = true;
  };
  const update = () => {
    el('c-submit').disabled = busy || reviewed !== el('c-case').value.trim()
      || !chosen() || !el('c-confirmed').checked;
  };
  el('c-case').addEventListener('input', reset);
  for (const id of ['c-refund','c-credit','c-confirmed'])
    el(id).addEventListener('change', update);

  const euros = cents => {
    if (!Number.isSafeInteger(cents) || cents <= 0) throw new Error('L’import retornat no és vàlid.');
    const c = BigInt(cents);
    return String(c / 100n) + ',' + String(c % 100n).padStart(2,'0') + ' €';
  };
  async function run(action) {
    if (busy) return;
    const caseId = el('c-case').value.trim();
    if (!/^[A-Za-z0-9._:-]{8,100}$/.test(caseId)) {
      reset(); el('c-status').textContent = 'Introduïu una referència vàlida.';
      return;
    }
    if (action === 'choose' && (reviewed !== caseId || !chosen() || !el('c-confirmed').checked)) return;
    const payload = {action, case_id:caseId};
    if (action === 'choose') Object.assign(payload, {choice:chosen(), confirmed:true});
    busy = true;
    el('c-view').disabled = true;
    el('c-submit').disabled = true;
    el('c-status').textContent = 'Consultant l’expedient…';
    try {
      const response = await fetch('ajax/uc090-eleccio.php', {
        method:'POST', credentials:'same-origin', cache:'no-store', redirect:'error',
        headers:{
          'Content-Type':'application/json',
          'X-Requested-With':'XMLHttpRequest',
          'X-Moodle-Sesskey':document.querySelector('meta[name="uc090-csrf"]').content,
        },
        body:JSON.stringify(payload),
      });
      const json = await response.json();
      if (!response.ok || json.ok !== true || !json.result)
        throw new Error('No s’ha pogut confirmar la resposta. Consulteu l’estat abans de repetir-la.');
      if (el('c-case').value.trim() !== caseId)
        throw new Error('La referència ha canviat. Torneu a consultar.');
      const result = json.result;
      if (result.case_id !== caseId || result.financial_effect_authorized !== false)
        throw new Error('Resposta no reconeguda.');
      const amount = euros(result.amount_cents);
      reset();
      if (result.status === 'AWAITING_CHOICE' && action === 'view' && result.choice === null) {
        el('c-amount').textContent = 'Import a favor verificat: ' + amount;
        el('c-terms').textContent = result.terms;
        reviewed = caseId;
        el('c-choice').hidden = false;
        el('c-status').textContent = 'La vostra elecció encara no està registrada.';
      } else if (result.status === 'CHOICE_RECORDED_PENDING_SETTLEMENT'
        && ['REFUND','CREDIT_BALANCE'].includes(result.choice)) {
        el('c-status').textContent = 'Elecció registrada: '
          + (result.choice === 'REFUND' ? 'devolució' : 'saldo a favor') + ' de ' + amount
          + '. Pendent de liquidació; aquesta confirmació no acredita un moviment de diners.';
      } else {
        throw new Error('L’estat de l’expedient necessita revisió.');
      }
    } catch (error) {
      reset();
      el('c-status').textContent = error.message || 'Resposta incerta. Consulteu l’estat.';
    } finally {
      busy = false;
      el('c-view').disabled = false;
      update();
    }
  }
  el('c-view').addEventListener('click', () => run('view'));
  el('c-submit').addEventListener('click', () => run('choose'));
  if (el('c-case').value.trim()) run('view');
})();
