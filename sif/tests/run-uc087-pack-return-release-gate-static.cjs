'use strict';
/**
 * UC-087/015: static release contract for read-only PACK bank-return handoff.
 * Run on a complete checkout: node sif/tests/run-uc087-pack-return-release-gate-static.cjs
 * No connections, live payments, SQL, filesystem writes or environment changes.
 */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const has = (p, fragment) => read(p).includes(fragment);
const manifest = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const dependencies = JSON.parse(read('sif/config/pay-web-dependencies.json'));
const endpoint = read('sif/public/api/redsys/pack-status.php');
const handoff = read('web/pagina_efectuar_pagament_grup_automatic.php');
const policy = read('sif/src/Http/PayBrowserPrivacy.php');
const pages = read('sif/config/pay-web-routes.php');
let checks = 0;
const check = (label, actual) => {
  assert.ok(actual, 'UC087 PACK release gate violated: ' + label);
  checks++;
  console.log('PASS UC087 PACK return: ' + label);
};
const gate = "getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1'";
for (const [label, file] of [
  ['SIF status', 'sif/public/api/redsys/pack-status.php'],
  ['PAY AJAX', 'web/ajax/consultar_estat_pagament_pack.php'],
  ['PAY browser page', 'web/respostaPagamentPack.php'],
  ['PAY signed client', 'web/inc/PayPackStatusClient.php'],
  ['PAY return context', 'web/inc/PayPackReturnContext.php'],
]) {
  check(label + ' is OFF by default', has(file, gate));
}
check('endpoint rejects OFF before DB', endpoint.indexOf(gate) >= 0
  && endpoint.indexOf(gate) < endpoint.indexOf('ConnectionFactory::make'));
check('endpoint bounds body before OFF response', endpoint.indexOf('$maxBodyBytes = 4096')
  < endpoint.indexOf(gate) && endpoint.indexOf('strlen($raw) > $maxBodyBytes') < endpoint.indexOf(gate));
check('HMAC + PAYMENT_CHANNEL required',
  endpoint.includes('InternalApiAuthenticator') && endpoint.includes("'PAYMENT_CHANNEL'"));
check('handoff only after canonical intent validation',
  handoff.indexOf('PayPackReturnContext::remember(') > handoff.indexOf('$packContractValid =')
  && handoff.includes("getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') === '1'"));
check('same return URL for both bank results',
  handoff.includes('$urlOK = $returnUrl;') && handoff.includes('$urlKO = $returnUrl;'));
check('only one opaque selector survives bank query',
  policy.includes("'respostaPagamentPack.php'") && policy.includes("count($views) === 1")
  && policy.includes("'view=' . $views[0]") && policy.includes("$method === 'POST' || $query !== $allowed"));
check('return route, AJAX and browser JS mapped',
  ["'respostaPagamentPack.php'", "'consultar_estat_pagament_pack.php'",
   "'pay-pack-return.js'"].every(x => pages.includes(x)));
check('status remains read-only with one fiscal recipient',
  has('sif/src/Service/PackReturnReceiptStatusPolicy.php',
    '$chargeRecipient !== $invoiceRecipient')
  && has('sif/src/Service/RedsysPackPaymentStatusService.php',
    'f.BILLING_NIF_CIF AS FISCAL_RECIPIENT_NIF'));
check('PAY signed status client cannot follow redirects',
  has('web/inc/PayPackStatusClient.php', 'CURLOPT_FOLLOWLOCATION => false')
  && has('web/inc/PayPackStatusClient.php', 'CURLOPT_SSL_VERIFYPEER => true'));
check('browser only receives state, no fiscal identifiers',
  has('web/inc/PayPackStatusClient.php', "return ['status' => $payment['status']")
  && has('web/js1619773569/pay-pack-return.js', 'textContent = title'));
check('PAY dependency parser explicitly allows only new return JS',
  has('sif/config/pay-web-dependencies.php', "'js1619773569/pay-pack-return.js'"));
check('SIF status endpoint included in package',
  manifest.sifFiles.includes('public/api/redsys/pack-status.php'));
check('all public WEB return assets included in package',
  ['ajax/consultar_estat_pagament_pack.php',
   'js1619773569/pay-pack-return.js',
   'respostaPagamentPack.php'].every(x => manifest.webFiles.includes(x)));
check('all 5 PAY private/public dependencies included',
  ['inc/PayPackReturnContext.php', 'inc/PayPackStatusClient.php',
   'ajax/consultar_estat_pagament_pack.php',
   'js1619773569/pay-pack-return.js',
   'respostaPagamentPack.php'].every(x => dependencies.includes(x)));
check('no duplicate PAY source entries',
  ['sifFiles','webFiles','webRuntimeFiles'].every(x =>
    new Set(manifest[x]).size === manifest[x].length) &&
    new Set(dependencies).size === dependencies.length);
console.log('UC087 PACK return static release: ' + checks + '/' + checks +
  ' PASS (no PHP/HTTP/DB/Redsys executed).');
