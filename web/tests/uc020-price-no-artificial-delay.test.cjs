'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');

const repo = path.resolve(__dirname, '../..');
const files = [
    'web/public/js1619773569/mostrarInscripcions.min.js',
    'sif/private/checkout-release/js1619773569/mostrarInscripcions.min.js'
];
const run = (source, response, options = {}) => {
    const start = source.indexOf('function calcularPreuSenseCodiPromo(');
    const end = source.indexOf('function mostrarErrorCalculPreuUC020(', start);
    assert.ok(start >= 0 && end > start);
    const calls = [];
    let done, fail;
    const elements = selector => {
        const element = {
            html: () => selector === '#preu .preu' ? String(options.visible ?? 100) : '',
            val: () => selector === '#pais_emissor_document' ? 'ES' : 'TEST',
            modal: value => { calls.push(['modal', selector, value]); return element; },
        };
        for (const method of ['attr','removeAttr','prop','addClass','removeClass','next']) {
            element[method] = () => element;
        }
        return element;
    };
    elements.ajax = () => ({
        done: f => { done = f; },
        fail: f => { fail = f; },
    });
    const ctx = vm.createContext({
        $: elements, path: '/', codiCurs: 'TEST', hores: 30, idPreu: 1, edicio: '01',
        checkCarnet: 0, checkUSOC: 0, checkDiscapacitat: 0, checkFamNum: 0,
        checkFamMono: 0, checkVictViolencia: 0,
        preuCurs: 100, preuInscripcio: 100, vectorTipusMsgPreu: [],
        tipusPreuAplicat: 0,
        esDocumentEspanyol: () => true, numeroDocumentAlumne: () => 'TEST',
        tipusDocumentAlumne: () => 'DNI',
        esCalculPreuVigentUC020: () => !options.stale,
        mostraPreu: (...args) => calls.push(['render', ...args]),
        finalitzarCalculPreuUC020: (...args) => calls.push(['finish', ...args]),
        mostrarErrorCalculPreuUC020: () => calls.push(['error']),
        setTimeout: () => calls.push(['timer']),
    });
    vm.runInContext(source.slice(start, end), ctx);
    ctx.calcularPreuSenseCodiPromo(0, 7);
    if (options.fail) fail({status: 503, responseText: 'Error'});
    else done(response);
    return calls;
};

for (const filename of files) {
    const source = fs.readFileSync(path.join(repo, filename), 'utf8');
    const changed = run(source, '1|80|Alumne PrisMa|Tens descompte');
    assert.deepEqual(changed.map(c => c[0]), ['render', 'finish'], filename);
    assert.match(changed[0][1], /80 euros/);
    assert.equal(changed[0][3], true);
    assert.deepEqual(run(source, '0|0|0|0', {visible: 80}).map(c => c[0]), ['render','finish']);
    assert.equal(run(source, '0|0|0|0', {visible: 80})[0][3], false);
    assert.deepEqual(run(source, '1|80|Alumne PrisMa|Tens descompte', {stale: true}), []);
    assert.deepEqual(run(source, '', {fail: true}), [['finish', 7, false], ['error']]);
    assert.deepEqual(run(source, 'invalid'), [['finish', 7, false], ['error']]);
    assert.deepEqual(run(source, '0|0|0|0'), [['finish', 7]]);
    console.log('PASS immediate render, same amount, stale response, invalid response, HTTP failure:', filename);
}
const manifest = JSON.parse(fs.readFileSync(path.join(repo, 'sif/private/checkout-release/release-manifest.json'), 'utf8'));
const entry = manifest.files.find(f => f.path === 'js1619773569/mostrarInscripcions.min.js');
assert.ok(entry);
assert.equal(entry.sha256, crypto.createHash('sha256').update(fs.readFileSync(path.join(repo, files[1]))).digest('hex'));
console.log('PASS SHA-256 PAY mirror manifest');
