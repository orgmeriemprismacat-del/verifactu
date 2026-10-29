'use strict';
// No FTP, PHP runtime, DB, real credentials, staging activation or HTTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const {validate} = require('../scripts/lib/ftps-transfer-plan-policy.cjs');
const tool = path.join(__dirname,'../scripts/prepare-web-pay-ftp-transfer-plan.cjs');
const work = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-ftps-policy-'));
const sha = b => crypto.createHash('sha256').update(b).digest('hex');
const put = (root, name, bytes) => {
  const dest=path.join(root,name); fs.mkdirSync(path.dirname(dest),{recursive:true});fs.writeFileSync(dest,bytes);
};
function fixture(){
  const root=path.join(work, 'case-'+fs.readdirSync(work).length);fs.mkdirSync(root);
  const web='web-dev/htdocs/index.php';
  const pay='pay-dev/htdocs/public/index.php';
  put(root,web,'<?php echo "web";');put(root,pay,'<?php echo "pay";');
  const files=[{source:'web/index.php',destination:web,sha256:sha(fs.readFileSync(path.join(root,web)))},
    {source:'sif/public/index.php',destination:pay,sha256:sha(fs.readFileSync(path.join(root,pay)))}];
  for (const d of ['config','certificates','documents','logs','aeat-evidence']) {
    put(root,`pay-dev/htdocs/private/${d}/.htaccess`,'Require all denied\n');
  }
  put(root,'pay-dev/htdocs/private/checkout-release/release-manifest.json','{}\n');
  const manifest={environment:'development',sourceCommit:'a'.repeat(40),
    readyToActivate:false,sourceWorkingTreeModified:false,codeDependenciesComplete:true,
    missingRuntimeDependencies:[],files};
  put(root,'manifest.json',JSON.stringify(manifest));
  const generated=spawnSync(process.execPath,[tool,root],{encoding:'utf8'});
  assert.equal(generated.status,0,generated.stderr);
  const plan=JSON.parse(fs.readFileSync(path.join(root,'inventory/transfer-plan.json'),'utf8'));
  return {root,manifest,plan};
}
let cases=0;
function rejected(name, change){
  const {root,manifest,plan}=fixture();change(plan,manifest,root);
  assert.throws(()=>validate(root,manifest,plan),/FTPS_TRANSFER_PLAN_POLICY/,name);
  ++cases;
}
try {
  const {root,manifest,plan}=fixture();
  const result=validate(root,manifest,plan);
  assert.equal(result.verifiedTransferFiles,8);
  ++cases;
  rejected('tamper WEB server subpath',p=>{p.files.find(x=>x.host==='web-dev.prisma.cat').relativePathUnderHostStagingRoot='../../public/index.php';});
  rejected('tamper PAY server subpath',p=>{p.files.find(x=>x.host==='pay-dev.prisma.cat').relativePathUnderHostStagingRoot='public/other.php';});
  rejected('tamper role',p=>{p.files[0].role='PAY_PUBLIC_DOCUMENTROOT';});
  rejected('tamper source',p=>{p.files[0].source='sif/public/index.php';});
  rejected('tamper type',p=>{p.files.find(x=>x.host==='web-dev.prisma.cat').kind='GENERATED_PRIVATE_DENY_RULE';});
  rejected('tamper byte count',p=>{p.files[0].bytes+=1;p.bytes+=1;});
  rejected('add unsafe extra field',p=>{p.files[0].overrideRemote=true;});
  rejected('drop private deny',p=>{p.files=p.files.filter(x=>!x.sourceInBundle.endsWith('/config/.htaccess'));p.fileCount--;});
  rejected('enable operation',p=>{p.files[0].uploadAuthorized=true;});
  rejected('silently claim WEB root confirmed',p=>{p.web.documentRootPhysicallyConfirmed=true;});
  rejected('claim wrong PAY root',p=>{p.pay.documentRoot='/furanet/sites/pay.prisma.cat/web/htdocs/public';});
  rejected('weaken do-not-transfer',p=>{p.neverTransfer.pop();});
  rejected('replace Apache deny with allow',(_,__,root)=>{
    fs.writeFileSync(path.join(root,'pay-dev/htdocs/private/config/.htaccess'),'Require all granted\n');
  });
  console.log(JSON.stringify({ok:true,cases,scope:'OFFLINE_SYNTHETIC_NO_FTPS'}));
} finally {fs.rmSync(work,{recursive:true,force:true});}
