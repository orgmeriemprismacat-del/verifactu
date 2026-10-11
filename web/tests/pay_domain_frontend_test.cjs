const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const payRoot = path.resolve(__dirname, '../../sif/checkout-legacy');
const read = f => fs.readFileSync(path.join(root, f), 'utf8');
const readPay = f => fs.readFileSync(path.join(payRoot, f), 'utf8');
const source = read('js1619773569/prisma-pay.js');
for (const [host,pay] of [
    ['www.prisma.cat','pay.prisma.cat'], ['prisma.cat','pay.prisma.cat'],
    ['web-dev.prisma.cat','pay-dev.prisma.cat'], ['pay-test.prisma.cat','pay-test.prisma.cat'],
    ['web-pre.prisma.cat','pay-pre.prisma.cat'], ['pay-pre.prisma.cat','pay-pre.prisma.cat']
]) {
    const window = {location: {hostname: host}};
    vm.runInNewContext(source, {window});
    assert.equal(window.PrismaPay.url('/confirmacio/course/a%2Bb%2Fc%3D?x=1&x=2'),
        'https://' + pay + '/confirmacio/course/a%2Bb%2Fc%3D?x=1&x=2');
    for (const value of ['//evil/x', 'https://evil/x', '/a\\b', '/a\nb']) {
        assert.throws(() => window.PrismaPay.url(value));
    }
}
const window = {location: {hostname: 'unconfigured.example'}};
vm.runInNewContext(source, {window});
assert.throws(() => window.PrismaPay.url('/pagament/a'), /PAY_URL_HOST_NOT_CONFIGURED/);

const initiating = [
    'mostrarInscripcions.min.js', 'mostrarInscripcionsAfiliats.min.js',
    'mostrarInscripcionsDescomptesUsoc.min.js', 'mostrarInscripcioPack.min.js',
    'mostrarInscripcioTaller.min.js', 'mostrarInscripcionsTastets.min.js',
    'mostrarBescanvia.min.js', 'mostrarRegal.min.js'
];
for (const file of initiating) {
    assert.match(read('js1619773569/' + file), /PrismaPay\.url\(/, file);
}
for (const file of fs.readdirSync(root).filter(f => /^pagina.*\.php$/.test(f) && !/prova|_20|_antic/i.test(f))) {
    const page = read(file);
    if (!initiating.some(f => page.includes('/' + f))) continue;
    assert.ok(page.indexOf('prisma-pay.js') > 0, file);
    for (const script of initiating.filter(f => page.includes('/' + f))) {
        assert.ok(page.indexOf('prisma-pay.js') < page.indexOf('/' + script), file + ': helper must load first');
        assert.ok(page.includes(script + '?ver=pay-1'), file + ': stale bundle must not be reused');
    }
}
const pack = read('js1619773569/mostrarInscripcioPack.min.js');
assert.match(pack, /formConfirmacio\.method\s*=\s*["']POST["']/i);
assert.match(pack, /formConfirmacio\.action\s*=\s*PrismaPay\.url\(['"]\/packs\/confirmacio\/['"]\)/);
assert.doesNotMatch(readPay('js1619773569/mostrarEfectuarPagamentRegal.min.js'), /ajax\/efectuarPagamentRegalAutomatic/);
console.log('PAY frontend: environment URLs, direct pack POST, helper ordering and cache versions PASS');
