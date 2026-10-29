'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const {open}=require('../scripts/lib/pinned-git-sources.cjs');
const work=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-ftp-git-pin-'));
const git=(...args)=>{
  const r=spawnSync('git',args,{cwd:work,encoding:'utf8'});
  assert.equal(r.status,0,r.stderr);
  return r.stdout.trim();
};
const put=(name,bytes)=>{
  const target=path.join(work,name);
  fs.mkdirSync(path.dirname(target),{recursive:true});
  fs.writeFileSync(target,bytes);
};
let cases=0;
try {
  git('init','-q');git('config','user.email','synthetic@example.invalid');
  git('config','user.name','Synthetic Test');
  put('.gitignore','untracked/**\n');
  put('web/index.php','<?php echo "a";\n');
  put('sif/scripts/worker.php','<?php echo "worker";\n');
  git('add','.');git('commit','-q','-m','fixture');
  const pin=open(work);
  assert.equal(pin.head,git('rev-parse','HEAD'));
  assert.equal(pin.assertCommittedFile('web/index.php',fs.readFileSync(path.join(work,'web/index.php'))).length,40);cases++;
  assert.throws(()=>pin.assertCommittedFile('web/index.php',Buffer.from('evil')),/source bytes differ/);cases++;
  put('web/index.php','<?php echo "changed but not committed";\n');
  assert.throws(()=>pin.assertCommittedFile('web/index.php',fs.readFileSync(path.join(work,'web/index.php'))),/source bytes differ/);cases++;
  put('untracked/ignored.php','<?php echo 123;');
  assert.throws(()=>pin.assertCommittedFile('untracked/ignored.php',fs.readFileSync(path.join(work,'untracked/ignored.php'))),/untracked/);cases++;
  assert.throws(()=>pin.assertCommittedFile('../secrets.ini',Buffer.alloc(1)),/invalid requested source/);cases++;
  assert.throws(()=>pin.assertCommittedFile('sif/scripts/worker.php','not bytes'),/invalid requested source/);cases++;
  if(process.platform!=='win32'){
    fs.unlinkSync(path.join(work,'sif/scripts/worker.php'));
    fs.symlinkSync(path.join(work,'web/index.php'),path.join(work,'sif/scripts/worker.php'));
    assert.throws(()=>pin.assertCommittedFile('sif/scripts/worker.php',fs.readFileSync(path.join(work,'sif/scripts/worker.php'))),/unsafe source filesystem/);cases++;
  }
  console.log(JSON.stringify({ok:true,cases,scope:'OFFLINE_GIT_OBJECT_SOURCES_NO_DB_NO_FTPS'}));
}finally{fs.rmSync(work,{recursive:true,force:true});}
