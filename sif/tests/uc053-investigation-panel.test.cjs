'use strict';
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');

// The real browser script runs against DOM/fetch/storage doubles. No HTTP or DB.
const source = fs.readFileSync(path.join(__dirname, '../public/sif/divergencies/app.js'), 'utf8');
const UUID = '11111111-1111-4111-8111-111111111111';
const OTHER = '22222222-2222-4222-8222-222222222222';
const RUN = '33333333-3333-4333-8333-333333333333';
const INVOICE = '44444444-4444-4444-8444-444444444444';
const PAYMENT = '55555555-5555-4555-8555-555555555555';
const INCIDENT = '66666666-6666-4666-8666-666666666666';
const HASH = 'a'.repeat(64);
const ITEM_HASH = 'b'.repeat(64);
const STORAGE = 'uc053-command-test';
let passes = 0;
function check(value, label) {assert.ok(value, label); console.log(`PASS ${label}`); passes++;}

class Element {
  constructor(tag = 'div') {
    this.tagName = tag.toUpperCase(); this.children = []; this.listeners = new Map();
    this.dataset = {}; this.value = ''; this.disabled = false; this.hidden = false; this.checked = false; this._text = '';
  }
  set textContent(value) {this._text = String(value); this.children = [];}
  get textContent() {return this._text + this.children.map(child => child.textContent).join('');}
  set innerHTML(_) {throw new Error('Unsafe HTML rendering');}
  append(...children) {this.children.push(...children);}
  replaceChildren(...children) {this._text = ''; this.children = children;}
  addEventListener(type, callback) {
    if (!this.listeners.has(type)) this.listeners.set(type, []);
    this.listeners.get(type).push(callback);
  }
  querySelectorAll(selector) {
    const descendants = this.children.flatMap(child => [child, ...child.querySelectorAll('*')]);
    return selector === '*' ? descendants : descendants.filter(child => child.tagName.toLowerCase() === selector.toLowerCase());
  }
  async emit(type) {for (const callback of this.listeners.get(type) || []) await callback({preventDefault() {}});}
}
const flush = async () => {for (let index = 0; index < 8; index++) await new Promise(resolve => setImmediate(resolve));};
function entry() {
  return {id: 17, legacy: [{IDPAG: '31', FACTURA_RELACIONADA: '42', A_PAGAR: '100.00', PAGAMENT: '100.00',
    OBSERVACIONS: 'PRIVATE_NOTE_MUST_NOT_RENDER', NOM: 'PRIVATE_NAME_MUST_NOT_RENDER'}],
  invoices: [{UUID_FACTURA: INVOICE, NUM_VISIBLE: '<img src=x onerror=alert(1)>', ESTAT_COBRAMENT: 'PAID', IDPAG: '31'}],
  payments: [{UUID_PAYMENT: PAYMENT, IMPORT: '100.00', IMPORT_ASSIGNAT: '100.00', ESTAT: 'CONFIRMED', UUID_FACTURA: INVOICE, IDPAG: '31',
    payer_email: 'PRIVATE_EMAIL_MUST_NOT_RENDER'}], funds: [], available_amount: '0.00', differences: ['SYNC_PENDING'],
  summary: {web_summary_states: [{uuid_factura: INVOICE, num_visible: 'F-31', estat_cobrament: 'PAID', version_no: 3}],
    web_summary_history_latest: [{uuid_factura: INVOICE, num_visible: 'F-31', estat_cobrament: 'PAID', version_no: 3}],
    sif_summary_projections: [{uuid_factura: INVOICE, status: 'PENDING'}], diagnostic_codes: ['SYNC_PENDING']}};
}
function investigation({target = UUID, live = true, sync = true, status = 'PENDING'} = {}) {
  return {ok: true, item: {uuid_item: target, uuid_run: RUN, source_id: 17, source_reference: 'INSCRIPCIO:17',
    difference_code: 'SYNC_PENDING', resolution_status: status, item_evidence_hash: ITEM_HASH},
  frozen: {rule_version: 'UC082-ENROLLMENT-3', capture_window_utc: ['2026-10-28T12:00:00Z', '2026-10-28T12:00:01Z'], entry: entry()},
  live: live ? {available: true, input_hash: HASH, snapshot: {enrollments: [entry()]}} : {available: false, code: 'SOURCE_UNAVAILABLE'},
  guidance: {title: 'Resum pendent', description: 'Revisa el resum de la factura.', can_sync: sync && live,
    destinations: [{id: 'UC-047', label: 'Revisar el resum'}, {id: 'UC-081', label: 'Investigar la incidència'}]},
  history: {more: true, events: [{action: 'REFER_LEGACY_RECONCILIATION', occurred_at: '2026-10-28 12:01:00',
    result: 'SUCCEEDED', actor_id: 'PRIVATE_ACTOR_MUST_NOT_RENDER', destination: 'UC-047', uuid_incident: INCIDENT,
    external_reference: 'CASE-23', before_hash: ITEM_HASH, after_hash: HASH}]}};
}
function resolved(command) {
  return {ok: true, uuid_item: command.uuid_item, status: 'RESOLVED', item_evidence_hash: command.expected_item_evidence_hash,
    payment_audit_changeset: {uuid_item: command.uuid_item, command_key: command.command_key}};
}
function referred(command) {
  return {ok: true, uuid_item: command.uuid_item, status: 'PENDING', decision: 'REFERRED',
    command_key: command.command_key, destination: command.destination, uuid_incident: INCIDENT,
    incident_id: 37, requires_verification: true, external_reference: command.external_reference ?? null,
    external_reference_status: command.external_reference ? 'OPERATOR_REPORTED' : null};
}
async function setup(options = {}) {
  const ids = ['divergence-app', 'review-form', 'message', 'recovery', 'recovery-description', 'retry-command',
    'archive-command', 'archive-explanation', 'archived-commands', 'archive-items',
    'investigate', 'refresh-runs', 'runs', 'items', 'selected-run', 'investigation', 'review-summary', 'guidance-title',
    'guidance-description', 'capture-window', 'frozen-evidence', 'current-evidence', 'resolution-actions', 'verify',
    'sync-summary', 'referral-actions', 'referral-form', 'destination', 'external-reference', 'confirm-referral',
    'refer', 'history', 'history-more'];
  const buttons = ['retry-command', 'archive-command', 'investigate', 'refresh-runs', 'verify', 'sync-summary', 'refer'];
  const nodes = Object.fromEntries(ids.map(id => [id, new Element(buttons.includes(id) ? 'button' : 'div')]));
  const root = nodes['divergence-app'];
  root.dataset = {csrf: 'trusted-csrf', canManage: options.manage === false ? '0' : '1',
    canRefer: options.refer === false ? '0' : '1', recoveryKey: options.storageKey || STORAGE};
  root.children = Object.entries(nodes).filter(([id]) => id !== 'divergence-app').map(([, value]) => value);
  nodes['review-form'].elements = {uuid_item: {value: UUID}, reason: {value: 'LEGACY_INVESTIGATION'}};
  const store = options.store || new Map();
  const requests = [];
  const handlers = {};
  let sequence = 0;
  let failWrite = options.failWrite || false;
  let failRemove = false;
  const fetch = async (url, requestOptions) => {
    const command = JSON.parse(requestOptions.body);
    requests.push({url, options: requestOptions, command, storedAtSend: store.get(root.dataset.recoveryKey)});
    const custom = handlers[command.action];
    let result;
    if (custom) result = await custom(command);
    else if (command.action === 'list') result = {ok: true, runs: [{UUID_RUN: RUN, STARTED_AT: '2026-10-28 12:00:00', STATUS: 'COMPLETED'}]};
    else if (command.action === 'view') result = {ok: true, items: [{UUID_ITEM: UUID, SOURCE_REFERENCE: 'INSCRIPCIO:17', DIFFERENCE_CODE: 'SYNC_PENDING', RESOLUTION_STATUS: 'PENDING'}]};
    else if (command.action === 'investigate') result = investigation({...options, target: command.uuid_item});
    else if (command.action === 'resolve') result = resolved(command);
    else if (command.action === 'refer') result = referred(command);
    else throw new Error(`Unexpected action: ${command.action}`);
    if (result && result.httpError) return {ok: false, status: result.status || 409, json: async () => ({ok: false, error: result.httpError})};
    return {ok: true, status: 200, json: async () => result};
  };
  const context = {document: {querySelector: selector => nodes[selector.slice(1)], createElement: tag => new Element(tag)},
    fetch, crypto: {randomUUID: () => `uc053-command-${++sequence}`},
    sessionStorage: {getItem: key => store.has(key) ? store.get(key) : null,
      setItem: (key, value) => {if (failWrite) throw new Error('Storage denied'); store.set(key, value);},
      removeItem: key => {if (!failRemove) store.delete(key);}}};
  vm.runInNewContext(source, context);
  await flush();
  return {nodes, requests, handlers, store, setFailWrite: value => {failWrite = value;}, setFailRemove: value => {failRemove = value;},
    review: () => nodes['review-form'].emit('submit'),
    commands: action => requests.filter(row => row.command.action === action)};
}

(async () => {
  const app = await setup();
  check(app.commands('list').length === 1, 'loads canonical comparison list');
  check(app.nodes.verify.disabled && app.nodes.refer.disabled, 'mutation requires a displayed investigation');
  await app.nodes.runs.querySelectorAll('button')[0].emit('click');
  check(app.commands('view')[0].command.uuid_run === RUN && app.nodes.items.querySelectorAll('button').length === 1, 'opens selected run and its items');
  await app.nodes.items.querySelectorAll('button')[0].emit('click');
  check(app.commands('investigate')[0].command.uuid_item === UUID && !app.nodes.investigation.hidden, 'investigates the selected canonical item');
  check(app.requests.every(row => row.url === './actions.php' && row.options.method === 'POST'
    && row.options.credentials === 'same-origin' && row.options.headers['X-CSRF-Token'] === 'trusted-csrf'), 'all requests use same-origin POST and CSRF');
  check(!app.nodes.verify.disabled && !app.nodes['sync-summary'].disabled && !app.nodes['sync-summary'].hidden, 'current available evidence enables permitted resolution');
  check(app.nodes['frozen-evidence'].textContent.includes(INVOICE) && app.nodes['current-evidence'].textContent.includes(PAYMENT), 'renders frozen and current accounting references separately');
  check(app.nodes['frozen-evidence'].textContent.includes('<img src=x onerror=alert(1)>')
    && app.nodes['frozen-evidence'].querySelectorAll('img').length === 0, 'untrusted invoice number remains text rather than executable markup');
  check(!app.nodes['divergence-app'].textContent.includes('PRIVATE_'), 'omits personal data, actor and free-text notes');
  check(!app.nodes['divergence-app'].textContent.includes(HASH) && !app.nodes['divergence-app'].textContent.includes(ITEM_HASH), 'does not expose internal fingerprints in product copy');
  check(app.nodes.history.textContent.includes('CASE-23 (declarada per l’operador)') && !app.nodes['history-more'].hidden, 'shows referral history and declared reference with truncation notice');

  const rich = await setup(); rich.handlers.investigate = () => {
    const result = investigation();
    for (const row of [result.frozen.entry, result.live.snapshot.enrollments[0]]) {
      row.detail = {legacy: {idpag: '31', factura_relacionada: '42', due_amount: '101.25', paid_amount: '51.25'},
        invoices: [{uuid_factura: INVOICE, num_visible: 'F-2026-31', total: '101.25', confirmed_paid_amount: '51.25',
          estat_cobrament: 'PARTIAL', estat_factura: 'ISSUED', source_relations: [{idpag: '31'}],
          web_relations: [{uuid_factura: INVOICE, factura_relacionada: '42', document_type: 'INVOICE', sync_state: 'VERIFIED'}],
          related_invoice_uuids: [OTHER]}], diagnostic_codes: ['WEB_LINK_CONFLICT']};
      row.summary.sif_summary_revisions = [{uuid_factura: INVOICE, version_no: 4}];
    }
    return result;
  };
  await rich.review();
  check(rich.nodes['frozen-evidence'].textContent.includes('101.25') && rich.nodes['current-evidence'].textContent.includes('51.25')
    && rich.nodes['current-evidence'].textContent.includes('PARTIAL'), 'V3 detail displays decimal amounts and actual invoice state without legacy assumptions');
  check(rich.nodes['current-evidence'].textContent.includes(OTHER) && rich.nodes['current-evidence'].textContent.includes('WEB LINK CONFLICT')
    && rich.nodes['current-evidence'].textContent.includes('Versió del resum a SIF'), 'V3 detail includes related documents, diagnostic and both summary versions');

  await app.nodes.verify.emit('click');
  const verification = app.commands('resolve')[0];
  check(verification.command.expected_hash === HASH && verification.command.expected_item_evidence_hash === ITEM_HASH
    && verification.command.reason === 'LEGACY_INVESTIGATION', 'verification uses exactly the displayed current and frozen evidence');
  check(verification.storedAtSend === verification.options.body, 'persists exact command before mutation I/O');
  check(!app.store.has(STORAGE) && app.nodes.investigation.hidden && app.nodes.verify.disabled, 'matching success clears recovery and invalidates the review');
  check(app.commands('view').length === 2, 'acknowledged resolution refreshes the selected run');

  await app.review();
  app.nodes['review-form'].elements.reason.value = 'OTHER_REASON'; await app.nodes['review-form'].emit('input');
  check(app.nodes.investigation.hidden && app.nodes.verify.disabled && app.nodes.refer.disabled, 'editing reason invalidates every mutation preview');
  const oldCount = app.commands('resolve').length; await app.nodes.verify.emit('click');
  check(app.commands('resolve').length === oldCount, 'event injection cannot resolve an invalidated preview');
  app.nodes['review-form'].elements.uuid_item.value = 'invalid'; await app.review();
  check(app.commands('investigate').length === 2, 'invalid UUID is rejected before a request');
  app.nodes['review-form'].elements.uuid_item.value = UUID; app.nodes['review-form'].elements.reason.value = 'not a token';
  await app.review(); check(app.commands('investigate').length === 2, 'invalid reason is rejected before a request');

  const slow = await setup(); let deliver;
  slow.handlers.investigate = () => new Promise(resolve => {deliver = resolve;});
  const requestInFlight = slow.review(); await flush();
  slow.nodes['review-form'].elements.uuid_item.value = OTHER; await slow.nodes['review-form'].emit('input');
  deliver(investigation()); await requestInFlight;
  check(slow.nodes.investigation.hidden && slow.nodes.verify.disabled, 'late investigation response cannot authorize a changed item');
  const malformed = await setup(); malformed.handlers.investigate = () => investigation({target: OTHER});
  await malformed.review(); check(malformed.nodes.investigation.hidden && malformed.nodes.verify.disabled, 'wrong-item investigation response is rejected');
  malformed.handlers.investigate = () => {const result = investigation(); result.live.snapshot.enrollments[0].id = 999; return result;};
  await malformed.review(); check(malformed.nodes.verify.disabled, 'wrong live source scope cannot become a preview');

  const reader = await setup({manage: false}); await reader.review();
  check(reader.nodes['resolution-actions'].hidden && reader.nodes['referral-actions'].hidden
    && reader.nodes.verify.disabled && reader.nodes.refer.disabled, 'read-only actor can inspect without mutation controls');
  await reader.nodes.verify.emit('click'); reader.nodes['confirm-referral'].checked = true; await reader.nodes['referral-form'].emit('submit');
  check(reader.commands('resolve').length === 0 && reader.commands('refer').length === 0, 'read-only actor cannot dispatch mutations through synthetic events');
  const manager = await setup({refer: false}); await manager.review();
  check(!manager.nodes.verify.disabled && manager.nodes['referral-actions'].hidden, 'incident opening role is separately required for referral');
  manager.nodes['confirm-referral'].checked = true; await manager.nodes['referral-form'].emit('submit');
  check(manager.commands('refer').length === 0, 'manager without incident opening role cannot submit referral');

  const unavailable = await setup({live: false}); await unavailable.review();
  check(unavailable.nodes.verify.disabled && unavailable.nodes['sync-summary'].hidden
    && unavailable.nodes['current-evidence'].textContent.includes('no està disponible'), 'unavailable live source is explicit and blocks verification');
  unavailable.nodes['confirm-referral'].checked = true; await unavailable.nodes['confirm-referral'].emit('change');
  check(!unavailable.nodes.refer.disabled, 'authorized referral remains possible from frozen evidence when live source is unavailable');
  await unavailable.nodes['referral-form'].emit('submit');
  check(unavailable.commands('refer').length === 1 && unavailable.commands('refer')[0].command.expected_item_evidence_hash === ITEM_HASH
    && unavailable.nodes.message.textContent.includes('continua pendent'), 'referral preserves frozen anchor and communicates pending state');

  const referral = await setup(); await referral.review();
  await referral.nodes['referral-form'].emit('submit'); check(referral.commands('refer').length === 0, 'referral requires explicit confirmation');
  referral.nodes['confirm-referral'].checked = true; await referral.nodes['confirm-referral'].emit('change');
  referral.nodes.destination.value = 'UC-081'; await referral.nodes.destination.emit('change');
  check(!referral.nodes['confirm-referral'].checked && referral.nodes.refer.disabled, 'changing referral destination resets confirmation');
  referral.nodes['confirm-referral'].checked = true; referral.nodes['external-reference'].value = 'CASE:17';
  await referral.nodes['external-reference'].emit('input');
  check(!referral.nodes['confirm-referral'].checked, 'changing tracking reference resets confirmation');
  referral.nodes['confirm-referral'].checked = true; referral.nodes['external-reference'].value = 'X'.repeat(121);
  await referral.nodes['referral-form'].emit('submit'); check(referral.commands('refer').length === 0, 'tracking reference is bounded to 120 token characters');
  referral.nodes['external-reference'].value = 'https://bad.example'; await referral.nodes['referral-form'].emit('submit');
  check(referral.commands('refer').length === 0, 'tracking reference rejects URLs or free-text payloads');
  referral.nodes['external-reference'].value = 'CASE:17'; referral.nodes.destination.value = 'UC-999';
  await referral.nodes['referral-form'].emit('submit'); check(referral.commands('refer').length === 0, 'referral destination must come from current guidance');
  referral.nodes.destination.value = 'UC-081'; await referral.nodes['referral-form'].emit('submit');
  const referenceCommand = referral.commands('refer')[0];
  check(referenceCommand.command.external_reference === 'CASE:17' && referenceCommand.command.destination === 'UC-081'
    && referenceCommand.storedAtSend === referenceCommand.options.body, 'confirmed referral sends the selected destination and declared reference with durable request');
  const pendingReferral = await setup({store: new Map([[STORAGE, referenceCommand.options.body]])});
  pendingReferral.handlers.refer = command => ({...referred(command), external_reference: 'DIFFERENT'});
  await pendingReferral.nodes['retry-command'].emit('click');
  check(pendingReferral.store.has(STORAGE), 'mismatching tracking reference cannot acknowledge a saved referral');
  pendingReferral.handlers.refer = command => referred(command); await pendingReferral.nodes['retry-command'].emit('click');
  check(pendingReferral.commands('refer').every(row => row.options.body === referenceCommand.options.body)
    && !pendingReferral.store.has(STORAGE), 'referral recovery retains exact destination, reference and command key until matching receipt');
  for (const [field, value] of [['uuid_incident', 'invalid'], ['incident_id', 0], ['requires_verification', false], ['external_reference_status', 'VERIFIED']]) {
    const malformedReferral = await setup({store: new Map([[STORAGE, referenceCommand.options.body]])});
    malformedReferral.handlers.refer = command => ({...referred(command), [field]: value});
    await malformedReferral.nodes['retry-command'].emit('click');
    check(malformedReferral.store.get(STORAGE) === referenceCommand.options.body && malformedReferral.nodes['archive-command'].hidden,
      `malformed referral receipt (${field}) preserves original pending request`);
  }

  const noSync = await setup({sync: false}); await noSync.review(); await noSync.nodes['sync-summary'].emit('click');
  check(noSync.nodes['sync-summary'].hidden && noSync.commands('resolve').length === 0, 'summary recovery is unavailable without explicit current guidance');
  const closed = await setup({status: 'RESOLVED'}); await closed.review(); await closed.nodes.verify.emit('click');
  check(closed.nodes.verify.disabled && closed.commands('resolve').length === 0, 'resolved item requires a new comparison before further mutation');

  const uncertain = await setup(); await uncertain.review();
  uncertain.handlers.resolve = () => {throw new Error('Connection lost');};
  await uncertain.nodes['sync-summary'].emit('click');
  const saved = uncertain.store.get(STORAGE);
  check(saved === uncertain.commands('resolve')[0].options.body && !uncertain.nodes.recovery.hidden, 'lost response retains exact serialized command and recovery prompt');
  check(uncertain.nodes.verify.disabled && uncertain.nodes.refer.disabled, 'uncertain command blocks a second mutation');
  uncertain.nodes['review-form'].elements.uuid_item.value = OTHER; uncertain.nodes['review-form'].elements.reason.value = 'CHANGED';
  await uncertain.nodes['review-form'].emit('input');
  uncertain.handlers.resolve = command => resolved(command); await uncertain.nodes['retry-command'].emit('click');
  check(uncertain.commands('resolve')[1].options.body === saved && uncertain.commands('resolve')[1].command.uuid_item === UUID
    && uncertain.commands('resolve')[1].command.reason === 'LEGACY_INVESTIGATION', 'retry ignores changed inputs and resends byte-identical saved command');
  check(!uncertain.store.has(STORAGE) && uncertain.nodes.recovery.hidden, 'only acknowledged retry clears recovery');

  const reloadStore = new Map([[STORAGE, saved]]); const reload = await setup({store: reloadStore});
  check(!reload.nodes.recovery.hidden && !reload.nodes['retry-command'].disabled && reload.commands('resolve').length === 0, 'reload exposes saved command without automatic mutation');
  await reload.nodes['retry-command'].emit('click');
  check(reload.commands('resolve')[0].options.body === saved && !reloadStore.has(STORAGE), 'reload retry preserves exact original payload and command key');
  const deniedRetry = await setup({store: new Map([[STORAGE, saved]]), manage: false});
  await deniedRetry.nodes['retry-command'].emit('click');
  check(deniedRetry.nodes['retry-command'].disabled && deniedRetry.commands('resolve').length === 0
    && deniedRetry.store.get(STORAGE) === saved, 'role loss retains recovery without executing it');
  const otherActor = await setup({store: new Map([[STORAGE, saved]]), storageKey: 'uc053-command-other-actor'});
  check(otherActor.nodes.recovery.hidden && otherActor.store.get(STORAGE) === saved, 'actor storage namespace prevents cross-session replay');

  const conflict = await setup(); await conflict.review(); conflict.handlers.resolve = () => ({httpError: 'Current evidence changed'});
  await conflict.nodes.verify.emit('click'); check(conflict.store.has(STORAGE) && !conflict.nodes.recovery.hidden, 'explicit HTTP failure also preserves command for investigation');
  const rejectedOriginal = conflict.store.get(STORAGE);
  check(!conflict.nodes['archive-command'].hidden && conflict.store.get(`${STORAGE}-archive`) === undefined, '409 enables explicit archive without automatically releasing pending command');
  await conflict.nodes['archive-command'].emit('click');
  const archive = JSON.parse(conflict.store.get(`${STORAGE}-archive`));
  check(archive.length === 1 && archive[0].raw === rejectedOriginal && archive[0].http_status === 409
    && archive[0].command_key === JSON.parse(rejectedOriginal).command_key && !conflict.store.has(STORAGE), 'archive preserves exact request, command key and definitive HTTP status before releasing active slot');
  check(conflict.nodes.investigation.hidden && conflict.nodes.verify.disabled && conflict.nodes.message.textContent.includes('continua pendent')
    && !conflict.nodes['archived-commands'].hidden, 'archiving does not resolve the case and requires fresh investigation');
  const mutationsBeforeNewReview = conflict.commands('resolve').length; await conflict.nodes.verify.emit('click');
  check(conflict.commands('resolve').length === mutationsBeforeNewReview, 'archived rejection cannot reuse its old preview');
  await conflict.review(); conflict.handlers.resolve = () => ({httpError: 'Still pending', status: 422});
  await conflict.nodes.verify.emit('click');
  const newAttempt = conflict.store.get(STORAGE);
  check(newAttempt !== rejectedOriginal && JSON.parse(newAttempt).command_key !== archive[0].command_key
    && JSON.parse(conflict.store.get(`${STORAGE}-archive`))[0].raw === rejectedOriginal, 'fresh review can create a new command without losing the rejected original');
  const restoreDuringPending = conflict.nodes['archive-items'].querySelectorAll('button')[0];
  await restoreDuringPending.emit('click');
  check(restoreDuringPending.disabled && conflict.store.get(STORAGE) === newAttempt, 'archive restore cannot replace the single active pending command');
  await conflict.nodes['archive-command'].emit('click');
  check(JSON.parse(conflict.store.get(`${STORAGE}-archive`)).length === 2
    && JSON.parse(conflict.store.get(`${STORAGE}-archive`))[1].http_status === 422, '422 permits explicit archive while retaining earlier rejected attempts');
  await conflict.review(); await conflict.nodes['archive-items'].querySelectorAll('button')[0].emit('click');
  check(conflict.store.get(STORAGE) === rejectedOriginal && conflict.nodes.investigation.hidden
    && JSON.parse(conflict.store.get(`${STORAGE}-archive`)).length === 2, 'restoring an archive preserves original bytes and archive history and invalidates any fresh preview');
  conflict.handlers.resolve = command => resolved(command); await conflict.nodes['retry-command'].emit('click');
  check(conflict.commands('resolve').at(-1).options.body === rejectedOriginal && !conflict.store.has(STORAGE)
    && JSON.parse(conflict.store.get(`${STORAGE}-archive`))[0].raw === rejectedOriginal, 'restored retry sends original bytes and acknowledgment leaves retained archive intact');

  const uncertainArchive = await setup(); await uncertainArchive.review();
  uncertainArchive.handlers.resolve = () => {throw new Error('Connection lost');};
  await uncertainArchive.nodes.verify.emit('click'); const stillUncertain = uncertainArchive.store.get(STORAGE);
  await uncertainArchive.nodes['archive-command'].emit('click');
  check(uncertainArchive.nodes['archive-command'].hidden && uncertainArchive.store.get(STORAGE) === stillUncertain
    && !uncertainArchive.store.has(`${STORAGE}-archive`), 'network uncertainty cannot be bypassed by archiving even through injected click');
  const unavailableService = await setup(); await unavailableService.review();
  unavailableService.handlers.resolve = () => ({httpError: 'Unavailable', status: 503}); await unavailableService.nodes.verify.emit('click');
  check(unavailableService.nodes['archive-command'].hidden && unavailableService.store.has(STORAGE), '503 response never permits archive or a fresh mutation');
  const laterUncertain = await setup(); await laterUncertain.review();
  laterUncertain.handlers.resolve = () => ({httpError: 'Conflict', status: 409}); await laterUncertain.nodes.verify.emit('click');
  check(!laterUncertain.nodes['archive-command'].hidden, 'definitive rejection initially offers local archive');
  laterUncertain.handlers.resolve = () => {throw new Error('Connection lost after retry');}; await laterUncertain.nodes['retry-command'].emit('click');
  await laterUncertain.nodes['archive-command'].emit('click');
  check(laterUncertain.nodes['archive-command'].hidden && laterUncertain.store.has(STORAGE)
    && !laterUncertain.store.has(`${STORAGE}-archive`), 'later uncertain retry revokes an earlier rejection archive allowance');

  const failedArchive = await setup(); await failedArchive.review();
  failedArchive.handlers.resolve = () => ({httpError: 'Conflict', status: 409}); await failedArchive.nodes.verify.emit('click');
  const beforeFailedArchive = failedArchive.store.get(STORAGE); failedArchive.setFailWrite(true);
  await failedArchive.nodes['archive-command'].emit('click');
  check(failedArchive.store.get(STORAGE) === beforeFailedArchive && !failedArchive.store.has(`${STORAGE}-archive`)
    && failedArchive.nodes.verify.disabled, 'archive storage failure retains the original active command and blocks new mutation');
  const archivedBytes = conflict.store.get(`${STORAGE}-archive`);
  const restoredPage = await setup({store: new Map([[`${STORAGE}-archive`, archivedBytes]])});
  check(!restoredPage.nodes['archived-commands'].hidden && restoredPage.nodes['archive-items'].querySelectorAll('button').length === 2
    && restoredPage.commands('resolve').length === 0, 'reloaded archive remains accessible without automatic mutation');
  restoredPage.setFailWrite(true); await restoredPage.nodes['archive-items'].querySelectorAll('button')[0].emit('click');
  check(!restoredPage.store.has(STORAGE) && restoredPage.store.get(`${STORAGE}-archive`) === archivedBytes,
    'restore storage failure preserves archived originals and sends no mutation');
  const wrongReceipt = await setup(); await wrongReceipt.review();
  wrongReceipt.handlers.resolve = command => ({...resolved(command), uuid_item: OTHER});
  await wrongReceipt.nodes.verify.emit('click'); check(wrongReceipt.store.has(STORAGE), 'wrong-item success cannot clear an outstanding command');
  check(wrongReceipt.nodes['archive-command'].hidden, 'mismatched successful response never permits definitive rejection archive');
  wrongReceipt.handlers.resolve = command => ({...resolved(command), payment_audit_changeset: {command_key: 'other-key'}});
  await wrongReceipt.nodes['retry-command'].emit('click'); check(wrongReceipt.store.has(STORAGE), 'wrong-command success cannot clear an outstanding command');
  const broken = await setup({store: new Map([[STORAGE, '{bad-json']])});
  check(!broken.nodes.recovery.hidden && broken.nodes['retry-command'].disabled && broken.store.get(STORAGE) === '{bad-json', 'corrupt local receipt is retained and never sent');
  const deniedStorage = await setup({failWrite: true}); await deniedStorage.review(); await deniedStorage.nodes.verify.emit('click');
  check(deniedStorage.commands('resolve').length === 0 && deniedStorage.nodes.verify.disabled, 'storage failure prevents mutation before I/O');
  const removeFailure = await setup(); await removeFailure.review(); removeFailure.setFailRemove(true);
  await removeFailure.nodes.verify.emit('click');
  check(removeFailure.store.has(STORAGE) && !removeFailure.nodes.recovery.hidden && removeFailure.nodes.verify.disabled,
    'silent storage removal failure preserves recovery until removal is confirmed');
  removeFailure.setFailRemove(false); await removeFailure.nodes['retry-command'].emit('click');
  check(removeFailure.commands('resolve')[0].options.body === removeFailure.commands('resolve')[1].options.body
    && !removeFailure.store.has(STORAGE), 'cleanup retry uses the original acknowledged command and then confirms removal');

  const page = fs.readFileSync(path.join(__dirname, '../public/sif/divergencies/index.php'), 'utf8');
  check(page.includes('LegacyDivergencePanel::authorize($config, $session)') && page.includes("empty($capabilities['read'])"), 'page uses shared environment/session boundary and configured read capability');
  check(page.includes('../incidencies/style.css') && page.includes('../reconciliacio/') && page.includes('../incidencies/'), 'page reuses existing styling and routes to comparison and incident management');
  console.log(`UC053 investigation panel: ${passes} PASS`);
})().catch(error => {console.error(error); process.exitCode = 1;});
