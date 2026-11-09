'use strict';

// UC-015: source-level regression for the original /packs/confirmacio/HASH.
// No DB, SIF, Redsys, enrollment writes or network calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');

function read(relative) {
  return fs.readFileSync(sourcePath(path.join(__dirname, '..', relative)), 'utf8');
}
const writer = read('ajax/enviarInscripcioPack.php');
const reader = read('ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php');
const page = read('pagina_confirmacio_grup_automatic.php');
const js = read('js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js');

let passed = 0;
function check(condition, label) {
  assert.ok(condition, label);
  ++passed;
}

check(writer.includes('$hashIdInserit = uc015PackConfirmationHash($idInserit, $keyEncr);'),
  'new PACK confirmation HASH is issued for inscripcions.ID, not IDPAG');
check(writer.includes("PrismaPayUrls::url('/pagaments/') . $hashIdPag"),
  'separate historical /pagaments/HASH uses the common IDPAG');
check(page.includes("preg_match(") &&
  page.includes('/packs/confirmacio/(v2\\.[A-Za-z0-9_-]+)'),
  'original shareable /packs/confirmacio/v2.HASH route remains supported');
check(page.includes("'uc015_pack_confirmation'") &&
  reader.includes("$_COOKIE['uc015_pack_confirmation']"),
  'PAY page and AJAX reader share one HttpOnly cookie');
check(reader.includes('$idInsc = PackConfirmationToken::decode($token, $keyEncr)'),
  'reader verifies the enrollment-ID token first');
check(reader.includes('SELECT IDPAG FROM inscripcions') &&
  reader.includes("WHERE ID = ? AND TIPUS_INSC = 'P'") &&
  reader.includes("IN ('0', '1', 'M')"),
  'reader resolves the active PACK enrollment to its persisted IDPAG');
check(reader.includes("$stmt->bind_param('i', $idInsc)"),
  'enrollment ID is queried as an integer, never a float');
check(reader.includes('if ($stmt->num_rows !== 1)'),
  'ambiguous/missing source and keys are denied');
check(reader.includes('new PagamentGrupAutomatic($idPag)') &&
  !reader.includes('new PagamentGrupAutomatic($idInsc)') &&
  !reader.includes('new PagamentGrupAutomatic($original_idInsc)'),
  'PACK renderer receives only resolved IDPAG');
check(reader.indexOf('SELECT IDPAG FROM inscripcions') <
  reader.indexOf('new PagamentGrupAutomatic($idPag)'),
  'resolution occurs before any PACK display');
check(reader.includes('PACK_CONFIRMATION_TOKEN_INVALID') &&
  reader.includes('PACK_CONFIRMATION_KEY_UNAVAILABLE') &&
  reader.includes('PACK_CONFIRMATION_ENROLLMENT_NOT_ACTIVE'),
  'invalid token, ambiguous key and changed enrollment fail closed');
check(!reader.includes('bind_param("d"') &&
  !reader.includes('else if ($e->getCode() == 2409)'),
  'historic exception-driven double/IDPAG fallback is retired');
check(js.includes('error: function()') &&
  js.includes('Si ja has pagat') &&
  page.includes('mostrarConfirmacioPagamentGrupAutomatic.min.js?ver=uc015-pack-idpag-20261109'),
  'failed AJAX confirmation is visible with a newly versioned browser script');

console.log('UC015 PACK confirmation ID-to-IDPAG contract: ' + passed + ' PASS / 0 FAIL (source-only)');
