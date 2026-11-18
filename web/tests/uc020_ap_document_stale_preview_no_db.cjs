'use strict';

// UC-020: synthetic browser-state regression only. No real identity, DB or HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');

const root = path.resolve(__dirname, '..');
const js = fs.readFileSync(
    sourcePath(path.join(root, 'js1619773569/mostrarInscripcions.min.js')), 'utf8'
);
const original = fs.readFileSync(
    path.resolve(root, '../original/web/inc/buscarAlumnePrisMa.php'), 'utf8'
);
const canonical = fs.readFileSync(
    sourcePath(path.join(root, 'inc/buscarAlumnePrisMa.php')), 'utf8'
);
const page = fs.readFileSync(
    sourcePath(path.join(root, 'public/pagina_inscripcions.php')), 'utf8'
);

// This is the complete maintained browser script, not a reconstructed fragment.
new vm.Script(js);
const start = js.indexOf('function invalidarPreuDocumentUC020() {');
const end = js.indexOf('\n}\n', start);
assert.ok(start > 0 && end > start, 'identity-change invalidator exists');
const helper = js.slice(start, end + 2);

function simulate(type, base) {
    const html = {};
    const modal = [];
    let summaries = 0;
    const ctx = {
        tipusCurs: type,
        uc020PriceRequestVersion: 17,
        uc020PriceCalculationPending: true,
        uc020PriceCalculationValid: true,
        tipusPreuAplicat: 1,
        preuInscripcio: 90,
        preuCurs: base,
        $: selector => ({
            html: value => { html[selector] = value; },
            modal: action => { modal.push([selector, action]); },
        }),
        actualitzarResumSaldoInscripcio: () => { summaries++; },
    };
    vm.runInNewContext(helper + '\ninvalidarPreuDocumentUC020();', ctx);
    return {ctx, html, modal, summaries};
}

const changed = simulate('N', 120);
assert.equal(changed.ctx.uc020PriceRequestVersion, 18,
    'late response using previous version is invalidated');
assert.equal(changed.ctx.uc020PriceCalculationPending, false);
assert.equal(changed.ctx.uc020PriceCalculationValid, false,
    'old eligible quote must no longer authorize checkout');
assert.equal(changed.ctx.tipusPreuAplicat, 0, 'old AP type cleared');
assert.ok(Number.isNaN(changed.ctx.preuInscripcio), 'old AP amount cleared');
assert.match(changed.html['#preu'], /Preu base:.*120 euros/);
assert.match(changed.html['#preu'], /descompte pendent de verificar/);
assert.ok(changed.modal.some(([selector, action]) =>
    selector === '#modalInfoPreu' && action === 'hide'));
assert.equal(changed.summaries, 1, 'credit summary re-rendered');

const unknownPrice = simulate('N', NaN);
assert.match(unknownPrice.html['#preu'], /Preu: pendent de verificació/);
const subsidized = simulate('S', 0);
assert.equal(subsidized.ctx.uc020PriceRequestVersion, 17);
assert.equal(subsidized.ctx.uc020PriceCalculationValid, true,
    'discount reset does not interfere with subsidized path');
assert.equal(subsidized.summaries, 0);

assert.match(js, /\.on\('input\.uc020identity', '#nif, #pass'/,
    'replaced identity fields use delegated input events');
const typeChange = js.slice(js.indexOf('$(".form-dades #doc").on("click"'), 
    js.indexOf("$('.form-dades').on('change', '#telf'"));
assert.ok(typeChange.indexOf('invalidarPreuDocumentUC020();') >= 0
    && typeChange.indexOf('invalidarPreuDocumentUC020();') <
    typeChange.indexOf('mostrarDocumentacio(id);'),
    'changing identity type invalidates the previous quote before replacing input');
assert.ok(js.includes('finalitzarCalculPreuUC020(uc020RequestVersion, false);\n\t\t// Empty/invalid documents must not retain the last AP price.\n\t\tinvalidarPreuDocumentUC020();'),
    'empty/invalid documents clear the old price as well');
const invalid = js.slice(js.indexOf('// An obsolete calculation must not wipe'),
    js.indexOf('// Bootstrap 4 cannot safely show an error modal'));
assert.match(invalid, /if \(!esCalculPreuVigentUC020\(uc020RequestVersion\)\) return;/,
    'obsolete invalid-document quote must not erase a newer quotation');
assert.match(invalid, /mostrarErrorCalculPreuUC020\(uc020PriceRequestVersion, null,/,
    'Carnet Jove invalid-document warning uses the new reset version');

// This patch is UI-only: it must not discard the original AP criteria.
for (const criterion of [
    /A_PAGAR\s*>\s*0\s+AND\s+PAGAMENT\s*>\s*0/,
    /A_PAGAR\s*=\s*0\s+AND\s+OBSERVACIONS\s+LIKE\s+'%CURS REGAL%'/,
    /GENERAT\s*=\s*1/,
    /UPPER\(`INSC CURS`\)\s*!=\s*'D'/,
    /UPPER\(`INSC CURS`\)\s*!=\s*'M'/,
]) {
    assert.match(original, criterion, 'legacy AP criterion');
    assert.match(canonical, criterion, 'canonical AP criterion preserved');
}
assert.match(page, /mostrarInscripcions\.min\.js\?ver=[^"']*-uc020-ap-doc-20261118-1/,
    'versioned asset reference prevents using the previous browser-cached JS');
console.log('UC-020 student document preview: synthetic JS state, original-history parity and asset-version PASS (no DB/HTTP/E2E)');
