'use strict';
// node web/tests/course_document_preparation_browser_no_db.cjs
// Regressions for CURS documentary discounts (5-8); no network or DB writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '..');
const browser = fs.readFileSync(path.join(root, 'public/js1619773569/mostrarInscripcions.min.js'), 'utf8');
const form = fs.readFileSync(path.join(root, 'app/InscripcioCurs.php'), 'utf8');
const page = fs.readFileSync(path.join(root, 'public/pagina_inscripcions.php'), 'utf8');

const helper = browser.match(/function missatgeErrorPreparacioInscripcioCurs\(error, etapa\) \{[\s\S]*?\n\}/);
assert.ok(helper, 'pure preparation error classifier is present');
const ctx = {};
vm.runInNewContext(helper[0], ctx);
const message = ctx.missatgeErrorPreparacioInscripcioCurs;
assert.match(message(new Error('UC116_DOCUMENT_REQUIRED'), 'DOCUMENT_CHECK'), /CURS_DOCUMENT_INVALID/);
assert.match(message(new Error('UC020B_DOCUMENT_REQUIRED'), 'DOCUMENT_CHECK'), /PDF, JPG o PNG/);
assert.match(message(new TypeError('Failed to fetch dynamically imported module'), 'UC116_MODULE'),
  /CURS_DOCUMENT_MODULE_UNAVAILABLE/);
assert.match(message(new Error('test'), 'UC020B_MODULE'), /CURS_DOCUMENT_MODULE_UNAVAILABLE/);
assert.match(message(new Error('UC107_SECURE_BROWSER_REQUIRED'), 'UC107_PREPARE'),
  /CURS_BROWSER_PREPARATION_UNAVAILABLE/);
assert.match(message(new Error('Storage denied'), 'UC107_PREPARE'),
  /CURS_BROWSER_PREPARATION_UNAVAILABLE/);
assert.match(message(new Error('Failed to fetch dynamically imported module'), 'UC107_MODULE'),
  /CURS_PREPARE_UNAVAILABLE/);
const hostile = message(new Error('<img src=x onerror=alert(1)>'), 'OTHER');
assert.doesNotMatch(hostile, /<img|onerror|alert\(/);

const start = browser.indexOf('function validarFileCarnet() {');
const stop = browser.indexOf('function validarFileResguard()', start);
assert.ok(start >= 0 && stop > start, 'document validator present');
const validator = browser.slice(start, stop);
assert.ok(validator.includes('uc020bEvidenceUploadEnabled()'), 'pending upload is still separately gated');
assert.ok(validator.includes('else if (uc020bDocumentFile() === null)'), 'legacy path validates MIME/size before POST');
assert.ok(browser.includes('if (!(evidenceFile instanceof File) || evidenceFile.size < 1 || evidenceFile.size > 2097152'),
  'defensive pre-submit file check retained');
assert.ok(browser.includes("!['image/jpeg', 'image/png', 'application/pdf'].includes(evidenceFile.type)"),
  'UC116 MIME allowlist retained');
assert.ok(browser.includes("etapaPreparacio = 'UC116_MODULE'"), 'UC116 import stage marked');
assert.ok(browser.includes("etapaPreparacio = 'UC020B_MODULE'"), 'UC020b import stage marked');
assert.ok(browser.includes("etapaPreparacio = 'UC107_PREPARE'"), 'UC107 browser stage marked');
assert.ok(browser.includes('mostrarModalError(missatgeErrorPreparacioInscripcioCurs(error, etapaPreparacio))'),
  'safe classified modal replaces ambiguous error');
assert.ok(form.includes("accept='.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'"),
  'legacy file picker advertises accepted document formats');
assert.ok(form.includes('màxim 2 MB'), 'legacy user can see size restriction');
assert.ok(page.includes('20261105-course-document-preflight-1'), 'new JS is cache-busted');

console.log('CURS 5-8 document preparation: PASS (browser pure/static; no HTTP/DB)');
