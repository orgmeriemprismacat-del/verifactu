'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const verifier = path.join(__dirname, '../scripts/verify-web-pay-ftp-bundle.cjs');
const digest = content => crypto.createHash('sha256').update(content).digest('hex');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'pris-web-pay-ftp-'));
const put = (p, value) => { const f=path.join(tmp,p); fs.mkdirSync(path.dirname(f),{recursive:true});fs.writeFileSync(f,value); };
const json = (p, value) => put(p, JSON.stringify(value,null,2)+'\n');
const read = p => fs.readFileSync(path.join(tmp,p));
const sourceCommit = '6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7';
const web = 'web-dev/htdocs/index.php';
const pay = 'pay-dev/htdocs/public/index.php';
const support = [
  'INSTAL-LACIO-FTP.md','inventory/routes.json','inventory/connections.json',
  'inventory/migrations.json','inventory/physical-validation.json',
  'inventory/transfer-plan.json',
  'dependency-report.json','sif-code-report.json'
];
function fixture() {
  fs.rmSync(tmp, {recursive:true,force:true});fs.mkdirSync(tmp,{recursive:true});
  put(web, '<?php echo "web";'); put(pay, '<?php echo "pay";');
  const files = [{source:'web/index.php',destination:web,sha256:digest(read(web))},
    {source:'sif/public/index.php',destination:pay,sha256:digest(read(pay))}];
  json('manifest.json', {environment:'development',hosts:['pay-dev.prisma.cat','web-dev.prisma.cat'],
    sourceCommit,sourceWorkingTreeModified:false,codeDependenciesComplete:true,
    missingRuntimeDependencies:[],readyToActivate:false,files});
  for(const p of support) put(p,p.endsWith('.json')?'{"code_dependencies_complete":true}\n':'safe\n');
  json('inventory/transfer-plan.json',{
    sourceCommit,readyToActivate:false,deploymentAuthorized:false,
    includesSqlExecution:false,startsWorkers:false,configuresFlags:false,
    web:{documentRoot:null,documentRootPhysicallyConfirmed:false,files:1},
    pay:{documentRootPhysicallyConfirmed:true,files:1},
    fileCount:2,files:files.map(item=>({sourceInBundle:item.destination,
      sha256:item.sha256,host:item.destination.startsWith('web-dev/')
        ? 'web-dev.prisma.cat':'pay-dev.prisma.cat',
      uploadAuthorized:false,backupExistingFirst:true,verifyRemoteBytesAfterCopy:true}))
  });
  refresh();
}
function refresh() {
  const entries=[];
  function rec(p='') {
    for(const item of fs.readdirSync(path.join(tmp,p),{withFileTypes:true})) {
      const rel=path.posix.join(p,item.name);
      if(item.isDirectory())rec(rel);
      else if(item.isFile()&&rel!=='bundle-integrity.json')entries.push({path:rel,sha256:digest(read(rel))});
    }
  }
  rec();
  json('bundle-integrity.json',{sourceCommit,readyToActivate:false,files:entries});
}
let count=0;
function run(name, expected) {
  const r=spawnSync(process.execPath,[verifier,tmp],{encoding:'utf8'});
  if(expected) assert.equal(r.status,0,name+': '+r.stdout+' '+r.stderr);
  else assert.notEqual(r.status,0,name+': validator wrongly accepted unsafe bundle '+r.stdout);
  count++;
}
try {
  fixture(); run('valid fixture',true);
  put(web,'tampered');run('tampered payload',false);
  fixture(); put('pay-dev/htdocs/public/unlisted.php','<?php');run('unexpected public file',false);
  fixture(); put('pay-dev/htdocs/public/secret.key','secret');refresh();run('hash-listed public key',false);
  fixture(); put('configuration/servidors-dev/pay-dev/htdocs/private/config/runtime-secrets.ini','password=123');refresh();run('configuration secrets',false);
  fixture(); put('pay-dev/htdocs/private/worker.php','<?php');refresh();run('unexpected private code',false);
  fixture(); const m=JSON.parse(read('manifest.json'));m.files[1].source='web/index.php';json('manifest.json',m);refresh();run('wrong PAY source',false);
  fixture(); const transfer=JSON.parse(read('inventory/transfer-plan.json'));
  transfer.files[0].uploadAuthorized=true;json('inventory/transfer-plan.json',transfer);refresh();
  run('transfer plan silently enables upload',false);
  fixture();const wrong=JSON.parse(read('inventory/transfer-plan.json'));
  wrong.files[1].sha256='0'.repeat(64);json('inventory/transfer-plan.json',wrong);refresh();
  run('transfer plan SHA mismatch',false);
  fixture();const omitted=JSON.parse(read('inventory/transfer-plan.json'));
  omitted.files.pop();omitted.fileCount=1;omitted.pay.files=0;
  json('inventory/transfer-plan.json',omitted);refresh();run('transfer plan missing PAY release file',false);
  fixture(); const i=JSON.parse(read('bundle-integrity.json'));i.files.push(i.files[0]);json('bundle-integrity.json',i);run('duplicate SHA entry',false);
  if (process.platform !== 'win32') {
    fixture(); const d=path.join(tmp,'web-dev/htdocs/extra-link');fs.symlinkSync(path.join(tmp,web),d);run('unexpected symlink',false);
  }
  fixture(); const m2=JSON.parse(read('manifest.json'));m2.codeDependenciesComplete=false;json('manifest.json',m2);refresh();run('failed dependencies',false);
  console.log('PASS: '+count+' offline integrity fixtures');
} finally { fs.rmSync(tmp,{recursive:true,force:true}); }
