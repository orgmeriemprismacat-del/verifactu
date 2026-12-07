'use strict';
// UI contract only: no DB, browser, SMTP or Redsys.
const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const {createHash} = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const pairs = [["web/app/PagamentCursAutomatic.php","sif/private/checkout-release/PagamentCursAutomatic.php"],["web/app/PagamentGrupAutomatic.php","sif/private/checkout-release/PagamentGrupAutomatic.php"],["web/public/css1619773569/confirmacioInscripcio.min.css","sif/private/checkout-release/css1619773569/confirmacioInscripcio.min.css"],["web/public/css1619773569/pagamentGrup.min.css","sif/private/checkout-release/css1619773569/pagamentGrup.min.css"],["web/public/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js","sif/private/checkout-release/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js"],["web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js","sif/private/checkout-release/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js"],["web/public/pagina_confirmacio_inscripcio_automatic.php","sif/private/checkout-release/pagina_confirmacio_inscripcio_automatic.php"],["web/public/pagina_confirmacio_grup_automatic.php","sif/private/checkout-release/pagina_confirmacio_grup_automatic.php"]];
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
let checks = 0;
for (const [src, mirror] of pairs) {
    const content = read(mirror);
    assert.equal(read(src), content); checks++;
    const rows = manifest.files.filter(e => e.path === mirror.slice('sif/private/checkout-release/'.length));
    assert.equal(rows.length, 1); checks++;
    assert.equal(rows[0].sha256, createHash('sha256').update(content).digest('hex')); checks++;
}
for (const src of ['web/app/PagamentCursAutomatic.php','web/app/PagamentGrupAutomatic.php']) {
    const php = read(src);
    assert.match(php, /prisma-confirmation-payment-summary/); checks++;
    assert.match(php, /aria-valuenow/); checks++;
}
for (const src of ['web/public/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js',
                   'web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js']) {
    const js = read(src);
    assert.match(js, /prisma-installment-shortcuts/); checks++;
    assert.match(js, /aria-invalid/); checks++;
    assert.equal(typeof new Function(js), 'function'); checks++;
}
for (const src of ['web/public/css1619773569/confirmacioInscripcio.min.css',
                   'web/public/css1619773569/pagamentGrup.min.css']) {
    const css = read(src);
    assert.match(css, /prisma-confirmation-payment-summary/); checks++;
    assert.match(css, /@media\(max-width:575px\)/); checks++;
}
assert.match(read('web/app/PagamentCursAutomatic.php'), /COURSE_PAYMENT_ALREADY_SETTLED/); checks++;
assert.match(read('web/app/PagamentGrupAutomatic.php'), /PackCheckoutToken::issue/); checks++;
assert.match(read('web/public/pagina_confirmacio_inscripcio_automatic.php'), /confirm-amount-20261117/); checks++;
assert.match(read('web/public/pagina_confirmacio_grup_automatic.php'), /confirm-amount-20261117/); checks++;
console.log('Confirmation amount parity contract PASS '+checks+'/'+checks);
