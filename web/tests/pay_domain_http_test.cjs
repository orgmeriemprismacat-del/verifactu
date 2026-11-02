const {sourcePath} = require('./support/source-tree.cjs');
// Real PHP HTTP transport, synthetic checkout runtime. No live DB/Redsys calls.
// Run: PHP_BINARY=/path/to/php node web/tests/pay_domain_http_test.cjs
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const http = require('node:http');
const vm = require('node:vm');
const net = require('node:net');
const {spawn, execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-pay-http-'));
const runtime = path.join(temp, 'runtime');
fs.mkdirSync(path.join(runtime, 'inc'), {recursive:true});
fs.mkdirSync(path.join(runtime, 'ajax'));
fs.copyFileSync(path.join(root, 'web/app/PrismaWebLayout.php'), path.join(runtime, 'PrismaWebLayout.php'));
fs.copyFileSync(sourcePath(path.join(root, 'web/pagina_confirmacio_grup_automatic.php')), path.join(runtime, 'pagina_confirmacio_grup_automatic.php'));
fs.copyFileSync(sourcePath(path.join(root, 'web/inc/PrismaPayUrls.php')), path.join(runtime, 'inc/PrismaPayUrls.php'));
fs.copyFileSync(sourcePath(path.join(root, 'web/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php')), path.join(runtime, 'ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php'));
fs.copyFileSync(sourcePath(path.join(root, 'web/Uc108ConfirmationToken.php')), path.join(runtime, 'Uc108ConfirmationToken.php'));
// Read-only DB and rendering stand-ins isolate the real tastet transport/token code.
fs.writeFileSync(path.join(runtime, 'ConnexioBBDD_PreparedStatment.php'), `<?php
class ConnexioBBDDSTMT {
    function connectarBD() {} function desconectarBD() {} function closeStmt() {}
    function prepare($sql) { return new PayTestStatement(); }
}
class PayTestStatement {
    function bind_param($type, &$value) {} function execute() {}
    function bind_result(&$value) { $value = 'test-only-key'; }
    function fetch() { return true; }
}`);
for (const file of ['inc/buscarPaginaStmt.php', 'Text.php', 'Numero.php']) fs.writeFileSync(path.join(runtime, file), '<?php');
fs.writeFileSync(path.join(runtime, 'inc/missatgesError.php'), '<?php function missatgeError($code) { return "INVALID_TOKEN"; }');
fs.writeFileSync(path.join(runtime, 'PaginaConfirmacioTastet.php'), '<?php class PaginaConfirmacioTastet { function __construct(private $id) {} function mostrarPaginaConfirmacio() { return "CONFIRMED:" . $this->id; } }');
const echo = '<?php header("Content-Type: application/json"); echo json_encode(["method"=>$_SERVER["REQUEST_METHOD"],"uri"=>$_SERVER["REQUEST_URI"],"query"=>$_GET,"post"=>$_POST,"body"=>file_get_contents("php://input")]);';
for(const file of ['pagina_confirmacio_inscripcio_automatic.php', 'pagina_efectuar_pagament_automatic.php','realitzaPagamentAutomatic.php',
    'respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php','ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php']) {
    fs.writeFileSync(path.join(runtime,file), echo);
}
const quote = s => "'" + s.replace(/\\/g,'/').replace(/'/g,"\\'") + "'";
// Render real WEB/PAY templates, replacing only missing metadata/DB dependencies.
const webFixture=path.join(temp,'web-render');
const webPages=['pagina_inscripcions.php','pagina_inscripcio_pack.php','pagina_inscripcio_taller.php',
    'pagina_inscripcio_afiliats.php','pagina_inscripcions_tastets.php','pagina_confirmacio_inscripcio_automatic.php',
    'pagina_confirmacio_bescanvia.php',
    'respostaOkPagamentAutomatic.php','respostaKoPagamentAutomatic.php',
    'respostaOkPagamentRegal.php','respostaKoPagamentRegal.php','ajax/mostrar_header_2.php','ajax/mostrar_footer_2.php'];
for(const file of [...webPages,'inc/PrismaPayUrls.php','PrismaWebLayout.php']) {
    const target=path.join(webFixture,file);fs.mkdirSync(path.dirname(target),{recursive:true});
    fs.copyFileSync(sourcePath(path.join(root,'web',file)),target);
}
for(const file of ['inc/buscarMetaTags.php','inc/buscarMetaTagsStmt.php','inc/buscarPaginaStmt.php','inc/missatgesError.php','Text.php'])
    fs.writeFileSync(path.join(webFixture,file),'<?php // Synthetic metadata/calendar fixture.');
fs.writeFileSync(path.join(webFixture,'ConnexioBBDD_PreparedStatment.php'),`<?php
class ConnexioBBDDSTMT {
    function connectarBD() {} function desconectarBD() {} function closeStmt() {}
    function prepare($sql) { return new EmptyCalendarStatement(); }
}
class EmptyCalendarStatement {
    function execute() {} function bind_result(&...$values) {} function fetch() { return false; }
}`);
const webRender=path.join(temp,'web-render.php');
fs.writeFileSync(webRender,`<?php
$file = $_GET['file'] ?? ''; $env = $_GET['env'] ?? '';
$allowed = json_decode(${quote(JSON.stringify(webPages))}, true);
if (!in_array($file, $allowed, true) || !in_array($env, ['development','preproduction','production'], true)) { http_response_code(404); exit; }
putenv('SIF_ENV=' . $env);
$target = ${quote(webFixture)} . '/' . $file;
chdir(dirname($target)); require $target;
`);
const tastetToken = execFileSync(process.env.PHP_BINARY || 'php', ['-r',
    'require ' + quote(path.join(runtime, 'Uc108ConfirmationToken.php')) + '; echo Uc108ConfirmationToken::issue(123, "/tastets/example", "test-only-key");'
], {encoding: 'utf8', windowsHide: true});
const router = path.join(temp, 'router.php');
fs.writeFileSync(router, '<?php if (str_starts_with($_SERVER["REQUEST_URI"], "/__web-render?")) { require '+quote(webRender)+'; } elseif (str_starts_with($_SERVER["REQUEST_URI"], "/api/redsys/callback.php")) { require ' +
    quote(sourcePath(path.join(root,'sif/public/api/redsys/callback.php'))) + '; } else { require ' + quote(sourcePath(path.join(root,'sif/public/pay-web.php'))) + '; }');
let child;
const request = (port, url, method='GET', body='', host='pay-test.prisma.cat') => new Promise((resolve,reject)=>{
    const req=http.request({hostname:'127.0.0.1',port,path:url,method,headers:{
        Host:host, Origin:'https://' + host, 'Content-Type':'application/x-www-form-urlencoded', 'Content-Length':Buffer.byteLength(body)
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
        env:{...process.env,SIF_ENV:'test',SIF_PAY_WEB_ROOT:runtime,SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')}
    });
    let log='';child.stderr.on('data',c=>log+=c);child.stdout.on('data',c=>log+=c);
    child.on('error',e=>{log+=e.message;});
    let ready=false;
    // PHP may be launched through the local Docker wrapper; allow bounded
    // process startup without relaxing any HTTP response assertions below.
    for(let i=0;i<200;i++){
        if(child.exitCode !== null) break;
        try{await request(port,'/missing');ready=true;break;}catch{await new Promise(r=>setTimeout(r,100));}
    }
    assert.ok(ready,log);
    for(const [env,host] of [['development','web-dev.prisma.cat'],['preproduction','web-pre.prisma.cat'],['production','www.prisma.cat']]) {
        for(const file of webPages) {
            const rendered=await request(port,'/__web-render?'+new URLSearchParams({env,file}),'GET','',host);
            assert.equal(rendered.status,200,env+': '+file);
            assert.doesNotMatch(rendered.body,/(?:Fatal error|Warning|Parse error|ENVIRONMENT_NOT_CONFIGURED)/,file);
            assert.ok(rendered.body.includes('https://'+host+'/'),file);
            if(env!=='production') assert.doesNotMatch(rendered.body,/https?:\/\/(?:www\.)?prisma\.cat\//,file);
            for(const [, ,href] of rendered.body.matchAll(/<link\b[^>]*href\s*=\s*(["'])(.*?)\1[^>]*>/gi))
                assert.match(href,/^(https:\/\/|\/)/,file+': invalid resource URL '+href);
            for(const [,inline] of rendered.body.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/gi))
                new vm.Script(inline,{filename:env+':'+file});
        }
    }
    let result=await request(port,'/confirmacio/course/a%2Bb%2Fc%3D?key=attacker&q=%2B%2F%3D');
    assert.equal(result.status,303);
    assert.match(result.headers.location,/^\/confirmacio\/\?view=[a-f0-9]{16}$/);
    assert.match(result.headers['set-cookie'][0], /secure; HttpOnly; SameSite=Strict/i);
    assert.match(result.headers['cache-control'],/no-store/);
    assert.match(result.headers['x-robots-tag'],/noindex, nofollow, noarchive/);
    let parsed;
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
    // TEST intentionally has no public WEB origin: production origins fail closed.
    result=await request(port,'/packs/confirmacio/','POST','confirmationToken=v2.test_token','www.prisma.cat');
    assert.equal(result.status,403);assert.equal(result.headers.location,undefined);
    // Same-host TEST POST remains available; DEV/PRE origin transfer is tested
    // separately with their explicit paired environment configurations.
    result=await request(port,'/packs/confirmacio/','POST','confirmationToken=v2.test_token');
    assert.equal(result.status,303);assert.equal(result.headers.location,'/packs/confirmacio/');
    assert.equal((await request(port,'/api/redsys/callback.php')).status,405);
    const tastetUrl = '/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php';
    const tastetBody = new URLSearchParams({keyEncr:tastetToken,urlTastet:'/tastets/example'}).toString();
    result = await request(port,tastetUrl + '?keyEncr=ignored','POST',tastetBody);
    assert.equal(result.status,200); assert.equal(result.body,'CONFIRMED:123');
    assert.match(result.headers['cache-control'],/no-store/);
    result = await request(port,tastetUrl,'POST',new URLSearchParams({keyEncr:tastetToken,urlTastet:'/tastets/another'}).toString());
    assert.equal(result.status,400); assert.equal(result.body,'INVALID_TOKEN');
    assert.equal((await request(port,tastetUrl + '?' + tastetBody)).status,405);
    assert.equal((await request(port,tastetUrl + '?' + tastetBody,'POST')).status,400);
    assert.equal((await request(port,'/efectPagAuto/')).status,405);
    assert.equal((await request(port,'/confirmacio/a','HEAD')).body,'');
    for(const url of ['/confirmacioProva/a','/regal/pagamentProva/a','/.env','/dump.sql','/private/config/runtime-secrets.ini','/ajax/enviarInscripcio.php','/cursos/foo']) {
        result=await request(port,url);assert.equal(result.status,404,url);
        assert.match(result.headers['cache-control'],/no-store/);
    }
    console.log('WEB/PAY HTTP: 39 real template renders across DEV/PRE/PROD, resource URLs, inline JS syntax, POST/signatures, tastet, pack and protected paths PASS');
})().catch(e=>{console.error(e);console.error('Inspect '+temp);process.exitCode=1;}).finally(async()=>{
    if(child && child.pid && child.exitCode===null && child.signalCode===null)
        await new Promise(resolve=>{child.once('exit',resolve);child.kill();});
    if(!process.exitCode) fs.rmSync(temp,{recursive:true,force:true,maxRetries:5,retryDelay:100});
});

