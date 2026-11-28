'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const service=read('sif/src/Service/GiftRedemptionService.php');
const endpoint=read('sif/public/api/gifts/redemption/redeem.php');
assert.match(service,/function assertAvailableForNewRedemption\(/);
assert.match(service,/unclaimedGiftHolderKey\(\$hash\)/);
assert.match(service,/\$this->loadPaidGiftOrigin\(\$db, \$entitlement\)/);
assert.match(service,/TIPUS_MOVIMENT.*CHARGE/);
assert.match(service,/ESTAT.*CONFIRMED/);
assert.ok(endpoint.indexOf('->authenticate(')<endpoint.indexOf("if ($action === 'preview')"));
assert.ok(endpoint.indexOf('assertGiftRedemptionRole(')<endpoint.indexOf("if ($action === 'preview')"));
for(const [form,client,writer] of [
 ['web/app/BescanviaRegal.php','web/app/inc/SifGiftRedemptionClient.php','web/public/ajax/enviarInscripcioBescanvia.php'],
 ['sif/private/checkout-release/BescanviaRegal.php','sif/private/checkout-release/inc/SifGiftRedemptionClient.php','sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php']
]){
 const f=read(form), c=read(client), w=read(writer);
 assert.match(f,/->isAvailableForNewRedemption\(/);
 assert.doesNotMatch(f,/\$sifPaid\s*=/);
 assert.match(c,/'action' => 'preview'/);
 assert.doesNotMatch(w,/\(int\) \$factRel <= 0/);
 assert.ok(w.includes('->isDestinationAvailable('));
 assert.ok(w.indexOf('->isDestinationAvailable(')<w.indexOf('->reserveIdPag('));
 assert.ok(w.indexOf('->isDestinationAvailable(')<w.indexOf('INSERT INTO inscripcions'));
 assert.ok(w.indexOf('->hasMatchingEnrollment(')<w.indexOf('INSERT INTO inscripcions'));
 assert.ok(w.indexOf('->redeemCommittedEnrollment(')<w.indexOf('GIFT_REDEMPTION_ACK_UNCERTAIN'));
 assert.ok(w.indexOf('GIFT_REDEMPTION_ACK_UNCERTAIN')<w.indexOf('GiftRedemptionConfirmationToken::issue('));
 assert.match(w,/redeemCommittedEnrollment\(/);
 assert.ok(w.includes("$observacionsBD = 'REGAL SIF PENDENT'"));
 assert.ok(w.includes('CONEGUT, `INSC CURS`)'));
 assert.ok(w.indexOf('GIFT_STORAGE_NOT_TRANSACTIONAL')<w.indexOf('->reserveIdPag('));
}
assert.ok(endpoint.includes("if ($action === 'preview_destination')"));
for(const p of ['web/public/js1619773569/mostrarBescanvia.min.js','sif/private/checkout-release/js1619773569/mostrarBescanvia.min.js']) {
 const js=read(p);
 assert.ok(!js.includes('ajax/inscripcioDuplicada.php'));
 assert.ok(js.includes('ajax/enviarInscripcioBescanvia.php'));
}
const reconciler=read('sif/src/Service/LegacyGiftUsageReconciler.php');
assert.ok(reconciler.indexOf('UPDATE regal SET USAT')<reconciler.indexOf("UPDATE inscripcions SET OBSERVACIONS = 'CURS REGAL'"));
assert.ok(reconciler.indexOf("UPDATE inscripcions SET OBSERVACIONS = 'CURS REGAL'")<reconciler.indexOf('->commit()'));
for(const p of ['web/app/inc/Uc107MysqliEnrollmentMutexStore.php','sif/private/checkout-release/inc/Uc107MysqliEnrollmentMutexStore.php']) {
 const mutex=read(p);
 assert.equal((mutex.match(/REGAL SIF PENDENT/g)||[]).length,2);
}
const manifest=JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for(const p of ['BescanviaRegal.php','inc/SifGiftRedemptionClient.php','ajax/enviarInscripcioBescanvia.php','js1619773569/mostrarBescanvia.min.js','inc/Uc107MysqliEnrollmentMutexStore.php']){
 const e=manifest.files.find(x=>x.path===p);
 assert.equal(crypto.createHash('sha256').update(fs.readFileSync(path.join(root,'sif/private/checkout-release',p))).digest('hex'),e.sha256);
}
console.log('UC-018 static paid gift boundary contract OK (not a runtime integration test)');
