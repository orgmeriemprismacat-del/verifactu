#!/usr/bin/env node
'use strict';

// UC007 read-only UI regressions. Runs the complete canonical controller in a
// VM with a deterministic jQuery/DOM adapter and controlled AJAX completions.
// No browser, network, PHP, database, document delivery, UC005 mutation or UC080
// suite is invoked. --source/--page permit reproduction against immutable blobs.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');

let sourcePath = path.join(__dirname, '../public/js/alumnes-factura.js');
let pagePath = path.join(__dirname, '../app/pages/alumnes-factura.php');
const seenArguments = new Set();
for (let index = 2; index < process.argv.length; index += 2) {
  const argument = process.argv[index], value = process.argv[index + 1];
  if (!['--source', '--page'].includes(argument) || !value || seenArguments.has(argument)) {
    throw new Error('Usage: node uc007-query-ui.test.cjs [--source path] [--page path]');
  }
  seenArguments.add(argument);
  if (argument === '--source') sourcePath = path.resolve(value);
  else pagePath = path.resolve(value);
}
const source = fs.readFileSync(sourcePath, 'utf8');
const page = fs.readFileSync(pagePath, 'utf8');
const blobHash = text => crypto.createHash('sha1').update('blob ' + Buffer.byteLength(text) + '\0').update(text).digest('hex');
const UUID_A = '11111111-1111-4111-8111-111111111111';
const UUID_B = '22222222-2222-4222-8222-222222222222';
const results = [];

function invoice(uuid = UUID_A, number = 'F-2026-1', extra = {}) {
  return {
    uuid_factura: uuid, num_visible: number, tipus_factura: 'F1',
    data_emissio: '2026-10-28', emesa_abans_cobrament: 0,
    estat_factura: 'ISSUED', estat_cobrament: 'PENDING', estat_aeat: 'PENDING',
    pdf_status: 'NOT_ENQUEUED', ...extra
  };
}
function view(value = invoice()) {
  return { ok: true, invoice: value, lines: [], relations: [],
    resolved_relations: [], rectifications: [], payments: [],
    documents: [], document_jobs: [], fiscal_record: null };
}
function searchResult(values = []) {
  return { ok: true, results: values, count: values.length, has_more: false };
}
function escapeText(value) {
  return String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
}

function harness(hash = '', query = '') {
  const requests = [], elements = new Map();
  const state = { errors: [], lastError: '', loading: false, writes: [], fetches: 0, reloads: 0 };
  function canonical(selector) {
    return String(selector).replace(/^#mostrar-factura (#(?:dni|email|fact-rel|fact-num))$/, '$1');
  }
  function element(selector) {
    selector = canonical(selector);
    if (!elements.has(selector)) {
      const tag = /^#modal[A-Za-z]+$/.test(selector)
        ? page.match(new RegExp('<div\\b[^>]*\\bid="' + selector.slice(1) + '"[^>]*>')) : null;
      const classes = tag && tag[0].match(/\bclass="([^"]*)"/);
      elements.set(selector, {
        selector, html: '', text: '', value: '', attrs: {},
        classes: new Set(classes ? classes[1].split(/\s+/) : []),
        events: [], visible: false, props: {}, modal: null,
        modalShown: false, modalTransitioning: false, ignoredModalActions: 0
      });
    }
    return elements.get(selector);
  }
  function wrap(node) {
    const result = {
      __node: node, length: 1,
      html(value) {
        if (arguments.length === 0) return node.html;
        node.html = String(value); state.writes.push({ selector: node.selector, html: node.html }); return this;
      },
      text(value) {
        if (arguments.length === 0) return node.text;
        node.text = String(value); node.html = escapeText(value); return this;
      },
      val(value) { if (arguments.length === 0) return node.value; node.value = String(value); return this; },
      attr(name, value) { if (arguments.length === 1) return node.attrs[name]; node.attrs[name] = value; return this; },
      prop(name, value) { if (arguments.length === 1) return node.props[name]; node.props[name] = value; return this; },
      empty() { return this.html(''); },
      show() { node.visible = true; return this; },
      hide() { node.visible = false; return this; },
      toggle() { node.visible = !node.visible; return this; },
      is(condition) { return condition === ':hidden' ? !node.visible : false; },
      // Public show/hide early-return behavior of the pinned Bootstrap 4.5.0
      // modal.js, blob7338ffd376c5c01f3dfe54d1820bf6bd3bf3eee5:
      // https://github.com/twbs/bootstrap/blob/v4.5.0/js/src/modal.js
      // Transitions complete only when the test explicitly advances them.
      modal(action) {
        const fade = node.classes.has('fade');
        if (action === 'show') {
          if (node.modalShown || node.modalTransitioning) { node.ignoredModalActions++; return this; }
          node.modalShown = true; node.visible = true; node.modalTransitioning = fade;
        } else if (action === 'hide') {
          if (!node.modalShown || node.modalTransitioning) { node.ignoredModalActions++; return this; }
          node.modalShown = false; node.modalTransitioning = fade;
          if (!fade) node.visible = false;
        } else throw new Error('Unexpected modal operation: ' + action);
        node.modal = action; return this;
      },
      addClass(names) { String(names).split(/\s+/).forEach(x => node.classes.add(x)); return this; },
      removeClass(names) { String(names).split(/\s+/).forEach(x => node.classes.delete(x)); return this; },
      hasClass(name) { return node.classes.has(name); },
      append(value) { return this.html(node.html + value); },
      remove() { node.removed = true; return this; },
      each(callback) { callback.call(result, 0, result); return this; },
      find(selector) { return $(node.selector + ' ' + selector); },
      parent() { return $(node.selector + '::parent'); },
      prev() { return $(node.selector + '::prev'); },
      next() { return $(node.selector + '::next'); },
      closest(selector) { return $(selector); },
      on(events, delegate, callback) {
        if (typeof delegate === 'function') { callback = delegate; delegate = null; }
        String(events).split(/\s+/).forEach(event => node.events.push({ event, delegate, callback }));
        return this;
      },
      off(events, delegate) {
        if (!events) { node.events = []; return this; }
        const requested = String(events).split(/\s+/);
        node.events = node.events.filter(handler => !requested.some(event =>
          handler.event === event && (!delegate || handler.delegate === delegate)));
        return this;
      },
      click(callback) { if (callback) return this.on('click', callback); trigger(node.selector, 'click'); return this; },
      keyup(callback) { return this.on('keyup', callback); }
    };
    return result;
  }
  function $(selector) {
    if (selector && selector.__node) return selector;
    if (selector === context) return wrap(element('__window__'));
    if (selector === context.document) return wrap(element('__document__'));
    if (selector === '<div/>') return wrap({ ...element('__new_div__'), attrs: {}, events: [] });
    return wrap(element(selector));
  }
  function trigger(selector, event, delegate = null, attrs = {}, classes = []) {
    const target = wrap({ ...element('__target__'), attrs, classes: new Set(classes), events: [] });
    const eventObject = { preventDefault() {}, stopPropagation() {} };
    for (const handler of [...element(selector).events]) {
      if (handler.event.split('.')[0] === event && handler.delegate === delegate) {
        handler.callback.call(target, eventObject);
      }
    }
  }
  $.isEmptyObject = value => Object.keys(value).length === 0;
  $.ajax = options => {
    const callbacks = { done: [], fail: [], always: [] };
    const request = {
      options, readyState: 1, aborted: false, status: 0,
      done(fn) { callbacks.done.push(fn); return this; },
      fail(fn) { callbacks.fail.push(fn); return this; },
      always(fn) { callbacks.always.push(fn); return this; },
      abort() { this.aborted = true; this.reject(0, null, 'abort'); return this; },
      // Forced late callbacks model a completion already queued before abort.
      resolve(payload) {
        this.readyState = 4; this.status = 200;
        callbacks.done.forEach(fn => fn(payload, 'success', this));
        callbacks.always.forEach(fn => fn()); return this;
      },
      reject(status = 503, payload = { error: 'synthetic failure' }, textStatus = 'error') {
        this.readyState = 4; this.status = status; this.responseJSON = payload;
        callbacks.fail.forEach(fn => fn(this, textStatus, 'synthetic failure'));
        callbacks.always.forEach(fn => fn()); return this;
      }
    };
    requests.push(request); return request;
  };
  const context = {
    location: { origin: 'https://intranet.invalid', pathname: '/alumnes/factura/', hash, search: query },
    document: { body: {}, createElement() { throw new Error('Document delivery is outside this test'); } },
    $, URLSearchParams, URL, console, cercaPer: 'Consulta inicial',
    mostrarModalLoading() { state.loading = true; $('#modalLoading').modal('show'); },
    amagarLoadingModal() { state.loading = false; $('#modalLoading').modal('hide'); },
    afegirHeaderModalError() {},
    afegirTextModalError(message) { state.lastError = String(message); },
    mostrarModalError() {
      state.errors.push(state.lastError); $('#modalLoading').modal('hide'); $('#modalErrors').modal('show');
    },
    afegirHeaderModalSuccess() {}, afegirTextModalSuccess() {}, mostrarModalSuccess() {},
    errorFunction(request, textStatus, errorThrown, message) {
      state.loading = false; state.errors.push(String(message));
    },
    reloadUrl() { state.reloads++; },
    fetch() { state.fetches++; throw new Error('Network is forbidden in UI regression tests'); },
    setTimeout() { throw new Error('Timed document actions are outside this test'); }
  };
  context.window = context;
  vm.createContext(context);
  vm.runInContext(source, context, { filename: sourcePath });
  const h = {
    context, requests, state, $, trigger,
    modalState(selector) { return element(selector); },
    finishTransitions() {
      for (const node of elements.values()) {
        if (node.modalTransitioning) { node.modalTransitioning = false; node.visible = node.modalShown; }
      }
    },
    endpoint(name) { return requests.filter(r => r.options.url.endsWith('/' + name)); },
    last(name) { const list = this.endpoint(name); assert.ok(list.length, 'Expected request ' + name); return list.at(-1); },
    boot() { this.last('mostrarMain.php').resolve('<main id="content-page"></main>'); return this; },
    search(extra = {}) {
      context.uc007SifSearch({ dni: '', email: '', factRel: '', factNum: 'F-2026-1', cercaPer: 'Consulta', ...extra });
      return this.last('sifFactures.php');
    },
    html(selector) { return element(selector).html; }
  };
  return h;
}

function test(name, callback) {
  try { callback(); results.push({ name, status: 'PASS' }); }
  catch (error) { results.push({ name, status: 'FAIL', reason: String(error.message) }); }
}

test('First legacy candidate list uses canonical ascending value 1', () => {
  const h = harness();
  h.context.cercarFacturesLlegat('A', '', '', '');
  h.last('consultaUsuarisFacturaRelacionada.php').resolve('#A1|B2');
  assert.equal(String(h.last('mostrarTaulaUsuaris2.php').options.data.asc), '1');
});
test('MINIMAL before-payment detail uses authorized integer field', () => {
  const h = harness();
  assert.match(h.context.uc007RenderFacturaSif(view(invoice(UUID_A, 'A', { emesa_abans_cobrament: 1 }))),
    /Emesa abans de cobrament<\/dt><dd>Sí/);
});
for (const [name, fields, label] of [
  ['historical state', { estat_factura: 'HISTORICAL' }, 'Històrica'],
  ['historical AEAT state', { estat_aeat: 'NO_VERIFACTU' }, 'Històrica'],
  ['rectificative type', { tipus_factura: 'R3' }, 'Rectificativa'],
  ['rectified original', { estat_factura: 'RECTIFIED' }, 'Original rectificada'],
  ['before payment', { emesa_abans_cobrament: 1 }, 'Abans de cobrament']
]) test('MINIMAL identifies ' + name + ' without new server fields', () => {
  const h = harness();
  const html = h.context.uc007InvoiceKindHtml(invoice(UUID_A, 'A', fields));
  assert.ok(html.includes(label)); assert.ok(!html.includes('>Normal<'));
});
test('MINIMAL does not invent Normal when hidden series/source cannot be inferred', () => {
  const h = harness(); const html = h.context.uc007InvoiceKindHtml(invoice());
  assert.ok(!html.includes('>Normal<')); assert.match(html, /no disponible/i);
});
test('FULL known normal keeps its existing label', () => {
  const h = harness();
  assert.match(h.context.uc007InvoiceKindHtml(invoice(UUID_A, 'A', {
    is_historical: false, is_rectificative: false, is_rectified_original: false, is_before_payment: false
  })), />Normal</);
});
test('Unknown before-payment value is never rendered as a fabricated No', () => {
  const h = harness(); const value = invoice(); delete value.emesa_abans_cobrament;
  assert.match(h.context.uc007RenderFacturaSif(view(value)), /Emesa abans de cobrament<\/dt><dd>No disponible/);
});

test('Existing first SIF search generation still rejects late results', () => {
  const h = harness(), a = h.search(), b = h.search({ factNum: 'B' });
  b.resolve(searchResult([invoice(UUID_B, 'B')]));
  a.resolve(searchResult([invoice(UUID_A, 'A')]));
  assert.ok(h.html('#resultats-cerca').includes(UUID_B));
  assert.ok(!h.html('#resultats-cerca').includes(UUID_A));
});
test('Legacy secondary candidates cannot overwrite a later SIF search', () => {
  const h = harness(); h.search().resolve(searchResult());
  h.last('consultaUsuarisFacturaRelacionada.php').resolve('#A1|B2');
  const old = h.last('mostrarTaulaUsuaris2.php');
  h.search({ factNum: 'B' }).resolve(searchResult([invoice(UUID_B, 'B')]));
  old.resolve('STALE CANDIDATES');
  assert.ok(!h.html('#resultats-cerca').includes('STALE CANDIDATES'));
  assert.ok(h.html('#resultats-cerca').includes(UUID_B));
});
test('Two sort requests in one search keep the last selection', () => {
  const h = harness(); h.context.mostraLlistatUsuaris('A1|B2', 'cog', 1);
  const a = h.last('mostrarTaulaUsuaris2.php');
  h.context.mostraLlistatUsuaris('A1|B2', 'nom', 0);
  const b = h.last('mostrarTaulaUsuaris2.php'); b.resolve('LATEST SORT'); a.resolve('STALE SORT');
  assert.equal(h.html('#resultats-cerca'), 'LATEST SORT');
});
test('Two legacy invoice requests in one search keep the last student', () => {
  const h = harness(); h.context.cercarUSuari('A1');
  const a = h.last('mostrarTotesFacturesUsuari_Factures.php');
  h.context.cercarUSuari('B2'); const b = h.last('mostrarTotesFacturesUsuari_Factures.php');
  b.resolve('<div id="totes-factures" class="regCursos">LATEST STUDENT</div>');
  a.resolve('<div id="totes-factures" class="regCursos">STALE STUDENT</div>');
  assert.ok(h.html('#resultats-cerca').includes('LATEST STUDENT'));
});
test('Late secondary failure does not replace a new result with an error', () => {
  const h = harness(); h.context.cercarUSuari('A1');
  const old = h.last('mostrarTotesFacturesUsuari_Factures.php');
  h.search().resolve(searchResult([invoice()])); old.reject();
  assert.equal(h.state.errors.length, 0);
});
test('SIF detail A cannot overwrite a newer SIF detail B', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A); const a = h.last('sifFactures.php');
  h.context.uc007MostrarFacturaSif(UUID_B); const b = h.last('sifFactures.php');
  b.resolve(view(invoice(UUID_B, 'LATEST DETAIL'))); a.resolve(view(invoice(UUID_A, 'STALE DETAIL')));
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes('LATEST DETAIL'));
  assert.ok(!h.html('#modalConsultaInformacio .modal-body').includes('STALE DETAIL'));
});
test('Late SIF detail failure does not show an obsolete error', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A); const a = h.last('sifFactures.php');
  h.context.uc007MostrarFacturaSif(UUID_B); h.last('sifFactures.php').resolve(view(invoice(UUID_B)));
  a.reject(); assert.equal(h.state.errors.length, 0);
});
test('Legacy detail and SIF detail share the last-selection boundary', () => {
  const h = harness(); h.context.mostrarModalConsultaInformacio('11');
  const a = h.last('mostraModalConsultaInformacio_Factures.php');
  h.context.uc007MostrarFacturaSif(UUID_B); h.last('sifFactures.php').resolve(view(invoice(UUID_B, 'LATEST SIF')));
  a.resolve('<section class="uc001-historical-readonly">STALE LEGACY</section>');
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes('LATEST SIF'));
});
test('SIF detail cannot overwrite a later legacy detail', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A); const a = h.last('sifFactures.php');
  h.context.mostrarModalConsultaInformacio('12');
  h.last('mostraModalConsultaInformacio_Factures.php').resolve('<section class="uc001-historical-readonly">LATEST LEGACY</section>');
  a.resolve(view(invoice(UUID_A, 'STALE SIF')));
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes('LATEST LEGACY'));
});
test('Starting a new search invalidates an outstanding detail', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A); const a = h.last('sifFactures.php');
  h.search().resolve(searchResult([invoice(UUID_B)])); a.resolve(view(invoice(UUID_A, 'STALE DETAIL')));
  assert.ok(!h.html('#modalConsultaInformacio .modal-body').includes('STALE DETAIL'));
});
test('Submitting an empty form invalidates the preceding outstanding search', () => {
  const h = harness().boot(); const old = h.search();
  h.trigger('#cercar-factura', 'click');
  old.resolve(searchResult([invoice(UUID_A, 'OBSOLETE')]));
  assert.equal(h.html('#resultats-cerca'), '');
  assert.equal(h.state.errors.length, 1);
});
test('Historical summary requests keep only the last summary', () => {
  const h = harness(); h.context.mostrarModalPrevisualitzaFactura('11');
  const a = h.last('mostraModalPrevFactura_Factures.php');
  h.context.mostrarModalPrevisualitzaFactura('12'); const b = h.last('mostraModalPrevFactura_Factures.php');
  b.resolve('<section class="uc001-historical-readonly">LATEST SUMMARY</section>');
  a.resolve('<section class="uc001-historical-readonly">STALE SUMMARY</section>');
  assert.ok(h.html('#modalPrevisualizaFactura .modal-body').includes('LATEST SUMMARY'));
});
test('Historical metadata GET contract stays intact', () => {
  const h = harness(); h.context.mostrarModalConsultaInformacio('11');
  assert.equal(h.last('mostraModalConsultaInformacio_Factures.php').options.method, 'GET');
  h.context.mostrarModalPrevisualitzaFactura('11');
  assert.equal(h.last('mostraModalPrevFactura_Factures.php').options.method, 'GET');
});

for (const [name, response] of [
  ['missing invoice', { ok: true }],
  ['wrong invoice UUID', view(invoice(UUID_B))],
  ['missing required array', (() => { const value = view(); delete value.lines; return value; })()],
  ['malformed list row', { ...view(), lines: ['not a row'] }],
  ['malformed core field', view(invoice(UUID_A, 'A', { estat_factura: { injected: true } }))]
]) test('View rejects ' + name + ' before rendering', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A);
  h.last('sifFactures.php').resolve(response);
  assert.equal(h.html('#modalConsultaInformacio .modal-body'), '');
  assert.equal(h.state.errors.length, 1);
});
test('Valid MINIMAL view does not need billing, totals or classification flags', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A);
  h.last('sifFactures.php').resolve(view());
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes(UUID_A));
  assert.equal(h.state.errors.length, 0);
});
test('Malformed search response is an error, never evidence of no SIF invoice', () => {
  const h = harness(); h.search().resolve({ ok: true });
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 1);
});
test('Invalid populated filter cannot be dropped to broaden a search', () => {
  const h = harness();
  h.context.uc007SifSearch({ dni: 'A1', email: '', factRel: 42, factNum: '' });
  assert.equal(h.endpoint('sifFactures.php').length, 0);
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 1);
});
test('An empty but incomplete SIF search cannot establish historical absence', () => {
  const h = harness(); h.search().resolve({ ...searchResult(), has_more: true });
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 1);
});
test('A valid empty ordinary search preserves historical read-only lookup', () => {
  const h = harness(); h.search().resolve(searchResult());
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 1);
});
test('SIF 503 never starts a historical fallback', () => {
  const h = harness(); h.search().reject(503, { error: 'Unavailable' });
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 1);
});
test('Disabled SIF marker does not start a historical fallback', () => {
  const h = harness(); h.search().resolve({ ...searchResult(), resolution: 'FEATURE_DISABLED' });
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 1);
});

test('Enrollment deep link sends the decimal string without numeric rounding', () => {
  const h = harness('#/enrollment/9007199254740993').boot();
  const payload = JSON.parse(h.last('sifFactures.php').options.data);
  assert.equal(payload.action, 'view_by_enrollment');
  assert.equal(payload.id_insc, '9007199254740993');
});
test('Largest signed 64-bit enrollment remains an exact string', () => {
  const h = harness('#/enrollment/9223372036854775807').boot();
  assert.equal(JSON.parse(h.last('sifFactures.php').options.data).id_insc, '9223372036854775807');
});
test('Enrollment VIEW reuses the canonical detail modal', () => {
  const h = harness('#/enrollment/123').boot();
  h.last('sifFactures.php').resolve({ ...view(), resolution: 'VIEW' });
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes(UUID_A));
  assert.equal(h.state.errors.length, 0);
});
test('Enrollment MULTIPLE uses the canonical selector and revalidates chosen UUID', () => {
  const h = harness('#/enrollment/123').boot();
  h.last('sifFactures.php').resolve({ ok: true, resolution: 'MULTIPLE',
    results: [invoice(UUID_A, 'A'), invoice(UUID_B, 'B')], count: 2 });
  assert.ok(h.html('#resultats-cerca').includes(UUID_B));
  h.trigger('#resultats-cerca', 'click', '.uc007-sif-info', { 'data-uuid': UUID_B });
  assert.deepEqual(JSON.parse(h.last('sifFactures.php').options.data), { action: 'view', uuid_factura: UUID_B });
  h.last('sifFactures.php').resolve(view(invoice(UUID_B, 'CHOSEN')));
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes('CHOSEN'));
});
test('Enrollment NO_SIF offers the existing historical document route without legacy AJAX', () => {
  const h = harness('#/enrollment/123').boot();
  h.last('sifFactures.php').resolve({ ok: true, resolution: 'NO_SIF', results: [] });
  assert.match(h.html('#resultats-cerca'), /factures-historiques\.php/);
  assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  assert.equal(h.state.errors.length, 0);
});
test('Enrollment FEATURE_DISABLED and unknown resolution never become success', () => {
  for (const resolution of ['FEATURE_DISABLED', 'UNEXPECTED']) {
    const h = harness('#/enrollment/123').boot();
    h.last('sifFactures.php').resolve({ ...searchResult(), resolution });
    assert.equal(h.state.errors.length, 1);
    assert.equal(h.endpoint('consultaUsuarisFacturaRelacionada.php').length, 0);
  }
});
test('Enrollment MULTIPLE cannot silently discard has_more', () => {
  const h = harness('#/enrollment/123').boot();
  h.last('sifFactures.php').resolve({ ok: true, resolution: 'MULTIPLE',
    results: [invoice(UUID_A), invoice(UUID_B)], count: 2, has_more: true });
  assert.equal(h.state.errors.length, 1);
  assert.equal(h.html('#resultats-cerca'), '');
});
for (const [name, fragment] of [
  ['zero', '#/enrollment/0'], ['negative', '#/enrollment/-1'],
  ['exponent', '#/enrollment/1e3'], ['overflow', '#/enrollment/9223372036854775808'],
  ['huge decimal', '#/enrollment/' + '9'.repeat(500)],
  ['bad encoding', '#/enrollment/%E0%A4%A'], ['extra segment', '#/enrollment/123/456'],
  ['bad UUID', '#/uuid/not-a-uuid']
]) test('Invalid deep link ' + name + ' issues no SIF or historical request', () => {
  const h = harness(fragment).boot();
  assert.equal(h.requests.length, 1);
  assert.equal(h.state.errors.length, 1);
});
test('Legacy encoded UUID deep link stays compatible', () => {
  const h = harness('#/uuid/' + UUID_A.replaceAll('-', '%2D')).boot();
  const payload = JSON.parse(h.last('sifFactures.php').options.data);
  assert.equal(payload.criteria.uuid_factura, UUID_A);
});
test('Modal adapter reproduces Bootstrap rejecting show during a fade hide transition', () => {
  const h = harness(); const modal = h.$('#modalConsultaInformacio');
  modal.addClass('fade').modal('show'); h.finishTransitions();
  modal.modal('hide').modal('show'); h.finishTransitions();
  assert.equal(h.modalState('#modalConsultaInformacio').modalShown, false);
  assert.equal(h.modalState('#modalConsultaInformacio').ignoredModalActions, 1);
});
test('Canonical page keeps all five read-flow modals free of asynchronous fade', () => {
  const h = harness();
  for (const id of ['modalLoading', 'modalErrors', 'modalSuccess', 'modalConsultaInformacio', 'modalPrevisualizaFactura']) {
    assert.ok(h.$('#' + id).hasClass('modal'), 'Missing actual page modal ' + id);
    assert.equal(h.$('#' + id).hasClass('fade'), false, 'Unsafe transition in ' + id);
  }
});
test('A fast second detail remains visible under the actual page modal contract', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A);
  h.last('sifFactures.php').resolve(view(invoice(UUID_A))); h.finishTransitions();
  h.context.uc007MostrarFacturaSif(UUID_B);
  h.last('sifFactures.php').resolve(view(invoice(UUID_B))); h.finishTransitions();
  assert.equal(h.modalState('#modalConsultaInformacio').modalShown, true);
  assert.equal(h.modalState('#modalLoading').modalShown, false);
  assert.ok(h.html('#modalConsultaInformacio .modal-body').includes(UUID_B));
});
test('A fast successful read does not leave the loading dialog stuck open', () => {
  const h = harness(); h.context.uc007MostrarFacturaSif(UUID_A);
  h.last('sifFactures.php').resolve(view()); h.finishTransitions();
  assert.equal(h.modalState('#modalLoading').modalShown, false);
  assert.equal(h.modalState('#modalConsultaInformacio').modalShown, true);
});

const passed = results.filter(result => result.status === 'PASS').length;
const failed = results.length - passed;
console.log(JSON.stringify({ scope: 'UC007_CANONICAL_QUERY_UI_SYNTHETIC', node: process.version,
  source: sourcePath, source_blob: blobHash(source), page: pagePath, page_blob: blobHash(page), passed, failed, tests: results,
  limitations: ['JQUERY_DOM_ADAPTER_WITH_BOOTSTRAP_MODAL_TRANSITION_MODEL', 'NO_BROWSER', 'NO_NETWORK', 'NO_PHP', 'NO_DB',
    'NO_UC005_MUTATIONS', 'NO_UC080_DELIVERY_OR_DEFERRED_SUITES'] }, null, 2));
process.exitCode = failed === 0 ? 0 : 1;
