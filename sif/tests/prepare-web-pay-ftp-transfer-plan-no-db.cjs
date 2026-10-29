'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const tool = path.join(__dirname, '../scripts/prepare-web-pay-ftp-transfer-plan.cjs');
const sha = bytes => crypto.createHash('sha256').update(bytes).digest('hex');
const work = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-transfer-plan-'));
function put(root,p,body){const full=path.join(root,p); fs.mkdirSync(path.dirname(full),{recursive:true});fs.writeFileSync(full,body);}
function setup(name){
  const folder=path.join(work,name);fs.mkdirSync(folder);
  const web='web-dev/htdocs/scripts/check.php',pay='pay-dev/htdocs/public/index.php';
  put(folder,web,'<?php if(PHP_SAPI!=="cli")exit(2);');
  put(folder,pay,'<?php echo 123;');
  const files=[{source:'web/scripts/check.php',destination:web,sha256:sha(fs.readFileSync(path.join(folder,web)))},
    {source:'sif/public/index.php',destination:pay,sha256:sha(fs.readFileSync(path.join(folder,pay)))}];
  for(const d of ['config','certificates','documents','logs','aeat-evidence'])put(folder,'pay-dev/htdocs/private/'+d+'/.htaccess','Require all denied\n');
  put(folder,'pay-dev/htdocs/private/checkout-release/release-manifest.json','{}\n');
  put(folder,'manifest.json',JSON.stringify({environment:'development',sourceCommit:'a'.repeat(40),
    sourceWorkingTreeModified:false,codeDependenciesComplete:true,readyToActivate:false,
    missingRuntimeDependencies:[],files}));
  return {folder,web,pay};
}
let cases=0;
function check(folder,success){const r=spawnSync(process.execPath,[tool,folder],{encoding:'utf8'});
 assert.equal(r.status===0,success,(r.stdout||'')+' '+(r.stderr||'')); cases++;}
try{
  const valid=setup('valid');check(valid.folder,true);
  const plan=JSON.parse(fs.readFileSync(path.join(valid.folder,'inventory/transfer-plan.json'),'utf8'));
  assert.equal(plan.fileCount,8);assert.equal(plan.web.files,1);assert.equal(plan.pay.files,7);
  assert.equal(plan.web.documentRoot,null);assert.equal(plan.readyToActivate,false);
  assert.equal(plan.files.every(f=>f.uploadAuthorized===false),true);
  assert.equal(plan.files.some(f=>f.relativePathUnderHostStagingRoot==='private/config/runtime-secrets.ini'),false);
  cases++;
  const tampered=setup('tampered');put(tampered.folder,tampered.web,'<?php hacked');check(tampered.folder,false);
  const activating=setup('activating');const fname=path.join(activating.folder,'manifest.json');
  const data=JSON.parse(fs.readFileSync(fname));data.readyToActivate=true;fs.writeFileSync(fname,JSON.stringify(data));check(activating.folder,false);
  const missing=setup('missing');fs.unlinkSync(path.join(missing.folder,'pay-dev/htdocs/private/checkout-release/release-manifest.json'));check(missing.folder,false);
  console.log(JSON.stringify({ok:true,cases,scope:'OFFLINE_SYNTHETIC_NO_DB_NO_FTPS'}));
}finally{fs.rmSync(work,{recursive:true,force:true});}
