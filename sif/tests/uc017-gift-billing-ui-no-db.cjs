'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const mirror = 'sif/private/checkout-release/';
const files = [
 ['web/public/pagina_confirmar_facturacio_regal.php','pagina_confirmar_facturacio_regal.php'],
 ['web/app/inc/GiftBillingConfirmation.php','inc/GiftBillingConfirmation.php']
];
const manifest = JSON.parse(read(mirror+'release-manifest.json'));
for (const [source, target] of files) {
 const contents = read(source);
 assert.equal(contents,read(mirror+target));
 assert.equal(manifest.files.find(f=>f.path===target).sha256,crypto.createHash('sha256').update(contents).digest('hex'));
}
const page=read(files[0][0]), service=read(files[1][0]);
for (const marker of ['billing-progress','billing-review-grid','billing-edit-form','billing-final-review-form','Modificar dades fiscals','/regal/efectuarPagamentSif/','/confirmarFacturacioRegal/','GiftBillingConfirmation::reopenForEdit','GiftBillingConfirmation::confirm','GiftBillingScopeReader::read','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','fresh_authorization','gift_billing_nonce','billing_csrf',"form-action 'self'","default-src 'none'"]) assert.ok(page.includes(marker),marker);
assert.ok(!page.includes('<script'));
const edit=service.slice(service.indexOf('public static function reopenForEdit'),service.indexOf('private static function assertGift'));
for (const marker of ['self::assertGift','self::matches','hash_equals','nonce_hash','gift_scope','unset($_SESSION[self::KEY][\'confirmed\'])','random_bytes(32)','session_write_close()']) assert.ok(edit.includes(marker),marker);
assert.ok(!edit.includes("['expires_at'] ="));
console.log('UC-017 gift fiscal UI contract: OK (static only)');
