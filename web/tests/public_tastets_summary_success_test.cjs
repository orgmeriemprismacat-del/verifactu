#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'public/js1619773569/prisma-resum.js'), 'utf8');
new Function(js);

const events = {}, requests = [], appended = [];
const modal = {
  id: 'veure_tastet_COURSE108',
  dataset: {summaryKind: 'course'},
  attrs: {}, style: {},
  classList: {
    contains(name) { return name === 'prisma-summary-modal'; },
    add(name) { this.visible = name; },
    remove() { this.visible = ''; }
  },
  querySelector() { return null; },
  setAttribute(k, v) { this.attrs[k] = v; },
  removeAttribute(k) { delete this.attrs[k]; }
};
class MockElement {
  constructor() {
    this.classList = {contains() { return false; }};
    this.isConnected = false;
  }
  getAttribute(name) { return name === 'data-codi' ? 'COURSE108' : null; }
  closest(selector) {
    return selector === '.tastet-course-preview-trigger' ? this : null;
  }
}
const trigger = new MockElement();
const document = {
  addEventListener(event, fn) { events[event] = fn; },
  getElementById() { return null; },
  importNode(node) { return node; },
  createElement() { return {className: '', remove() {}}; },
  body: {
    appendChild(node) { appended.push(node); },
    classList: {add() {}, remove() {}}
  }
};
const window = {
  location: {hostname: 'web-dev.prisma.cat'},
  matchMedia() { return {matches: true}; }
};
const fetch = async url => {
  requests.push(url);
  return {ok: true, text: async () => '<div class="prisma-summary-modal"></div>'};
};
class DOMParser {
  parseFromString() {
    return {
      querySelector(selector) {
        return selector === '.prisma-summary-modal' ? modal : null;
      }
    };
  }
}
new Function('window','document','Element','fetch','DOMParser',js)(
  window, document, MockElement, fetch, DOMParser
);

(async () => {
  let prevented = false;
  events.click({target: trigger, preventDefault() { prevented = true; }});
  await new Promise(resolve => setImmediate(resolve));
  assert(prevented, 'button uses common modal rather than leaving page');
  assert.equal(requests.length, 1);
  const url = new URL(requests[0], 'https://web-dev.prisma.cat');
  assert.equal(url.pathname, '/ajax/mostrar_tastet.php');
  assert.equal(url.searchParams.get('codi'), 'COURSE108');
  assert.equal(url.searchParams.get('scope'), 'tastet');
  assert.equal(url.searchParams.get('tipus'), '0');
  assert.equal(modal.style.display, 'block', 'shared modal opens on valid HTML');
  assert.equal(modal.attrs['aria-modal'], 'true');
  assert.equal(appended.length, 2, 'only modal and backdrop appended');
  console.log('Tastets shared summary success path PASS (mocked DOM, no network)');
})().catch(error => { console.error(error); process.exitCode = 1; });
