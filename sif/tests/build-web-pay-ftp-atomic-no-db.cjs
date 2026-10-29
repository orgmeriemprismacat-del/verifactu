'use strict';
// Offline-only safety cases. The heavy failure cleanup can be opted into on a
// complete checkout; no FTP, DB, HTTP, payment, SQL or AEAT work is performed.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const builder = path.join(__dirname,'../scripts/build-web-pay-ftp.cjs');
const temp = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-atomic-ftp-'));
let cases = 0;
try {
  const exists = path.join(temp,'existing-output');
  fs.mkdirSync(exists);
  fs.writeFileSync(path.join(exists,'PRESERVE.txt'),'immutable existing destination\n');
  const refusal = spawnSync(process.execPath,[builder,exists],{encoding:'utf8'});
  assert.notEqual(refusal.status,0,'builder must reject preexisting output');
  assert.equal(fs.readFileSync(path.join(exists,'PRESERVE.txt'),'utf8'),'immutable existing destination\n');
  assert.equal(fs.readdirSync(temp).some(name=>name.startsWith('existing-output.building-')),false);
  ++cases;

  // Only run when explicitly requested: copies the full release inventory to
  // a temporary local directory to test cleanup after a failed PHP inspector.
  if (process.env.RUN_FTP_BUILDER_FAILURE_CLEANUP_TEST === '1') {
    const destination = path.join(temp,'build-must-fail');
    const failed = spawnSync(process.execPath,[builder,destination],{
      encoding:'utf8',timeout:120000,maxBuffer:1024*1024,
      env:{...process.env,PHP_BINARY:path.join(temp,'nonexistent-php-interpreter')}
    });
    assert.notEqual(failed.status,0,'missing PHP binary must abort builder');
    assert.equal(fs.existsSync(destination),false,'failed build may not publish final output');
    assert.equal(fs.readdirSync(temp).some(name=>name.startsWith('build-must-fail.building-')),false,
      'failed build may not leave partial sibling');
    ++cases;
  }
  console.log(JSON.stringify({ok:true,cases,
    heavyCleanupExecuted:process.env.RUN_FTP_BUILDER_FAILURE_CLEANUP_TEST==='1',
    scope:'OFFLINE_ATOMIC_OUTPUT_NO_FTPS_NO_DB'}));
} finally {
  fs.rmSync(temp,{recursive:true,force:true});
}
