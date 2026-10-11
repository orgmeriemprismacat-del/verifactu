// Real PHP HTTP transport, synthetic checkout runtime. No live DB/Redsys calls.
// Run: PHP_BINARY=/path/to/php node web/tests/pay_domain_http_test.cjs
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const http = require('node:http');
const net = require('node:net');
const {spawn} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-pay-http-'));
const runtime = path.join(temp, 'runtime');
fs.mkdirSync(path.join(runtime, 'inc'), {recursive:true});
fs.mkdirSync(path.join(runtime, 'ajax'));

fs.copyFileSync(path.join(root, 'sif/checkout-legacy/pagina_confirmacio_grup_automatic.php'), path.join(runtime, 'pagina_confirmacio_grup_automatic.php'));
fs.copyFileSync(path.join(root, 'web/inc/PrismaPayUrls.php'), path.join(runtime, 'inc/PrismaPayUrls.php'));
const echo = '<?php header("Content-Type: application/json"); echo json_encode(["method"=>$_SERVER["REQUEST_METHOD"],"uri"=>$_SERVER["REQUEST_URI"],"query"=>$_GET,"post"=>$_POST,"body"=>file_get_contents("php://input")]);';
for(const file of ['pagina_confirmacio_inscripcio_automatic.php', 'pagina_efectuar_pagament_automatic.php','realitzaPagamentAutomatic.php',
    'respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php','ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php',
    'ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php']) {
    fs.writeFileSync(path.join(runtime,file), echo);
}
// Synthetic fixture mirrors the source file hashes without secrets/DB.
const crypto = require('node:crypto');
const files = {};
for (const folder of ['', 'ajax', 'inc']) {
    const dir = path.join(runtime, folder);
    for (const entry of fs.readdirSync(dir, {withFileTypes:true})) {
        if (!entry.isFile()) continue;
        const rel = (folder ? folder + '/' : '') + entry.name;
        const bytes = fs.readFileSync(path.join(dir, entry.name));
        files[rel] = {sha256:crypto.createHash('sha256').update(bytes).digest('hex')};
    }
}
fs.writeFileSync(path.join(runtime, '.pay-stage-manifest.json'), JSON.stringify({
    schema:'prisma-pay-checkout-stage-v1',deploy_ready:false,files
}));
const quote = s => "'" + s.replace(/\\/g,'/').replace(/'/g,"\\'") + "'";
const router = path.join(temp, 'router.php');
fs.writeFileSync(router, '<?php if (str_starts_with($_SERVER["REQUEST_URI"], "/api/redsys/callback.php")) { require ' +
    quote(path.join(root,'sif/public/api/redsys/callback.php')) + '; } else { require ' + quote(path.join(root,'sif/public/pay-web.php')) + '; }');
let child;
const request = (port, url, method='GET', body='', host='pay-test.prisma.cat') => new Promise((resolve,reject)=>{
    const req=http.request({hostname:'127.0.0.1',port,path:url,method,headers:{
        Host:host, 'Content-Type':'application/x-www-form-urlencoded', 'Content-Length':Buffer.byteLength(body)
    }},res=>{
        let data=''; res.setEncoding('utf8'); res.on('data',c=>data+=c);
        res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:data}));
    });
    req.on('error',reject); req.end(body);
});
(async()=>{
    const socket=net.createServer();
    await new Promise(r=>socket.listen(0,'127.0.0.1',r));
    const port=socket.address().port; await new Promise(r=>socket.close(r));
    child=spawn(process.env.PHP_BINARY || 'php',['-S','127.0.0.1:'+port,router],{
        cwd:temp,windowsHide:true,stdio:['ignore','pipe','pipe'],
        env:{...process.env,SIF_ENV:'test',SIF_PAY_WEB_ROUTER_ENABLED:'1',SIF_PAY_WEB_ROOT:runtime,SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')}
    });
    let log='';child.stderr.on('data',c=>log+=c);child.stdout.on('data',c=>log+=c);
    child.on('error',e=>{log+=e.message;});
    let ready=false;
    for(let i=0;i<50;i++){
        try{await request(port,'/missing');ready=true;break;}catch{await new Promise(r=>setTimeout(r,100));}
    }
    assert.ok(ready,log);
    let result=await request(port,'/confirmacio/course/a%2Bb%2Fc%3D?key=attacker&q=%2B%2F%3D');
    assert.equal(result.status,200);
    let parsed=JSON.parse(result.body);
    assert.equal(parsed.query.key,'course/a+b/c=');
    assert.equal(parsed.query.q,'+/=');
    assert.equal(result.headers.location,undefined);
    assert.match(result.headers['cache-control'],/no-store/);
    assert.match(result.headers['x-robots-tag'],/noindex, nofollow, noarchive/);
    const body='Ds_MerchantParameters=a%2Bb%2Fc%3D&Ds_Signature=sign%2B%2F%3D';
    for(const url of ['/efectPagAuto','/efectPagAuto/','/realitzaPagamentAutomatic.php?x=1']) {
        for(let i=0;i<2;i++) {
            result=await request(port,url,'POST',body);
            assert.equal(result.status,200);
            parsed=JSON.parse(result.body);
            assert.equal(parsed.body,body); assert.equal(parsed.post.Ds_MerchantParameters,'a+b/c=');
            assert.equal(result.headers.location,undefined);
        }
    }
    for(const url of ['/respostaOkPagamentAutomatic.php','/respostaKoPagamentAutomatic.php']) {
        for(const method of ['GET','POST']) assert.equal((await request(port,url,method)).status,200);
    }
    // The real pack page sets its host-only cookie on pay, then redirects on pay.
    result=await request(port,'/packs/confirmacio/','POST','confirmationToken=v2.test_token');
    assert.equal(result.status,303);assert.equal(result.headers.location,'/packs/confirmacio/');
    assert.match(result.headers['set-cookie'][0],/uc015_pack_confirmation=v2.test_token/);
    assert.match(result.headers['set-cookie'][0],/secure; HttpOnly; SameSite=Strict/i);
    assert.doesNotMatch(result.headers['set-cookie'][0],/Domain=/i);
    // A POST already in flight on www receives a token form, not an HTTP redirect.
    result=await request(port,'/packs/confirmacio/','POST','confirmationToken=v2.test_token','www.prisma.cat');
    assert.equal(result.status,200);assert.equal(result.headers.location,undefined);
    assert.match(result.body,/action="https:\/\/pay-test\.prisma\.cat\/packs\/confirmacio\/"/);
    assert.match(result.body,/name="confirmationToken" value="v2.test_token"/);
    // A handler changed after staging must fail closed even when the manifest exists.
    const tamperPath = path.join(runtime, 'pagina_pagament_automatic.php');
    const original = fs.readFileSync(tamperPath);
    fs.appendFileSync(tamperPath, '\\n/* modified since staging */');
    assert.equal((await request(port,'/pagament/example')).status,503);
    fs.writeFileSync(tamperPath, original);
    assert.equal((await request(port,'/pagament/example')).status,200);
    assert.equal((await request(port,'/api/redsys/callback.php')).status,405);
    assert.equal((await request(port,'/efectPagAuto/')).status,405);
    assert.equal((await request(port,'/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php')).status,405);
    result=await request(port,'/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php','POST','keyEncr=v2.test%2Btoken%2F%3D');
    assert.equal(result.status,200);
    parsed=JSON.parse(result.body);
    assert.equal(parsed.post.keyEncr,'v2.test+token/=');
    assert.equal((await request(port,'/confirmacio/a','HEAD')).body,'');
    for(const url of ['/confirmacioProva/a','/regal/pagamentProva/a','/.env','/dump.sql','/private/config/runtime-secrets.ini','/ajax/enviarInscripcio.php','/cursos/foo']) {
        result=await request(port,url);assert.equal(result.status,404,url);
        assert.match(result.headers['cache-control'],/no-store/);
    }
    console.log('PAY HTTP: POST body/signature preservation, tokens/query, returns, pack cookies/relay, HEAD and protected paths PASS');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{
    if(child)child.kill();
    // Deliberately retain this small synthetic fixture for failure diagnosis.
});
