'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/js1619773569/prisma-form-accessibility.js'), 'utf8');
const sandbox = {};
vm.runInNewContext(source.split('/* Shared keyboard and error accessibility')[0], sandbox);
const input = sandbox.PrismaDynamicFields.input;
let html = input('Nom <script> & "abc"', 'nom', 'nom_erroni', {legacy:true, maxlength:30});
for (const part of ["for='nom'", "name='nom'", "maxlength='30'", "required aria-required='true'", "aria-describedby='nom_erroni'", '&lt;script&gt;', '&amp;', '&quot;']) assert.ok(html.includes(part), part);
assert.ok(!html.includes('<script>'));
html = input('Promoció', 'promo', 'promo_erroni', {required:false});
assert.ok(!html.includes(" required"));
assert.ok(!html.includes("maxlength="));
assert.throws(() => input('x', "bad' id", 'error'));
for (const page of ['pagina_inscripcions.php','pagina_regal.php','pagina_bescanvia.php']) {
    const html = fs.readFileSync(path.join(__dirname,'../public',page),'utf8');
    assert.ok(html.includes('<script src="/js1619773569/prisma-form-accessibility.js?ver=20261128-dynamic-fields">'));
    assert.ok(html.indexOf('prisma-form-accessibility.js') < html.search(/mostrar(?:Regal|Bescanvia|Inscripcions)\.min\.js/));
}
console.log('Dynamic field renderer contract PASS');
