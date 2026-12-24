#!/usr/bin/env node
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const conf=fs.readFileSync(path.join(root,'intranet/app/LegacyPaymentRecoveryIntranetGate.php'),'utf8');
const backend=fs.readFileSync(path.join(root,'intranet/app/ajax/alumnes/sifRecuperacioPagamentV1.php'),'utf8');
const page=fs.readFileSync(path.join(root,'intranet/app/pages/alumnes-recuperacio-pagaments-v1.php'),'utf8');
const js=fs.readFileSync(path.join(root,'intranet/public/js/alumnes-recuperacio-pagaments-v1.js'),'utf8');
for (const f of ['INTRANET_LEGACY_RECOVERY_PREVIEW_ENABLED','SIF_ENV','INTRANET_LEGACY_RECOVERY_EXPECTED_HOST'])
 assert.ok(conf.includes(f));
assert.match(backend,/return;/);
assert.match(backend,/http_response_code\(405\)/);
assert.match(backend,/IntranetMutationCsrf::assertValid/);
assert.match(backend,/assertSameOrigin/);
assert.match(backend,/assertCanEdit/);
assert.match(backend,/http_response_code\(200\)/);
assert.ok(page.includes('autocomplete="off"'));
assert.ok(!page.includes('name="amount"'));
assert.ok(!page.includes('name="token"'));
assert.doesNotMatch(js, /fetch\(.*(?:efectPag|realitzaPagament|checkout)/);
new Function(js);
console.log('PASS: intranet V1 preview code-only boundary (no DB/HTTP)');
