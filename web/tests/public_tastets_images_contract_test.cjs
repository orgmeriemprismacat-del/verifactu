#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'public/js1619773569/tastets-images.js'), 'utf8');
const css = fs.readFileSync(path.join(root, 'public/css1619773569/tastets-compat.css'), 'utf8');
assert.ok(css.includes('.tastets-page .tastet-card-hit-area'), 'whole-card clickable area');
assert.ok(css.includes('.tastets-page .tastet-enrol-link::before'), 'hover bounded to enrollment CTA');
assert.ok(css.includes('.tastets-page .tastet-related-course .curs-bescanvia'),
  'original related course layout');
const manifest = JSON.parse(fs.readFileSync(path.resolve(root, '../sif/config/pay-domain-deployment.json'), 'utf8'));
for (const file of [
  'inc/PublicTastetsOriginalLayout.php',
  'css1619773569/blocTastet.min.css',
  'css1619773569/tastet.min.css',
  'css1619773569/tastets.min.css',
  'css1619773569/tastets-compat.css',
  'js1619773569/tastets-images.js'
]) {
  assert.ok(manifest.webRuntimeFiles.includes(file), 'missing FTP manifest dependency: ' + file);
}
const layout = fs.readFileSync(path.join(root, 'app/inc/PublicTastetsOriginalLayout.php'), 'utf8');
assert.ok(layout.includes('tastet-card-hit-area'), 'PHP surface link');
assert.ok(layout.includes('/inscripcions/tastets/'), 'original GET enrollment navigation');
assert.ok(layout.includes('curs-bescanvia d-flex'), 'PHP original course card');
assert.ok(layout.includes('tastet-enrol-link'), 'scoped CTA');
assert.ok(!layout.includes('Entorn de proves: el formulari'), 'no invented warning under CTA');
assert.ok(!layout.includes('tastet-course-info-link'), 'no invented course-info button');
assert.ok(layout.includes('Mostra’n un resum'), 'original preview overlay');
assert.ok(layout.includes('curs-regal-boto-tastet'), 'original overlay class');
assert.ok(layout.includes('El ') && layout.includes(' tutoritzar: '),
  'original course tutor label');
assert.ok(layout.includes('prisma-resum.js?ver=5'), 'shared summary script reused');
const sharedSummary = fs.readFileSync(path.join(root, 'public/js1619773569/prisma-resum.js'), 'utf8');
assert.ok(sharedSummary.includes("target.closest('.tastet-course-preview-trigger')"),
  'shared controller handles tastets without a second modal');
assert.ok(sharedSummary.includes("open(courseCode, '0', 'catalog', tastetPreview)"),
  'shared summary uses the same course scope');

const readModel = fs.readFileSync(path.join(root, 'app/inc/PublicTastetsReadOnlyPage.php'), 'utf8');
assert.ok(readModel.includes('[], // index 16: nivells calculats'), 'stable model: levels at index 16');
assert.ok(readModel.includes('(string) $courseShortDescription, (string) $courseHours'),
  'stable model: course data after levels');
assert.ok(readModel.includes('count($row), [2, 17, 19, 20]'),
  'read-model accepts course rows with optional tutors');
assert.ok(readModel.includes('readCourseTutors('), 'detail reads the original tutor list');



let placeholder = null;
const warnings = [];
const listeners = {};
class FakeImage {
  constructor() {
    this.attributes = {
      src: '/img_cursos/missing.jpg',
      'data-tastet-fallbacks': 'https://evil.test/a.jpg|/img/recovered.jpg|/img/tastets.png'
    };
    this.src = this.attributes.src;
    this.currentSrc = this.src;
    this.alt = 'Tastet d’exemple';
    this.complete = true;
    this.naturalWidth = 0;
    this.dataset = {};
  }
  matches(selector) { return selector === 'img[data-tastet-fallbacks]'; }
  getAttribute(name) { return this.attributes[name] || ''; }
  setAttribute(name, value) { this.attributes[name] = value; if (name === 'src') this.src = value; }
  closest(tag) {
    return tag === 'picture' ? { replaceWith(node) { placeholder = node; } } : null;
  }
}
const image = new FakeImage();
const document = {
  readyState: 'complete',
  querySelectorAll(sel) { return sel === 'img[data-tastet-fallbacks]' ? [image] : []; },
  addEventListener(name, fn) { listeners[name] = fn; },
  createElement(tag) {
    assert.equal(tag, 'span');
    return {attributes: {}, setAttribute(name,value) { this.attributes[name] = value; }};
  }
};
vm.runInNewContext(source, {document, window: {console: {warn: (...x) => warnings.push(x)}},
  HTMLImageElement: FakeImage, Number, parseInt});
assert.equal(image.src, '/img/recovered.jpg', 'first safe local fallback');
listeners.error({target:image});
assert.equal(image.src, '/img/tastets.png', 'last local fallback');
listeners.error({target:image});
assert.equal(placeholder.attributes.role, 'img', 'accessible missing-image placeholder');
assert.equal(placeholder.attributes['aria-label'], 'Tastet d’exemple');
assert.equal(placeholder.textContent, 'Imatge no disponible');
assert.equal(warnings.length, 3, 'missing resources identifiable in browser');
assert.ok(!source.includes('fetch(') && !source.includes('XMLHttpRequest'), 'no network writing');
console.log('Tastets image fallback and layout contracts PASS (Node VM)');
