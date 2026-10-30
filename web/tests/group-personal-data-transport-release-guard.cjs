#!/usr/bin/env node
'use strict';
// Release-only privacy gate. Prevent WEB-DEV staging from exposing group
// personal data in URL query strings. No app PHP/HTTP/DB is executed.
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const js=read('web/js1619773569/mostrarDescompteGrup.min.js');
const routes=[
  'mostrar_formulari_inscripcions_grup.php',
  'mostrar_formulari_dades_contacte.php',
  'mostra_dades_curs_i_grup.php'
];
const errors=[];
for(const endpoint of routes){
  const url='/ajax/'+endpoint;
  const pos=js.indexOf('url: "'+url+'"');
  if(pos<0){errors.push('MISSING_REVIEWED_GROUP_AJAX_ROUTE: '+endpoint);continue;}
  // The reviewed JS uses $.ajax. Limit this scan to the same request block
  // to avoid a POST setting in another request being mistaken for this one.
  const end=js.indexOf('});',pos);
  const block=js.slice(pos,end>=0?end:pos+1300);
  if(!/method\s*:\s*["']POST["']/.test(block))
    errors.push('GROUP_PERSONAL_FIELDS_ON_GET_OR_NONPOST: '+endpoint);
  const php=read('web/ajax/'+endpoint);
  if(!/REQUEST_METHOD/.test(php)||!/\bPOST\b/.test(php))
    errors.push('GROUP_ENDPOINT_WITHOUT_POST_GUARD: '+endpoint);
  if(/\$_GET\s*\[\s*['"](?:nom|nomCentre|cognoms|dni|telefon|email|adreca|cp|poblacio|poble)['"]\s*\]/.test(php))
    errors.push('GROUP_PII_READ_FROM_QUERY_STRING: '+endpoint);
  if(!/\$_POST\s*\[/.test(php))
    errors.push('GROUP_POST_FIELDS_NOT_READ: '+endpoint);
  if(!/hash_equals\s*\(/.test(php)||!/(?:csrf|CSRF)/.test(php))
    errors.push('GROUP_POST_CSRF_NOT_VERIFIED: '+endpoint);
  if(!/(?:PublicWebMutationAuthorization|HTTP_ORIGIN|HTTP_SEC_FETCH_SITE)/.test(php))
    errors.push('GROUP_POST_SAME_ORIGIN_NOT_VERIFIED: '+endpoint);
}
const result={ok:errors.length===0,scope:'OFFLINE_WEB_GROUP_PRIVACY_GATE',
  filesChecked:routes.length,violations:errors,releaseAuthorized:false,
  readyToActivate:false};
console.log(JSON.stringify(result));
if(errors.length)process.exitCode=1;
