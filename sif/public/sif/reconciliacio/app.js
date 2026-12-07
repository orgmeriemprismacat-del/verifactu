'use strict';
(() => {
  const root = document.querySelector('#reconciliation-app');
  if (!root) return;
  const form = document.querySelector('#comparison');
  const message = document.querySelector('#message');
  const confirm = document.querySelector('#compare');
  const canManage = root.dataset.canManage === '1';
  let preview = null;
  let selected = null;
  const reason = () => form.elements.reason.value.trim();
  const id = () => crypto.randomUUID();
  async function request(payload) {
    const response = await fetch('./actions.php', {method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-CSRF-Token': root.dataset.csrf}, body: JSON.stringify(payload)});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'No s’ha pogut completar l’acció.');
    return result;
  }
  async function run(action) {
    root.querySelectorAll('button').forEach(button => {button.disabled = true;});
    try {await action();} catch (error) {message.textContent = error.message;}
    finally {
      root.querySelectorAll('button').forEach(button => {button.disabled = false;});
      confirm.disabled = !preview || !canManage;
      document.querySelector('#recovery').hidden = !sessionStorage.getItem('uc082-command');
    }
  }
  const label = (parent, text, action) => {
    const button = document.createElement('button'); button.type = 'button'; button.className = 'button';
    button.textContent = text; button.addEventListener('click', () => run(action)); parent.append(button);
  };
  async function load() {
    const result = await request({action: 'list'});
    const target = document.querySelector('#runs'); target.replaceChildren();
    if (!result.runs.length) target.textContent = 'Encara no hi ha comparacions.';
    for (const row of result.runs) {
      const line = document.createElement('p');
      label(line, `${row.STARTED_AT} · ${row.UUID_RUN}`, () => view(row.UUID_RUN)); target.append(line);
    }
  }
  async function view(uuid) {
    selected = uuid;
    const result = await request({action: 'view', uuid_run: uuid});
    const target = document.querySelector('#items'); target.replaceChildren();
    if (!result.items.length) target.textContent = 'Cap divergència en aquesta comparació.';
    for (const item of result.items) {
      const line = document.createElement('article'); line.className = 'action-card';
      const text = document.createElement('p'); text.textContent = `${item.SOURCE_REFERENCE} · ${item.DIFFERENCE_CODE} · ${item.RESOLUTION_STATUS}`; line.append(text);
      if (canManage && item.RESOLUTION_STATUS !== 'RESOLVED') {
        label(line, 'Verificar correcció', () => resolve(item, 'VERIFY'));
        if (item.DIFFERENCE_CODE === 'SYNC_PENDING') label(line, 'Reparar resum i verificar', () => resolve(item, 'SYNC_SUMMARY'));
        for (const command of (result.commands || []).filter(row => row.UUID_ITEM === item.UUID_ITEM && row.STATUS === 'PENDING')) {
          label(line, `Reprendre el comandament de ${command.ACTOR_ID}`, async () => {
            const retry = {action: 'resolve', uuid_item: item.UUID_ITEM, resolution: command.ACTION, command_key: command.COMMAND_KEY,
              expected_hash: command.EXPECTED_HASH, reason: command.REASON_CODE};
            sessionStorage.setItem('uc082-command', JSON.stringify(retry));
            const outcome = await request(retry);
            sessionStorage.removeItem('uc082-command'); message.textContent = outcome.status; await view(uuid);
          });
        }
      }
      target.append(line);
    }
  }
  async function resolve(item, resolution) {
    const enrollment = Number(item.SOURCE_REFERENCE.split(':')[1]);
    const check = await request({action: 'preview', enrollment_ids: [enrollment], key: id(), reason: reason()});
    // Persist the exact command so an uncertain HTTP response can be retried safely.
    const command = {action: 'resolve', uuid_item: item.UUID_ITEM, resolution, command_key: id(), expected_hash: check.input_hash, reason: reason()};
    sessionStorage.setItem('uc082-command', JSON.stringify(command));
    const result = await request(command);
    sessionStorage.removeItem('uc082-command');
    message.textContent = result.status === 'RESOLVED' ? 'Divergència verificada i resolta.' : 'Divergència pendent.';
    await view(selected);
  }
  form.addEventListener('input', () => {preview = null; confirm.disabled = true;});
  form.addEventListener('submit', event => {
    event.preventDefault();
    run(async () => {
      const ids = form.elements.ids.value.split(',').map(value => Number(value.trim()));
      if (ids.some(value => !Number.isSafeInteger(value) || value < 1) || ids.length > 500) throw new Error('Introdueix entre 1 i 500 IDs vàlids.');
      const result = await request({action: 'preview', enrollment_ids: ids, key: id(), reason: reason()});
      preview = {ids, hash: result.input_hash, key: id(), reason: reason()};
      const count = result.snapshot.enrollments.reduce((total, row) => total + row.differences.length, 0);
      document.querySelector('#preview').textContent = `${ids.length} inscripcions, ${count} causes de divergència. Confirma per desar la comparació.`;
    });
  });
  confirm.addEventListener('click', () => run(async () => {
    if (!preview) return;
    const result = await request({action: 'compare', enrollment_ids: preview.ids, key: preview.key, expected_hash: preview.hash, reason: preview.reason});
    preview = null; message.textContent = 'Comparació desada.'; await load(); await view(result.uuid_run);
  }));
  document.querySelector('#refresh').addEventListener('click', () => run(load));
  document.querySelector('#retry-command').addEventListener('click', () => run(async () => {
    const pending = sessionStorage.getItem('uc082-command');
    if (!pending) return;
    const result = await request(JSON.parse(pending));
    sessionStorage.removeItem('uc082-command'); message.textContent = result.status;
    if (selected) await view(selected);
  }));
  run(load);
})();
