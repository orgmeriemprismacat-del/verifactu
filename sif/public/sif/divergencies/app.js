'use strict';
(() => {
  const root = document.querySelector('#divergence-app');
  if (!root) return;
  const node = id => document.querySelector(`#${id}`);
  const form = node('review-form');
  const canManage = root.dataset.canManage === '1';
  const canRefer = canManage && root.dataset.canRefer === '1';
  const storageKey = root.dataset.recoveryKey;
  const archiveKey = `${storageKey}-archive`;
  const uuidPattern = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
  const hashPattern = /^[a-f0-9]{64}$/;
  const tokenPattern = /^[A-Za-z0-9_.:-]+$/;
  let preview = null;
  let reviewRevision = 0;
  let selectedRun = null;
  let busy = false;
  let pending = null;
  let storageUnavailable = false;
  let archiveUnavailable = false;
  let archived = [];
  let archiveRaw = null;

  const list = value => Array.isArray(value) ? value : [];
  const scalar = value => typeof value === 'string' || typeof value === 'number' ? String(value) : '—';
  const field = (object, ...keys) => keys.map(key => object && object[key]).find(value => value !== undefined && value !== null);
  const joined = values => list(values).map(scalar).join(' · ') || '—';
  const uuid = () => form.elements.uuid_item.value.trim().toLowerCase();
  const reason = () => form.elements.reason.value.trim();
  const reasonValid = value => value.length > 0 && value.length <= 80 && tokenPattern.test(value);
  const make = (tag, text = '') => {
    const element = document.createElement(tag);
    element.textContent = text;
    return element;
  };
  function message(text, success = false) {
    const target = node('message');
    target.textContent = text;
    target.className = `alert${success ? ' success' : ''}${text ? '' : ' hidden'}`;
  }
  function cell(row, text) {row.append(make('td', scalar(text)));}
  function emptyRow(target, count, text) {
    const row = make('tr'); const empty = make('td', text);
    empty.colSpan = count; empty.className = 'empty-cell'; row.append(empty); target.replaceChildren(row);
  }
  function button(parent, text, action) {
    const result = make('button', text); result.type = 'button'; result.className = 'button small';
    result.addEventListener('click', () => run(action)); parent.append(result); return result;
  }
  function table(parent, caption, headings, rows) {
    if (!rows.length) return;
    const wrap = make('div'); wrap.className = 'table-wrap';
    const target = make('table'); target.append(make('caption', caption));
    const head = make('thead'); const header = make('tr');
    for (const text of headings) {const th = make('th', text); th.scope = 'col'; header.append(th);}
    head.append(header); target.append(head); const body = make('tbody');
    for (const values of rows) {const row = make('tr'); for (const value of values) cell(row, value); body.append(row);}
    target.append(body); wrap.append(target); parent.append(wrap);
  }
  // Only named accounting fields are rendered. Never dump source objects or free-text notes.
  function evidence(target, entry) {
    target.replaceChildren();
    const detail = entry.detail || {};
    const legacy = detail.legacy ? [detail.legacy] : list(entry.legacy);
    table(target, 'Inscripció', ['Referència de pagament', 'Factura relacionada', 'Import previst', 'Import registrat'],
      legacy.map(row => [field(row, 'idpag', 'IDPAG'), field(row, 'factura_relacionada', 'FACTURA_RELACIONADA'),
        field(row, 'due_amount', 'A_PAGAR'), field(row, 'paid_amount', 'PAGAMENT')]));
    const invoices = Array.isArray(detail.invoices) ? detail.invoices : list(entry.invoices);
    table(target, 'Factures', ['UUID', 'Número', 'Total', 'Cobrament confirmat', 'Estat de cobrament', 'Estat de factura', 'Referències'],
      invoices.map(row => [field(row, 'uuid_factura', 'UUID_FACTURA'), field(row, 'num_visible', 'NUM_VISIBLE'), row.total,
        row.confirmed_paid_amount, field(row, 'estat_cobrament', 'ESTAT_COBRAMENT'), row.estat_factura,
        Array.isArray(row.source_relations) ? joined(row.source_relations.map(relation => relation.idpag)) : row.IDPAG]));
    table(target, 'Relacions de factura', ['UUID de factura', 'Referència al WEB', 'Tipus', 'Estat'],
      invoices.flatMap(row => list(row.web_relations).map(relation =>
        [relation.uuid_factura, relation.factura_relacionada, relation.document_type, relation.sync_state])));
    table(target, 'Documents relacionats', ['UUID de factura', 'Document relacionat'],
      invoices.flatMap(row => list(row.related_invoice_uuids).map(related => [row.uuid_factura, related])));
    table(target, 'Pagaments', ['UUID', 'Import', 'Import atribuït', 'Estat', 'Factura', 'Referència'],
      list(entry.payments).map(row => [row.UUID_PAYMENT, row.IMPORT, row.IMPORT_ASSIGNAT, row.ESTAT, row.UUID_FACTURA, row.IDPAG]));
    table(target, 'Moviments de fons', ['UUID', 'Tipus', 'Origen', 'Destinació', 'Import', 'Moneda'],
      list(entry.funds).map(row => [row.UUID_MOVEMENT, row.MOVEMENT_TYPE, row.ID_INSC_ORIGEN, row.ID_INSC_DESTI, row.IMPORT, row.CURRENCY]));
    if (entry.available_amount !== undefined) target.append(make('p', `Fons disponibles: ${scalar(entry.available_amount)}`));
    const summary = entry.summary || {};
    table(target, 'Resum del WEB', ['UUID de factura', 'Número', 'Estat de cobrament', 'Versió'],
      list(summary.web_summary_states).map(row => [row.uuid_factura, row.num_visible, row.estat_cobrament, row.version_no]));
    table(target, 'Historial del resum', ['UUID de factura', 'Número', 'Estat de cobrament', 'Versió'],
      list(summary.web_summary_history_latest).map(row => [row.uuid_factura, row.num_visible, row.estat_cobrament, row.version_no]));
    table(target, 'Versió del resum a SIF', ['UUID de factura', 'Versió'],
      list(summary.sif_summary_revisions).map(row => [row.uuid_factura, row.version_no]));
    table(target, 'Seguiment del resum', ['UUID de factura', 'Estat'],
      list(summary.sif_summary_projections).map(row => [row.uuid_factura, row.status]));
    const codes = [...new Set([...list(entry.differences), ...list(detail.diagnostic_codes), ...list(summary.diagnostic_codes)])];
    target.append(make('h4', 'Diagnòstics'));
    if (!codes.length) target.append(make('p', 'Sense divergències detectades en aquesta captura.'));
    else {const ul = make('ul'); for (const code of codes) ul.append(make('li', scalar(code).replaceAll('_', ' '))); target.append(ul);}
  }
  function invalidate() {
    reviewRevision++; preview = null;
    node('investigation').hidden = true;
    node('confirm-referral').checked = false;
    updateControls();
  }
  function matchesPreview() {return preview && preview.uuid === uuid() && preview.reason === reason();}
  function commandValid(command) {
    if (!command || !uuidPattern.test(command.uuid_item || '') || !reasonValid(command.reason || '')
        || !hashPattern.test(command.expected_item_evidence_hash || '')
        || typeof command.command_key !== 'string' || !tokenPattern.test(command.command_key) || command.command_key.length > 120) return false;
    if (command.action === 'resolve') return ['VERIFY', 'SYNC_SUMMARY'].includes(command.resolution) && hashPattern.test(command.expected_hash || '');
    if (command.action === 'refer') return typeof command.destination === 'string' && tokenPattern.test(command.destination)
      && command.destination.length <= 20 && (command.external_reference === undefined
        || (typeof command.external_reference === 'string' && command.external_reference.length <= 120 && tokenPattern.test(command.external_reference)));
    return false;
  }
  function readPending() {
    try {
      if (!storageKey) throw new Error();
      const raw = sessionStorage.getItem(storageKey);
      pending = raw === null ? null : {raw, command: null};
      if (pending) {
        try {const parsed = JSON.parse(raw); if (commandValid(parsed)) pending.command = parsed;} catch (_) { /* Retain an unreadable receipt. */ }
      }
    } catch (_) {storageUnavailable = true;}
  }
  function readArchive() {
    try {
      archiveRaw = sessionStorage.getItem(archiveKey);
      if (archiveRaw === null) return;
      const records = JSON.parse(archiveRaw);
      if (!Array.isArray(records)) throw new Error();
      const keys = new Set();
      for (const record of records) {
        const command = typeof record?.raw === 'string' ? JSON.parse(record.raw) : null;
        if (!commandValid(command) || record.command_key !== command.command_key || keys.has(record.command_key)
            || ![409, 422].includes(record.http_status)) throw new Error();
        keys.add(record.command_key);
      }
      archived = records;
    } catch (_) {archiveUnavailable = true;}
  }
  function renderArchive() {
    node('archived-commands').hidden = archived.length === 0 && !archiveUnavailable;
    const target = node('archive-items'); target.replaceChildren();
    if (archiveUnavailable) {target.append(make('p', 'No es poden llegir els intents conservats. La informació es manté en aquesta pestanya.')); return;}
    for (const record of archived) {
      const command = JSON.parse(record.raw); const article = make('article'); article.className = 'action-card';
      article.append(make('p', `${command.action === 'refer' ? 'Derivació' : 'Verificació'} · ${command.uuid_item} · ${command.reason}`));
      if (command.destination) article.append(make('p', `Destinació: ${command.destination}`));
      const restore = button(article, 'Recuperar intent', () => restoreCommand(record));
      restore.disabled = busy || !!pending || storageUnavailable || !canManage || (command.action === 'refer' && !canRefer);
      target.append(article);
    }
  }
  function updateControls() {
    root.querySelectorAll('button').forEach(control => {control.disabled = busy;});
    const current = matchesPreview() ? preview.result : null;
    const open = current && current.item.resolution_status === 'PENDING';
    const writable = !busy && !pending && !storageUnavailable && open;
    node('resolution-actions').hidden = !canManage;
    node('referral-actions').hidden = !canRefer;
    node('verify').disabled = !(writable && canManage && current.live.available);
    node('sync-summary').hidden = !(canManage && current && current.guidance.can_sync === true);
    node('sync-summary').disabled = !(writable && canManage && current.live.available && current.guidance.can_sync === true);
    node('refer').disabled = !(writable && canRefer && node('confirm-referral').checked && node('destination').value);
    node('recovery').hidden = !pending;
    const allowedRetry = pending && pending.command && canManage && (pending.command.action !== 'refer' || canRefer);
    node('retry-command').disabled = busy || !allowedRetry || storageUnavailable;
    const canArchive = allowedRetry && [409, 422].includes(pending.rejectionStatus) && !archiveUnavailable;
    node('archive-command').hidden = !canArchive;
    node('archive-command').disabled = busy || !canArchive || storageUnavailable;
    node('archive-explanation').hidden = !canArchive;
    if (pending) node('recovery-description').textContent = pending.command
      ? `${pending.command.action === 'refer' ? 'Derivació' : 'Verificació'} de la divergència ${pending.command.uuid_item}.`
      : 'La informació conservada no es pot reprendre. Revisa el resultat a la gestió d’incidències.';
    renderArchive();
  }
  async function request(payload, raw = null) {
    const response = await fetch('./actions.php', {method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-CSRF-Token': root.dataset.csrf}, body: raw === null ? JSON.stringify(payload) : raw});
    const result = await response.json();
    if (!response.ok || !result || result.ok !== true) {
      const error = new Error(typeof result?.error === 'string' ? result.error : 'No s’ha pogut completar l’acció.');
      if (!response.ok && [409, 422].includes(response.status)) error.definitiveStatus = response.status;
      throw error;
    }
    return result;
  }
  async function run(action) {
    if (busy) return;
    busy = true; updateControls();
    try {await action();}
    catch (error) {message(error.message || 'No s’ha pogut completar l’acció.');}
    finally {busy = false; updateControls();}
  }
  async function load() {
    const result = await request({action: 'list'});
    if (!Array.isArray(result.runs)) throw new Error('La llista de comparacions no està disponible.');
    const target = node('runs'); target.replaceChildren();
    if (!result.runs.length) emptyRow(target, 4, 'Encara no hi ha comparacions.');
    for (const row of result.runs) {
      const tr = make('tr'); cell(tr, row.STARTED_AT); cell(tr, row.UUID_RUN); cell(tr, row.STATUS);
      const actions = make('td'); button(actions, 'Obrir', () => view(row.UUID_RUN)); tr.append(actions); target.append(tr);
    }
  }
  async function view(runUuid) {
    if (!uuidPattern.test(runUuid)) throw new Error('La comparació indicada no és vàlida.');
    const result = await request({action: 'view', uuid_run: runUuid});
    if (!Array.isArray(result.items)) throw new Error('No es poden consultar les divergències d’aquesta comparació.');
    selectedRun = runUuid; node('selected-run').textContent = `Comparació ${runUuid}`;
    const target = node('items'); target.replaceChildren();
    if (!result.items.length) emptyRow(target, 4, 'Cap divergència en aquesta comparació.');
    for (const item of result.items) {
      const tr = make('tr'); cell(tr, item.SOURCE_REFERENCE); cell(tr, item.DIFFERENCE_CODE); cell(tr, item.RESOLUTION_STATUS);
      const actions = make('td'); button(actions, 'Investigar', async () => {
        form.elements.uuid_item.value = item.UUID_ITEM; invalidate(); await investigate();
      }); tr.append(actions); target.append(tr);
    }
  }
  function validInvestigation(result, targetUuid) {
    return result.item && result.item.uuid_item === targetUuid && hashPattern.test(result.item.item_evidence_hash || '')
      && result.frozen && result.frozen.entry && result.frozen.entry.id === result.item.source_id
      && result.live && typeof result.live.available === 'boolean' && result.guidance && Array.isArray(result.guidance.destinations)
      && (!result.live.available || (hashPattern.test(result.live.input_hash || '') && result.live.snapshot
        && Array.isArray(result.live.snapshot.enrollments) && result.live.snapshot.enrollments.length === 1
        && result.live.snapshot.enrollments[0].id === result.item.source_id));
  }
  function renderReview(result) {
    const item = result.item;
    node('review-summary').textContent = `${item.source_reference || `Inscripció ${item.source_id}`} · ${item.uuid_item} · ${item.resolution_status}`;
    node('guidance-title').textContent = scalar(result.guidance.title);
    node('guidance-description').textContent = scalar(result.guidance.description);
    node('capture-window').textContent = `Captura: ${joined(result.frozen.capture_window_utc)} (UTC)`;
    evidence(node('frozen-evidence'), result.frozen.entry);
    if (result.live.available) evidence(node('current-evidence'), result.live.snapshot.enrollments[0]);
    else node('current-evidence').replaceChildren(make('p', 'La situació actual no està disponible. Pots revisar la prova conservada i derivar-ne la investigació.'));
    const choices = node('destination'); choices.replaceChildren();
    for (const destination of result.guidance.destinations) {
      const option = make('option', `${scalar(destination.id)} · ${scalar(destination.label)}`); option.value = destination.id; choices.append(option);
    }
    choices.value = result.guidance.destinations[0]?.id || '';
    node('external-reference').value = ''; node('confirm-referral').checked = false;
    const history = node('history'); history.replaceChildren();
    const events = list(result.history?.events);
    if (!events.length) emptyRow(history, 4, 'Encara no hi ha resolucions o derivacions registrades.');
    for (const event of events) {
      const tr = make('tr'); cell(tr, event.occurred_at);
      cell(tr, event.action === 'REFER_LEGACY_RECONCILIATION' ? 'Derivació' : 'Verificació de la correcció');
      cell(tr, event.result);
      cell(tr, [event.destination, event.uuid_incident,
        event.external_reference ? `${scalar(event.external_reference)} (declarada per l’operador)` : null].filter(Boolean).join(' · ') || '—');
      history.append(tr);
    }
    node('history-more').hidden = result.history?.more !== true;
    node('investigation').hidden = false;
  }
  async function investigate() {
    invalidate(); const targetUuid = uuid(); const targetReason = reason(); const revision = reviewRevision;
    if (!uuidPattern.test(targetUuid) || !reasonValid(targetReason)) throw new Error('Revisa l’UUID i el motiu abans d’investigar.');
    const result = await request({action: 'investigate', uuid_item: targetUuid, reason: targetReason});
    if (revision !== reviewRevision || uuid() !== targetUuid || reason() !== targetReason) return;
    if (!validInvestigation(result, targetUuid)) throw new Error('La revisió rebuda no concorda amb la divergència seleccionada. Torna-la a obrir.');
    renderReview(result); preview = {uuid: targetUuid, reason: targetReason, result}; message('');
  }
  function prepareCommand(action) {
    if (!matchesPreview() || preview.result.item.resolution_status !== 'PENDING') throw new Error('Investiga de nou la divergència abans de confirmar.');
    if (!canManage || (action === 'refer' && !canRefer)) throw new Error('No tens permís per executar aquesta acció.');
    if (pending || storageUnavailable) throw new Error('Cal reprendre l’acció pendent abans de confirmar una altra acció.');
    return {action, uuid_item: preview.uuid, expected_item_evidence_hash: preview.result.item.item_evidence_hash,
      command_key: crypto.randomUUID(), reason: preview.reason};
  }
  function acknowledged(command, result) {
    if (result.uuid_item !== command.uuid_item) return false;
    if (command.action === 'refer') return result.decision === 'REFERRED' && result.status === 'PENDING'
      && result.command_key === command.command_key && result.destination === command.destination
      && uuidPattern.test(result.uuid_incident || '') && Number.isInteger(result.incident_id) && result.incident_id > 0
      && result.requires_verification === true
      && (result.external_reference ?? null) === (command.external_reference ?? null)
      && result.external_reference_status === (command.external_reference ? 'OPERATOR_REPORTED' : null);
    return result.status === 'RESOLVED' && result.item_evidence_hash === command.expected_item_evidence_hash
      && result.payment_audit_changeset?.command_key === command.command_key;
  }
  async function sendPending() {
    if (!pending?.command || !canManage || (pending.command.action === 'refer' && !canRefer)) throw new Error('No es pot reprendre aquesta acció amb la sessió actual.');
    const sent = pending;
    // A later uncertain response supersedes an older rejection; it cannot be bypassed.
    sent.rejectionStatus = null;
    let result;
    try {result = await request(sent.command, sent.raw);}
    catch (error) {
      if ([409, 422].includes(error.definitiveStatus)) sent.rejectionStatus = error.definitiveStatus;
      throw error;
    }
    if (!acknowledged(sent.command, result)) throw new Error('La resposta no confirma l’acció enviada. Conserva aquesta pestanya i reprèn-la.');
    // Clear only an acknowledged matching receipt; every failure preserves its exact request.
    if (sessionStorage.getItem(storageKey) !== sent.raw) throw new Error('La informació de recuperació ha canviat. Torna a obrir el panell.');
    sessionStorage.removeItem(storageKey);
    if (sessionStorage.getItem(storageKey) !== null) throw new Error('No s’ha pogut actualitzar la recuperació. L’intent original continua disponible.');
    pending = null; invalidate();
    message(sent.command.action === 'refer' ? 'Derivació registrada. La divergència continua pendent de verificació.' : 'Correcció verificada i divergència resolta.', true);
    if (selectedRun) await view(selectedRun);
  }
  function archiveCommand() {
    if (!pending?.command || ![409, 422].includes(pending.rejectionStatus) || archiveUnavailable || storageUnavailable
        || !canManage || (pending.command.action === 'refer' && !canRefer)) {
      throw new Error('Cal disposar d’un rebuig confirmat abans de conservar l’intent i tornar a revisar.');
    }
    const original = pending;
    const existing = archived.find(record => record.command_key === original.command.command_key);
    if (existing && existing.raw !== original.raw) throw new Error('L’intent conservat no concorda amb l’acció pendent.');
    const records = existing ? archived.map(record => record === existing ? {...record, http_status: original.rejectionStatus} : record)
      : [...archived, {command_key: original.command.command_key, http_status: original.rejectionStatus, raw: original.raw}];
    const raw = JSON.stringify(records);
    try {
      if (sessionStorage.getItem(storageKey) !== original.raw || sessionStorage.getItem(archiveKey) !== archiveRaw) throw new Error();
      sessionStorage.setItem(archiveKey, raw);
      if (sessionStorage.getItem(archiveKey) !== raw) throw new Error();
      // The original request is durably archived before the single active slot is released.
      sessionStorage.removeItem(storageKey);
      if (sessionStorage.getItem(storageKey) !== null) throw new Error();
    } catch (_) {storageUnavailable = true; throw new Error('No s’ha pogut conservar l’intent amb garanties. La recuperació continua pendent.');}
    archived = records; archiveRaw = raw; pending = null; invalidate();
    message('Intent conservat. La divergència continua pendent: torna a investigar-la abans d’una nova acció.');
  }
  function restoreCommand(record) {
    const command = JSON.parse(record.raw);
    if (pending || storageUnavailable || !canManage || (command.action === 'refer' && !canRefer)) {
      throw new Error('Cal reprendre l’acció pendent abans de recuperar un altre intent.');
    }
    try {
      if (sessionStorage.getItem(storageKey) !== null) throw new Error();
      sessionStorage.setItem(storageKey, record.raw);
      if (sessionStorage.getItem(storageKey) !== record.raw) throw new Error();
    } catch (_) {storageUnavailable = true; throw new Error('No s’ha pogut recuperar l’intent en aquesta pestanya. L’original continua conservat.');}
    pending = {raw: record.raw, command, rejectionStatus: record.http_status}; invalidate();
    message('Intent recuperat. Prem «Reprendre l’acció» per comprovar-ne el resultat.');
  }
  async function submitCommand(command) {
    if (!commandValid(command)) throw new Error('Revisa les dades de l’acció.');
    const raw = JSON.stringify(command);
    try {
      sessionStorage.setItem(storageKey, raw);
      if (sessionStorage.getItem(storageKey) !== raw) throw new Error();
    } catch (_) {storageUnavailable = true; throw new Error('No es pot conservar l’acció en aquesta pestanya. Revisa la disponibilitat de l’emmagatzematge abans de continuar.');}
    pending = {command, raw}; updateControls(); await sendPending();
  }
  async function resolve(resolution) {
    const command = prepareCommand('resolve');
    if (!preview.result.live.available || (resolution === 'SYNC_SUMMARY' && preview.result.guidance.can_sync !== true)) {
      throw new Error('Aquesta acció necessita una comprovació actual disponible.');
    }
    command.resolution = resolution; command.expected_hash = preview.result.live.input_hash;
    await submitCommand(command);
  }
  form.addEventListener('input', invalidate);
  form.addEventListener('submit', event => {event.preventDefault(); return run(investigate);});
  node('refresh-runs').addEventListener('click', () => run(load));
  node('verify').addEventListener('click', () => run(() => resolve('VERIFY')));
  node('sync-summary').addEventListener('click', () => run(() => resolve('SYNC_SUMMARY')));
  node('retry-command').addEventListener('click', () => run(sendPending));
  node('archive-command').addEventListener('click', () => run(archiveCommand));
  node('destination').addEventListener('change', () => {node('confirm-referral').checked = false; updateControls();});
  node('external-reference').addEventListener('input', () => {node('confirm-referral').checked = false; updateControls();});
  node('confirm-referral').addEventListener('change', updateControls);
  node('referral-form').addEventListener('submit', event => {
    event.preventDefault();
    return run(async () => {
      if (!node('confirm-referral').checked) throw new Error('Confirma expressament la derivació abans de continuar.');
      const command = prepareCommand('refer'); command.destination = node('destination').value;
      if (!preview.result.guidance.destinations.some(row => row.id === command.destination)) throw new Error('Selecciona una destinació de la revisió.');
      const reference = node('external-reference').value.trim();
      if (reference) command.external_reference = reference;
      await submitCommand(command);
    });
  });
  readPending();
  readArchive();
  if (storageUnavailable) message('No es poden conservar les accions en aquesta pestanya. La consulta continua disponible.');
  run(load);
})();
