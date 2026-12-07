'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const paired = [
    ['web/app/inc/GroupEnrollmentConfirmation.php', 'inc/GroupEnrollmentConfirmation.php'],
    ['web/public/ajax/mostrar_confirmacio_inscripcio_grup.php', 'ajax/mostrar_confirmacio_inscripcio_grup.php'],
    ['web/public/pagina_confirmacio_inscripcio_grup.php', 'pagina_confirmacio_inscripcio_grup.php'],
    ['web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js', 'js1619773569/mostrarConfirmacioInscripcioGrup.js'],
    ['web/public/pagina_continuar_pagament_grup.php', 'pagina_continuar_pagament_grup.php'],
];
const mf = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const deployment = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const routes = read('sif/config/pay-web-routes.php');
let checks = 0;
const check = (v, label) => { assert.ok(v, label); ++checks; };
for (const [web, relative] of paired) {
    const source = read(web), mirror = read('sif/private/checkout-release/' + relative);
    check(source === mirror, 'WEB/PAY parity ' + relative);
    const entries = mf.files.filter(x => x.path === relative);
    check(entries.length === 1 && entries[0].sha256 === crypto.createHash('sha256').update(mirror).digest('hex'),
        'release manifest sha256 ' + relative);
}
const page = read(paired[2][0]), ajax = read(paired[1][0]);
const server = read(paired[4][0]), scope = read(paired[0][0]);
const browser = read(paired[3][0]);
check(deployment.webFiles.includes('pagina_continuar_pagament_grup.php')
    && routes.includes("'continuarPagamentGrup' => 'pagina_continuar_pagament_grup.php'"),
    'new POST entrypoint is packaged and routed');
check(page.includes('action="/continuarPagamentGrup?view=') && page.includes('method="post"')
    && page.includes('Vull pagar ara') && !page.includes('name="idPag"'),
    'button cannot submit arbitrary IDPAG');
check(ajax.includes("GroupEnrollmentConfirmation::read(")
    && ajax.includes("'path' => $postPath")
    && ajax.includes("'httponly' => true")
    && ajax.includes("'samesite' => 'Strict'"),
    'authenticated academic read issues scoped short-lived cookie');
check(scope.includes("WHERE BINARY RETURN_TOKEN = BINARY ? LIMIT 2")
    && scope.includes("hash_equals($issuedToken, $token)")
    && scope.includes("return self::readScope($db, $token)['academic'];"),
    'only exact committed journal grants a server scope');
check(server.includes("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'")
    && server.includes("$origin !== PrismaPayUrls::base()")
    && server.includes("PayBrowserAccess::token($path)")
    && server.includes("GroupEnrollmentConfirmation::readScope(")
    && server.includes("GroupedPaymentAccessToken::encode(")
    && server.includes("Uc118GroupLegacyConfirmationEncoder::issue(")
    && server.includes("PrismaPayUrls::url('/pagaments/')")
    && server.includes("header('Location: ' . $target, true, 303)")
    && !/\b(?:registerPayment|issueInvoice|createIntent|INSERT INTO|UPDATE |DELETE FROM)\b/i.test(server),
    'origin-guarded redirect with distinct PAY token and no fiscal writes');
check(browser.includes('details.hidden = false')
    && browser.includes("status.textContent = 'La teva sol·licitud ha estat enviada correctament.'")
    && !browser.includes('textContent = academic.course')
    && !browser.includes('innerHTML'), 'verified receipt shows payment without private academic details');
console.log('UC118 group checkout continuation contract PASS ' + checks + '/' + checks);
