'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const source = read('web/public/js1619773569/mostrarConfirmacioBescanvia.min.js');
const start = source.indexOf('function mostrarConfirmacioBescanvia() {');
const end = source.indexOf('\nmostrarConfirmacioBescanvia();', start);
assert.ok(start >= 0 && end > start);
const fragment = source.slice(start, end);
function scenario(status) {
    const requests = [], rendered = [];
    function $(selector) {
        if (selector === '#contingut') return {
            empty() { rendered.length = 0; return this; },
            append(node) { rendered.push(node); return this; },
            html(value) { rendered.push(value); return this; },
        };
        if (selector === '<p>' || selector === '<button>') return {
            selector, text(value) { this.label = value; return this; },
            one(event, fn) { this.click = fn; return this; },
            prop() { return this; },
        };
        return selector;
    }
    $.ajax = options => requests.push(options);
    const context = { $, URLSearchParams, window: { location: {
        origin: 'https://pay-dev.prisma.cat', search: '?view=0123456789abcdef'
    } } };
    vm.runInNewContext(fragment + '\nmostrarConfirmacioBescanvia();', context);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].type, 'GET');
    assert.equal(requests[0].url, 'https://pay-dev.prisma.cat/ajax/mostrar_confirmacio_bescanvia.php?view=0123456789abcdef');
    requests[0].error({status});
    const buttons = rendered.filter(node => node.selector === '<button>');
    if ([0, 500, 503].includes(status)) {
        assert.equal(buttons.length, 1);
        buttons[0].click.call(buttons[0]);
        assert.equal(requests.length, 2);
        assert.equal(requests[1].url, requests[0].url);
        assert.equal(requests[1].type, 'GET');
    } else {
        assert.equal(buttons.length, 0);
        assert.equal(requests.length, 1);
    }
}
for (const status of [0, 500, 503, 400, 410, 405]) scenario(status);
const pairs = [
    ['web/app/inc/PayBrowserAccess.php', 'inc/PayBrowserAccess.php'],
    ['web/public/ajax/mostrar_confirmacio_bescanvia.php', 'ajax/mostrar_confirmacio_bescanvia.php'],
    ['web/public/js1619773569/mostrarConfirmacioBescanvia.min.js', 'js1619773569/mostrarConfirmacioBescanvia.min.js'],
    ['web/public/pagina_confirmacio_bescanvia.php', 'pagina_confirmacio_bescanvia.php'],
];
const crypto = require('node:crypto');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const [web, pay] of pairs) {
    const bytes = fs.readFileSync(path.join(root, 'sif/private/checkout-release', pay));
    assert.deepEqual(fs.readFileSync(path.join(root, web)), bytes);
    assert.equal(manifest.files.find(f => f.path === pay).sha256, crypto.createHash('sha256').update(bytes).digest('hex'));
}
const php = read(pairs[1][0]);
assert.ok(php.indexOf('GiftRedemptionConfirmationToken::parse($encr)') < php.indexOf('new ConnexioBBDDSTMT()'));
assert.ok(!/\b(?:INSERT|UPDATE|DELETE)\b/i.test(php));
assert.ok(php.includes("header('Cache-Control: no-store, private')"));
assert.ok(php.includes('echo $mostrar;'));
assert.ok(!php.includes('PayBrowserAccess::finishGiftConfirmationView();\n    echo $mostrar;'));
assert.equal((php.match(/PayBrowserAccess::finishGiftConfirmationView\(\);/g) || []).length, 2);
const gateway = read('sif/src/Http/PayBrowserPrivacy.php');
assert.ok(gateway.indexOf("if ($endpoint === 'mostrar_confirmacio_bescanvia.php') return false;") < gateway.indexOf('array_key_exists(self::cookieName($endpoint, $view), $_COOKIE)'));
console.log('PASS: retry UI (6 status scenarios), 4 mirrored files and hashes, static PHP boundary');
