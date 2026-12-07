'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');

const endpoint = read('web/realitzaPagamentGrupAutomatic.php');
const page = read('web/pagina_efectuar_pagament_grup_automatic.php');
const verifier = read('web/inc/GroupLegacyCallbackVerifier.php');
const inbox = read('web/inc/GroupLegacyReviewInbox.php');
const deploy = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));

assert.match(endpoint, /GroupLegacyCallbackVerifier::verify\(\$_POST/);
assert.match(endpoint, /GroupLegacyReviewInbox::store\(\$verified/);
assert.match(endpoint, /SIF_GROUP_LEGACY_REDSYS_KEY/);
assert.match(endpoint, /http_response_code\(503\)/);
assert.doesNotMatch(endpoint, /INSERT INTO|UPDATE inscripcions|INSERT\s+INTO\s+factures|sendMessage\(|MailSMTP|\$\w+\s*=\s*\$_GET\[/i);
assert.doesNotMatch(endpoint, /\$kc\s*=\s*['\"][A-Za-z0-9+/=]{20,}/);
assert.match(verifier, /hash_equals\(\$expectedMac, \$actualMac\)/);
assert.match(verifier, /Ds_TransactionType/);
assert.match(inbox, /'REVIEW_REQUIRED'/);
assert.match(inbox, /'auto_ledger_write' => false/);
assert.match(inbox, /'settlement_authorized' => false/);
assert.match(inbox, /@link\(\$temp, \$destination\)/);
assert.doesNotMatch(inbox, /INSERT|UPDATE\s+inscripcions|sendMessage/);
assert.match(page, /in_array\('G', \$preflightTypes, true\) && !\$groupCutoverEnabled/);
assert.match(page, /\$tipusInsc === 'G' && \$validatedGroupIntent === null/);
assert.match(page, /\$preflightTypes !== \['G'\] && \$preflightTypes !== \['P'\]/);
assert.match(page, /\$preflightIdpag === '' \|\| !ctype_digit/);
for(const file of ['inc/GroupLegacyCallbackVerifier.php', 'inc/GroupLegacyReviewInbox.php']) {
    assert.ok(dependencies.includes(file), 'Missing PAY dependency: ' + file);
    assert.ok(deploy.webFiles.includes(file), 'Missing release runtime file: ' + file);
}
assert.equal(deploy.environment,'development');
console.log('PASS GRUP V1 callback review-only wiring; new legacy orders blocked; release deps present (static)');
