'use strict';
// Offline one-command orchestrator fixture. No real WEB/PAY files or server calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const original = path.resolve(__dirname,'../scripts/package-web-pay-ftps-dev.cjs');
const temp = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-ftp-runner-fixture-'));
const root = path.join(temp,'checkout'), outputs = path.join(temp,'outputs');
fs.mkdirSync(root,{recursive:true});fs.mkdirSync(outputs);
let cases=0;
function put(p,body) {
  const f=path.join(root,p);fs.mkdirSync(path.dirname(f),{recursive:true});
  fs.writeFileSync(f,body);
}
function putLines(p,lines){put(p,lines.join('\n')+'\n');}
function run(bin,args,env={}) {
  return spawnSync(bin,args,{cwd:root,encoding:'utf8',timeout:30000,
    maxBuffer:1024*1024,env:{...process.env,...env}});
}
function git(...args) {
  const r=run('git',args);
  assert.equal(r.status,0,'git '+args.join(' ')+': '+r.stderr);
  return r.stdout.trim();
}
function make(output,sha,env={}) {
  return run(process.execPath,['sif/scripts/package-web-pay-ftps-dev.cjs',
    '--output='+output,'--expect-source-commit='+sha,'--double-build'],env);
}
try {
  const source=fs.readFileSync(original);
  put('sif/scripts/package-web-pay-ftps-dev.cjs',source);
  const targets=[...source.toString('utf8').matchAll(/\['(?:node|python)','([^']+)'(?:,[^\]]*)?\]/g)]
    .map(m=>m[1]).filter(p=>p.startsWith('sif/tests/')||p.startsWith('web/')||p.startsWith('scripts/'));
  assert.ok(targets.length>=10,'new release gates must be part of the fixture');
  for (const p of targets) putLines(p,p.endsWith('.py')
    ? ["print('synthetic test pass')"]
    : ["console.log('synthetic test pass');"]);
  putLines('sif/scripts/build-web-pay-ftp.cjs',[
    "const fs=require('node:fs'),path=require('node:path'),cp=require('node:child_process');",
    "const output=path.resolve(process.argv[2]);",
    "const sha=cp.execFileSync('git',['rev-parse','HEAD'],{cwd:path.resolve(__dirname,'../..'),encoding:'utf8'}).trim();",
    "fs.mkdirSync(output,{recursive:true});",
    "fs.writeFileSync(path.join(output,'manifest.json'),JSON.stringify({sourceCommit:sha,codeDependenciesComplete:true,sourceWorkingTreeModified:false,missingRuntimeDependencies:[],readyToActivate:false,files:[{source:'web/index.php',destination:'web-dev/htdocs/index.php',sha256:'0'.repeat(64)}]}));",
    "fs.writeFileSync(path.join(output,'index.php'),'<?php echo 123;');",
    "console.log('synthetic build complete');"
  ]);
  putLines('sif/scripts/verify-web-pay-ftp-bundle.cjs',[
    "const fs=require('node:fs'),path=require('node:path');",
    "const m=JSON.parse(fs.readFileSync(path.join(process.argv[2],'manifest.json'),'utf8'));",
    "if(m.readyToActivate!==false||m.codeDependenciesComplete!==true)process.exit(3);",
    "console.log('synthetic verification complete');"
  ]);
  putLines('sif/scripts/create-web-pay-ftp-zip.py',[
    "import hashlib,json,os,pathlib,sys,zipfile",
    "root=pathlib.Path(sys.argv[1]); target=pathlib.Path(sys.argv[2])",
    "target.parent.mkdir(parents=True,exist_ok=True)",
    "with zipfile.ZipFile(target,'w') as z:",
    "    for name in ('index.php','manifest.json'):",
    "        body=(root/name).read_bytes()",
    "        if os.getenv('PRISMA_SYNTHETIC_NONDETERMINISTIC')=='1' and target.name=='repro.zip':",
    "            body+=b'DIFFERENT_SECOND_RELEASE'",
    "        info=zipfile.ZipInfo(name,date_time=(1980,1,1,0,0,0))",
    "        info.compress_type=zipfile.ZIP_DEFLATED",
    "        z.writestr(info,body)",
    "checksum=hashlib.sha256(target.read_bytes()).hexdigest()",
    "target.with_name(target.name+'.sha256').write_text(checksum+'  '+target.name+'\\n')",
    "print(json.dumps({'ok':True,'sha256':checksum}))",
  ]);
  putLines('sif/scripts/verify-web-pay-ftp-zip.py',[
    "import hashlib,json,pathlib,sys,zipfile",
    "a=pathlib.Path(sys.argv[1])",
    "checksum=hashlib.sha256(a.read_bytes()).hexdigest()",
    "assert a.with_name(a.name+'.sha256').read_text()==checksum+'  '+a.name+'\\n'",
    "with zipfile.ZipFile(a) as z:",
    "    assert z.testzip() is None",
    "    if len(sys.argv)==4:",
    "        assert sys.argv[2]=='--extract-to'",
    "        dest=pathlib.Path(sys.argv[3])",
    "        assert not dest.exists()",
    "        dest.mkdir()",
    "        z.extractall(dest)",
    "print(json.dumps({'ok':True,'readyToActivate':False}))",
  ]);
  git('init','-q');
  git('config','user.email','fixture@example.invalid');
  git('config','user.name','Offline Fixture');
  git('add','.');
  git('commit','-q','-m','Synthetic fixture');
  const sha=git('rev-parse','HEAD');
  let dir=path.join(outputs,'success');
  let result=make(dir,sha);
  assert.equal(result.status,0,'expected synthetic success: '+result.stderr+' '+result.stdout);
  const proof=JSON.parse(fs.readFileSync(path.join(dir,'build-evidence.json'),'utf8'));
  assert.equal(proof.sourceCommit,sha);
  assert.equal(proof.doubleBuildVerified,true);
  assert.equal(proof.tests.length,targets.length);
  assert.equal(proof.readyToActivate,false);
  assert.equal(proof.hostingValidated,false);
  assert.ok(fs.existsSync(path.join(dir,'web-pay-dev.zip.sha256')));
  cases++;

  dir=path.join(outputs,'double-build-mismatch');
  result=make(dir,sha,{PRISMA_SYNTHETIC_NONDETERMINISTIC:'1'});
  assert.notEqual(result.status,0,'mismatched second ZIP accepted');
  assert.match(result.stderr,/different ZIP hashes/);
  assert.equal(fs.existsSync(dir),false);
  assert.equal(fs.readdirSync(outputs).some(name=>name.startsWith('.double-build-mismatch.building-')),false);
  cases++;

  dir=path.join(outputs,'existing');
  fs.mkdirSync(dir);
  fs.writeFileSync(path.join(dir,'DO_NOT_DELETE'),'KEEP');
  result=make(dir,sha);
  assert.notEqual(result.status,0);
  assert.equal(fs.readFileSync(path.join(dir,'DO_NOT_DELETE'),'utf8'),'KEEP');
  cases++;

  dir=path.join(outputs,'wrong-commit');
  result=make(dir,'0'.repeat(40));
  assert.notEqual(result.status,0);
  assert.equal(fs.existsSync(dir),false);
  cases++;

  fs.appendFileSync(path.join(root,'sif/scripts/verify-web-pay-ftp-bundle.cjs'),'// changed\n');
  dir=path.join(outputs,'dirty-checkout');
  result=make(dir,sha);
  assert.notEqual(result.status,0);
  assert.equal(fs.existsSync(dir),false);
  cases++;

  console.log(JSON.stringify({ok:true,cases,gateCount:targets.length,
    scope:'SYNTHETIC_ORCHESTRATION_ONLY_NO_REAL_PACKAGE_OR_FTPS'}));
} finally {fs.rmSync(temp,{recursive:true,force:true});}
