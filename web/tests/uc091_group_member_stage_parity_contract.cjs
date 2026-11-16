#!/usr/bin/env node
'use strict';
// Static source contract: no MySQL, HTTP, SMTP, SIF or UC107 mutations.
// Run: node web/tests/uc091_group_member_stage_parity_contract.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const writer = read('web/app/DescompteGrup.php');
const journal = read('web/app/inc/Uc091GroupTierQuoteJournal.php');
const endpoint = read('web/public/ajax/enviaDades_DescompteGrup.php');
const groupWrite = writer.slice(writer.indexOf('public function enviarDades('));
assert.ok(groupWrite.length > 4000, 'Group enrollment writer missing');
assert.doesNotMatch(groupWrite, /\$textCodiCurs->arreglarParaulaBD\('text_maj'\)/,
    'Do not alter the accepted course code after HMAC verification');
const beforeClaims = groupWrite.indexOf('$uc107GroupBatch->startReceipts(');
assert.ok(beforeClaims > 0, 'UC107 receipt claim missing');
for (const marker of [
  '$acceptedEdition = $uc091Handoff',
  'hash_equals($acceptedEdition',
  '$acceptedAmount = $uc091Handoff',
  'hash_equals($acceptedAmount, $preuDescompte)',
]) {
  assert.ok(groupWrite.indexOf(marker) >= 0 && groupWrite.indexOf(marker) < beforeClaims,
    marker + ' must be checked before durable UC107 receipt claims');
}
assert.match(groupWrite, /Uc118GroupCurrentPriceGuard::cents\(\$numPreuDescompte->obtenirNumero\(\)\)/);
assert.match(groupWrite, /intdiv\(\$groupUnitCents, 100\)/);
const moneyBind = groupWrite.match(/\$stmt->bind_param\("([dis]+)", \$any, \$edicio, \$codiCurs,/);
assert.ok(moneyBind && moneyBind[1].length === 27, 'Full enrollment bind signature is required');
assert.equal(moneyBind[1][19], 's', 'A_PAGAR DECIMAL must be passed as exact string');
assert.match(journal, /WHERE IDPAG = \? ORDER BY ID FOR UPDATE/);
assert.match(journal, /\$storedAmount = self::exactMoney\(\$enrollmentPrice\)/);
const codes = [
  'ID_INVALID', 'COURSE_MISMATCH', 'YEAR_MISMATCH', 'EDITION_MISMATCH',
  'TYPE_MISMATCH', 'STATUS_MISMATCH', 'AMOUNT_FORMAT_INVALID',
  'AMOUNT_MISMATCH', 'DUPLICATE', 'LIMIT_EXCEEDED', 'SET_MISMATCH',
].map(s => 'UC091_GROUP_MEMBER_' + s);
for (const reason of codes) {
  assert.ok(journal.includes("'"+reason+"'"), 'UC091 missing typed mismatch ' + reason);
  assert.ok(endpoint.includes("'"+reason+"'"), '503 diagnostic allowlist missing ' + reason);
}
assert.match(groupWrite, /\$connexio->rollbackTransaction\(\)/);
assert.match(groupWrite, /\$connexio->commitTransaction\(\)/);
assert.match(endpoint, /\$groupReason === 'UC107_ATTEMPT_REVIEW_REQUIRED'/);
assert.match(endpoint, /UC107_GROUP_PENDING_RECONCILIATION/);
assert.doesNotMatch(groupWrite, /UPDATE\s+uc107_enrollment_receipt\b/i,
  'Group writer must not silently alter durable UC107 receipt states');
console.log('UC091/118 group member staging parity: 28 source-level checks PASS (no PHP/MySQL/HTTP).');
