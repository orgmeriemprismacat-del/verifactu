'use strict';
/** Adversarial checks against a real, clean canonical builder output. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const crypto=require('node:crypto');
const {verify}=require('../tools/verify-web-dev-public-staging.cjs');
if(process.argv.length!==3){console.error('Usage: node web/tests/verify-web-dev-public-staging-no-db.cjs <verified-stage>');process.exit(2);}
const input=path.resolve(process.argv[2]);
assert.equal(verify(input).ok,true,'Input must be an actual clean-source stage');
const base=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-web-stage-check-'));
const results=[];
function check(name,mutate,pattern){
 const fixture=path.join(base,String(results.length));fs.mkdirSync(fixture);
 fs.copyFileSync(path.join(input,'manifest.json'),path.join(fixture,'manifest.json'));
 fs.copyFileSync(path.join(input,'web-public-assets-report.json'),path.join(fixture,'web-public-assets-report.json'));
 fs.copyFileSync(path.join(input,'web-runtime-integrations-report.json'),path.join(fixture,'web-runtime-integrations-report.json'));
 fs.cpSync(path.join(input,'web-dev'),path.join(fixture,'web-dev'),{recursive:true});
 try{mutate(fixture);assert.throws(()=>verify(fixture),pattern);results.push({name,ok:true});}
 finally{fs.rmSync(fixture,{recursive:true,force:true});}
}
function ledger(fixture,mutate){const p=path.join(fixture,'manifest.json');const m=JSON.parse(fs.readFileSync(p));mutate(m);fs.writeFileSync(p,JSON.stringify(m));}
try{
 check('reject unlisted private PHP under DocumentRoot',p=>fs.writeFileSync(path.join(p,'web-dev/htdocs/public/Credentials.php'),'<?php echo "private";'),/Unlisted physical/);
 check('reject unlisted JSON configuration',p=>fs.writeFileSync(path.join(p,'web-dev/htdocs/public/runtime.json'),'{}'),/Unlisted physical/);
 check('reject unlisted SQL',p=>fs.writeFileSync(path.join(p,'web-dev/htdocs/public/dump.sql'),'SELECT 1;'),/Unlisted physical/);
 check('reject changed real page bytes',p=>fs.appendFileSync(path.join(p,'web-dev/htdocs/public/index.php'),'changed'),/SHA mismatch/);
 check('reject incomplete library',p=>fs.unlinkSync(path.join(p,'web-dev/htdocs/vendor/dompdf/vendor/autoload.php')),/ENOENT/);
 check('reject symlink substitution',p=>{const f=path.join(p,'web-dev/htdocs/public/index.php');fs.unlinkSync(f);fs.symlinkSync('pagina.php',f);},/non-regular/);
 check('reject source relabelled as adapter',p=>ledger(p,m=>{m.files.find(f=>f.destination==='web-dev/htdocs/public/index.php').source='web/public/_web-entrypoint.php';}),/Unexpected WEB stage file or source/);
 check('reject original mailing source relabelled into a public endpoint',p=>ledger(p,m=>{
  m.files.find(f=>f.destination==='web-dev/htdocs/public/mailing/subscripcio.php').source='original/web/mailing/subscripcio.php';
 }),/Unexpected WEB stage file or source/);
 check('reject private source with recomputed ledger hash',p=>ledger(p,m=>{const f=m.files.find(f=>f.destination==='web-dev/htdocs/public/index.php');f.source='web/app/Curs.php';f.sha256=crypto.createHash('sha256').update(fs.readFileSync(path.resolve(__dirname,'../app/Curs.php'))).digest('hex');}),/Unexpected WEB stage file or source/);
 check('reject forged extra public class ledger',p=>{const destination='web-dev/htdocs/public/Curs.php';const bytes=fs.readFileSync(path.resolve(__dirname,'../app/Curs.php'));fs.writeFileSync(path.join(p,destination),bytes);ledger(p,m=>m.files.push({source:'web/app/Curs.php',destination,sha256:crypto.createHash('sha256').update(bytes).digest('hex')}));},/file count differs/);
 for(const relative of ['ajax/consultar_estat_pagament_receptor.php',
     'respostaPagamentReceptor.php','js1619773569/pay-recipient-return.js']){
  check('reject PAY-only recipient consumer '+relative,p=>{
   const source='web/public/'+relative;
   const destination='web-dev/htdocs/public/'+relative;
   const bytes=fs.readFileSync(path.resolve(__dirname,'../../',source));
   fs.writeFileSync(path.join(p,destination),bytes);
   ledger(p,m=>m.files.push({source,destination,sha256:crypto.createHash('sha256').update(bytes).digest('hex')}));
  },/file count differs/);
 }
 check('reject adapter build claim',p=>ledger(p,m=>{m.webPublicEntrypointAdapterStaged=true;}),/Not a clean/);
 check('reject dirty-source release claim',p=>ledger(p,m=>{m.sourceWorkingTreeModified=true;}),/Not a clean/);
 check('reject wrong clean source commit',p=>ledger(p,m=>{m.sourceCommit='0'.repeat(40);}),/current clean source commit/);
 check('reject forged literal-resource completeness claim',p=>ledger(p,m=>{m.webPublicAssetsComplete=!m.webPublicAssetsComplete;}),/Untrusted WEB public resource report/);
 check('reject modified public-resource report bytes',p=>fs.appendFileSync(path.join(p,'web-public-assets-report.json'),' '),/Untrusted WEB public resource report/);
 check('reject forged newsletter integration source availability',p=>ledger(p,m=>{m.webIntegrationSourcesComplete=!m.webIntegrationSourcesComplete;}),/Untrusted WEB runtime integration source report/);
 check('reject modified runtime integration source report',p=>fs.appendFileSync(path.join(p,'web-runtime-integrations-report.json'),' '),/Untrusted WEB runtime integration source report/);
 check('reject inferred newsletter consent from source presence',p=>ledger(p,m=>{m.webNewsletterConfirmationSemanticsVerified=true;}),/Untrusted WEB runtime integration source report/);
 for(const relative of ['admin.php','subscriptors.csv','preferences.php','uploads/private.pdf','logs/subscriptions.log']){
  check('reject unreviewed mailing member '+relative,p=>{
   const target=path.join(p,'web-dev/htdocs/public/mailing',relative);
   fs.mkdirSync(path.dirname(target),{recursive:true});
   fs.writeFileSync(target,'MUST_NOT_BE_PUBLISHED');
  },/Unlisted physical/);
 }
 console.log(JSON.stringify({ok:true,scope:'REAL_WEB_STAGE_TAMPER_TESTS',passed:results.length,results,deploymentAuthorized:false}));
}finally{fs.rmSync(base,{recursive:true,force:true});}
