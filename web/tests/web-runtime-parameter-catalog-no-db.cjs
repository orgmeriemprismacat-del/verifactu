'use strict';
// The reviewed application source closure is the oracle. This does not read
// private hosting files or execute the bootstrap, application, DB or mail code.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {inspect}=require('../tools/inspect-web-runtime-parameters.cjs');
const root=path.resolve(__dirname,'../..');
let checks=0;
function check(callback){callback();checks++;}
const report=inspect();
check(()=>assert.equal(report.ok,true));
check(()=>assert.deepEqual(report.unresolvedDynamic,[]));
const expected=report.parameters.map(p=>p.name).sort();
const bootstrap=fs.readFileSync(path.join(root,'web/config/hosting/web-dev-runtime-bootstrap.php'),'utf8');
const block=bootstrap.match(/\$types\s*=\s*\[([\s\S]*?)\];/);
check(()=>assert.ok(block,'Finite bootstrap ENV type map must be inspectable'));
const entries=[...block[1].matchAll(/'([A-Z][A-Z0-9_]*)'\s*=>\s*'([^']+)'/g)];
const actual=entries.map(m=>m[1]).sort();
check(()=>assert.equal(new Set(actual).size,actual.length,'Duplicate bootstrap ENV schema key'));
check(()=>assert.deepEqual(actual,expected,'Bootstrap keys must exactly match actual reviewed WEB ENV consumers'));
check(()=>assert.deepEqual(entries.filter(m=>m[2]==='base').map(m=>m[1]).sort(),
 [...report.baseGloballyRequiredKeys].sort(),'Optional feature keys must not become global base requirements'));
const ini=fs.readFileSync(path.join(root,'web/config/hosting/web-dev-runtime-secrets.example.ini'),'utf8');
const declarations=[...ini.matchAll(/^\s*(?:[;#]\s*)?([A-Z][A-Z0-9_]*)\s*=/gm)].map(m=>m[1]);
check(()=>assert.equal(new Set(declarations).size,declarations.length,'Duplicate example ENV declaration'));
check(()=>assert.deepEqual([...declarations].sort(),expected,
 'Every source-supported key must be documented once, including optional commented keys'));
const active=new Map([...ini.matchAll(/^([A-Z][A-Z0-9_]*)\s*=\s*([^\r\n]*)$/gm)]
 .map(m=>[m[1],m[2].trim().replace(/^(['"])(.*)\1$/,'$2')]));
for(const key of report.baseGloballyRequiredKeys)
 check(()=>assert.ok(active.has(key),'Base key must be present in the example: '+key));
for(const row of report.parameters.filter(p=>p.typeProposal.kind==='boolean_flag'))
 check(()=>assert.ok(!active.has(row.name)||['','0','false','off','no'].includes(active.get(row.name).toLowerCase()),
  'Example must not activate a feature: '+row.name));
for(const key of ['WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED','WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED'])
 check(()=>assert.ok(!active.has(key),'Preserve consumer DEV defaults by leaving override unset: '+key));
for(const name of ['UC107_RECOVERY_PORTAL_HMAC_SECRET','UC107_RECOVERY_SECRETARY_HMAC_SECRET','SIF_REDSYS_PAYMENT_URL'])
 check(()=>assert.ok(report.parameters.find(p=>p.name===name)?.reads.some(r=>r.kind==='resolved_dynamic_getenv'),
  'Source-grounded dynamic ENV consumer must remain covered: '+name));
for(const name of ['UC014_COURSE_CHECKOUT_HMAC_SECRET','SIF_DB_PASSWORD','SIF_LEGACY_DB_PASSWORD',
 'SIF_LEGACY_INTRANET_DB_PASSWORD','SMTP_HOST','SMTP_USER','SMTP_PASSWORD'])
 check(()=>assert.ok(!actual.includes(name),'Do not admit unrelated PAY or invented universal SMTP keys: '+name));
check(()=>assert.equal(report.superglobalReads.filter(r=>r.source==='$_ENV').length,0,
 'A new direct $_ENV reader requires explicit inventory review'));
console.log(JSON.stringify({ok:true,scope:'WEB_RUNTIME_CATALOG_VS_ACTUAL_REVIEWED_SOURCE_CLOSURE_NO_DB',
 checks,sourceCommit:report.sourceCommit,reviewedWebFiles:report.closure.reviewedWebFiles,
 phpSourcesScanned:report.closure.phpAppAndPublicFilesScanned,parameters:expected.length,
 literalParameters:report.literalParameterCount,dynamicCallsites:report.dynamicCalls.length,
 baseGloballyRequired:report.baseGloballyRequiredKeys.length,bootstrapKeys:actual.length,
 exampleDeclarations:declarations.length,hostingVerified:false,activationAuthorized:false}));
