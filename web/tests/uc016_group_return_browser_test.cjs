'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

const source = fs.readFileSync(
  sourcePath(require('node:path')).join(__dirname, '../js1619773569/pay-group-return.js'), 'utf8'
);
let passes = 0;
async function scenario(query, status = 'CONFIRMED', host = 'pay-dev.prisma.cat') {
  const title = { textContent: 'Initial' };
  const message = { textContent: 'Initial' };
  const children = [];
  const listeners = {};
  const panel = {
    querySelector(q) { return q === 'h1' ? title : q === 'p' ? message : null; },
    appendChild(child) { children.push(child); }
  };
  let fetches = [], reads = 0;
  const root = {
    location: {hostname: host, search: query},
    document: {
      getElementById(id) { return id === 'pay-course-return-status' ? panel : null; },
      createElement(tag) {
        return {
          tag, textContent: '', hidden: false, disabled: false,
          addEventListener(type, callback) { this.events = {[type]: callback}; }
        };
      }
    },
    AbortController, setTimeout: () => 1, clearTimeout: () => {},
    addEventListener(event, callback) { listeners[event] = callback; },
    fetch(url, options) {
      fetches.push({url, options}); reads++;
      const state = reads > 1 ? 'CONFIRMED' : status;
      return Promise.resolve({
        ok: true, status: 200,
        json: async () => ({ok: true, payment: {
          status: state, document_status: 'NOT_CHECKED'
        }})
      });
    }
  };
  vm.runInNewContext(source, {window: root, URLSearchParams}, {timeout: 1000});
  await new Promise(setImmediate);
  return {title, message, children, fetches, listeners};
}
(async () => {
  const view = 'a'.repeat(32);
  const live = await scenario('?groupview=' + view);
  assert.equal(live.fetches.length, 1); passes++;
  assert.equal(live.fetches[0].url, '/ajax/consultar_estat_pagament_grup.php?groupview=' + view); passes++;
  assert.equal(live.fetches[0].options.method, 'GET'); passes++;
  assert.equal(live.fetches[0].options.credentials, 'same-origin'); passes++;
  assert.equal(live.title.textContent, 'El pagament s’ha registrat correctament'); passes++;
  assert.equal(live.message.textContent, 'Hem rebut correctament el teu pagament.'); passes++;
  assert.ok(!/DS_ORDER|IDPAG|DNI|UUID_FACTURA/.test(live.fetches[0].url)); passes++;
  assert.equal(live.children[0].textContent, 'Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.'); passes++;
  assert.equal(live.children[0].hidden, false); passes++;

  const pending = await scenario('?groupview=' + view, 'PENDING');
  assert.equal(pending.children[0].hidden, true, 'No email notice while PENDING'); passes++;
  const rejected = await scenario('?groupview=' + view, 'REJECTED');
  assert.equal(rejected.children[0].hidden, true, 'No email notice for REJECTED'); passes++;

  const unknown = await scenario('');
  assert.equal(unknown.fetches.length, 0); passes++;
  const course = await scenario('?view=' + view);
  assert.equal(course.fetches.length, 0); passes++;
  const both = await scenario('?view=' + view + '&groupview=' + view);
  assert.equal(both.fetches.length, 0); passes++;
  const duplicated = await scenario('?groupview=' + view + '&groupview=' + 'b'.repeat(32));
  assert.equal(duplicated.fetches.length, 0); passes++;
  const malformed = await scenario('?groupview=' + '1%27OR%201');
  assert.equal(malformed.fetches.length, 0); passes++;
  const wrongHost = await scenario('?groupview=' + view, 'CONFIRMED', 'www.prisma.cat');
  assert.equal(wrongHost.fetches.length, 0); passes++;

  const review = await scenario('?groupview=' + view, 'REVIEW');
  assert.match(review.title.textContent, /en revisió/); passes++;
  assert.equal(review.children[0].hidden, true, 'No email notice for REVIEW'); passes++;
  assert.equal(review.children[1].hidden, false); passes++;
  review.children[1].events.click();
  await new Promise(setImmediate);
  assert.equal(review.fetches.length, 2); passes++;
  assert.equal(review.title.textContent, 'El pagament s’ha registrat correctament'); passes++;
  assert.equal(review.children[0].hidden, false, 'Email notice appears after reconciliation'); passes++;
  assert.ok(review.fetches.every(v => v.options.method === 'GET')); passes++;
  console.log('UC-016 GRUP browser return: PASS ' + passes + ' / FAIL 0');
})().catch(error => {console.error(error); process.exitCode = 1;});
