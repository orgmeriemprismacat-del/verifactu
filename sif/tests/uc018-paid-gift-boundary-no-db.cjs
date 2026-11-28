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
 assert.ok(w.indexOf('->isAvailableForNewRedemption(')<w.indexOf('->reserveIdPag('));
 assert.ok(w.indexOf('->isAvailableForNewRedemption(')<w.indexOf('INSERT INTO inscripcions'));
 assert.match(w,/redeemCommittedEnrollment\(/);
}
const manifest=JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for(const p of ['BescanviaRegal.php','inc/SifGiftRedemptionClient.php','ajax/enviarInscripcioBescanvia.php']){
 const e=manifest.files.find(x=>x.path===p);
 assert.equal(crypto.createHash('sha256').update(fs.readFileSync(path.join(root,'sif/private/checkout-release',p))).digest('hex'),e.sha256);
}
console.log('UC-018 static paid gift boundary contract OK (not a runtime integration test)');
