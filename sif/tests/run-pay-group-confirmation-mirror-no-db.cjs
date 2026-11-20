'use strict';
/**
 * UC-118: PAY private group confirmation parity and release inventory.
 * Source-only. No database, HTTP, session, payment, SMTP or fiscal writes.
 * Run: node sif/tests/run-pay-group-confirmation-mirror-no-db.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const deployment = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));
let checks = 0;
const ok = (condition, message) => { assert.ok(condition, message); checks++; };
const entries = [
  ['web/public/pagina_confirmacio_inscripcio_grup.php', 'pagina_confirmacio_inscripcio_grup.php'],
  ['web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js', 'js1619773569/mostrarConfirmacioInscripcioGrup.js'],
  ['web/app/inc/GroupEnrollmentConfirmation.php', 'inc/GroupEnrollmentConfirmation.php'],
  ['web/app/inc/Uc118GroupConfirmationTokenV2.php', 'inc/Uc118GroupConfirmationTokenV2.php'],
];
for (const [webPath, relative] of entries) {
  const canonical = read(webPath);
  const privateCopy = read('sif/private/checkout-release/' + relative);
  ok(canonical === privateCopy, 'PAY mirror differs from canonical WEB: ' + relative);
  const matches = manifest.files.filter(entry => entry.path === relative);
  ok(matches.length === 1, 'PAY manifest missing/duplicate path: ' + relative);
  ok(matches[0].sha256 === createHash('sha256').update(privateCopy, 'utf8').digest('hex'),
    'PAY manifest hash does not match private content: ' + relative);
}
const page = read(entries[0][0]);
const js = read(entries[1][0]);
const reader = read(entries[2][0]);
const verifier = read(entries[3][0]);
const routes = read('sif/config/pay-web-routes.php');
const router = read('sif/src/Http/PayWebRouter.php');
ok(page.includes("header('Location: ' . $route . $token, true, 303)")
  && page.includes('data-group-confirmation-view')
  && page.includes('if ($legacyRedirect)'),
  'V2 path must be canonical and V1 selector must stay readable');
ok(page.includes('pagamentGrup.min.css')
  && page.includes('pagament encara no queda'),
  'branded academic confirmation cannot claim completed payment');
ok(js.includes("getAttribute('data-group-confirmation-view')")
  && js.includes("getAll('view')")
  && js.includes('details.hidden = false') && !js.includes('textContent = academic.course')
  && !js.includes('innerHTML'),
  'browser script must support V2 and legacy without HTML injection');
ok(reader.includes("require_once __DIR__ . '/Uc118GroupConfirmationTokenV2.php'")
  && reader.includes('Uc118GroupConfirmationTokenV2::validEnvelope($token)')
  && reader.includes('WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2'),
  'PAY reader must authorize V2 and V1 by exact committed academic bearer');
ok(verifier.includes("public const PREFIX = 'gc2.'")
  && verifier.includes('hash_hmac(') && verifier.includes('hash_hkdf('),
  'PAY private verifier must use the canonical group academic HMAC');
ok(deployment.webRuntimeFiles.filter(x => x === 'inc/Uc118GroupConfirmationTokenV2.php').length === 1
  && dependencies.filter(x => x === 'inc/Uc118GroupConfirmationTokenV2.php').length === 1,
  'new private verifier must be included exactly once in both release inventories');
ok(routes.includes("'descompte-curs-grup/confirmacio' => 'pagina_confirmacio_inscripcio_grup.php'")
  && router.includes("['packs/confirmacio', 'descompte-curs-grup/confirmacio']"),
  'PAY route must accept POST/GET/HEAD for the group confirmation');
console.log('PAY UC118 gc2 academic confirmation mirror: ' + checks + '/' + checks
  + ' PASS (source-only; no runtime, MySQL, browser or FTP verified)');
