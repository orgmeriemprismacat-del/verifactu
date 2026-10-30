#!/usr/bin/env node
'use strict';
// UC116 shared-host path regression for DEV/PRE. Read-only; no browser,
// hosting, credentials, HTTP, session, DB, SMTP or activation.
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
  {base:'https://intranet-pre.prisma.cat/intranet-dev/',label:'DEV'},
  {base:'https://intranet-pre.prisma.cat/intranet-pre/',label:'PRE'}
];
const expected=[
  {source:page,label:'UC116 secretary page',literal:'src="./js/uc116-secretaria.js"',target:'js/uc116-secretaria.js'},
  {source:client,label:'UC116 summary AJAX',literal:"fetch('./ajax/alumnes/uc116ResumDescompte.php'",target:'ajax/alumnes/uc116ResumDescompte.php'},
  {source:usoc,label:'UC019 secretary AJAX',literal:"fetch('ajax/alumnes/sendMsgValidatCurosDescomptes.php'",target:'ajax/alumnes/sendMsgValidatCurosDescomptes.php'},
  {source:secretary,label:'UC116 secretary AJAX',literal:"const api='ajax/uc116-justificants.php'",target:'ajax/uc116-justificants.php'},
  {source:projection,label:'UC020b price AJAX',literal:"fetch('ajax/alumnes/projectSensitiveDiscountPrice.php'",target:'ajax/alumnes/projectSensitiveDiscountPrice.php'},
  {source:summary,label:'UC019 secretary script',literal:'src="js/uc019-secretaria.js"',target:'js/uc019-secretaria.js'},
  {source:summary,label:'UC116 summary script',literal:'src="js/uc116-descompte-consulta.js"',target:'js/uc116-descompte-consulta.js'},
];
let count=0;
for(const route of expected){
  assert.ok(route.source.includes(route.literal),route.label+' must use the app-relative URL');
  count++;
  for(const scenario of scenarios){
    const pageUrl=scenario.base+'uc116-justificants.php';
    const actual=new URL(route.target,pageUrl);
    assert.equal(actual.href,scenario.base+route.target,
      scenario.label+' must not escape its independent installation: '+route.label);
    count++;
  }
}
for(const [name,source] of [
  ['secretary page',page],['summary AJAX',client],
  ['UC019 AJAX',usoc],['UC116 AJAX',secretary],
  ['UC020b AJAX',projection],['student list',summary]
]){
  assert.doesNotMatch(source,/(?:src|href)=["']\/(?:js|ajax|css)\//,
    'host-root static asset leaks across installations: '+name);
  assert.doesNotMatch(source,/(?:fetch\s*\(|const\s+api\s*=\s*)["']\/(?:js|ajax|css)\//,
    'host-root AJAX leaks across installations: '+name);
}
assert.notEqual(new URL('/ajax/alumnes/uc116ResumDescompte.php',scenarios[0].base).href,
  scenarios[0].base+'ajax/alumnes/uc116ResumDescompte.php',
  'negative fixture: root-absolute URL should not pass');
console.log(JSON.stringify({ok:true,scenarios:scenarios.map(x=>x.label),
  assertions:count+13,scope:'OFFLINE_RELATIVE_PATH_ONLY_NOT_COOKIE_OR_SESSION_VERIFICATION',
  deploymentAuthorized:false,readyToActivate:false}));
