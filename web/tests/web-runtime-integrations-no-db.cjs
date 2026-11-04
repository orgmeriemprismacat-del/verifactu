'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const crypto=require('node:crypto');
const {inspect}=require('../tools/inspect-web-runtime-integrations.cjs');
const base=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-integration-source-'));
let passed=0;
const check=(_name,test)=>{test();passed++;};
try{
 const root=path.join(base,'web');
 fs.mkdirSync(path.join(root,'public/mailing'),{recursive:true});
 const target=path.join(root,'public/mailing/subscripcio.php');
 check('missing original source is a separate integration dependency',()=>{
  const report=inspect(root);
  assert.equal(report.ok,true);assert.equal(report.complete,false);
  assert.deepEqual(report.missingSources,['public/mailing/subscripcio.php']);
 });
 fs.writeFileSync(target,'');
 check('empty PHP file is not a usable existing source',()=>assert.equal(inspect(root).complete,false));
 const contents='<?php // representative original source bytes, never executed\n';
 fs.writeFileSync(target,contents);
 check('regular source is fingerprinted but never executed or treated as consent',()=>{
  const report=inspect(root);
  assert.equal(report.complete,true);
  assert.equal(report.newsletterConfirmation.sha256,crypto.createHash('sha256').update(contents).digest('hex'));
  assert.equal(report.newsletterConfirmation.handlerSemanticsVerified,false);
  assert.equal(report.newsletterConfirmation.subscriptionConfirmed,false);
  assert.equal(report.activationAuthorized,false);
 });
 fs.unlinkSync(target);
 const external=path.join(base,'external.php');fs.writeFileSync(external,contents);
 fs.symlinkSync(external,target);
 check('symlinked handler cannot satisfy dependency',()=>assert.equal(inspect(root).complete,false));
 fs.unlinkSync(target);fs.rmdirSync(path.dirname(target));
 const externalDir=path.join(base,'external-mailing');fs.mkdirSync(externalDir);fs.writeFileSync(path.join(externalDir,'subscripcio.php'),contents);
 fs.symlinkSync(externalDir,path.dirname(target),'dir');
 check('symlinked handler parent cannot satisfy dependency',()=>assert.equal(inspect(root).complete,false));
 fs.unlinkSync(path.dirname(target));fs.rmdirSync(path.join(root,'public'));
 fs.symlinkSync(externalDir,path.join(root,'public'),'dir');
 check('symlinked public root cannot satisfy dependency',()=>assert.equal(inspect(root).complete,false));
 console.log(JSON.stringify({ok:true,scope:'LOCAL_INTEGRATION_SOURCE_INSPECTOR_NO_DB',passed}));
}finally{fs.rmSync(base,{recursive:true,force:true});}
