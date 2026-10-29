'use strict';
// Test the fail-closed CLI boundary only. Never build/upload, connect to a DB,
// emit invoices, run workers, change flags, or call AEAT.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname,'../..');
const runner = path.join(root,'sif/scripts/package-web-pay-ftps-dev.cjs');
const work = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-ftps-cli-'));
const wrongSha = '0'.repeat(40);
let cases=0;
function reject(name,argv,output) {
  const r=spawnSync(process.execPath,[runner,...argv],{cwd:root,encoding:'utf8',timeout:10000});
  assert.notEqual(r.status,0,name+': unexpectedly accepted unsafe request');
  if (output) assert.equal(fs.existsSync(output),false,name+': created unsafe output');
  cases++;
}
try {
  const existing=path.join(work,'pre-existing');
  fs.mkdirSync(existing);
  fs.writeFileSync(path.join(existing,'PRESERVE.txt'),'operator content\n');
  reject('missing args',[]);
  reject('un-pinned commit',['--output='+path.join(work,'un-pinned')],path.join(work,'un-pinned'));
  reject('invalid commit',['--output='+path.join(work,'bad-sha'),'--expect-source-commit=no'],
    path.join(work,'bad-sha'));
  reject('unexpected skip option',['--output='+path.join(work,'skip'),
    '--expect-source-commit='+wrongSha,'--skip-checks'],path.join(work,'skip'));
  reject('duplicate option',['--output='+path.join(work,'duplicate'),
    '--output='+path.join(work,'duplicate2'),'--expect-source-commit='+wrongSha],
    path.join(work,'duplicate'));
  reject('wrong source commit',['--output='+path.join(work,'wrong'),
    '--expect-source-commit='+wrongSha],path.join(work,'wrong'));
  reject('pre-existing operator output',['--output='+existing,
    '--expect-source-commit='+wrongSha]);
  assert.equal(fs.readFileSync(path.join(existing,'PRESERVE.txt'),'utf8'),'operator content\n');
  const forbidden=path.join(root,'sif','tests','new-unsafe-release');
  reject('disallow source-tree output',['--output='+forbidden,
    '--expect-source-commit='+wrongSha],forbidden);
  assert.equal(fs.readdirSync(work).some(name=>name.includes('.building-')),false);
  console.log(JSON.stringify({ok:true,cases,scope:'NO_BUILD_NO_DB_NO_FTPS'}));
} finally {
  fs.rmSync(work,{recursive:true,force:true});
}
