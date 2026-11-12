'use strict';
/**
 * Actual PHP renderer output and actual JS controllers with a DOM/fetch adapter.
 * Python's HTML parser inspects rendered elements and fieldset ancestry. Browser
 * automation is deliberately not claimed: all records and IO are synthetic.
 * Run with PHP_BIN=/path/to/php node intranet/tests/discounts-ui-permissions.test.cjs.
 * Requires Node, PHP with mysqli, and Python 3; no browser or server is started.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const { createHash, webcrypto } = require('node:crypto');
const vm = require('node:vm');
const root = process.env.INTRA_UI_PERMISSIONS_SOURCE_ROOT || path.resolve(__dirname, '..');
const php = process.env.PHP_BIN || 'php';
const validation = '123e4567-e89b-42d3-a456-426614174000';
const bytes = Buffer.from('%PDF-1.4\nSynthetic evidence fixture only\n%%EOF');
const contentHash = createHash('sha256').update(bytes).digest('hex');
const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'discounts-ui-'));
let passed = 0;
const check = (ok, label) => { assert.ok(ok, label); ++passed; };

function renderPhp(code, args) {
  const result = spawnSync(php, ['-d', 'display_errors=stderr', '-r', code, ...args], {
    encoding: 'utf8', maxBuffer: 2 * 1024 * 1024,
  });
  if (result.error) throw result.error;
  assert.equal(result.status, 0, `PHP rendering failed: ${result.stderr}`);
  assert.equal(result.stderr, '', 'PHP rendering emitted warnings');
  return result.stdout;
}

function sensitiveHtml(canWrite) {
  const app = path.join(fixture, 'app');
  fs.mkdirSync(path.join(app, 'pages'), { recursive: true });
  fs.mkdirSync(path.join(app, 'inc'), { recursive: true });
  fs.copyFileSync(path.join(root, 'app/pages/validar-descomptes-sensibles.php'),
    path.join(app, 'pages/validar-descomptes-sensibles.php'));
  fs.writeFileSync(path.join(app, 'UC020bSecretaryEvidenceGate.php'), `<?php
final class UC020bSecretaryEvidenceGate {
 public static function assertEnabled(): void {}
 public static function pageActor(bool $verified): array {
  if (!$verified) throw new RuntimeException('FIXTURE_SESSION_REQUIRED',401);
  return ['fixture-actor',['2']];
 }
 public static function actor(bool $verified,string $action): array {
  self::pageActor($verified);
  if (!$GLOBALS['fixture_can_write']) throw new RuntimeException('FIXTURE_READ_ONLY',403);
  return ['fixture-actor',['2']];
 }
}
`);
  fs.writeFileSync(path.join(app, 'inc/comprovarSessio.php'), '<?php $configOk=true;');
  return renderPhp(`$GLOBALS['fixture_can_write']=$argv[2]==='1';
$_SERVER['REQUEST_METHOD']='GET';
$_SESSION=['csrf_uc020b_evidence'=>str_repeat('e',64)];
require $argv[1];`, [path.join(app, 'pages/validar-descomptes-sensibles.php'), canWrite ? '1' : '0']);
}

function portalHtml(canWrite) {
  // The focused checkout may omit historical stylesheets. Their byte hashes are
  // IO inputs here; this is a renderer contract test, not a visual CSS test.
  const portalRoot = path.join(fixture, 'portal');
  fs.mkdirSync(path.join(portalRoot, 'app'), { recursive: true });
  for (const name of ['IntranetDevAccess.php', 'IntranetRuntimeEnvironment.php', 'IntranetDevAllowedAccount.php',
    'IntranetDiscountValidationView.php']) {
    fs.copyFileSync(path.join(root, 'app', name), path.join(portalRoot, 'app', name));
  }
  for (const name of ['css/intra-dev-access.css', 'assets/css/general.min.css',
    'assets/css/home-topics.css', 'css/perfil-info.css', 'css/table.css', 'css/table-responsive.css',
    'css/alumnes-validar-descomptes.css', 'css/validar-descomptes-taules.css']) {
    const destination = path.join(portalRoot, 'public', name);
    fs.mkdirSync(path.dirname(destination), { recursive: true });
    fs.writeFileSync(destination, '/* Renderer asset hash fixture. */');
  }
  fs.mkdirSync(path.join(portalRoot, 'public/js'), { recursive: true });
  fs.copyFileSync(path.join(root, 'public/js/validar-descomptes-taules.js'),
    path.join(portalRoot, 'public/js/validar-descomptes-taules.js'));
  const options = { actor_scope: 'a'.repeat(64), can_write: canWrite,
    csrf_pending: 'b'.repeat(64), csrf_usoc: 'c'.repeat(64), csrf_novice: 'd'.repeat(64),
    csrf_lookup: 'e'.repeat(64), csrf_evidence: 'f'.repeat(64),
    validation_tables: true, documentary_read: true, documentary_write: canWrite };
  return renderPhp(`require $argv[1];
require dirname($argv[1]).'/IntranetDiscountValidationView.php';
$options=json_decode($argv[2],true,32,JSON_THROW_ON_ERROR);
IntranetDevAccess::renderDiscountPortal(IntranetDiscountValidationView::render($options),$options);`,
  [path.join(portalRoot, 'app/IntranetDevAccess.php'), JSON.stringify(options)]);
}

function uc116Html(canWrite) {
  return `<!doctype html><html><head><meta name="uc116-csrf" content="uc116-fixture">
  <meta name="uc116-actor-scope" content="fixture-actor"></head>
  <body data-uc116-can-write="${canWrite ? '1' : '0'}">
  <button id="uc116-refresh">Refresh</button><button id="uc116-more">More</button>
  <div id="uc116-queue-status"></div><ul id="uc116-list"></ul>
  <input id="uc116-validation"><button id="uc116-preview">Preview</button>
  <div id="uc116-preview-status"></div><button id="uc116-download" disabled>Download</button>
  <fieldset id="uc116-review" hidden><input type="checkbox" id="uc116-reviewed">
  <select id="uc116-decision"><option value="APPROVED">Approve</option><option value="REJECTED">Reject</option></select>
  <button id="uc116-resolve">Resolve</button><div id="uc116-decision-status"></div></fieldset>
  <script src="/js/uc116-secretaria.js"></script></body></html>`;
}


// Parse HTML that PHP actually emitted, including inherited fieldset states.
// This checks DOM semantics without assuming PHP expression formatting.
function parsed(html) {
  const result = spawnSync('python3', ['-c', `
import json,sys
from html.parser import HTMLParser
class Parser(HTMLParser):
 def __init__(self):
  super().__init__(convert_charrefs=True); self.nodes=[]; self.stack=[]
 def handle_starttag(self,tag,attrs):
  self.nodes.append(dict(tag=tag,attrs=dict(attrs),parents=list(self.stack),text=''))
  if tag not in ('meta','link','input','img','br','hr','source','wbr','area','base','embed','param','track'):
   self.stack.append(len(self.nodes)-1)
 def handle_endtag(self,tag):
  for index in range(len(self.stack)-1,-1,-1):
   if self.nodes[self.stack[index]]['tag']==tag:
    self.stack=self.stack[:index]; break
 def handle_data(self,data):
  if self.stack: self.nodes[self.stack[-1]]['text']+=data
p=Parser(); p.feed(sys.stdin.read()); print(json.dumps(p.nodes))
`], { input: html, encoding: 'utf8' });
  assert.equal(result.status, 0, `HTML parser failed: ${result.stderr}`);
  return JSON.parse(result.stdout);
}
const byId = (nodes, id) => nodes.find(n => n.attrs.id === id);
const inherited = (nodes, node, attribute) => [node, ...node.parents.map(i => nodes[i])]
  .some(n => Object.hasOwn(n.attrs, attribute));
const flush = () => new Promise(resolve => setImmediate(resolve));
async function settle(predicate) {
  for (let i = 0; i < 100; ++i) { if (predicate()) return; await flush(); }
  assert.ok(predicate(), 'controller did not finish expected async work');
}

function controller(source, nodes) {
  class Element {
    constructor(attrs = {}) {
      this.attrs = attrs; this.listeners = {}; this.value = attrs.value || '';
      this.hidden = Object.hasOwn(attrs, 'hidden'); this.disabled = Object.hasOwn(attrs, 'disabled');
      this.checked = false; this.children = []; this.textContent = '';
    }
    addEventListener(event, fn) { (this.listeners[event] ||= []).push(fn); }
    emit(event) { for (const fn of this.listeners[event] || []) fn({ preventDefault() {} }); }
    append(child) { this.children.push(child); }
    appendChild(child) { this.children.push(child); }
    replaceChildren() { this.children = []; }
    click() { this.emit('click'); }
    remove() {}
    getAttribute(name) { return this.attrs[name] ?? null; }
  }
  const elements = new Map(nodes.filter(n => n.attrs.id).map(n => [n.attrs.id, new Element(n.attrs)]));
  const el = id => { assert.ok(elements.has(id), `real controller requested absent element: ${id}`); return elements.get(id); };
  const body = new Element(nodes.find(n => n.tag === 'body').attrs);
  if (elements.has('evidence')) el('evidence').elements = {
    csrfToken: new Element(nodes.find(n => n.attrs.name === 'csrfToken').attrs),
  };
  const requests = [];
  const storage = new Map();
  const document = { body, getElementById: el, createElement: () => new Element(),
    querySelector(selector) {
      const name = /meta\[name="([^"]+)"\]/.exec(selector)?.[1];
      const meta = nodes.find(n => n.tag === 'meta' && n.attrs.name === name);
      return meta ? { content: meta.attrs.content } : null;
    } };
  const context = { document, URLSearchParams, FormData, Blob, Uint8Array, Error,
    crypto: webcrypto, URL: { createObjectURL: () => 'blob:fixture', revokeObjectURL() {} },
    setTimeout: fn => { fn(); return 1; },
    sessionStorage: { getItem: key => storage.get(key) ?? null,
      setItem: (key, value) => storage.set(key, value), removeItem: key => storage.delete(key) },
    fetch: (url, options) => new Promise(resolve => requests.push({
      url, data: Object.fromEntries(options.body),
      resolve(body, status = 200) {
        resolve({ ok: status >= 200 && status < 300, status, json: async () => body,
          headers: { get: name => name === 'Content-Type' ? 'application/pdf'
            : name === 'X-UC020B-Content-SHA256' ? contentHash : null },
          arrayBuffer: async () => Uint8Array.from(bytes).buffer,
          blob: async () => new Blob([bytes], { type: 'application/pdf' }) });
      },
    })),
  };
  vm.runInNewContext(source, context, { filename: 'actual-discount-controller.js' });
  return { el, requests, storage, body };
}
async function response(app, body, action, status = 200) {
  const request = app.requests.shift();
  assert.ok(request, `expected request ${action}`);
  if (action !== null) assert.equal(request.data.action, action);
  request.resolve(body, status);
  await flush();
  return request;
}

(async () => {
  const portal = parsed(portalHtml(false));
  const body = portal.find(n => n.tag === 'body');
  check(body.attrs.class === 'portal-page', 'discounts uses the DEV portal shell');
  check(portal.find(n => n.tag === 'title').text === 'Validar descomptes | Intranet DEV', 'discount page title rendered');
  check(byId(portal, 'validar-descomptes') && byId(portal, 'inscripcions_recent_titulat')
    && byId(portal, 'inscripcions'), 'shared renderer embeds the two original validation tables');
  check(body.attrs['data-uc019-can-write'] === '0', 'READ marker reaches emitted HTML');
  check(body.attrs['data-uc019-actor'] === 'a'.repeat(64)
    && byId(portal, 'validar-descomptes').attrs['data-actor-scope'] === 'a'.repeat(64),
    'actor scope reaches the shell and table controller');
  const styles = portal.filter(n => n.tag === 'link').map(n => n.attrs.href.split('?')[0]);
  check(styles.includes('/css/intra-dev-access.css') && styles.includes('/assets/css/home-topics.css')
    && ['/css/table.css', '/css/table-responsive.css', '/css/alumnes-validar-descomptes.css',
      '/css/validar-descomptes-taules.css'].every(style => styles.includes(style)),
    'discounts retains DEV shell and the original table styles');
  const scripts = portal.filter(n => n.tag === 'script').map(n => n.attrs.src.split('?')[0]);
  check(JSON.stringify(scripts) === JSON.stringify(['/js/intra-dev-shell.js', '/js/validar-descomptes-taules.js']),
    'validation loads its table controller without history or superseded controllers');
  const tokens = Object.fromEntries(portal.filter(n => n.tag === 'meta' && n.attrs.name?.startsWith('csrf-token-'))
    .map(n => [n.attrs.name, n.attrs.content]));
  const required = ['validation-pending', 'validar-descomptes', 'validar-docent-novell',
    'validation-lookup', 'validation-evidence'].map(name => tokens[`csrf-token-${name}`]);
  check(required.every(token => /^[a-f0-9]{64}$/.test(token)) && new Set(required).size === 5
    && tokens['csrf-token-uc116-discount-summary'] === '',
    'five independent table tokens are emitted and history has no active token');

  const uc116Source = fs.readFileSync(path.join(root, 'public/js/uc116-secretaria.js'), 'utf8');
  for (const canWrite of [false, true]) {
    const a = controller(uc116Source, parsed(uc116Html(canWrite)));
    await response(a, { ok: true, queue: { entries: [{ uuid_validation: validation, course_code: 'FIX', edition: '01' }],
      has_more: false, next_after: null } }, 'list');
    check(a.el('uc116-list').children.length === 1, 'UC116 authorized read queue remains available');
    a.el('uc116-validation').value = validation;
    a.el('uc116-preview').emit('click');
    const preview = await response(a, { ok: true, preview: { uuid_validation: validation, content_hash: contentHash,
      mime_type: 'application/pdf', size_bytes: bytes.length } }, 'preview');
    check(a.el('uc116-review').hidden === !canWrite, 'UC116 decision controls follow EDIT');
    check(!a.el('uc116-download').disabled && preview.data.csrf === 'uc116-fixture', 'UC116 READ preview enables authorized download');
    a.el('uc116-resolve').emit('click');
    check(a.requests.length === 0, 'UC116 requires document review before a decision');
    a.el('uc116-reviewed').checked = true; a.el('uc116-decision').value = 'APPROVED';
    a.el('uc116-resolve').emit('click');
    if (!canWrite) {
      check(a.requests.length === 0, 'UC116 READ rejects even a forced decision event');
    } else {
      const first = await response(a, { ok: false }, 'resolve', 503);
      check(first.data.uuid_validation === validation && first.data.content_hash === contentHash
        && first.data.decision === 'APPROVED', 'UC116 WRITE binds exact case and reviewed evidence');
      check(a.storage.size === 1, 'UC116 uncertain outcome preserves durable request');
      a.el('uc116-decision').value = 'REJECTED'; a.el('uc116-resolve').emit('click');
      check(a.requests.length === 0, 'UC116 ambiguous outcome blocks an opposite decision');
      a.el('uc116-decision').value = 'APPROVED'; a.el('uc116-resolve').emit('click');
      const retry = await response(a, { ok: true, result: { status: 'APPROVED',
        projection_status: 'PENDING_PROJECTION', idempotency_reused: true } }, 'resolve');
      check(first.data.request_id === retry.data.request_id && a.storage.size === 0,
        'UC116 retry preserves identity and clears it only after confirmation');
    }
  }

  for (const canWrite of [false, true]) {
    const nodes = parsed(sensitiveHtml(canWrite));
    const inline = nodes.find(n => n.tag === 'script' && !n.attrs.src).text;
    const a = controller(inline, nodes);
    a.el('documentaryType').value = '5'; a.el('decision').value = 'APPROVED';
    check(a.body.getAttribute('data-uc020b-can-write') === (canWrite ? '1' : '0'),
      'UC020b actor permission reaches controller through real PHP rendering');
    for (const id of ['requestCase', 'submit', 'resolve', 'uc020bProjectionInspect']) {
      check(inherited(nodes, byId(nodes, id), 'hidden') === !canWrite, `UC020b ${id} visibility follows EDIT`);
    }
    if (!canWrite) {
      check(inherited(nodes, byId(nodes, 'requestCase'), 'disabled') && inherited(nodes, byId(nodes, 'submit'), 'disabled'),
        'UC020b READ mutation fieldsets carry inherited disabled state');
      for (const id of ['requestCase', 'submit', 'resolve']) a.el(id).emit('click');
      check(a.requests.length === 0, 'UC020b READ JS rejects forced create/upload/decision events');
    } else {
      a.el('operationUuid').value = validation; a.el('subjectParty').value = 'fixture-party';
      a.el('requestCase').emit('click');
      const intake = await response(a, { ok: true, result: { status: 'PENDING', uuid_validation: validation,
        idempotency_reused: false, payment_enabled: false, commercial_applied: false } }, null);
      check(intake.data.csrfToken === 'e'.repeat(64) && intake.data.discount_type === '5'
        && intake.data.uuid_operation === validation, 'UC020b WRITE intake has independent CSRF and exact operation');
      check(a.el('validation').value === validation, 'confirmed intake selects returned validation case');
    }
    a.el('validation').value = validation; a.el('validation').emit('input');
    a.el('preview').emit('click');
    await response(a, { ok: true, uuid_validation: validation, content_hash: contentHash,
      mime_type: 'application/pdf', size_bytes: bytes.length }, 'preview');
    check(!a.el('download').disabled, 'UC020b READ preview enables authorized download');
    a.el('download').emit('click');
    await response(a, {}, 'download');
    await settle(() => a.el('status').textContent.includes('Document descarregat i verificat'));
    check(a.el('status').textContent.includes('Document descarregat i verificat'), 'actual UC020b SHA-256 code verifies fixture bytes');
    a.el('reviewed').checked = true; a.el('reviewed').emit('change'); a.el('resolve').emit('click');
    if (!canWrite) {
      check(inherited(nodes, byId(nodes, 'reviewed'), 'disabled'), 'READ decision fieldset remains disabled after download');
      check(a.requests.length === 0, 'UC020b READ cannot decide after a valid document download');
    } else {
      const decision = await response(a, { ok: true, status: 'APPROVED', projection_status: 'PENDING_PROJECTION' }, 'resolve');
      check(decision.data.content_hash === contentHash && decision.data.uuid_validation === validation
        && decision.data.decision === 'APPROVED' && typeof decision.data.request_id === 'string',
        'UC020b WRITE binds downloaded evidence, case and request');
    }
  }
  console.log(`Discount PHP renderer and JS permission controls: ${passed} PASS / 0 FAIL (HTML/DOM/fetch fixtures; browser/host unverified).`);
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => {
  fs.rmSync(fixture, { recursive: true, force: true });
});
