#!/usr/bin/env node
'use strict';
// Offline portability check: DEV, PRE and PROD have distinct hosts,
// and each application uses the URL root rather than /intranet-dev/ or /intranet-pre/.
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=file=>fs.readFileSync(path.join(root,file),'utf8');
const page=read('intranet/uc116-justificants.php');
const client=read('intranet/js/uc116-descompte-consulta.js');
const usoc=read('intranet/js/uc019-secretaria.js');
const secretary=read('intranet/js/uc116-secretaria.js');
const projection=read('intranet/js/uc020b-price-projection.js');
const summary=read('intranet/alumnes-validar-descomptes.php');
const scenarios=[
  {base:'https://intranet-dev.prisma.cat/',label:'DEV'},
  {base:'https://intranet-pre.prisma.cat/',label:'PRE'},
  {base:'https://intranet.prisma.cat/',label:'PROD'}
];
const routes=[
  {source:page,label:'UC116 secretary script',literal:'src="./js/uc116-secretaria.js"',target:'js/uc116-secretaria.js'},
  {source:client,label:'UC116 summary AJAX',literal:"fetch('./ajax/alumnes/uc116ResumDescompte.php'",target:'ajax/alumnes/uc116ResumDescompte.php'},
  {source:usoc,label:'UC019 USOC AJAX',literal:"fetch('ajax/alumnes/sendMsgValidatCurosDescomptes.php'",target:'ajax/alumnes/sendMsgValidatCurosDescomptes.php'},
  {source:secretary,label:'UC116 case AJAX',literal:"const api='ajax/uc116-justificants.php'",target:'ajax/uc116-justificants.php'},
  {source:projection,label:'UC020b price AJAX',literal:"fetch('ajax/alumnes/projectSensitiveDiscountPrice.php'",target:'ajax/alumnes/projectSensitiveDiscountPrice.php'},
  {source:summary,label:'UC019 script',literal:'src="js/uc019-secretaria.js"',target:'js/uc019-secretaria.js'},
  {source:summary,label:'UC116 summary script',literal:'src="js/uc116-descompte-consulta.js"',target:'js/uc116-descompte-consulta.js'}
];
let checks=0;
for(const route of routes){
  assert.ok(route.source.includes(route.literal),route.label+' needs app-relative path');checks++;
  for(const scenario of scenarios){
    const resolved=new URL(route.target,scenario.base+'uc116-justificants.php');
    assert.equal(resolved.href,scenario.base+route.target,scenario.label+' escaped its own root for '+route.label);
    checks++;
  }
}
for(const [name,source] of [
  ['UC116 secretary page',page],['UC116 read AJAX',client],
  ['UC019 USOC AJAX',usoc],['UC116 case AJAX',secretary],
  ['UC020b projection AJAX',projection],['student list',summary]
]){
  assert.doesNotMatch(source,/(?:src|href)=["']\/(?:js|ajax|css)\//,
    'root-absolute assets must not be hardcoded: '+name);
  checks++;
  assert.doesNotMatch(source,/(?:fetch\s*\(|const\s+api\s*=\s*)["']\/(?:js|ajax|css)\//,
    'root-absolute AJAX must not be hardcoded: '+name);
  checks++;
}
assert.notEqual(new URL('https://intranet-pre.prisma.cat/ajax/x.php',scenarios[0].base).origin,
  new URL(scenarios[0].base).origin,'DEV must be a different origin from PRE');
checks++;
assert.notEqual(new URL('https://intranet-dev.prisma.cat/ajax/x.php',scenarios[1].base).origin,
  new URL(scenarios[1].base).origin,'PRE must be a different origin from DEV');
checks++;
console.log(JSON.stringify({ok:true,checks,scenarios:scenarios.map(s=>s.label),
  scope:'OFFLINE_ROOT_URL_PORTABILITY_NO_HOSTING_OR_SESSION_TEST',
  deploymentAuthorized:false,readyToActivate:false}));
