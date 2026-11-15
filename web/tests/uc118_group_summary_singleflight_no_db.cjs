#!/usr/bin/env node
'use strict';
// UC118 browser proof of a 409 race fix: no group participants, PHP session,
// database, SMTP, payment, IDPAG or registration is created.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');
const js = fs.readFileSync(sourcePath(path.join(
  __dirname, '..', 'js1619773569', 'mostrarDescompteGrup.min.js'
)), 'utf8');
const start = js.indexOf('function mostrarPagina() {');
const end = js.indexOf('// Display a usable message', start);
assert.ok(start >= 0 && end > start, 'real group navigation handler must be available');
const navigator = js.slice(start, end);
assert.match(js, /if \(!grupResumVigent \|\| grupResumEnCurs \|\| grupResumPendent\)/,
  'submission must block pending or superseded GET summaries');
assert.match(navigator, /requestPagina5\.always\(function\(\) \{/,
  'read-only GETs must be serialized, never overlapped');

function harness() {
  const requests = [];
  const rendered = [];
  const errors = [];
  const fields = {
    '.cntPage #uc118_quote_token': 'a'.repeat(64),
    '.cntPage #uc091_quote_token': 'e30.' + 'b'.repeat(43)
  };
  function $(selector) {
    return {
      length: selector === '.cntPage #uc118_confirmar_oferta' ? 1 : 0,
      on() { return this; },
      val() { return fields[selector] || ''; },
      html(value) {
        if (arguments.length) rendered.push(value);
        return this;
      },
      fadeIn() { return this; },
      animate() { return this; }
    };
  }
  $.ajax = data => {
    const call = {
      data, ok: null, ko: null, finish: null,
      done(fn) {this.ok = fn; return this;},
      fail(fn) {this.ko = fn; return this;},
      always(fn) {this.finish = fn; return this;},
      resolve(html) {
        assert.ok(this.ok && this.finish);
        this.ok(html);
        this.finish();
      },
      reject(status) {
        assert.ok(this.ko && this.finish);
        this.ko({status}, 'error', 'test failure');
        this.finish();
      }
    };
    requests.push(call);
    return call;
  };
  const ctx = vm.createContext({
    $, console: {log() {}},
    removeEvents() {},
    mostrarModalError: message => errors.push(message),
    enviamentPubli() {},
    pagina: 5,
    grupConsultaEnCurs: false,
    grupFormCsrf: 'f'.repeat(64),
    codiCurs: 'TEST',
    numAlumnesGrup: 3,
    tipusInsc: 'grup',
    dates: 'test',
    conegut: 'test',
    any: 2026,
    edicio: '11',
    emailPersonaContacte: 'qa@example.invalid',
    grupResumErrorPendent: ''
  });
  const init = [
    "let grupAltaEstat = 'IDLE';",
    "let grupAltaRecuperacio = null;",
    "let grupResumEnCurs = false;",
    "let grupResumPendent = false;",
    "let grupResumVigent = false;"
  ].join('\n');
  vm.runInContext(init + '\n' + navigator, ctx, {timeout: 1000});
  const state = () => vm.runInContext(
    '({inFlight:grupResumEnCurs, pending:grupResumPendent, valid:grupResumVigent})',
    ctx
  );
  return {requests, rendered, errors, state, show:() => vm.runInContext('mostrarPagina()', ctx), ctx};
}

const rapid = harness();
rapid.show();
rapid.show();
assert.equal(rapid.requests.length, 1, 'two rapid requests must not overlap');
assert.equal(rapid.state().pending, true);
rapid.requests[0].resolve('<p>stale response</p>');
assert.equal(rapid.requests.length, 2, 'one queued refresh starts after first settles');
assert.equal(rapid.rendered.length, 0, 'superseded quote cannot be rendered');
assert.equal(rapid.state().valid, false, 'stale quote cannot authorize submission');
rapid.requests[1].resolve('<p>fresh response</p>');
assert.deepEqual(rapid.rendered, ['<p>fresh response</p>']);
assert.equal(rapid.state().valid, true, 'latest server bearer is required');
assert.equal(rapid.requests[1].data.method, 'GET');
assert.equal(rapid.errors.length, 0);

const dropped = harness();
dropped.show();
dropped.ctx.pagina = 4;
dropped.requests[0].resolve('<p>return arrived after back</p>');
assert.equal(dropped.rendered.length, 0, 'back navigation discards late HTML');
assert.equal(dropped.state().valid, false);

const firstError = harness();
firstError.show();
firstError.show();
firstError.requests[0].reject(409);
assert.equal(firstError.requests.length, 2, 'failed first GET still drains queued preview');
assert.equal(firstError.errors.length, 0, 'superseded failure does not interrupt current page');
firstError.requests[1].resolve('<p>latest</p>');
assert.equal(firstError.state().valid, true);

console.log('UC118 group summary serialized GET: PASS (3 synthetic browser scenarios, no DB or enrollment)');
