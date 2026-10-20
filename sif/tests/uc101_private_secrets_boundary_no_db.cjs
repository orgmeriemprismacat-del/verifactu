// UC-101: actual PAY private INI placement check, no DB/HTTP/production data.
// Executes the exact config loader and router in a disposable filesystem tree.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

const php = process.env.PHP_BINARY || 'php';
const repo = path.resolve(__dirname, '../..');
const work = fs.mkdtempSync(path.join(os.tmpdir(), 'uc101-private-ini-'));
let passed = 0;
const check = (yes,description) => {assert.ok(yes,description);++passed;};
const app = path.join(work, 'isolated-sif');
const publicRoot = path.join(app, 'public');
const privateRoot = path.join(app, 'private', 'config');
const loader = path.join(app, 'config', 'load-runtime-secrets.php');
const router = path.join(app, 'src', 'Http', 'PayWebRouter.php');
const create = filename => fs.mkdirSync(path.dirname(filename),{recursive:true});
for(const [source,target] of [
    ['sif/config/load-runtime-secrets.php',loader],
    ['sif/src/Http/PayWebRouter.php',router],
]){
    create(target);
    fs.copyFileSync(path.join(repo,source),target);
}
fs.mkdirSync(publicRoot,{recursive:true});
fs.mkdirSync(privateRoot,{recursive:true});
const privateIni=path.join(privateRoot,'runtime-secrets.ini');
const siblingIni=path.join(app,'public-backup.ini');
const publicIni=path.join(publicRoot,'runtime-secrets.ini');
const nestedIni=path.join(publicRoot,'config','runtime-secrets.ini');
for(const filename of [privateIni,siblingIni,publicIni,nestedIni]){
    create(filename);
    fs.writeFileSync(filename,'SIF_ENV="development"\nSIF_UC101_SYNTHETIC="fixture-only"\n');
}
const inPublicSymlink=path.join(app,'private','public-alias.ini');
const outsidePublicSymlink=path.join(app,'private','private-alias.ini');
fs.symlinkSync(publicIni,inPublicSymlink);
fs.symlinkSync(privateIni,outsidePublicSymlink);

const probe=`try {
    $loaded = require ${JSON.stringify(loader)};
    echo json_encode(['ok'=>true,'loaded'=>$loaded,'env'=>getenv('SIF_ENV'),
      'private'=>getenv('SIF_UC101_SYNTHETIC')]);
} catch (Throwable $e) {
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
    exit(51);
}`;
const run=(filename,env='')=>{
    const result=spawnSync(php,['-r',probe],{encoding:'utf8',windowsHide:true,
        env:{...process.env,SIF_ENV:env,SIF_RUNTIME_SECRETS_FILE:filename}});
    check(!result.error && result.stderr==='','PHP stderr remains empty');
    let object;
    try{object=JSON.parse(result.stdout);}catch{
        throw new Error('Invalid JSON: '+result.stdout.slice(0,300));
    }
    return {status:result.status,value:object};
};
try{
    for(const safe of [privateIni,siblingIni,outsidePublicSymlink]){
        const result=run(safe);
        check(result.status===0 && result.value.ok===true,'private INI allowed');
        check(result.value.env==='development','private INI environment loaded');
        check(result.value.private==='fixture-only','synthetic fixture loaded');
    }
    for(const bad of [publicIni,nestedIni,inPublicSymlink]){
        const result=run(bad);
        check(result.status===51,'public/symlink INI rejected before parse');
        check(result.value.error==='SIF_RUNTIME_SECRETS_LOCATION_UNSAFE','generic safe error');
        check(!JSON.stringify(result.value).includes('fixture-only'),'secret value never reflected');
    }
    const absent=run(path.join(work,'missing.ini'),'development');
    check(absent.status===0,'missing INI remains permitted for isolated tests');
    check(absent.value.loaded===false,'missing INI returns false');
    check(absent.value.env==='development','process env preserved');
    check(absent.value.private===false || absent.value.private==='',
        'missing INI never creates synthetic fixture variable');
    console.log('UC-101 private secrets: '+passed+' PASS, 0 FAIL (exact PHP, synthetic files, no HTTP/DB)');
}finally{
    fs.rmSync(work,{force:true,recursive:true});
}
