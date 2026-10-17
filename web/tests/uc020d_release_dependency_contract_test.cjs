'use strict';
// Static packaging contract: the runtime helper required by the WEB claim
// guard must ship to both WEB-DEV and PAY private checkout-release.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const files = [...manifest.webFiles, ...(manifest.webRuntimeFiles || [])];
const helper = 'inc/CoursePromotionClaimFingerprint.php';
const guard = 'inc/CourseRegistrationPromotionGuard.php';
assert.equal(files.filter(file => file === helper).length, 1, 'exactly one deployment entry for helper');
assert.ok(files.includes(guard), 'dependent claim guard is deployed');
assert.ok(read('web/' + guard).includes("require_once __DIR__ . '/CoursePromotionClaimFingerprint.php'"),
  'claim guard loads the declared helper');
assert.ok(read('web/' + helper).includes('class CoursePromotionClaimFingerprint'),
  'helper declares the required class');
const mail = 'inc/CoursePromotionMailDescription.php';
const mailTemplate = 'templates/inscripcions/enviamentInscripcioCurt.php';
assert.equal(files.filter(file => file === mail).length, 1,
  'exactly one WEB/PAY runtime entry for promotion email formatter');
assert.equal(files.filter(file => file === mailTemplate).length, 1,
  'exactly one WEB/PAY entry for promotion email template');
assert.ok(read('web/' + mailTemplate).includes(
  "require_once __DIR__ . '/../../inc/CoursePromotionMailDescription.php'"),
  'enrollment template explicitly loads the declared formatter');

const builder = read('sif/scripts/build-pay-dev-overlay.cjs');
assert.ok(builder.includes('for (const file of manifest.webRuntimeFiles || [])'),
  'overlay enumerates WEB runtime dependencies');
assert.ok(builder.includes("pay-dev/htdocs/private/checkout-release/"),
  'overlay packages private PAY dependencies');
assert.ok(builder.includes("web-dev/htdocs/"),
  'overlay packages WEB dependencies');
console.log('UC020dReleaseDependencyContract: 10 PASS');
