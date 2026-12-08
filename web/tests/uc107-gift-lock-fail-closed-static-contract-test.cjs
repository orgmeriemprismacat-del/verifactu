'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const writer = 'ajax/enviarInscripcioBescanvia.php';
const web = fs.readFileSync(path.join(root, 'web/public', writer));
const pay = fs.readFileSync(path.join(root, 'sif/private/checkout-release', writer));
const s = web.toString('utf8');
assert.deepEqual(web, pay, 'canonical and PAY writer must match');
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
assert.equal(manifest.files.find(x => x.path === writer).sha256, crypto.createHash('sha256').update(web).digest('hex'));
const before = (a,b) => {
  assert.ok(s.includes(a) && s.includes(b) && s.indexOf(a) < s.indexOf(b), a + ' must precede ' + b);
};
before('Uc107EnrollmentWriteScope::acquire(', 'SELECT ID, FACT_REL, USAT FROM regal WHERE CODI=? FOR UPDATE');
before('GIFT_LOCK_ENGINE_UNSAFE', 'begin_transaction()');
assert.ok(s.includes('if (!$giftWriterConnection->begin_transaction())'));
assert.equal(s.split('$giftEnrollmentStore->assertSameConnection($connexio->connexio)').length - 1, 3);
for (const stage of ['GIFT_LOCK','GIFT_USED_LOOKUP','GIFT_CANDIDATE','GIFT_REPLAY']) {
  assert.ok(s.includes(stage + '_PREPARE_FAILED'), stage);
  assert.ok(s.includes(stage + '_RESULT_FAILED'), stage);
}
for (const stage of ['GIFT_LOCK_READ_FAILED','GIFT_USED_LOOKUP_FAILED','GIFT_CANDIDATE_LOOKUP_FAILED','GIFT_REPLAY_LOOKUP_FAILED','GIFT_INSERT_BIND_FAILED','GIFT_WRITER_CLEANUP_UNCERTAIN']) {
  assert.ok(s.includes(stage + "', 503"), stage);
}
for (const stage of ['GIFT_LOCK_AMBIGUOUS','GIFT_USED_ENROLLMENT_CONFLICT','GIFT_CANDIDATE_AMBIGUOUS','GIFT_REPLAY_ROW_CONFLICT']) {
  assert.ok(s.includes(stage + "', 409"), stage);
}
const candidate = s.slice(s.indexOf('GIFT_CANDIDATE_PREPARE_FAILED'), s.indexOf('if ((int) $candidateId > 0)'));
assert.match(candidate, /\!\$stmt->execute\(\) \|\| \!\$stmt->store_result\(\)/);
assert.match(candidate, /\$stmt->fetch\(\) !== true \|\| \$stmt->errno !== 0/);
assert.match(candidate, /finally\s*\{\s*\$connexio->closeStmt\(\)/);
before('->isDestinationAvailable(', '->reserveIdPag()');
before('->hasMatchingEnrollment($giftIdentity)', '->reserveIdPag()');
before('GIFT_ROLLBACK_UNCERTAIN', '$giftEnrollmentScope->release($writerException)');
before('GIFT_ENROLLMENT_COMMIT_UNCERTAIN','->redeemCommittedEnrollment(');
assert.ok(s.includes('GIFT_REDEMPTION_PENDING'));
before('$legacyGiftTransaction = true;', '$giftWriterConnection->begin_transaction()');
before('$giftWriterConnection->rollback()', '$giftEnrollmentScope->release($writerException)');
before('$giftCommitConfirmed = true;', '$giftEnrollmentScope->confirmPersisted(');
assert.ok(s.includes('$giftWriterConnection->close()'));
assert.ok(s.includes('$giftWriterConnection !== $connexio->connexio'));
assert.ok(s.includes('$storedDocumentIssuer, $storedUsuari)'));
assert.ok(s.includes('dsssssssssssssdsssdddsssss'));
before('Uc087LegacyStudentAccount::fromDocument(', '->reserveIdPag()');
assert.equal(s.split('pag_observacions, OBSERVACIONS, TIPUS_INSC').length - 1, 2);
assert.equal(s.split('$candidateGiftCode, $candidateObservations, $candidateType)').length - 1, 2);
assert.ok(s.includes("((string) $candidateType !== 'R' && stripos"));
assert.ok(s.includes("PAIS_DOMICILI, TIPUS_INSC)"));
assert.ok(s.includes(",'R')"));
console.log('PASS: UC107/018 REGAL writer static fail-closed contract (not MySQL/HTTP)');
