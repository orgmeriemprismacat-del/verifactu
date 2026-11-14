'use strict';
// PAY group payment read-only Error 1501 diagnostic contract.
// This test never uses a real bearer, checkout browser, DB or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const file = 'ajax/mostrar_pagina_pagament_grup_automatic.php';
const canonical = fs.readFileSync(path.join(root, 'web/public', file), 'utf8');
const privateCopy = fs.readFileSync(path.join(root, 'sif/private/checkout-release', file), 'utf8');
const release = JSON.parse(fs.readFileSync(
  path.join(root, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
let checks = 0;
const check=(v,msg)=>{assert.ok(v,msg);++checks;};
check(canonical === privateCopy,
  'WEB/PAY private reader is identical byte-for-byte');
const match = release.files.filter(x=>x.path===file);
check(match.length === 1, 'one canonical entry in private release manifest');
check(match[0].sha256 === createHash('sha256').update(privateCopy, 'utf8').digest('hex'),
  'private release SHA-256 identifies the exact PHP source bytes');
for(const phase of [
  'ACCESS_TOKEN', 'WEB_DB_CONNECT', 'ENCRYPTION_KEY_READ',
  'TOKEN_DECODE', 'ENROLLMENT_SCOPE', 'VIEW_RENDER'
]) check(canonical.includes("'"+phase+"'"), 'private diagnostic phase '+phase);
check(canonical.includes('PAY_GROUP_VIEW_1501 trace='),
  'exception logs an opaque correlation ID');
check(canonical.includes("header('X-Prisma-Pay-Group-Trace: '"),
  'client receives an opaque header reference, not backend internals');
check(canonical.includes("'GROUPED_PAYMENT_KEY_UNAVAILABLE' => 'KEY_NOT_UNIQUE_OR_MISSING'"),
  'missing or conflicting active key classified without secret');
check(canonical.includes("'GROUPED_PAYMENT_LEGACY_LINK_REVIEW_REQUIRED' => 'LEGACY_LINK_DISABLED'"),
  'cutover legacy V1 link restriction classified');
check(canonical.includes("'Token de pagament no vàlid.' => 'TOKEN_INVALID'"),
  'invalid MAC/ciphertext classified');
check(canonical.includes("'GROUP_VIEW_SCOPE_NOT_FOUND' => 'GROUP_SCOPE_NOT_FOUND'"),
  'no matching group is a distinguishable internal reason');
check(canonical.includes("'PACK_VIEW_SCOPE_NOT_FOUND' => 'PACK_SCOPE_NOT_FOUND'"),
  'no matching pack is a distinguishable internal reason');
check(canonical.includes("'GROUPED_VIEW_BALANCE_UNAVAILABLE' => 'GROUP_BALANCE_INVALID'"),
  'bad financial read is a distinguishable internal reason');
check(canonical.includes("http_response_code(400)") &&
  canonical.includes("http_response_code($e->getCode() === 404 ? 404 : 503)"),
  'invalid token is an HTTP denial; other failures are not HTTP 200');
check(canonical.includes("else echo missatgeError('1501');"),
  'existing private 1501 error UI remains unchanged');
check(!/error_log\([^;]*\$_GET|error_log\([^;]*\$_POST|error_log\([^;]*\$encr/.test(canonical),
  'no URL bearer, POST body or token is logged');
check(!/error_log\([^;]*\$e->getMessage\(\)/.test(canonical),
  'untrusted exception message and SQL text are never logged');
check(canonical.includes("if (!$stmt)") &&
  canonical.includes("'GROUPED_PAYMENT_KEY_QUERY_UNAVAILABLE'"),
  'failed key mysqli prepare is safely classified');
console.log('PAY GRUP 1501 private diagnostic: '+checks+' PASS / 0 FAIL (no DB/HTTP)');
