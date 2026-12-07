#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-016/118/091 static wiring, intended for the deferred native WEB gate.
// This is NOT a MySQL/HTTP/Redsys test and never activates a payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
const preview = read('web/ajax/mostrar_resum_dades_descompte_grup.php');
const submit = read('web/ajax/enviaDades_DescompteGrup.php');
const group = read('web/DescompteGrup.php');
const handoff = read('web/inc/Uc118Uc091GroupHandoff.php');
const summary = read('web/inc/Uc118GroupSummaryHtml.php');
const consent = read('web/inc/Uc118GroupPresentedQuoteGate.php');
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
let passed = 0;
function check(condition, message) { assert.ok(condition, message); ++passed; }
function order(source, ...terms) {
  const offsets = terms.map(term => source.indexOf(term));
  return offsets.every((pos, index) => pos >= 0 && (!index || pos > offsets[index - 1]));
}
function defined(source, name) {
  return new RegExp('\\bfunction\\s+' + name + '\\s*\\(').test(source);
}
check(order(preview,
  'Uc118GroupEditionDetailsReader::read(',
  'Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(',
  'Uc118GroupPresentedQuoteGate::present('),
  'GET must display authoritative academic edition before presenting a signed bearer');
check(preview.includes('Uc118GroupPresentedQuoteGate::fingerprint('),
  'GET bearer binds commercial and academic fingerprint');
check(order(submit,
  'hash_equals($expectedCsrf, $providedCsrf)',
  'Uc118GroupEditionDetailsReader::read(',
  'Uc118GroupPresentedQuoteGate::verify(',
  'Uc118Uc091GroupHandoff::verifyPost(',
  'Uc118GroupPresentedQuoteGate::captureAccepted(',
  '$descompteGrup->enviarDades('),
  'POST must verify CSRF, academic edition and quote before changing enrollment');
check(submit.includes("$uc091Handoff['uc118_consent'] ="),
  'POST must transport server-owned academic consent');
check(order(group,
  'Uc118Uc091GroupHandoff::stageBeforeCommit(',
  '$connexio->commitTransaction();'),
  'WEB quote stage must precede WEB COMMIT');
check(order(handoff,
  'Uc118GroupPresentedQuoteGate::verifyAcceptedLocked(',
  'Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary('),
  'locked academic edition consent must precede durable quote stage');
check(handoff.includes("$handoff['uc118_consent']") &&
  handoff.includes('session_status() !== PHP_SESSION_ACTIVE'),
  'quote stage requires current, active session-bound consent');
check(handoff.includes('$_SESSION, $idpag, $requestKey'),
  'quote stage uses original server session for the signed acceptance');
check(defined(summary, 'withAuthoritativeAcademicDates') &&
  defined(summary, 'escape'),
  'rendered academic facts need a real safe HTML serializer');
for (const method of ['fingerprint','present','verify','captureAccepted',
  'verifyAccepted','verifyAcceptedLocked']) {
  check(defined(consent, method), 'missing UC-118 accepted-proof method ' + method);
}
check(group.includes('self::groupHtml($nomCurs)'),
  'commercial course title is escaped, not interpolated raw');
check(group.includes('private function renderGroupParticipants(') &&
  !group.includes('count($this->dadesGrup[$i])-3'),
  'visible participants have a bounded static column set');
for (const helper of ['Uc118GroupSummaryHtml','Uc118GroupPresentedQuoteGate',
  'Uc118Uc091GroupHandoff','Uc118GroupEditionDetailsReader']) {
  const file = 'inc/' + helper + '.php';
  check(manifest.webRuntimeFiles.includes(file) &&
    fs.existsSync(sourcePath(path.join(root, 'web', file))),
    'WEB/PAY release omits accepted quote dependency ' + file);
}
const allWeb = [...manifest.webFiles, ...manifest.webRuntimeFiles];
check(new Set(allWeb).size === allWeb.length,
  'WEB package must not copy public/private destinations twice');
process.stdout.write(JSON.stringify({
  useCase:'UC-016/118/091', type:'ACADEMIC_QUOTE_ROUNDTRIP_STATIC',
  passed, failed:0, nativePhp:'NOT_EXECUTED_HERE',
  mysql:'NOT_EXECUTED', redsys:'NOT_EXECUTED', releaseGo:false,
}) + '\n');
