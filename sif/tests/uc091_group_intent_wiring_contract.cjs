#!/usr/bin/env node
'use strict';

// Static wiring assertions only; DOES NOT replace PHP/MySQL/HTTP integration.
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const writer=read('sif/src/Service/RedsysGroupPaymentIntentService.php');
const guard=read('sif/src/Service/Uc091GroupLockedPreIntentBoundary.php');
const quote=read('sif/src/Repository/Uc091FrozenGroupQuoteReader.php');
const preflight=read('sif/src/Service/Uc091GroupCommercialPreflight.php');
let checked=0;
function check(value,reason){assert.ok(value,reason);checked++;}
const order=(source,seq)=>seq.every((term,i)=>i===0||source.indexOf(seq[i-1])<source.indexOf(term));
check(writer.includes('$uc091Enabled = Uc091GroupLockedPreIntentBoundary::enabled()'),'flag required');
check(writer.includes("SET TRANSACTION ISOLATION LEVEL REPEATABLE READ"),'WEB RR required');
check(writer.includes('$legacyDb->beginTransaction()'),'WEB read transaction required');
check(order(writer,['previewAndBuild(','commercialStager->stageAndEnrich(','lockForNewInvoice(','Uc091GroupLockedPreIntentBoundary::verify(','orders->generate()']),'WEB→SIF→DS_ORDER chronology');
check(writer.includes('if ($uc091Enabled) {'),'explicit gated path');
check(writer.includes('$ownsWebRead && $legacyDb->inTransaction()')&&writer.includes('$legacyDb->rollBack()'),'WEB release');
check(writer.includes('$ownsTransaction && $sifDb->inTransaction()')&&writer.includes('$sifDb->rollBack()'),'SIF rollback');
check(guard.includes('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED'),'no silent activation');
check(guard.includes('SharedReceiptRuntimePolicy'),'shared path required');
check(guard.includes('DEV')&&guard.includes('TEST'),'restricted environment');
check(guard.includes('$sifDb === $authorizedWebDb'),'separate WEB/SIF connections');
check(guard.includes("SELECT DATABASE()"),'WEB schema attestation');
check(guard.includes("Uc091GroupCommercialPreflight::prepareAndBuild("),'real SIF locked final verification');
check(guard.includes('Uc091GroupInvoicePayloadVerifier::assertMatches('),'actual staged invoice bound');
check(quote.includes('verifyCommercial(')&&quote.includes('public function readCommercial('),'commercial only quote');
check(preflight.includes('previewAndBuild(')&&preflight.includes('readCommercial('),'no invented payment balance');
check(preflight.includes('prepareAndBuild(')&&preflight.includes('sifLockedPaidBefore'),'locked amount for banking');
const noGuard=writer.replace('Uc091GroupLockedPreIntentBoundary::verify(', 'removed_guard(');
check(!order(noGuard,['previewAndBuild(','lockForNewInvoice(','Uc091GroupLockedPreIntentBoundary::verify(','orders->generate()']),'removed guard fails contract');
const badOrder=writer.replace('Uc091GroupLockedPreIntentBoundary::verify(', 'orders->generate(); Uc091GroupLockedPreIntentBoundary::verify(');
check(!order(badOrder,['lockForNewInvoice(','Uc091GroupLockedPreIntentBoundary::verify(','orders->generate()']),'reordered bank operation fails contract');
process.stdout.write(JSON.stringify({scope:'UC091_GROUP_INTENT_WIRING_STATIC',passed:checked,failed:0,php:'NOT_EXECUTED',mysql:'NOT_EXECUTED',redsys:'NOT_EXECUTED'})+'\n');
