// UC-101: real native PAY HTTP Host boundary on PHP loopback.
// Only synthetic forms, no database credentials, TLS, bank or fiscal writes.
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc101-native-pay-'));
const quoted = name => JSON.stringify(path.join(root, name)).replace(/\\/g, '/');
const router = path.join(temp, 'router.php');
fs.writeFileSync(router, `<?php
if (str_starts_with($_SERVER['REQUEST_URI'], '/__probe')) {
    require ${quoted('sif/config/load-runtime-secrets.php')};
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'environment' => (string)getenv('SIF_ENV')]);
} elseif (str_starts_with($_SERVER['REQUEST_URI'], '/api/factures/issue.php')) {
    require ${quoted('sif/public/api/factures/issue.php')};
} elseif (str_starts_with($_SERVER['REQUEST_URI'], '/api/redsys/callback.php')) {
    require ${quoted('sif/public/api/redsys/callback.php')};
} elseif (str_starts_with($_SERVER['REQUEST_URI'], '/sif/versions/index.php')) {
    require ${quoted('sif/public/sif/versions/index.php')};
} elseif (str_starts_with($_SERVER['REQUEST_URI'], '/maintenance/verifactu-document-runtime.php')) {
    require ${quoted('sif/public/maintenance/verifactu-document-runtime.php')};
} else {
    http_response_code(404);
}
`);
const hosts = {development:'pay-dev.prisma.cat',test:'pay-test.prisma.cat',
    preproduction:'pay-pre.prisma.cat',production:'pay.prisma.cat'};
let checks=0;
const verify=(condition,msg)=>{assert.ok(condition,msg);++checks;};
const sleep=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const freePort=async()=>{
    const server=net.createServer();
    await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
    const port=server.address().port;
    await new Promise(resolve=>server.close(resolve));
    return port;
};
const request=(port,host,uri,method='GET',body='',extra={})=>new Promise((resolve,reject)=>{
    const req=http.request({host:'127.0.0.1',port,method,path:uri,headers:{
        Host:host,'Content-Type':'application/x-www-form-urlencoded',
        'Content-Length':Buffer.byteLength(body),
        ...extra,
    }},res=>{
        let data='';
        res.setEncoding('utf8');
        res.on('data',x=>data+=x);
        res.on('end',()=>resolve({status:res.statusCode,body:data,headers:res.headers}));
    });
    req.on('error',reject);
    req.setTimeout(3500,()=>req.destroy(new Error('loopback request timeout')));
    req.end(body);
});
const scenario=async(env,privateIni)=>{
    const host=hosts[env];
    const ini=path.join(temp,`${env}.ini`);
    if(privateIni)fs.writeFileSync(ini,`SIF_ENV="${env}"
SIF_UC101_TEST_MARKER="not-a-secret"
`);
    const childEnv={...process.env,
        SIF_RUNTIME_SECRETS_FILE:privateIni?ini:path.join(temp,'absent.ini'),
        SIF_ENV:privateIni?'':env,SIF_DB_DSN:'',SIF_DB_USER:'',SIF_DB_PASSWORD:'',
    };
    const port=await freePort();
    let logs='';
    const child=spawn(php,['-S','127.0.0.1:'+port,router],{
        env:childEnv,stdio:['ignore','pipe','pipe'],windowsHide:true,
    });
    for(const stream of [child.stdout,child.stderr])stream.on('data',x=>logs+=x);
    try {
        let ready=false;
        for(let i=0;i<40;i++){
            try{await request(port,host,'/unmatched');ready=true;break;}
            catch{await sleep(100);}
        }
        verify(ready,'PHP started '+env+logs.slice(-350));
        const good=await request(port,host,'/__probe');
        verify(good.status===200,'valid host '+env+' '+(privateIni?'INI':'process'));
        verify(JSON.parse(good.body).environment===env,'environment resolved from correct origin');
        const forwarded=await request(port,host,'/__probe','GET','',{
            'X-Forwarded-Host': 'pay.prisma.cat',
            'X-Forwarded-Proto': 'https',
        });
        verify(forwarded.status===200,'untrusted forwarded Host cannot override real Host');
        const upper=await request(port,host.toUpperCase(),'/__probe');
        verify(upper.status===200,'DNS host case insensitive');
        const rejected=[host+':443',host+'.attacker.invalid','untrusted.invalid',
            ...Object.values(hosts).filter(x=>x!==host)];
        for(const wrong of rejected){
            const denied=await request(port,wrong,'/__probe');
            verify(denied.status===421,'wrong Host rejected '+wrong+' for '+env);
            verify(denied.headers.location===undefined,'no cross-origin Location');
            verify(denied.headers['set-cookie']===undefined,'no cookie');
            verify(!denied.body.includes('SIF_'),'no config metadata response');
        }
        const wrong=env==='production'?'pay-dev.prisma.cat':'pay.prisma.cat';
        const issue=await request(port,wrong,'/api/factures/issue.php','POST','synthetic-no-hmac');
        verify(issue.status===421,'actual invoice PHP rejects mismatched Host before DB');
        verify(issue.headers.location===undefined,'no invoice redirect');
        verify(issue.headers['set-cookie']===undefined,'no invoice cookie');
        const cb=await request(port,wrong,'/api/redsys/callback.php','POST',
            'Ds_SignatureVersion=HMAC_SHA256_V1&Ds_MerchantParameters=synthetic&Ds_Signature=synthetic');
        verify(cb.status===421,'actual Redsys PHP rejects mismatched Host before DB');
        verify(!cb.body.includes('synthetic'),'bank request not echoed');
        const panel=await request(port,wrong,'/sif/versions/index.php');
        verify(panel.status===421,'version panel wrong Host rejected before session or DB');
        verify(panel.headers['set-cookie']===undefined,'version panel session not started');
        const maintenance=await request(port,wrong,'/maintenance/verifactu-document-runtime.php');
        verify(maintenance.status===421,'maintenance verifier wrong Host rejected before token or DB');
    }finally{
        if(child.exitCode===null && child.signalCode===null){
            child.kill();
            await Promise.race([new Promise(resolve=>child.once('exit',resolve)),sleep(2000)]);
        }
    }
};
(async()=>{
    try {
        for(const env of Object.keys(hosts)){
            await scenario(env,false);
            await scenario(env,true);
        }
        const cli=spawnSync(php,['-r',`putenv("SIF_ENV=development");
$_SERVER["HTTP_HOST"]="pay.prisma.cat";
require ${quoted('sif/config/load-runtime-secrets.php')};echo "CLI_OK";`],{
            encoding:'utf8',env:{...process.env,SIF_ENV:'development',
                SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')},
        });
        verify(cli.status===0 && cli.stdout==='CLI_OK','CLI does not require Host');
        const walk=dir=>fs.readdirSync(dir,{withFileTypes:true}).flatMap(e=>{
            const p=path.join(dir,e.name);
            return e.isDirectory()?walk(p):[p];
        });
        const api=path.join(root,'sif/public/api');
        let canonical=0;
        for(const file of walk(api).filter(p=>p.endsWith('.php'))){
            const relative=path.relative(api,file).replaceAll('\\','/');
            const source=fs.readFileSync(file,'utf8');
            if(relative==='dev-course-preflight.php'){
                verify(source.includes('SIF_ENV')&&source.includes('preflight-uc014-dev.php'),
                    'DEV diagnostic has dedicated host gate');
            }else{
                verify(source.includes('/config/sif.php'),
                    'native endpoint uses canonical config: '+relative);
                canonical++;
            }
        }
        verify(canonical>35,'canonical config imported in 35+ native APIs');
        const sifConfig=fs.readFileSync(path.join(root,'sif/config/sif.php'),'utf8');
        verify(sifConfig.includes("'/load-runtime-secrets.php'"),
            'canonical SIF config calls private loader');
        for(const folder of ['sif/public/sif','sif/public/maintenance']){
            const phpFiles=walk(path.join(root,folder)).filter(p=>p.endsWith('.php'));
            verify(phpFiles.length>0,'PAY panel/maintenance routes enumerated: '+folder);
            for(const file of phpFiles){
                const source=fs.readFileSync(file,'utf8');
                verify(source.includes('/config/sif.php') || source.includes('/config/load-runtime-secrets.php'),
                    'panel/maintenance must load protected configuration: '+file);
            }
        }
        console.log(`UC-101 native PAY Host: ${checks} PASS, 0 FAIL (PHP loopback; no DB/TLS)`);
    }finally{fs.rmSync(temp,{recursive:true,force:true});}
})().catch(err=>{console.error(err);process.exitCode=1;});
