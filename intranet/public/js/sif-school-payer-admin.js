'use strict';
(() => {
  const root = document.getElementById('school-payer-admin');
  if (!root) return;
  const form = document.getElementById('school-payer-form');
  const confirm = document.getElementById('school-confirm');
  const commit = document.getElementById('school-commit');
  const status = document.getElementById('school-status');
  const summary = document.getElementById('school-debt-summary');
  let preview = null;
  let generation = 0;
  let busy = false;
  const invalidate = () => {
    ++generation; preview = null; confirm.checked = false;
    confirm.disabled = true; commit.disabled = true; summary.replaceChildren();
  };
  form.addEventListener('input', event => {
    if (event.target !== confirm) invalidate();
  });
  confirm.addEventListener('change', () => { commit.disabled = busy || !preview || !confirm.checked; });
  const scope = () => ({ uuid_operation: form.elements.uuid_operation.value.trim(),
    idpag: Number(form.elements.idpag.value) });
  const request = async payload => {
    const response = await fetch('/intranet-dev/ajax/facturacio/sifPagadorEscola.php', {
      method: 'POST', credentials: 'same-origin', redirect: 'error',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': root.dataset.csrf }, body: JSON.stringify(payload)
    });
    const data = await response.json();
    if (!response.ok || data.ok !== true) throw new Error(data.error || 'Operació no confirmada');
    return data.result;
  };
  const decision = () => ({ school_party_ref: form.elements.school_party_ref.value.trim(),
    authorization_ref: form.elements.authorization_ref.value.trim(),
    decision_version: Number(form.elements.decision_version.value),
    statement: form.elements.statement.value.trim(), tax_recipient_resolution: 'PRESERVE_ORIGINAL' });
  const show = result => {
    summary.replaceChildren();
    const title = document.createElement('p');
    title.textContent = `Pendent assumible: ${result.total_outstanding} EUR. Cobraments històrics: ${result.historic_confirmed_charges} EUR.`;
    summary.append(title);
    const table = document.createElement('table');
    for (const part of result.participants || []) {
      const row = document.createElement('tr');
      for (const value of [part.id_insc, `${part.outstanding} EUR pendents`, `${part.historic_confirmed_charges} EUR cobrats`]) {
        const cell = document.createElement('td'); cell.textContent = String(value); row.append(cell);
      }
      table.append(row);
    }
    summary.append(table);
  };
  document.getElementById('school-preview').addEventListener('click', async () => {
    if (busy || !form.reportValidity()) return;
    invalidate(); const version = generation; busy = true;
    try {
      const payload = { action: 'preview', ...scope(), decision: decision() };
      const result = await request(payload);
      if (version !== generation) return;
      show(result);
      if (result.status === 'PENDING_ATOMIC_EXECUTION' && result.can_start_redsys === false) {
        preview = { payload, hash: result.snapshot_sha256 }; confirm.disabled = false;
        status.textContent = 'Saldo consultat. Revisa la decisió abans de confirmar.';
      } else status.textContent = 'Cal revisió fiscal abans de continuar.';
    } catch (error) { status.textContent = error.message; }
    finally { busy = false; }
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !preview || !confirm.checked) return;
    const saved = preview; invalidate(); busy = true;
    try {
      const result = await request({ ...saved.payload, action: 'commit', confirmed: true,
        expected_snapshot_sha256: saved.hash });
      status.textContent = `Assumpció registrada: ${result.assumed_outstanding} EUR. Enllaços antics invalidats. Pagament escolar pendent d’habilitació.`;
    } catch (error) { status.textContent = `${error.message}. Consulta l’historial abans de repetir la decisió.`; }
    finally { busy = false; }
  });
  document.getElementById('school-history').addEventListener('click', async () => {
    if (busy) return;
    invalidate(); const version = generation; busy = true;
    try {
      const result = await request({ action: 'history', ...scope() });
      if (version !== generation) return;
      status.textContent = result.history.length === 0 ? 'No consta cap assumpció registrada.'
        : result.history.map(row => `${row.COMMITTED_AT}: ${row.SCHOOL_PARTY_REF} assumeix ${row.ASSUMED_OUTSTANDING} EUR; decisió ${row.AUTHORIZATION_REF}, actor ${row.AUTHORIZED_ACTOR}. Import original, sense recalcular el saldo actual.`).join('\n');
    } catch (error) { status.textContent = error.message; }
    finally { busy = false; }
  });
})();
