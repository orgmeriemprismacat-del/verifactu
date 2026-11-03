#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(path.join(root, 'public/js1619773569/prisma-resum.js'), 'utf8');
const layout = fs.readFileSync(path.join(root, 'app/inc/PublicTastetsOriginalLayout.php'), 'utf8');
const css = fs.readFileSync(path.join(root, 'public/css1619773569/tastets-compat.css'), 'utf8');
new Function(js);
for (const expected of [
  'curs-bescanvia-overlay',
  'curs-regal-boto-tastet',
  'Mostra’n un resum',
  'tastet-course-preview-trigger',
  'El ',
  ' tutoritzar:',
  '/js1619773569/prisma-resum.js?ver=4'
]) assert(layout.includes(expected), 'missing original course block: ' + expected);
assert(!layout.includes('Entorn de proves: el formulari'), 'not an original public message');
assert(!layout.includes('tastet-course-info-link'), 'invented course link removed');
assert(css.includes(':focus-within .curs-regal-boto-tastet'), 'keyboard overlay visible');

const requests = [], listeners = {}, feedback = [];
let desktop = true;
const course = {
  feedback: null,
  querySelector(selector) {
    return selector === '.prisma-summary-feedback' ? this.feedback : null;
  },
  appendChild(node) { this.feedback = node; feedback.push(node); }
};
class ElementMock {
  constructor(kind) {
    this.kind = kind;
    this.parentElement = null;
    this.classList = {
      contains: (name) => kind === 'photo' && name === 'tastet-course-image-link'
    };
  }
  closest(selector) {
    if (selector === '.tastet-course-preview-trigger') return this;
    if (selector === '.prisma-related-course,.prisma-course,.tastet-related-course') return course;
    return null;
  }
  getAttribute(name) { return name === 'data-codi' ? 'COURSE108' : null; }
}
const photo = new ElementMock('photo');
const button = new ElementMock('button');
const doc = {
  addEventListener(name, fn) { listeners[name] = fn; },
  getElementById() { return null; },
  createElement(tag) {
    assert.equal(tag, 'p');
    const node = {
      className: '', textContent: '', attrs: {},
      classList: {contains(label) { return label === 'prisma-summary-feedback'; }},
      setAttribute(key, value) { this.attrs[key] = value; },
      remove() { if (course.feedback === this) course.feedback = null; }
    };
    return node;
  }
};
const win = {
  location: {hostname: 'web-dev.prisma.cat'},
  matchMedia() { return {matches: desktop}; }
};
const fetch = async url => { requests.push(url); return {ok: false, status: 503}; };
new Function('window', 'document', 'Element', 'fetch', 'DOMParser', js)(
  win, doc, ElementMock, fetch, class {}
);
function click(target, expectedPrevention) {
  let prevented = false;
  listeners.click({target, preventDefault() { prevented = true; }});
  assert.equal(prevented, expectedPrevention, 'correct link fallback or modal');
}
const tick = () => new Promise(done => setImmediate(done));
(async () => {
  click(button, true);
  await tick();
  assert.equal(requests.length, 1);
  const query = new URL(requests[0], 'https://web-dev.prisma.cat');
  assert.equal(query.pathname, '/ajax/mostrar_tastet.php');
  assert.equal(query.searchParams.get('codi'), 'COURSE108');
  assert.equal(query.searchParams.get('tipus'), '0');
  assert.equal(query.searchParams.get('scope'), 'catalog');
  assert.match(feedback[0].textContent, /HTTP 503/);
  assert.equal(feedback[0].attrs.role, 'status');

  click(photo, true);
  await tick();
  assert.equal(requests.length, 2, 'desktop photo opens generic preview');
  desktop = false;
  click(photo, false);
  assert.equal(requests.length, 2, 'mobile photo keeps normal href navigation');

  win.location.hostname = 'www.prisma.cat';
  click(button, false);
  assert.equal(requests.length, 2, 'no intercept outside WEB-DEV');
  console.log('Tastets original preview via shared summary PASS (mocked DOM)');
})().catch(err => { console.error(err); process.exitCode = 1; });
