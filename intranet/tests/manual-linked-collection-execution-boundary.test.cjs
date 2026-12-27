'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../..'),read=f=>fs.readFileSync(path.join(root,f),'utf8');
const api=read('sif/public/api/payments/register.php');
const owner=read('sif/src/Service/ManualLinkedCollectionCommand.php');
const ajax=read('intranet/app/ajax/facturacio/facturaManual.php');
const js=read('intranet/public/js/facturacio-crear-factura-manual.js');
const manifest=JSON.parse(read('sif/config/pay-domain-deployment.json'));
assert.match(api,/\$gateway->runStarted\(\$attempt/);
assert.match(api,/\(new ManualLinkedCollectionCommand\(\)\)->assertLocked/);
assert(api.indexOf('->assertLocked($txDb,$linkedWeb,$payload)')<api.indexOf('->assertOrdinary($txDb, $payload)'));
assert.match(api,/->registerPaymentInTransaction\(\$txDb, \$payload\)/);
assert.match(api,/ManualLinkedCollectionCommand::audit\(\$payload\)/);
assert.match(owner,/SensitiveDiscountPaymentFence::beforePayment/);
assert.match(owner,/TransitionalProjectionIngress::assertNoForeignOwner/);
assert.match(owner,/invoice_before_payment_coverage/);
assert.match(owner,/manual_linked_confirmed/);
assert.match(owner,/BINARY ACTOR_ID=BINARY/);
assert.doesNotMatch(owner,/INSERT INTO (payment_transaction|payment_allocation|factura|enrollment_fund_movement)/i);
assert.match(ajax,/ManualLinkedCollectionSession::reserve/);
assert.match(ajax,/session_write_close\(\)/);
assert.match(ajax,/registerManualLinkedCollection/);
assert.match(js,/EXECUTE_LINKED_COLLECTION/);
assert.match(js,/LINKED_COLLECTION_STATUS/);
assert.match(read('sif/config/manual-invoice.runtime.example.ini'),/SIF_MANUAL_LINKED_COLLECTION_DEV_ENABLED="0"/);
assert.match(read('intranet/config/manual-invoice.runtime.example.ini'),/INTRA_MANUAL_LINKED_COLLECTION_DEV_ENABLED="0"/);
for(const f of ['src/Service/ManualLinkedCollectionCommand.php','src/Service/TransitionalEnrollmentPaymentProjection.php','src/Service/TransitionalProjectionIngress.php'])
 assert.equal(manifest.sifFiles.filter(p=>p===f).length,1);
for(const f of ['intranet/app/ajax/alumnes/efectuarPagament.php','intranet/app/ajax/alumnes/sifFacturaAbansPagar.php'])
 assert.match(read(f),/http_response_code\(503\)/);
// The UC023 canonical terminal no longer has a literal unconditional 503.
// Test the qualified runtime gate and its fail-closed exception instead.
const uc023=read('sif/public/api/payments/uc023-first-manual-settlement.php');
assert.match(uc023,/ManualLinkedRuntime::writeEnabled\('UC023',\$config\)\|\|.*ManualLinkedRuntime::writeEnabled\('LATER',\$config\)/);
assert.match(uc023,/throw SifException::unavailable\('UC023 linked workspace terminal disabled'\)/);
assert(uc023.indexOf('ManualLinkedRuntime::writeEnabled')<uc023.indexOf('->authenticate('));
assert(uc023.indexOf('ManualLinkedRuntime::begin(')<uc023.indexOf('->execute('));
assert.match(uc023,/JsonResponse::fromThrowable\(\$error\)/);
assert.match(read('sif/src/Exception/SifException.php'),/function unavailable\(.*\)[\s\S]*?return new self\(\$message, 503\)/);
console.log('manual linked collection execution boundary: PASS');
