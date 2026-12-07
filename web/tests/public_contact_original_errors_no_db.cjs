#!/usr/bin/env node
'use strict';
// Checks the original Contacte inline badge copy, widths, field event timing,
// modal summary and same-origin AJAX POST, without browser/DB/SMTP/network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const original = fs.readFileSync(path.resolve(
  __dirname, '../../codi-drive/web-actual/js1619773569/mostrarContacte.min.js'
), 'utf8');
const script = fs.readFileSync(path.resolve(
  __dirname, '../public/js1619773569/contacte-form.js'
), 'utf8');

function classList() {
  const cls = new Set();
  return {
    add(...values) {values.forEach(value => cls.add(value));},
    remove(...values) {values.forEach(value => cls.delete(value));},
    contains(value) {return cls.has(value);},
    toggle(value, on) {
      if (on === undefined) on = !cls.has(value);
      if (on) cls.add(value); else cls.delete(value);
    }
  };
}
function node() {
  return {
    textContent: '', style: {width: '', display: ''}, classList: classList(),
    attributes: {}, children: [], handlers: {},
    setAttribute(key, val) {this.attributes[key] = val;},
    removeAttribute(key) {delete this.attributes[key];},
    addEventListener(key, cb) {this.handlers[key] = cb;},
    replaceChildren(...parts) {this.children = parts;},
    append(...parts) {this.children.push(...parts);},
    appendChild(child) {this.children.push(child);},
    querySelector() {return {focus() {}};}
  };
}
function makeDOM() {
  const values = {
    name: 'Núria Prova',
    email: 'prova@example.org',
    telf: '678 123 687',
    message: 'Consulta de prova'
  };
  const controls = {};
  for (const [id, value] of Object.entries(values)) {
    controls[id] = node();
    controls[id].value = value;
    controls[id].checkValidity = function () {
      if (id === 'email') return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(this.value);
      return true;
    };
  }
  const errorIds = ['nom_erroni', 'correu_erroni', 'telf_erroni', 'message_erroni'];
  const elements = Object.fromEntries(errorIds.map(id => [id, node()]));
  for (const id of ['modalSuccess', 'modalErrors', 'modalCorreuValid',
    'modalSuccessTitle', 'modalSuccessBody', 'modalErrorsBody', 'modalCorreuValidBody']) {
    elements[id] = node();
  }
  const send = node();
  send.disabled = false;
  const csrf = {value: 'a'.repeat(64)};
  const form = node();
  form.action = 'https://web-dev.prisma.cat/contacte';
  form.querySelector = function (selector) {
    if (selector === '#form_enviar_dades') return send;
    if (selector === 'input[name="csrf_token"]') return csrf;
    if (selector.startsWith('#')) return controls[selector.slice(1)] || null;
    return null;
  };
  form.querySelectorAll = () => [];
  form.reset = function () {
    for (const [id, value] of Object.entries(values)) controls[id].value = value;
    this.resets = (this.resets || 0) + 1;
  };
  const document = {
    readyState: 'complete',
    getElementById(id) {return id === 'contacte-form' ? form : elements[id] || null;},
    createElement() {return node();},
    querySelectorAll() {return [];},
    addEventListener() {}
  };
  let sent = 0;
  const fetch = async (url, options) => {
    sent++;
    assert.equal(url, form.action);
    assert.equal(options.method, 'POST');
    return {
      ok: true,
      headers: {get: () => 'application/json'},
      json: async () => ({
        ok: true, code: 'MOCK_NOT_SENT',
        message: 'Validació de prova correcta. No s’ha enviat cap correu.',
        csrf_token: 'b'.repeat(64)
      })
    };
  };
  class FormDataStub {
    constructor() {
      return Object.entries(controls).map(([id, control]) => [id, control.value])
        .concat([['csrf_token', csrf.value], ['comprovaSpam', '']]);
    }
  }
  vm.runInNewContext(script, {
    window: {jQuery: null}, document, fetch,
    FormData: FormDataStub, URLSearchParams
  });
  const trigger = (id, type) => {
    assert.ok(controls[id].handlers[type], 'missing ' + type + ' handler for ' + id);
    controls[id].handlers[type]();
  };
  const submit = async () => {
    let prevented = false;
    await form.handlers.submit({
      currentTarget: form,
      preventDefault() {prevented = true;}
    });
    assert.ok(prevented, 'AJAX POST must never navigate');
  };
  return {trigger, submit, controls, elements, form, csrf,
    get requests() {return sent;}};
}
function badge(ctx, id, reason, width) {
  const span = ctx.elements[id];
  assert.equal(span.textContent, reason, 'specific inline error for ' + id);
  assert.equal(span.style.width, width, 'legacy error width for ' + id);
  assert.ok(span.classList.contains('erroni'), 'original CSS badge for ' + id);
}

(async () => {
  const ctx = makeDOM();
  assert.ok(original.includes('Llargada incorrecta'), 'original JS reference checked');
  assert.ok(original.includes('Camp obligatori'), 'original required copy checked');

  ctx.controls.name.value = '';
  ctx.trigger('name', 'blur');
  badge(ctx, 'nom_erroni', 'Camp obligatori', '115px');
  assert.equal(ctx.controls.name.attributes['aria-invalid'], 'true');
  ctx.trigger('name', 'focus');
  assert.equal(ctx.elements.nom_erroni.textContent, '');
  assert.ok(!ctx.elements.nom_erroni.classList.contains('erroni'));

  ctx.controls.email.value = 'mal-format';
  ctx.trigger('email', 'change');
  badge(ctx, 'correu_erroni', 'Correu electrònic no vàlid', '180px');
  ctx.controls.email.value = 'usuari<@example.org';
  ctx.trigger('email', 'blur');
  badge(ctx, 'correu_erroni', 'Caràcters no permesos', '170px');

  ctx.controls.telf.value = '12345';
  ctx.trigger('telf', 'blur');
  badge(ctx, 'telf_erroni', 'Llargada incorrecta', '130px');
  ctx.controls.telf.value = 'abc123456';
  ctx.trigger('telf', 'change');
  badge(ctx, 'telf_erroni', 'Caràcters no permesos', '160px');
  ctx.controls.telf.value = '678 123 687';
  ctx.trigger('telf', 'blur');
  assert.equal(ctx.elements.telf_erroni.textContent, '', 'valid phone clears badge');

  ctx.controls.message.value = '';
  ctx.trigger('message', 'blur');
  badge(ctx, 'message_erroni', 'Camp obligatori', '115px');

  ctx.controls.email.value = 'usuari@hotmail.com';
  ctx.trigger('email', 'focus');
  ctx.trigger('email', 'blur');
  badge(ctx, 'correu_erroni', 'Correu electrònic no vàlid', '180px');
  assert.equal(ctx.elements.modalCorreuValid.style.display, 'block',
    'legacy email provider warning modal');
  assert.match(ctx.elements.modalCorreuValidBody.textContent, /Yahoo!.*Hotmail/);

  await ctx.submit();
  assert.equal(ctx.requests, 0, 'No POST on invalid fields');
  assert.equal(ctx.elements.modalErrors.style.display, 'block',
    'original general error modal preserved');
  const list = ctx.elements.modalErrorsBody.children[1];
  assert.ok(list && list.children.some(item => item.textContent === 'Nom'));
  assert.ok(list.children.some(item => item.textContent === 'Correu electrònic'));
  assert.ok(list.children.some(item => item.textContent === 'Missatge'));

  ctx.controls.name.value = 'Núria Prova';
  ctx.controls.email.value = 'prova@example.org';
  ctx.controls.message.value = 'Consulta de prova';
  for (const id of ['name', 'email', 'telf', 'message']) ctx.trigger(id, 'blur');
  assert.ok(!ctx.elements.correu_erroni.classList.contains('erroni'));
  await ctx.submit();
  assert.equal(ctx.requests, 1, 'Valid form sends one POST only');
  assert.equal(ctx.elements.modalSuccess.style.display, 'block');
  assert.equal(ctx.csrf.value, 'b'.repeat(64), 'AJAX token rotated');
  assert.equal(ctx.elements.nom_erroni.textContent, '', 'success clears old badges');

  console.log('WEB contact original field errors: PASS (types/onblur/inline/modal/AJAX)');
})().catch(error => {console.error(error); process.exitCode = 1;});
