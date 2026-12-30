'use strict';
// Browser DOM regression, no HTTP, DB, SMTP or payment. Run with:
// node web/tests/uc017_gift_buyer_fragment_20261230.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const src = fs.readFileSync(path.join(root, 'web/public/js1619773569/mostrarRegal.min.js'), 'utf8');
const start = src.indexOf('function isGiftBuyerForm(page)');
const end = src.indexOf('function mostrarPagina()', start);
assert.ok(start !== -1 && end > start);
const helpers = src.slice(start, end);
assert.match(src, /mostraFormComp\.done\(function\(page\) \{\s*if \(isGiftBuyerForm\(page\)\)/);
assert.match(src, /mostraFormComp\.fail\(function\(\) \{\s*giftBuyerFormUnavailable\(\)/);
assert.match(src, /timeout: 15000/);
// Explicit fallback for environments lacking a Chromium executable. This
// checks the controller and selector contract, not the native DOM parser.
if (process.argv.includes('--mock-dom') || process.argv.includes('--linkedom')) {
    const vm = require('node:vm');
    const events = [], modal = [], messages = [];
    const useLinkedom = process.argv.includes('--linkedom');
    const ctx = vm.createContext({
        pagina: 4, giftPreviewToken: 'existing-preview-token',
        document: useLinkedom ? require('linkedom').parseHTML('<html></html>').document : { createElement(name) {
            assert.equal(name, 'template');
            return { innerHTML: '', get content() {
                const html = this.innerHTML;
                return { querySelectorAll(selector) {
                    const id = selector.slice(1);
                    return Array.from(html.matchAll(/\bid=["']([^"']+)["']/g)).filter(x => x[1] === id);
                }};
            }};
        }},
        $(selector) {return {on(event, target) {events.push([selector,event,target]);}, modal(action) {modal.push([selector,action]);}};},
        mostrarModalError(message) {messages.push(message);}
    });
    vm.runInContext(helpers, ctx);
    const valid = '<h2>Dades del comprador</h2><input id="nom"><input id="cog"><input id="nif"><input id="email"><input id="email_conf"><small class="prisma-issuer-error"></small><button id="enrereFormCompr">Enrere</button><button id="continuaFormCompr">Envia dades</button>';
    assert.ok(valid.includes('error'));
    assert.equal(ctx.isGiftBuyerForm(valid), true);
    assert.equal(ctx.isGiftBuyerForm('<h2>Error 1267</h2>'), false);
    assert.equal(ctx.isGiftBuyerForm(''), false);
    assert.equal(ctx.isGiftBuyerForm(valid.replace('id="continuaFormCompr"', 'id="other"')), false);
    assert.equal(ctx.isGiftBuyerForm(valid + '<input id="nom">'), false);
    ctx.giftBuyerFormUnavailable();
    assert.equal(ctx.pagina, 3);
    assert.equal(ctx.giftPreviewToken, 'existing-preview-token');
    assert.equal(events.length, 3);
    assert.ok(events.some(x=>x[2] === '#continuaPrev') && events.some(x=>x[2] === '#enrerePrev'));
    assert.deepEqual(modal, [['#modalLoading','hide']]);
    assert.equal(messages.length, 1);
    console.log('PASS UC017 buyer fragment and recovery (' + (useLinkedom ? 'LinkeDOM parser' : 'mock DOM contract') + ', not Chromium)');
    process.exit(0);
}
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'gift-buyer-'));
try {
    const file = path.join(dir, 'fixture.html');
    fs.writeFileSync(file, `<!doctype html><meta charset="utf-8"><body><pre id="result">FAIL not run</pre><script>
    let pagina = 4;
    let giftPreviewToken = 'existing-preview-token';
    let events = [], modal = [], messages = [];
    function $(selector) {
        return {on(event, target, fn) {events.push([selector,event,target]);}, modal(action) {modal.push([selector,action]);}};
    }
    function mostrarModalError(message) {messages.push(message);}
    ${helpers}
    try {
        function check(condition, name) { if (!condition) throw new Error(name); }
        const valid = '<h2>Dades del comprador</h2><input id="nom"><input id="cog"><input id="nif"><input id="email"><input id="email_conf"><small class="prisma-issuer-error"></small><button id="enrereFormCompr">Enrere</button><button id="continuaFormCompr">Envia dades</button>';
        check(valid.toLowerCase().includes('error'), 'regression fixture');
        check(isGiftBuyerForm(valid), 'valid actual form structure with CSS error');
        check(!isGiftBuyerForm('<h2>Error 1267</h2>'), 'legacy error HTML');
        check(!isGiftBuyerForm(''), 'empty response');
        check(!isGiftBuyerForm(valid.replace('id="continuaFormCompr"', 'id="other"')), 'missing submit');
        check(!isGiftBuyerForm(valid + '<input id="nom">'), 'duplicate field');
        giftBuyerFormUnavailable();
        check(pagina === 3 && giftPreviewToken === 'existing-preview-token', 'recover existing preview without new token');
        check(events.length === 3 && events.some(x=>x[2] === '#continuaPrev') && events.some(x=>x[2] === '#enrerePrev'), 'retry and back handlers restored');
        check(modal.length === 1 && modal[0][0] === '#modalLoading' && modal[0][1] === 'hide', 'loading closed');
        check(messages.length === 1, 'user-visible error');
        document.getElementById('result').textContent = 'PASS UC017 buyer fragment and recovery';
    } catch (e) { document.getElementById('result').textContent = 'FAIL ' + e.message; }
    </script>`);
    const run = spawnSync(process.env.CHROMIUM || 'chromium', [
        '--headless', '--no-sandbox', '--disable-gpu', '--disable-background-networking',
        '--no-first-run', '--disable-sync', '--dump-dom', 'file://' + file
    ], { encoding: 'utf8', timeout: 20000 });
    assert.equal(run.status, 0, (run.error || run.stderr || '').toString());
    assert.match(run.stdout, /<pre id="result">PASS UC017 buyer fragment and recovery<\/pre>/);
    console.log('PASS UC017 buyer fragment and recovery (Chromium DOM)');
} finally {
    fs.rmSync(dir, {recursive:true, force:true});
}
