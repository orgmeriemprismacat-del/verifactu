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
  vm.runInContext(String.raw