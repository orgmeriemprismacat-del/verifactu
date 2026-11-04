#!/usr/bin/env node
'use strict';
// Exercise contact AJAX behavior with an in-memory DOM and mocked fetch.
// No browser navigation, database, SMTP, remote network or user data.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const file = path.resolve(__dirname, '../public/js1619773569/contacte-form.js');
const source = fs.readFileSync(file, 'utf8');
const token = 'a'.repeat(64);
const rotated = 'b'.repeat(64);

function setup(responseHandler) {
  const requests = [];
  const classes = () => ({add() {}, remove() {}, toggle() {}});
  const submit = {disabled: false, removeAttribute() {}};
  const csrf = {value: token};
  const controls = Object.fromEntries([
    ['name', 'Núria Prova'],
    ['email', 'prova@example.org'],
    ['telf', '678 123 687'],
    ['message', 'Consulta de prova']
  ].map(([id, value]) => [id, {
    value, checkValidity: () => true, handlers: {},
    addEventListener(type, cb) { this.handlers[type] = cb; },
    setAttribute() {}, removeAttribute() {}
  }]));
  const modal = () => ({
    style: {}, classList: classes(),
    setAttribute() {}, removeAttribute() {},
    querySelector: () => ({focus() {}})
  });
  const elements = {
    modalSuccess: {...modal(), id: 'modalSuccess'}, modalErrors: modal(), modalCorreuValid: modal(),
    modalSuccessTitle: {textContent: ''},
    modalSuccessBody: {textContent: ''},
    modalErrorsBody: {textContent: ''}
  };
  const form = {
    action: 'https://web-dev.prisma.cat/contacte',
    noValidate: false, handlers: {}, attributes: {}, resets: 0,
    addEventListener(type, handler) {this.handlers[type] = handler;},
    setAttribute(key, value) {this.attributes[key] = value;},
    removeAttribute(key) {delete this.attributes[key];},
    querySelector(key) {
      if (key === '#form_enviar_dades') return submit;
      if (key === 'input[name="csrf_token"]') return csrf;
      return key.startsWith('#') ? (controls[key.slice(1)] || null) : null;
    },
    querySelectorAll() {return [];},
    reset() {
      this.resets++;
      csrf.value = token;
      Object.values(controls).forEach(control => {control.value = '';});
    }
  };
  const closeSuccessButton = {
    handlers: {},
    addEventListener(type, handler) {this.handlers[type] = handler;},
    closest() {return elements.modalSuccess;}
  };
  const document = {
    readyState: 'complete',
    getElementById(key) {return key === 'contacte-form' ? form : (elements[key] || null);},
    querySelectorAll(selector) {
      return selector === '[data-contact-modal-close]' ? [closeSuccessButton] : [];
    },
    addEventListener() {}
  };
  function FormDataStub() {
    return [...Object.entries(controls).map(([id, value]) => [id, value.value]),
      ['comprovaSpam', ''], ['csrf_token', csrf.value]];
  }
  const fetch = async (url, options) => {
    requests.push({url, options});
    return responseHandler(requests.length);
  };
  vm.runInNewContext(source, {
    window: {jQuery: null}, document, fetch,
    FormData: FormDataStub, URLSearchParams
  }, {filename: file});

  const send = async () => {
    const event = {
      currentTarget: form, prevented: false,
      preventDefault() {this.prevented = true;}
    };
    await form.handlers.submit(event);
    assert.equal(event.prevented, true, 'XHR always prevents a full-page POST');
  };
  return {send, requests, form, submit, csrf, controls, elements,
    closeSuccess() {closeSuccessButton.handlers.click();}};
}
function json(ok, body) {
  return {
    ok, headers: {get: () => 'application/json; charset=utf-8'},
    json: async () => body
  };
}
(async () => {
  const success = setup(async () => json(true, {
    ok: true, code: 'MOCK_NOT_SENT',
    message: 'Validació de prova correcta. No s’ha enviat cap correu.',
    csrf_token: rotated
  }));
  await success.send();
  assert.equal(success.requests.length, 1);
  assert.equal(success.requests[0].url, success.form.action);
  assert.equal(success.requests[0].options.method, 'POST');
  assert.equal(success.requests[0].options.credentials, 'same-origin');
  assert.equal(success.requests[0].options.mode, 'same-origin');
  assert.equal(success.requests[0].options.redirect, 'error');
  assert.equal(success.requests[0].options.headers.Accept, 'application/json');
  assert.equal(success.requests[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
  assert.match(success.requests[0].options.body, /csrf_token=a{64}/);
  assert.match(success.requests[0].options.body, /prova%40example.org/);
  assert.ok(!success.requests[0].url.includes('?'), 'No personal data in URL');
  assert.equal(success.elements.modalSuccess.style.display, 'block');
  assert.equal(success.elements.modalSuccessTitle.textContent, 'Validació de prova');
  assert.match(success.elements.modalSuccessBody.textContent, /No s’ha enviat cap correu/);
  assert.equal(success.form.resets, 0, 'Original form remains filled until success modal closes');
  assert.equal(success.csrf.value, rotated);
  await success.send();
  assert.equal(success.requests.length, 1, 'Pending success modal blocks another POST');
  success.closeSuccess();
  assert.equal(success.form.resets, 1, 'Closing success modal resets fields');
  assert.equal(success.csrf.value, rotated, 'Form reset preserves rotated CSRF');
  assert.equal(success.submit.disabled, false);

  const failure = setup(async () => json(false, {
    ok: false, code: 'WEB_CONTACT_CSRF_REJECTED',
    message: 'La sessió de la consulta ha caducat.'
  }));
  await failure.send();
  assert.equal(failure.elements.modalErrors.style.display, 'block');
  assert.equal(failure.elements.modalErrorsBody.textContent,
    'La sessió de la consulta ha caducat.');
  assert.equal(failure.form.resets, 0, 'Do not lose form fields after server error');
  assert.equal(failure.submit.disabled, false);

  let unblock;
  const pending = new Promise(resolve => {unblock = resolve;});
  const double = setup(() => pending);
  const first = double.send();
  const second = double.send();
  assert.equal(double.requests.length, 1, 'No duplicate concurrent POST');
  unblock(json(true, {
    ok: true, code: 'MOCK_NOT_SENT', message: 'Validació correcta.',
    csrf_token: rotated
  }));
  await Promise.all([first, second]);
  assert.equal(double.submit.disabled, false);
  assert.equal(double.form.attributes['aria-busy'], undefined);

  const noTransport = setup(async () => {throw new Error('network offline');});
  await noTransport.send();
  assert.equal(noTransport.elements.modalErrors.style.display, 'block');
  assert.equal(noTransport.form.resets, 0);
  assert.equal(noTransport.requests.length, 1, 'Do not resend after network error');

  console.log('WEB contact AJAX DOM: PASS (modal/no reload/errors/CSRF/double submit)');
})().catch(error => {console.error(error); process.exitCode = 1;});
