#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const service=read('sif/src/Service/LegacyPaymentRecoveryPreviewService.php');
const endpoint=read('sif/public/api/payments/legacy-recovery-preview.php');
const config=read('sif/config/sif.php');
const manifest=JSON.parse(read('sif/config/pay-domain-deployment.json'));
const matrix=JSON.parse(read('web/config/legacy-payment-compatibility-matrix.json'));
const ht=read('web/.htaccess');
const stripComments=service.replace(/\/\*[\s\S]*?\*\/|^\s*\/\/.*$/gm,'');
assert.doesNotMatch(stripComments,/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP)\b/i);
for(const table of ['inscripcions','redsys_payment_intent','redsys_notifications',
 'redsys_callback_queue','fact_rels','payment_transaction','invoice_before_payment_coverage', 'enrollment_fund_movement', 'enrollment_cancellation_case'])
 assert.ok(service.includes(table),'source evidence not checked: '+table);
for(const literal of ["'REVIEW_REQUIRED'","'payment_authorized' => false",
 "'billing_confirmed' => false","'may_create_intent' => false",
 "'ENROLLMENT_ID'", "'LEGACY_IDPAG'"])
 assert.ok(service.includes(literal),'fail-closed contract: '+literal);
assert.ok(endpoint.includes('InternalApiAuthenticator'));
assert.ok(endpoint.includes("SIF_LEGACY_RECOVERY_PREVIEW_ENABLED"));
assert.ok(endpoint.includes("getenv('SIF_ENV') !== 'development'"));
assert.ok(endpoint.includes("SIF_LEGACY_RECOVERY_EXPECTED_HOST"));
assert.ok(endpoint.includes("$expectedHost !== 'pay-dev.prisma.cat'"));
assert.ok(endpoint.includes('hash_equals($expectedHost, $host)'));
assert.ok(endpoint.includes("legacy_recovery_read_roles"));
assert.ok(config.includes("SIF_LEGACY_RECOVERY_READ_ROLES"));
const privateExample=read("sif/config/environments/development.runtime-secrets.example.ini");
assert.ok(privateExample.includes('SIF_LEGACY_RECOVERY_PREVIEW_ENABLED="0"'));
assert.ok(privateExample.includes('SIF_LEGACY_RECOVERY_READ_ROLES=""'));
assert.ok(privateExample.includes('SIF_LEGACY_RECOVERY_EXPECTED_HOST="pay-dev.prisma.cat"'));
assert.ok(endpoint.includes("new InternalApiRequestRepository()"));
assert.doesNotMatch(endpoint,/LegacyPaymentToken|openssl_decrypt|RedsysPaymentIntentService|header\('Location:/);
assert.ok(config.includes('legacy_recovery_signed_path'));
assert.ok(manifest.sifFiles.includes('src/Service/LegacyPaymentRecoveryPreviewService.php'));
assert.ok(manifest.sifFiles.includes('public/api/payments/legacy-recovery-preview.php'));
assert.equal(matrix.recoveryPreview.paymentAuthorized,false);
assert.equal(matrix.recoveryPreview.browserTokenAccepted,false);
assert.ok(ht.includes('RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]'));
console.log('PASS: signed read-only V1 inspector contract, dev-only with financial reconciliation role');
