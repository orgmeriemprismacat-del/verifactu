// Execute the actual CLI entry point against isolated stubs; no real SIF/TPV.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const script=path.join(__dirname,'../scripts/comvive-redsys-expired-intent-recovery.php');
const stub=String.raw`<?php
namespace Prisma\Sif\Service {
    class ExpiredRedsysRecoveryPolicy {
        static function assertConfig(array $c):string { if(getenv('FIXTURE')==='environment')throw new \RuntimeException('RECOVERY_ENVIRONMENT_MISMATCH'); return 'production'; }
        static function mode():string{return 'PREFLIGHT';}
        static function actor():string {if(getenv('FIXTURE')==='actor')throw new \RuntimeException('RECOVERY_ACTOR_UNAVAILABLE');return 'private-actor';}
    }
    class ExpiredRedsysRecoveryInbox {
        static function open($root,$env){if(file_exists($root.'/private/redsys-expired-recovery'))throw new \RuntimeException('Unexpected inbox creation');return null;}
    }
    class ExpiredRedsysRecoveryJob {
        function __construct(...$args){}
        function run($inbox,$key,$apply):array {
            if($apply)throw new \RuntimeException('Unexpected APPLY');
            if(getenv('FIXTURE')==='job')throw new \RuntimeException('SENSITIVE_SAMPLE_SECRET');
            return ['status'=>'WAITING_PRIVATE_INBOX','mode'=>'PREFLIGHT','candidates'=>['CURS'=>2,'PACK'=>0,'GRUP'=>0,'USOC_ALUMNE'=>0,'REGAL'=>0],'retired'=>0];
        }
    }
}
namespace Prisma\Sif\Database {
    class ConnectionFactory {
        static function make($c){if(getenv('FIXTURE')==='database')throw new \RuntimeException('SENSITIVE_SAMPLE_SECRET');return null;}
    }
}
`;
const root=fs.mkdtempSync(path.join(os.tmpdir(),'uc112-report-'));
let n=0;
function check(value,message){assert.ok(value,message);n++;}
try{
    for(const dir of ['scripts','config','src','private'])fs.mkdirSync(path.join(root,dir));
    const entry=path.join(root,'scripts',path.basename(script));
    fs.copyFileSync(script,entry);
    fs.writeFileSync(path.join(root,'config/sif.php'),"<?php if(getenv('FIXTURE')==='config')throw new RuntimeException('SENSITIVE_SAMPLE_SECRET');return ['redsys'=>['merchant_code'=>'000000000']];");
    fs.writeFileSync(path.join(root,'src/autoload.php'),stub);
    const logs=path.join(root,'private/logs');
    const latest=path.join(logs,'redsys-expired-intent-recovery-last.json');
    function run(mode){
        const result=spawnSync(process.env.PHP_BIN||'php',[entry],{env:{...process.env,FIXTURE:mode},encoding:'utf8',timeout:30000});
        if(result.error)throw result.error;
        return result;
    }
    function saved(){return JSON.parse(fs.readFileSync(latest,'utf8'));}
    for(let i=0;i<2;i++){
        const out=run('wait');
        check(out.status===0,'successful preflight exits zero');
        check(JSON.parse(out.stdout).status==='WAITING_PRIVATE_INBOX','stdout unchanged');
        const report=saved();
        check(report.status==='WAITING_PRIVATE_INBOX'&&report.stage==='FINISHED','waiting state saved');
        check(report.environment==='production'&&report.mode==='PREFLIGHT'&&report.exit_code===0,'context and exit code');
        check(report.candidates.CURS===2&&report.retired===0,'aggregate counts');
        check(report.started_at_utc.endsWith('Z')&&report.finished_at_utc.endsWith('Z'),'UTC timestamps');
        check(!fs.existsSync(path.join(root,'private/redsys-expired-recovery')),'no proof inbox created');
        if(process.platform!=='win32')check((fs.statSync(latest).mode&0o777)===0o600,'private latest permissions');
    }
    for(const [fixture,stage,reason] of [
        ['config','CONFIG','RECOVERY_UNAVAILABLE'],
        ['environment','ENVIRONMENT','RECOVERY_ENVIRONMENT_MISMATCH'],
        ['actor','ACTOR','RECOVERY_ACTOR_UNAVAILABLE'],
        ['database','DATABASE','RECOVERY_UNAVAILABLE'],
        ['job','RECOVERY','RECOVERY_UNAVAILABLE']
    ]){
        const out=run(fixture),report=saved();
        check(out.stderr.includes(reason),'stable stderr reason');
        check(report.stage===stage&&report.status==='ERROR'&&report.error_code===reason&&report.exit_code===1,'error report '+fixture);
        check(!JSON.stringify(report).includes('SENSITIVE_SAMPLE_SECRET')&&!out.stderr.includes('SENSITIVE_SAMPLE_SECRET'),'no raw secret');
    }
    const archives=fs.readdirSync(logs).filter(f=>/^redsys-expired-intent-recovery-\d{8}-\d{6}-[a-f0-9]{16}\.json$/.test(f));
    check(archives.length===7,'one unique archive per run');
    for(const name of archives){
        const file=path.join(logs,name);
        check(JSON.parse(fs.readFileSync(file,'utf8')).diagnostic_version==='UC112_EXPIRED_RECOVERY_V1','valid archive');
        if(process.platform!=='win32')check((fs.statSync(file).mode&0o777)===0o600,'private archive permissions');
    }
    check(!fs.readdirSync(logs).some(f=>f.startsWith('.uc112-report-')),'no temporary leftovers');
    const target=path.join(root,'untouched.json');
    fs.writeFileSync(target,'untouched');
    fs.unlinkSync(latest);fs.symlinkSync(target,latest);
    check(run('wait').stderr.includes('RECOVERY_PRIVATE_REPORT_WRITE_FAILED'),'reject symlink latest');
    check(fs.readFileSync(target,'utf8')==='untouched','symlink destination unchanged');
    fs.renameSync(logs,path.join(root,'oldlogs'));
    fs.mkdirSync(path.join(root,'outside'));fs.symlinkSync(path.join(root,'outside'),logs);
    check(run('wait').stderr.includes('RECOVERY_PRIVATE_REPORT_WRITE_FAILED'),'reject linked log directory');
    check(fs.readdirSync(path.join(root,'outside')).length===0,'no external files');
    console.log('PASS '+n+' offline private-report checks');
}finally{fs.rmSync(root,{recursive:true,force:true});}
