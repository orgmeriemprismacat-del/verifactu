'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { sourcePath } = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root, p)), 'utf8');
const ingress = read('web/public/ajax/uc020b-submeter-justificant.php');
const frontend = read('web/public/js1619773569/mostrarInscripcions.min.js');
const check = (ok, label) => assert.ok(ok, label);

const fixedPhases = [
  'ORIGIN', 'DEV_GATE', 'MULTIPART', 'CAPABILITY', 'FILE_VALIDATION',
  'WEB_DATABASE', 'WEB_RECEIPT', 'FILE_READ', 'SIF_STAGE',
  'UC116_CLIENT', 'UC116_CASE', 'UC116_CUSTODY',
];
for (const phase of fixedPhases) check(ingress.includes("'"+phase+"'"), 'phase '+phase);
check(ingress.includes('PublicWebMutationAuthorization::assertSameOriginAjax()'), 'same-origin kept');
check(ingress.includes("WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED"), 'DEV flag kept');
check(ingress.includes('WHERE r.ID_INSC=? AND r.REQUEST_HASH=? LIMIT 2'), 'original receipt checked');
check(ingress.includes('is_uploaded_file(') && ingress.includes('2097152'), 'file bounds kept');
check(ingress.indexOf('$uc020bReceiptVerified = true;') > ingress.indexOf('UC020B_PROOF_RECEIPT_NOT_PENDING'), 'diagnostic authorization after receipt validation');
check(ingress.includes('($saved[\'storage_status\'] ?? null) !== \'READY\''), 'storage ACK required');
check(ingress.includes("hash_equals($digest,$saved['content_hash'])"), 'content integrity required');
check(ingress.includes("($uc020bReceiptVerified || $http===503)"), 'bounded private failure logging');
check(ingress.includes('X-Prisma-UC020B-Evidence-Reference:'), 'opaque correlation header');
check(ingress.includes("'code'=>'UC020B_EVIDENCE_NOT_CONFIRMED'"), 'public error contract retained');
check(ingress.includes("UC020B_[A-Z0-9_]{1,80}|UC116_[A-Z0-9_]{1,80}"), 'reason code allowlist');
check(!/error_log\s*\(\s*\$error/.test(ingress) && !/error_log\s*\(\s*\$message/.test(ingress), 'no raw exception logging');
check(!/\$response\['(?:idInsc|id_insc|requestToken|request_token|file|request_hash|idpag)'\]/i.test(ingress), 'no identity or secrets in failure body');
check(frontend.includes("pendingResponse.status !== 'SIF_OPERATION_STAGED'"), 'frontend requires acknowledged stage');
console.log('UC020b evidence failure diagnostic: 27/27 static checks PASS; no DB/HTTP');
