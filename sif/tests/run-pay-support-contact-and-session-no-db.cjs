'use strict';
// UC-014/PAY safe read-only source contract: no database, Redsys or HTTP.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../..');
const release = path.join(root, 'sif/private/checkout-release');
const manifest = JSON.parse(fs.readFileSync(path.join(release, 'release-manifest.json'), 'utf8'));
const pages = [
  'pagina_efectuar_pagament_automatic.php',
  'pagina_confirmar_facturacio_automatic.php',
  'pagina_efectuar_pagament_grup_automatic.php',
  'pagina_confirmar_facturacio_grup.php',
  'pagina_confirmar_facturacio_pack.php',
];
const safeAddress = 'suport.informatic@prisma.cat';

for (const file of pages) {
  const web = fs.readFileSync(path.join(root, 'web/public', file));
  const pay = fs.readFileSync(path.join(release, file));
  assert.deepEqual(web, pay, 'PAY private and WEB source must remain byte-identical for ' + file);
  const candidates = manifest.files.filter(x => x.path === file);
  assert.equal(candidates.length, 1, 'one release manifest entry for ' + file);
  assert.equal(candidates[0].sha256, crypto.createHash('sha256').update(pay).digest('hex'),
    'manifest checksum mismatch: ' + file);
  const src = pay.toString('utf8');
  assert.ok(src.includes(safeAddress), 'payment error needs technical support address: ' + file);
  assert.doesNotMatch(src, /exit\((?:[^;]|\r|\n)*contacta amb secretaria/gi,
    'technical payment error incorrectly routes to secretary: ' + file);
}

const course = fs.readFileSync(path.join(release, pages[0]), 'utf8');
assert.ok(course.includes("header('X-Prisma-Checkout-Trace: ' . $traceId)"),
  'checkout must keep an opaque diagnostic reference in response headers');
assert.match(course, /'No podem preparar aquest pagament ara mateix\.[^']+' \. \$traceId/,
  'checkout should show the same reference as the private log');
assert.ok(course.includes('No tornis a pagar') || course.includes('no tornis a pagar'),
  'uncertain outcome must not encourage a second charge');
assert.ok(course.includes('(new SifRedsysCourseIntentClient())->create('),
  'SIF must still authorize intent before opening Redsys');
assert.ok(course.includes("PrismaPayUrls::assertPayUrl($sifMerchantUrl)"),
  'callback URL guard must be preserved');

const helperPath = 'inc/PayCourseReturnContext.php';
const helper = fs.readFileSync(path.join(release, helperPath));
const webHelper = fs.readFileSync(path.join(root, 'web/app', helperPath));
assert.deepEqual(helper, webHelper, 'bounded session helper must be mirrored');
assert.equal(manifest.files.filter(x => x.path === helperPath).length, 1);
assert.equal(manifest.files.find(x => x.path === helperPath).sha256,
  crypto.createHash('sha256').update(helper).digest('hex'));
const helperSource = helper.toString('utf8');
assert.ok(helperSource.includes('while (count($entries) >= self::LIMIT)'),
  'old read-only result selectors must be evicted instead of blocking new payment');
assert.ok(!helperSource.includes("throw new RuntimeException('RETURN_CONTEXT_LIMIT'"),
  'old return selector limit must not disable new payment attempts');
assert.ok(helperSource.includes("if (($entry['ds_order'] ?? null) === $order"),
  'same intent must remain idempotent');
assert.ok(helperSource.includes("session_name(self::SESSION)"),
  'scoped session must remain enabled');
console.log(JSON.stringify({ok:true,mirrored_pay_pages:pages.length,session_helper:true,
  support:safeAddress,db:false,redsys:false,sql_mutations:false}));
