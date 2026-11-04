const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const routes = read('sif/config/pay-web-routes.php');
const pages = [...new Set([...routes.matchAll(/'((?:pagina_|resposta)[^']+\.php)'/g)].map(m=>m[1]))];
assert.equal(pages.length,29);
// Reviewed minimal handlers added after the original 18 rendered templates.
// Exact script allowlists preserve each page's independent session/URL policy;
// no generic loader is required for pages that render no browser scripts.
const minimalPages = {
    'pagina_deute_baixa.php': [],
    'pagina_confirmacio_inscripcio_grup.php': ['/js1619773569/mostrarConfirmacioInscripcioGrup.js?ver=1'],
    'pagina_confirmar_facturacio_automatic.php': [],
    'pagina_confirmar_facturacio_grup.php': [],
    'pagina_confirmar_facturacio_pack.php': [],
    'pagina_confirmar_facturacio_regal.php': [],
    'pagina_deute_baixa_confirmar.php': [],
    'pagina_pagament_receptor.php': [],
    'pagina_efectuar_pagament_regal_sif.php': [],
    'respostaPagamentPack.php': ['/js1619773569/pay-pack-return.js?ver=1'],
    'respostaPagamentReceptor.php': ['/js1619773569/pay-recipient-return.js?ver=1'],
};
assert.equal(Object.keys(minimalPages).length, 11);
assert.equal(pages.filter(name => !Object.hasOwn(minimalPages, name)).length, 18);
for (const name of Object.keys(minimalPages)) assert.ok(pages.includes(name), name);
for(const name of pages) {
    const code = read('web/'+name);
    assert.doesNotMatch(code,/gtag\(|dataLayer|googletagmanager|kit\.fontawesome|fonts\.googleapis|cdnjs|stackpath/,name);
    if (Object.hasOwn(minimalPages, name)) {
        const scriptTags = [...code.matchAll(/<script\b[^>]*>/gi)];
        const sources = [...code.matchAll(/<script\b[^>]*\bsrc=["']([^"']+)["'][^>]*>/gi)].map(m => m[1]);
        assert.deepEqual(sources, minimalPages[name], name + ': exact reviewed local scripts');
        assert.equal(scriptTags.length, sources.length, name + ': no unreviewed inline script');
    } else {
        assert.ok(code.includes('/js1619773569/pay-browser-privacy.js?ver=1'),name);
        assert.ok(code.includes('/js1619773569/fontawesome-free-7.3.1.min.js'),name);
        assert.ok(code.indexOf('pay-browser-privacy.js') < code.indexOf('fontawesome-free-7.3.1'),name);
    }
    for(const m of code.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/gi)) {
        // Replace PHP echoes with a synthetic same-environment origin for syntax verification.
        new vm.Script(m[1].replace(/<\?=[\s\S]*?\?>/g,'https://web-dev.prisma.cat'));
    }
}
for(const name of [...routes.matchAll(/'([^']+\.js)'/g)].map(m=>m[1])) {
    new vm.Script(read('web/js1619773569/'+name),{filename:name});
    if(name.startsWith('mostrar')) assert.doesNotMatch(read('web/js1619773569/'+name),/gtag\(|consentGranted|keyEncr=|fonts\.googleapis|kit\.fontawesome|font-awesome-prisma/);
}
const script = read('web/js1619773569/pay-browser-privacy.js');
function run(pathname, search='', hash='') {
    const submitted=[],replaced=[];
    const form={appendChild(input){this.input=input;},submit(){submitted.push(this);}};
    const document={documentElement:{appendChild(){}},createElement(type){return type==='form'?form:{};}};
    const window={location:{pathname,search,hash},history:{replaceState(...args){replaced.push(args[2]);}}};
    vm.runInNewContext(script,{window,document,URLSearchParams});
    return {submitted,replaced};
}
let result=run('/pagaments/','?email=SYNTHETIC&view=0123456789abcdef','#a%2Bb%2Fc%3D');
assert.equal(result.replaced[0],'/pagaments/?view=0123456789abcdef');
assert.equal(result.submitted[0].method,'POST');
assert.equal(result.submitted[0].action,'/pagaments/');
assert.equal(result.submitted[0].input.value,'a+b/c=');
result=run('/pagaments/','?keyEncr=SYNTHETIC','#%ZZ');
assert.equal(result.submitted[0].input.value,'');
result=run('/pagament/','?view[]=bad&email=SYNTHETIC');
assert.equal(result.replaced[0],'/pagament/');
result=run('/packs/confirmacio/','?email=SYNTHETIC','#v2.SYNTHETIC');
assert.equal(result.replaced[0],'/packs/confirmacio/#v2.SYNTHETIC');
assert.equal(result.submitted.length,0,'existing pack migration owns its fragment');
const manifest=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const name of ['pay-browser-privacy.js','jquery-3.5.1.min.js','bootstrap-4.5.0.min.js','fontawesome-free-7.3.1.min.js']) {
    assert.ok(routes.includes("'"+name+"'"));
    assert.ok(manifest.webFiles.includes('js1619773569/'+name));
}
assert.ok(manifest.sifFiles.includes('src/Http/PayBrowserPrivacy.php'));
assert.ok(manifest.webFiles.includes('inc/PayBrowserAccess.php'));
const vendors = JSON.parse(read('web/config/pay-vendors.json'));
const pinned = {
    'jquery-3.5.1.min.js':'b0614034ad3a95e4ae9f53c2b015eeb3e8d68bde',
    'bootstrap-4.5.0.min.js':'3ecf55f28bd98f8b6f25512d7e9a91bc4a60204e',
    'fontawesome-free-7.3.1.min.js':'bb7d01ab1d8886945432eeb8ca989ae679c2d35a',
};
for (const [name,blob] of Object.entries(pinned)) {
    const bytes=fs.readFileSync(sourcePath(path.join(root,'web/js1619773569',name)));
    const header=Buffer.from('blob '+bytes.length+'\0');
    assert.equal(crypto.createHash('sha1').update(header).update(bytes).digest('hex'),blob,name+': exact upstream Git blob');
    assert.equal(vendors[name].git_blob_sha1,blob);
    assert.equal(crypto.createHash('sha256').update(bytes).digest('hex'),vendors[name].sha256);
}
console.log(`PASS: ${pages.length} canonical PAY pages without third-party loaders, JS syntax, fragment exchange, URL scrubbing, local vendor and overlay contract`);
