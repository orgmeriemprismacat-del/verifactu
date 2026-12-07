#!/usr/bin/env node
'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

/**
 * Offline, regression-only contract. Checks real mod_rewrite rule syntax and
 * ordering; does NOT substitute for Apache/Browser/HTTP tests on WEB-DEV.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const htaccess = fs.readFileSync(sourcePath(path.join(root, 'web/.htaccess')), 'utf8');
const ledger = JSON.parse(fs.readFileSync(sourcePath(path.join(root, 'web/config/full-web-remaining-route-blockers.json')), 'utf8'));
const payRoutes = fs.readFileSync(sourcePath(path.join(root, 'sif/config/pay-web-routes.php')), 'utf8');
const legacyPathRule = 'RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]';
const handlerRule = 'RewriteRule ^(?:pagina_confirmacio_inscripcio|pagina_pagament|pagina_efectuar_pagament|pagina_descompte_amic|pagina_descompte_grup)\\.php(?:/|$) - [R=404,END,NC]';
assert.equal(htaccess.split(legacyPathRule).length,2,'legacy URL guard must appear once');
assert.equal(htaccess.split(handlerRule).length,2,'direct handler guard must appear once');
const pathAt = htaccess.indexOf(legacyPathRule);
const directAt = htaccess.indexOf(handlerRule);
const payAt = htaccess.indexOf('# BEGIN PAY migration');
const legacyFallbackAt = htaccess.indexOf('RewriteRule ^confirmacio_antic/(.+)');
assert.ok(pathAt >= 0 && pathAt < directAt && directAt < payAt &&
    payAt < legacyFallbackAt,'legacy URL rejection precedes all redirects and fallback rewrites');
const capture=legacyPathRule.match(/^RewriteRule\s+(\S+)\s+-\s+\[([^\]]+)\]$/);
assert.ok(capture,'legacy route guard must parse');
const pattern=new RegExp(capture[1],capture[2].includes('NC')?'i':'');
let checked=0;
for (const pathOnly of [
 'confirmacio_antic/x',
 'confirmacio_antic/a/b/c',
 'pagament_antic/codi%2Fcomplex',
 'pagament_antic/x?token=sensitive',
 'efectuarPagament_antic/',
 'efectuarPagament_antic/raw',
 'CONFIRMACIO_ANTIC/X'
]) {
 assert.ok(pattern.test(pathOnly),'old route must fail closed: '+pathOnly);
 checked++;
}
for (const pathOnly of [
 'confirmacio/course-safe','pagament/course-safe','pagaments/order',
 'efectPagAuto','realitzaPagamentAutomatic.php',
 'api/redsys/callback.php','descompte-amic/confirmacio/x',
 'pagina_pagament_automatic.php','pagament_antics/fake','/confirmacio_antic'
]) {
 assert.ok(!pattern.test(pathOnly),'canonical PAY/new URL must not be rejected: '+pathOnly);
 checked++;
}
for (const method of ['GET','HEAD','POST']) {
 // No RewriteCond before this rule: it must reject every method.
 const preceding=htaccess.slice(htaccess.lastIndexOf('\n',pathAt-1)+1,pathAt).trim();
 assert.equal(preceding,'','no method predicate may precede old URL guard: '+method);
 checked++;
}
for (const oldRoute of ['confirmacio_antic','pagament_antic','efectuarPagament_antic']) {
 assert.ok(!payRoutes.includes("'"+oldRoute+"'"),'PAY must not map old keys directly: '+oldRoute);
 checked++;
}
for (const rule of ['RewriteRule ^confirmacio_antic/(.+) /pagina_confirmacio_inscripcio.php',
 'RewriteRule ^pagament_antic/(.+) /pagina_pagament.php',
 'RewriteRule ^efectuarPagament_antic/ /pagina_efectuar_pagament.php']) {
 assert.ok(htaccess.includes(rule),'unreachable historical rewrite retained only for audit');
 checked++;
}
assert.equal(ledger.decisionStatus,'PENDING');
assert.equal(ledger.apacheFailClosed.response,404);
assert.deepEqual(ledger.apacheFailClosed.legacySourcePaths.sort(),[
 'confirmacio_antic','efectuarPagament_antic','pagament_antic'
].sort());
assert.equal(ledger.mergeAsFullWebAuthorized,false);
assert.equal(ledger.deploymentAuthorized,false);
console.log('PASS: legacy WEB payment entrypoints fail closed, '+checked+' negative/positive cases; STATIC ONLY');
