'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * UC087: shared, authenticated PAY/Web fiscal-recipient max length promotion.
 * This is a static source contract only, NOT a PHP/browser/E2E test.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(sourcePath(path.join(root, rel)), 'utf8');

const web = read('web/inc/CourseBillingConfirmation.php');
const sif = read('sif/src/Service/CourseBillingConfirmationPolicy.php');
const course = read('web/pagina_confirmar_facturacio_automatic.php');
const group = read('web/pagina_confirmar_facturacio_grup.php');
const gift = read('web/pagina_confirmar_facturacio_regal.php');
const factory = read('sif/src/Aeat/FiscalSnapshotFactory.php');
const mapper = read('sif/src/Aeat/FiscalMapper.php');

const checks = [];
const check = (name, fn) => { fn(); checks.push(name); };

check('WEB recipient name Unicode limit is 120, not 150', () => {
  assert.match(web, /'name' => \[2, 120\]/);
  assert.doesNotMatch(web, /'name' => \[2, 150\]/);
  assert.match(web, /preg_match_all\('\/\.\/us', \$value\)/);
});
check('signed SIF recipient policy matches WEB', () => {
  assert.match(sif, /'name' => \[2, 120\]/);
  assert.doesNotMatch(sif, /'name' => \[2, 150\]/);
  assert.match(sif, /preg_match_all\('\/\.\/us', \$value\)/);
});
check('COURSE page uses fiscal recipient 120, other fields untouched', () => {
  assert.match(course, /id="bill-name" maxlength="120" name="billing_name"/);
  assert.match(course, /id="bill-address" maxlength="180"/);
});
check('GROUP page bounds recipient 120 but keeps payer 150', () => {
  assert.match(group, /\$field === 'name' \? '120'/);
  assert.match(group, /name="payer_name" required maxlength="150"/);
});
check('GIFT page bounds recipient 120 and preserves email 190', () => {
  assert.match(gift, /\$field === 'name' \? '120'/);
  assert.match(gift, /\$field === 'country' \? '2'/);
  assert.match(gift, /'190'/);
});
check('The same immutable AEAT mapper requires max 120', () => {
  assert.match(mapper, /textLength\(\$name, 120, 'billing name'\)/);
  assert.match(factory, /assertAeatRecipientNameLength/);
  assert.match(factory, /preg_match_all\('\/\.\/us', trim\(\$name\)\)/);
});
console.log('UC087 120-char WEB/PAY boundary: ' + checks.length + ' static assertions PASS (no PHP/E2E).');
