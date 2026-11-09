'use strict';

// UC-016 source contract; no DB, Redsys, SMTP or HTTP requests.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const group = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'app', 'DescompteGrup.php')), 'utf8');
const pack = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
const reader = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', 'mostrar_pagina_pagament_grup_automatic.php')), 'utf8');
const renderer = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'app', 'PagamentGrupAutomatic.php')), 'utf8');
const gateway = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'public', 'pagina_efectuar_pagament_grup_automatic.php')), 'utf8');

let n = 0;
function check(ok, why) { assert.ok(ok, why); ++n; }
check(group.includes("PrismaPayUrls::url('/pagaments/') . $paymentToken;"),
  'new GRUP invitation places its signed token in the HTTP URL path');
check(!group.includes("PrismaPayUrls::url('/pagaments/') . '#' . $paymentToken"),
  'GRUP never hides the authorization token in a fragment');
check(pack.includes("PrismaPayUrls::url('/pagaments/') . $hashIdPag;"),
  'GRUP and PACK share the same original /pagaments/HASH URL contract');
check(group.includes('GroupedPaymentTokenPolicy::cutoverEnabled()') &&
  group.includes('GroupedPaymentAccessToken::encode(') &&
  group.includes('$paymentToken = $hashIdPag;'),
  'both legacy V1 and gp2 tokens keep their existing cutover policy');
check(group.includes("'group_enrollment_attempts (REQUEST_KEY, PAYLOAD_SHA256, IDPAG, RETURN_TOKEN)'") ||
  group.includes('INSERT INTO group_enrollment_attempts (REQUEST_KEY, PAYLOAD_SHA256, IDPAG, RETURN_TOKEN)'),
  'academic enrollment journal remains independent from payment invitations');
check(reader.includes('GroupedPaymentAccessToken::decode(') &&
  reader.includes('LegacyPaymentToken::decode('),
  'PAY accepts original V1 or gp2 according to its established token policy');
check(renderer.includes("El pagament del grup no està disponible temporalment.") &&
  renderer.includes("!filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED')") &&
  renderer.includes('&& !RecipientScopedCheckout::enabled()'),
  'GRUP cannot display an unusable card form when both SIF cutovers are OFF');
check(gateway.includes('Els nous pagaments de grup requereixen el circuit SIF verificat.'),
  'UI fail-closed policy agrees with the authoritative Redsys intent preflight');
console.log('UC016 GRUP payment URL contract: ' + n + ' PASS / 0 FAIL (source-only)');
