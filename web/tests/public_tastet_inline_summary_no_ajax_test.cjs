#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'public/js1619773569/prisma-resum.js'), 'utf8');
const layout = fs.readFileSync(path.join(root, 'app/inc/PublicTastetsOriginalLayout.php'), 'utf8');
new Function(js);
assert(layout.includes('PublicPrismaSummary::renderHtml($model, $code)'),
  'only existing shared renderer creates the inline HTML');
assert(layout.includes("is_file($rendererFile)"), 'missing renderer never causes fatal require');
assert(layout.includes("'</div></div></div></main>' . $inlineSummary"),
  'summary modal lives outside page content and before footer');
assert(!layout.slice(0, 400).includes("require_once __DIR__ . '/PublicPrismaSummary.php'"),
  'no unguarded PHP include');

let requests = 0;
const listeners = {}, appended = [], flags = new Set();
class MockElement {
  constructor(kind) {
    this.kind = kind;
    this.dataset = kind === 'modal' ? {summaryKind: 'course'} : {};
    this.id = kind === 'modal' ? 'veure_tastet_CURS-123' : '';
    this.style = {};
    this.attrs = {};
    this.isConnected = true;
    this.classList = {
      contains: name => kind === 'modal'
        ? name === 'prisma-summary-modal' || flags.has(name)
        : kind === 'image' ? name === 'tastet-course-image-link' : false,
      add: name => flags.add(name),
      remove: name => flags.delete(name)
    };
  }
  closest(selector) {
    if (selector === '.tastet-course-preview-trigger') return this.kind === 'trigger' ? this : null;
    return null;
  }
  getAttribute(name) { return name === 'data-codi' ? 'CURS-123' : null; }
  querySelector() { return null; }
  setAttribute(k, v) { this.attrs[k] = v; }
  removeAttribute(k) { delete this.attrs[k]; }
  focus() {}
}
const modal = new MockElement('modal');
const trigger = new MockElement('trigger');
const bodyFlags = new Set();
const doc = {
  activeElement: trigger,
  getElementById(id) { return id === modal.id ? modal : null; },
  addEventListener(name, fn) { listeners[name] = fn; },
  createElement(tag) { return {className: tag, remove() {}}; },
  body: {
    appendChild(node) { appended.push(node); },
    classList: {add(k) { bodyFlags.add(k); }, remove(k) { bodyFlags.delete(k); }}
  }
};
const win = {location: {hostname: 'web-dev.prisma.cat'},
  matchMedia() { return {matches: true}; }};
async function mockFetch() { requests++; throw new Error('Unexpected AJAX for preloaded summary'); }
new Function('window','document','Element','fetch','DOMParser',js)(
  win, doc, MockElement, mockFetch, class {}
);
(async () => {
  let prevented = false;
  listeners.click({target: trigger, preventDefault() { prevented = true; }});
  await new Promise(resolve => setImmediate(resolve));
  assert(prevented, 'tastet preview intercepted');
  assert.equal(requests, 0, 'preloaded modal never requires AJAX');
  assert.equal(modal.style.display, 'block', 'modal shown');
  assert(flags.has('show'), 'Bootstrap fallback state present');
  assert(bodyFlags.has('modal-open'), 'body has modal-open class');
  assert.equal(appended.length, 1, 'only backdrop is appended');
  console.log('Preloaded tastet summary opens without AJAX (mocked DOM) PASS');
})().catch(e => {console.error(e); process.exitCode = 1;});
