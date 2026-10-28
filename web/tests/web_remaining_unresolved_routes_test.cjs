#!/usr/bin/env node
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const blocked=JSON.parse(fs.readFileSync(path.join(root,'web/config/full-web-remaining-route-blockers.json'),'utf8'));
const routes=JSON.parse(fs.readFileSync(path.join(root,'web/config/full-web-route-dispositions.json'),'utf8'));
const manifest=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
const rules=fs.readFileSync(path.join(root,'web/.htaccess'),'utf8');
const expected=[
 'pagina_confirmacio_inscripcio.php','pagina_pagament.php',
 'pagina_efectuar_pagament.php','pagina_descompte_amic.php','pagina_descompte_grup.php'
].sort();
assert.equal(blocked.schemaVersion,1);
assert.equal(blocked.decisionStatus,'PENDING');
assert.equal(blocked.deploymentAuthorized,false);
assert.equal(blocked.mergeAsFullWebAuthorized,false);
const list=blocked.groupings.flatMap(x=>x.routes);
assert.deepEqual(list.slice().sort(),expected,'exact unresolved WWW targets');
assert.equal(new Set(list).size,list.length,'no duplicate blocking entries');
const stillMissing=routes.routes.filter(x=>x.status==='PENDING_IMPLEMENTATION_AND_E2E').map(x=>x.file).sort();
assert.deepEqual(stillMissing,expected,'all unresolved routes remain explicit, no silent promotion');
for(const group of blocked.groupings){
 assert.ok(group.requires.length>=3,'each group needs actionable decision contract');
 for(const file of group.routes) {
  const record=routes.routes.find(x=>x.file===file);
  assert.ok(record,'missing route disposition: '+file);
  assert.equal(record.action,group.disposition,'action mismatch: '+file);
  if (file === 'pagina_descompte_grup.php') {
    assert.ok(fs.existsSync(path.join(root,'web',file)),'GRUP legacy page must be inventoried');
    assert.ok(!manifest.webFiles.includes(file),'legacy GRUP presentation must not be shipped on DEV');
  } else {
    assert.ok(!fs.existsSync(path.join(root,'web',file)),'unreviewed PHP present: '+file);
    assert.ok(!manifest.webFiles.includes(file),'unreviewed PHP published in release: '+file);
  }
  assert.ok(rules.includes('/' + file),'route must remain inventoried: '+file);
 }
}
// No absent high-risk PHP handler can become executable through a stray FTP upload.
const guardedPhp=['pagina_confirmacio_inscripcio','pagina_pagament','pagina_efectuar_pagament','pagina_descompte_amic'];
const guardRule='RewriteRule ^(?:'+guardedPhp.join('|')+')\\.php(?:/|$) - [R=404,END,NC]';
assert.ok(rules.includes(guardRule),'four deprecated transactional PHP handlers require Apache 404 guard');
assert.ok(rules.indexOf(guardRule)<rules.indexOf('# BEGIN PAY migration'),'guard must precede redirect');
for(const name of guardedPhp) assert.ok(!manifest.webFiles.includes(name+'.php'),'transaction handler packaged: '+name);
const groupCond = String.raw`RewriteCond %{THE_REQUEST} "\s/+pagina_descompte_grup\.php(?:[?\s]|$)" [NC]`;
const groupRule = String.raw`RewriteRule ^pagina_descompte_grup\.php$ - [R=404,END,NC]`;
assert.ok(rules.includes(groupCond+'\n'+groupRule),'GRUP direct PHP access is guarded, preserving internal rewrite');
assert.ok(rules.indexOf(groupRule)<rules.indexOf('# BEGIN PAY migration'),'GRUP direct guard precedes redirect');
const devGroupHost = String.raw`RewriteCond %{HTTP_HOST} ^web-dev\.prisma\.cat$ [NC]`;
const devGroupRoot = String.raw`RewriteRule ^descompte-curs-grup/?$ - [R=404,END,NC]`;
const devGroupSlug = String.raw`RewriteRule ^descompte-curs-grup/(?!confirmacio(?:/|$)).+ - [R=404,END,NC]`;
assert.ok(rules.includes(devGroupHost + '\n' + devGroupRoot),'unsafe GRUP root blocked on DEV');
assert.ok(rules.includes(devGroupHost + '\n' + devGroupSlug),'unsafe GRUP slugs blocked on DEV');
assert.ok(!manifest.webFiles.includes('js1619773569/mostrarDescompteGrup.min.js'),
  'legacy GRUP JS must not bypass canonical SIF checkout');
const legacySourceGuard = "RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]";
assert.ok(rules.includes(legacySourceGuard),'all three legacy URL sources must fail closed');
assert.ok(rules.indexOf(legacySourceGuard) < rules.indexOf('# BEGIN PAY migration'),
 'legacy URL guard must precede PAY redirects');
const risk=blocked.groupings.find(x=>x.group==='legacy_payment_compatibility');
assert.ok(risk.routes.includes('pagina_pagament.php'));
assert.equal(routes.paymentActivationAuthorized,false);
assert.equal(routes.deploymentAuthorized,false);
console.log('WEB 5 unresolved destinations guarded as PENDING: STATIC CONTRACT PASS (no PHP/MySQL/HTTP/FTP executed)');
