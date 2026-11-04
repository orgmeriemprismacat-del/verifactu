'use strict';
(() => {
  const root = document.getElementById('credit-creation');
  if (!root) return;
  const byId = id => document.getElementById(id);
  const form = byId('credit-proposal');
  const status = byId('credit-status');
  const preview = byId('credit-preview');
  const summary = byId('credit-summary');
  const confirm = byId('credit-confirm');
  const recovery = byId('credit-case');
  let proposal = null;
  let busy = false;
  let uncertain = false;
  let revision = 0;
  const hex = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
  const money = value => typeof value === 'string' && /^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/.test(value);
  const text = value => typeof value === 'string' && value.length > 0;
  const uuid = value => typeof value === 'string' && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/.test(value);

  function setBusy(value) {
    busy = value;
    root.querySelectorAll('button').forEach(button => { button.disabled = value; });
    confirm.disabled = value || uncertain || !proposal || proposal.state !== 'PREVIEWED';
  }
  async function call(payload) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 20000);
    try {
      const response = await fetch('/intranet-dev/ajax/alumnes/sifCrearSaldo.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': root.dataset.csrf, 'X-Requested-With': 'XMLHttpRequest'},
        body: JSON.stringify(payload)
      });
      const result = await response.json();
      if (!response.ok || !result || result.ok !== true) throw new Error(typeof result?.error === 'string' ? result.error : 'No s’ha pogut completar la petició.');
      return result;
    } finally { clearTimeout(timeout); }
  }
  function line(label, value, target = summary) {
    const p = document.createElement('p');
    p.textContent = label + ': ' + value;
    target.appendChild(p);
  }
  function render(result) {
    const data = result.proposal;
    if (!hex(result.case_id) || !hex(result.preview_hash) || !['PREVIEWED', 'COMPLETED'].includes(result.state)
      || !data || !text(data.holder_name) || !text(data.holder_nif_cif) || !money(data.amount) || data.currency !== 'EUR'
      || !text(data.num_visible) || !money(data.available) || !text(data.reason)
      || (result.state === 'COMPLETED' && (!uuid(result.uuid_credit) || !money(result.import_disponible) || !text(result.estat)))) {
      throw new Error('La resposta no és completa. Conserva la referència i consulta l’estat abans de repetir l’alta.');
    }
    proposal = {case_id: result.case_id, preview_hash: result.preview_hash, state: result.state};
    uncertain = false;
    recovery.value = result.case_id;
    try { sessionStorage.setItem('uc029-case', result.case_id); } catch (_) { /* Manual recovery remains available. */ }
    summary.replaceChildren();
    line('Factura origen', data.num_visible);
    line('Titular justificat', data.holder_name + ' · ' + data.holder_nif_cif);
    line('Import del saldo', data.amount + ' EUR');
    line('Motiu', data.reason);
    line('Referència per recuperar l’operació', result.case_id);
    if (result.state === 'COMPLETED') {
      line('Saldo', result.uuid_credit);
      line('Disponible ara', result.import_disponible + ' EUR');
      line('Estat', result.estat);
      status.textContent = result.idempotency_reused ? 'Alta recuperada. Es conserva el mateix saldo.' : 'Saldo creat i registrat.';
      confirm.hidden = true;
    } else {
      line('Dret disponible en la previsualització', data.available + ' EUR');
      status.textContent = 'Revisa titular, import i origen abans de confirmar. Encara no s’ha creat cap saldo.';
      confirm.hidden = false;
    }
    preview.hidden = false;
    setBusy(busy);
  }
  form.addEventListener('input', () => {
    ++revision;
    proposal = null;
    preview.hidden = true;
    confirm.disabled = true;
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !form.reportValidity()) return;
    const input = Object.fromEntries(new FormData(form).entries());
    input.action = 'preview_credit';
    input.ownership_confirmed = form.elements.ownership_confirmed.checked;
    input.consent_confirmed = form.elements.consent_confirmed.checked;
    const version = revision;
    setBusy(true);
    try {
      const result = await call(input);
      if (version !== revision) { status.textContent = 'Les dades han canviat. Torna a previsualitzar.'; return; }
      render(result);
    } catch (error) { status.textContent = error.message; }
    finally { setBusy(false); }
  });
  confirm.addEventListener('click', async () => {
    if (busy || uncertain || !proposal || proposal.state !== 'PREVIEWED') return;
    const current = {...proposal};
    setBusy(true);
    try {
      const result = await call({action: 'confirm_credit', case_id: current.case_id, preview_hash: current.preview_hash});
      render(result);
    } catch (error) {
      uncertain = true;
      status.textContent = error.message + '\nConsulta el resultat amb la referència ' + current.case_id + ' abans de tornar a confirmar.';
    } finally { setBusy(false); }
  });
  byId('credit-recovery').addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !hex(recovery.value)) return;
    setBusy(true);
    try { render(await call({action: 'credit_status', case_id: recovery.value})); }
    catch (error) { status.textContent = error.message; }
    finally { setBusy(false); }
  });
  byId('credit-review-list').addEventListener('click', async () => {
    if (busy) return;
    setBusy(true);
    try {
      const result = await call({action: 'review_credits'});
      if (!Array.isArray(result.credits) || result.credits.length > 100) throw new Error('La llista de saldos no és vàlida.');
      const items = result.credits;
      if (items.some(item => !uuid(item.UUID_CREDIT) || !text(item.HOLDER_NOM_RAO) || !money(item.IMPORT_DISPONIBLE))) throw new Error('La llista conté dades incompletes.');
      const list = byId('credit-reviews');
      list.replaceChildren();
      if (!items.length) line('Revisió', 'No hi ha saldos pendents de revisió.', list);
      items.forEach(item => {
        const section = document.createElement('section'); section.className = 'credit-review';
        line('Titular', item.HOLDER_NOM_RAO, section);
        line('Disponible', item.IMPORT_DISPONIBLE + ' EUR', section);
        const next = document.createElement('input'); next.type = 'date'; next.required = true;
        const label = document.createElement('label'); label.textContent = 'Data de la pròxima revisió'; label.appendChild(next); section.appendChild(label);
        const evidence = document.createElement('input'); evidence.maxLength = 120; evidence.required = true;
        const reference = document.createElement('label'); reference.textContent = 'Referència de la revisió feta'; reference.appendChild(evidence); section.appendChild(reference);
        const button = document.createElement('button'); button.type = 'button'; button.textContent = 'Registrar revisió'; section.appendChild(button);
        button.addEventListener('click', async () => {
          if (busy || !next.reportValidity() || !evidence.reportValidity()) return;
          setBusy(true);
          try {
            const reviewed = await call({action: 'review_credit', uuid_credit: item.UUID_CREDIT, review_after: next.value, review_evidence_ref: evidence.value});
            if (reviewed.uuid_credit !== item.UUID_CREDIT || reviewed.review_after !== next.value || !money(reviewed.import_disponible)) throw new Error('Revisió sense resposta completa. Consulta els saldos abans de repetir-la.');
            section.remove(); status.textContent = 'Revisió registrada. El saldo conserva el seu import i estat.';
          } catch (error) { status.textContent = error.message; }
          finally { setBusy(false); }
        });
        list.appendChild(section);
      });
    } catch (error) { status.textContent = error.message; }
    finally { setBusy(false); }
  });
  try { const saved = sessionStorage.getItem('uc029-case'); if (hex(saved)) recovery.value = saved; } catch (_) { /* Optional. */ }
  setBusy(false);
})();
