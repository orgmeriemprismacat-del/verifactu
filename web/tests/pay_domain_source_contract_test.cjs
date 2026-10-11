'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const repo = path.resolve(__dirname, '../..');
const support = path.join(repo, 'web/checkout-support');
for(const asset of ['lazysizes.min.js','obrirTancar.min.js']) {
    assert.ok(fs.existsSync(path.join(repo, 'web/js1619773569', asset)),asset);
}
const pay = path.join(repo, 'sif/checkout-legacy');
const stage = fs.readFileSync(path.join(repo, 'sif/scripts/stage-pay-checkout.php'), 'utf8');
const preflight = fs.readFileSync(path.join(repo, 'sif/scripts/preflight-pay-domain.php'), 'utf8');
const router = fs.readFileSync(path.join(repo, 'sif/public/pay-web.php'), 'utf8');

function walk(folder) {
    return fs.readdirSync(folder, {withFileTypes:true}).flatMap(e => {
        const full = path.join(folder,e.name);
        return e.isDirectory() ? walk(full) : [full];
    });
}
const supported = walk(support);
assert.equal(supported.length,78);
assert.ok(supported.every(f => f.endsWith('.php')));
assert.ok(fs.existsSync(path.join(support,'PayPackEditionSummary.php')));
assert.ok(preflight.includes("'PayPackEditionSummary.php'"), 'preflight must include canonical pack summary');
assert.ok(!preflight.includes("'EdicioPack.php'"), 'preflight must not require legacy editorial model');

assert.ok(!fs.existsSync(path.join(support,'EdicioPack.php')));
assert.ok(!fs.existsSync(path.join(support,'Info.php')));
assert.ok(fs.existsSync(path.join(repo,'web/legacy-content/EdicioPack.php')));
const group = fs.readFileSync(path.join(pay,'PagamentGrupAutomatic.php'),'utf8');
assert.ok(group.includes('new PayPackEditionSummary('));
assert.ok(group.includes('c.NOM_CURS, a.URL'));
assert.ok(!group.includes("require_once 'EdicioPack.php'"));
assert.ok(!group.includes('->setInfo()'));
assert.ok(group.includes('PACK_COURSE_METADATA_AMBIGUOUS'));
assert.ok(group.includes('$stmtInfoCurs->store_result();'));
const packSql = fs.readFileSync(path.join(repo, 'web/sql/auditoria_packs_checkout_pay.sql'), 'utf8');
assert.match(packSql, /info_actives <> 1/);
assert.match(packSql, /urls_valides <> 1/);
assert.doesNotMatch(packSql, /\b(?:INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE)\b/i);
const template = fs.readFileSync(path.join(support,'Template.php'),'utf8');
const refs = [...template.matchAll(/include\s*\(\s*['"](templates\/[^'"]+)['"]\s*\)/g)].map(m=>m[1]);
assert.equal(new Set(refs).size,43);
for (const f of refs) assert.ok(fs.existsSync(path.join(support,f)),f);
for (const name of ['SIF_PAY_WEB_ROUTER_ENABLED','.pay-stage-manifest.json','SIF_PAY_WEB_ROOT']) {
    assert.ok(router.includes(name), name);
}
for (const name of ['web/checkout-support','inc/payMeta.php','OUTSIDE_REPOSITORY']) {
    assert.ok(stage.includes(name),name);
}
for (const name of ['legacy_db_config_private','stage_manifest_sha256','parametres_connexio.php']) {
    assert.ok(preflight.includes(name),name);
}
const pages = fs.readdirSync(pay).filter(f=>/^pagina_(confirmacio|pagament|efectuar_pagament)_/.test(f) && f.endsWith('.php'));
assert.equal(pages.length,14);
for(const file of pages) {
    const body=fs.readFileSync(path.join(pay,file),'utf8');
    assert.ok(body.includes('inc/payMeta.php'),file);
    assert.ok(!body.includes('buscarMetaTags.php')&&!body.includes('buscarMetaTagsStmt.php'),file);
    assert.ok(!body.includes('googletagmanager.com/gtag/js'),file);
    const jqueryScripts = (body.match(/https:\/\/cdnjs\.cloudflare\.com\/ajax\/libs\/jquery\/3\.5\.1\/jquery\.min\.js/g)||[]).length;
    const bootstrapScripts = (body.match(/https:\/\/stackpath\.bootstrapcdn\.com\/bootstrap\/4\.5\.0\/js\/bootstrap\.min\.js/g)||[]).length;
    const kitScripts = (body.match(/https:\/\/kit\.fontawesome\.com\/5b3303ad4a\.js/g)||[]).length;
    assert.equal(jqueryScripts,1,file+': keep one compatible jQuery');
    assert.equal(bootstrapScripts,1,file+': keep one compatible Bootstrap');
    assert.equal(kitScripts,1,file+': exactly one external Font Awesome Kit');
    assert.match(body, /<script\s+defer\s+src="https:\/\/kit\.fontawesome\.com\/5b3303ad4a\.js"/,file);
    assert.ok(!body.includes('font-awesome-prisma.min.css'),file+': do not reenable mixed v4/v5 stylesheet');

    assert.ok(!body.includes('https://www.prisma.cat/js1619773569/lazysizes.min.js'),file);
    assert.ok(!body.includes('https://www.prisma.cat/js1619773569/obrirTancar.min.js'),file);
}
// Quatre retorns Redsys són pàgines HTML, no callbacks: han de
// tenir un Kit únic, cap GA/GTM i JS propi local al domini PAY.
const returns = [
  'respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php',
  'respostaOkPagamentRegal.php','respostaKoPagamentRegal.php'
];
for(const file of returns){
    const body=fs.readFileSync(path.join(pay,file),'utf8');
    assert.equal((body.match(/https:\/\/kit\.fontawesome\.com\/5b3303ad4a\.js/g)||[]).length,1,file);
    assert.match(body, /<script\s+defer\s+src="https:\/\/kit\.fontawesome\.com\/5b3303ad4a\.js"/,file);
    assert.equal((body.match(/https:\/\/cdnjs\.cloudflare\.com\/ajax\/libs\/jquery\/3\.5\.1\/jquery\.min\.js/g)||[]).length,1,file);
    assert.equal((body.match(/https:\/\/stackpath\.bootstrapcdn\.com\/bootstrap\/4\.5\.0\/js\/bootstrap\.min\.js/g)||[]).length,1,file);
    assert.ok(!body.includes('googletagmanager.com'),file);
    assert.ok(!body.includes('https://www.prisma.cat/js1619773569/'),file);
}
for(const file of ['mostrarRespostaOkPagamentAutomatic.min.js','mostrarRespostaKoPagamentAutomatic.min.js','mostrarRespostaPagamentRegal.min.js']){
    const body=fs.readFileSync(path.join(pay,'js1619773569',file),'utf8');
    assert.ok(body.includes('/ajax/mostrar_header_2.php'),file);
    assert.ok(body.includes('/ajax/mostrar_footer_2.php'),file);
    assert.ok(!body.includes('https://www.prisma.cat/ajax/mostrar_header_2.php'),file);
    assert.ok(!body.includes('font-awesome-prisma.min.css'),file);
}

console.log('PAY canonical source/layout/metadata contracts PASS (static only)');
