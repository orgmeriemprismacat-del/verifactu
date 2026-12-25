'use strict';

// Static, non-destructive release-gate regression for the composed UC-002 QA
// checkout. Never opens WEB/SIF connections or submits an actual payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const file = p => fs.readFileSync(path.join(root, p), 'utf8');

const oldGets = [
  'intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php',
  'intranet/app/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php'
];
const disabled = [
  'intranet/app/ajax/alumnes/efectuarPagament.php',
  'intranet/app/ajax/alumnes/uc002ModalConsulta.php',
  'intranet/app/ajax/alumnes/uc002ObservacionsPagament.php',
  'intranet/app/ajax/alumnes/buscarInfomacioPagament.php',
  'intranet/app/ajax/alumnes/mostrarModalInfoPag.php'
  // UC-058 receipt notification has a distinct owner. Its absence does not
  // prevent checking UC-002's economic and note-release barriers.
];

let count = 0;
const entry=file('intranet/app/pages/alumnes-pagaments.php');
assert(entry.indexOf('Uc002PaymentAccess::devEntryEnabled()')<entry.indexOf('Uc002PaymentAccess::open(true)'));
assert(entry.indexOf('Uc002PaymentAccess::open(true)')<entry.indexOf('Location: /facturacio/factures/crear-factura-manual/'));
assert.doesNotMatch(entry,/registerPayment|issueInvoice|efectuarPagament|applyCredit/);
count++;
for (const p of oldGets) {
  const text = file(p);
  assert.match(text, /http_response_code\(\s*410\s*\)/, p);
  assert.match(text, /'mutation_performed'\s*=>\s*false/, p);
  assert.doesNotMatch(text, /(?:->execute\s*\(|registerPayment|issueInvoice|mail\s*\()/i, p);
  count++;
}
for (const p of disabled) {
  const text = file(p);
  const guard = text.search(/http_response_code\(\s*503\s*\)/);
  assert.ok(guard >= 0 && guard < 800, p + ': missing unconditional 503');
  const stop = text.indexOf('return;', guard);
  const run = text.search(/^\s*(?:require|include)(?:_once)?\s*(?:\(|\s)/m);
  assert.ok(stop > guard && (run < 0 || stop < run), p + ': possible predispatch execution');
  count++;
}
const page = file('intranet/app/pages/alumnes-mostrar-alumne.php');
assert.match(page, /src="\/js\/alumnes-mostrar-alumne\.js\?ver=[^"]+"/);
assert.ok(page.indexOf('uc002-legacy-modal-guard.js') < page.indexOf('Uc002LegacyModalPageTag::render()'));
assert.match(page, /SIF_UC002_LEGACY_MODAL_READ_ENABLED/);
count++;
const consumer = file('intranet/public/js/uc002-legacy-modal-consumer.js');
assert.match(consumer, /method:\s*'POST'/);
assert.match(consumer, /isCurrent\(\)/);
assert.match(consumer, /uc002-consulta-readonly-dialog/);
assert.doesNotMatch(consumer, /guardar(?:Enviar)?DadesPagament_ConsultaInformacio\.php|efectuarPagament\.php/);
count++;
const guard = file('intranet/public/js/uc002-legacy-modal-guard.js');
assert.match(guard, /addEventListener\('click'/);
assert.match(guard, /addEventListener\('submit'/);
assert.match(guard, /stopImmediatePropagation/);
count++;
const notes = file('intranet/app/Uc002LegacyPaymentNoteRepository.php');
assert.match(notes, /HOLD_POLICY/);
assert.doesNotMatch(notes, /mail\s*\(/);
count++;
const payment = file('sif/src/Service/PaymentEnrollmentFundAllocationService.php');
assert.match(payment, /EXTERNAL_ALLOCATION/);
assert.match(payment, /idempotency_reused/);
count++;
console.log('UC-002 composed release fences: ' + count + ' groups PASS (STATIC ONLY)');
