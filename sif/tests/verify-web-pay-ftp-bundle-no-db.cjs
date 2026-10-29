'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');
const verifier = path.join(__dirname, '../scripts/verify-web-pay-ftp-bundle.cjs');
const planner = path.join(__dirname, '../scripts/prepare-web-pay-ftp-transfer-plan.cjs');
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
  'dependency-report.json','sif-code-report.json','php-syntax-report.json'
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
  json('php-syntax-report.json',{ok:true,php_syntax_complete:true,
    checked_php:2,counts_by_host:{'web-dev':1,'pay-dev':1},
    syntax_errors:[],unsafe_files:[],
    scope:'ALL_STAGED_PHP_PARSE_ONLY_NOT_APPLICATION_EXECUTION',
    readyToActivate:false});
  for (const d of ['config','certificates','documents','logs','aeat-evidence']) {
    put('pay-dev/htdocs/private/'+d+'/.htaccess','Require all denied\n');
  }
  put('pay-dev/htdocs/private/checkout-release/release-manifest.json','{}\n');
  const result=spawnSync(process.execPath,[planner,tmp],{encoding:'utf8'});
  assert.equal(result.status,0,'FTPS fixture planner: '+result.stderr);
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
  fixture();const shifted=JSON.parse(read('inventory/transfer-plan.json'));
  shifted.files.find(x=>x.host==='web-dev.prisma.cat').relativePathUnderHostStagingRoot='index-compromised.php';
  json('inventory/transfer-plan.json',shifted);refresh();run('transfer WEB upload path redirection',false);
  fixture();const shiftedPay=JSON.parse(read('inventory/transfer-plan.json'));
  shiftedPay.files.find(x=>x.host==='pay-dev.prisma.cat').relativePathUnderHostStagingRoot='public/evil.php';
  json('inventory/transfer-plan.json',shiftedPay);refresh();run('transfer PAY upload path redirection',false);
  fixture();const missingDeny=JSON.parse(read('inventory/transfer-plan.json'));
  missingDeny.files=missingDeny.files.filter(x=>!x.sourceInBundle.endsWith('/certificates/.htaccess'));
  missingDeny.fileCount=missingDeny.files.length;
  json('inventory/transfer-plan.json',missingDeny);refresh();run('transfer missing private deny file',false);
  fixture();put('inventory/forged-worker.php','<?php echo "unexpected";');
  refresh();run('hash-listed rogue inventory script',false);
  fixture();put('configuration/servidors-dev/unknown-secret.txt','secret-like-data');
  refresh();run('hash-listed rogue configuration file',false);
  fixture();put('offline-migrations/web/2026_10_29_000001_rogue.sql','SELECT 1;');
  refresh();run('hash-listed undeclared offline WEB SQL',false);
  fixture();
  const sql='offline-migrations/web/2026_10_29_000001_review.sql';
  put(sql,'-- harmless SQL inventory fixture\nSELECT 1;');
  json('inventory/web-migrations.json',{
    scope:'WEB_SQL_OFFLINE_REVIEW_ONLY',count:1,
    executionAuthorized:false,appliedSchemaVerified:false,
    historicalSqlExcludedFromExecution:[],
    files:[{source:'web/database/migrations/2026_10_29_000001_review.sql',
      destination:sql,sha256:digest(read(sql)),classification:'REVIEW_ONLY',
      appliedOnHosting:null}]
  });
  refresh();run('declared offline WEB SQL is accepted',true);
  fixture();
  const malformed='offline-migrations/web/2026_10_29_000001_review.sql';
  put(malformed,'SELECT 1;');
  json('inventory/web-migrations.json',{scope:'WEB_SQL_OFFLINE_REVIEW_ONLY',
    count:1,executionAuthorized:false,appliedSchemaVerified:false,
    files:[{source:'web/database/migrations/2026_10_29_000001_review.sql',
      destination:malformed,sha256:'0'.repeat(64),appliedOnHosting:null}]});
  refresh();run('WEB catalog inconsistent SHA',false);
  fixture();const failedPhp=JSON.parse(read('php-syntax-report.json'));
  failedPhp.php_syntax_complete=false;json('php-syntax-report.json',failedPhp);
  refresh();run('staged PHP lint report fails even with resealed SHA',false);
  fixture();const fakePhp=JSON.parse(read('php-syntax-report.json'));
  fakePhp.counts_by_host['pay-dev']=0;json('php-syntax-report.json',fakePhp);
  refresh();run('staged PAY PHP syntax not checked',false);
  fixture();const fakeCoverage=JSON.parse(read('php-syntax-report.json'));
  fakeCoverage.checked_php=4;
  fakeCoverage.counts_by_host={'web-dev':2,'pay-dev':2};
  json('php-syntax-report.json',fakeCoverage);refresh();
  run('PHP coverage falsely claims extra files with resealed SHA',false);
  fixture(); const i=JSON.parse(read('bundle-integrity.json'));i.files.push(i.files[0]);json('bundle-integrity.json',i);run('duplicate SHA entry',false);
  if (process.platform !== 'win32') {
    fixture(); const d=path.join(tmp,'web-dev/htdocs/extra-link');fs.symlinkSync(path.join(tmp,web),d);run('unexpected symlink',false);
  }
  fixture(); const m2=JSON.parse(read('manifest.json'));m2.codeDependenciesComplete=false;json('manifest.json',m2);refresh();run('failed dependencies',false);
  console.log('PASS: '+count+' offline integrity fixtures');
} finally { fs.rmSync(tmp,{recursive:true,force:true}); }
