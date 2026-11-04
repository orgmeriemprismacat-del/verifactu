'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-015: real loopback PHP HTTP router+PAY consumer, synthetic read-only WEB DB.
// No network outside localhost, merchant credentials, MySQL, SMTP or payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const net = require('node:net');
const http = require('node:http');
const {spawn, execFileSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc015-pay-loopback-'));
const key = 'uc015-synthetic-key-' + 'X'.repeat(40);
let server, checks = 0;
const check = (yes, why) => { assert.ok(yes, why); ++checks; };
function write(rel, data) {
    const file = path.join(temp, rel);
    fs.mkdirSync(path.dirname(file), {recursive:true});
    fs.writeFileSync(file, data);
}
function copy(rel) { write(rel, fs.readFileSync(sourcePath(path.join(root, rel)))); }
async function port() {
    const s = net.createServer();
    await new Promise((res,rej) => s.once('error',rej).listen(0,'127.0.0.1',res));
    const number = s.address().port;
    await new Promise(res => s.close(res));
    return number;
}
function request(port, uri, method='GET', body='', cookie='', origin) {
    return new Promise((resolve,reject) => {
        const headers = {Host:'pay-dev.prisma.cat', 'Content-Type':'application/x-www-form-urlencoded'};
        if (origin !== undefined) headers.Origin = origin;
        if (cookie) headers.Cookie = cookie;
        if (method==='POST') headers['Content-Length'] = Buffer.byteLength(body);
        const req = http.request({host:'127.0.0.1',port,path:uri,method,headers}, res => {
            const data=[];
            res.on('data', chunk=>data.push(chunk));
            res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,
                body:Buffer.concat(data).toString('utf8')}));
        });
        req.on('error',reject);
        req.setTimeout(2000,()=>req.destroy(new Error('Loopback PHP timed out')));
        req.end(body);
    });
}
async function run() {
    for (const file of [
        'sif/src/Http/PayBrowserPrivacy.php','sif/src/Http/PayWebRouter.php',
        'web/ajax/mostrar_pagina_pagament_grup_automatic.php',
        'web/inc/PayBrowserAccess.php','web/inc/LegacyPaymentToken.php',
        'web/inc/GroupedPaymentAccessToken.php','web/inc/GroupedPaymentTokenPolicy.php',
        'web/inc/GroupedPaymentLegacyCompatibility.php',
    ]) copy(file);
    write('web/ConnexioBBDD_PreparedStatment.php', [
        '<?php', 'class SyntheticStmt {',
        'public function bind_param(string $types,&...$p):void {}',
        'public function execute():bool {',
        "if(isset($_GET['simulate_offline_db'])) throw new RuntimeException('SYNTHETIC_PRIVATE_DB_ERROR');",
        'return true; }',
        'public function bind_result(&...$args):void { $args[0]=getenv("UC015_SYNTH_KEY"); }',
        'public function fetch():bool { return true; }',
        '}', 'class ConnexioBBDDSTMT {',
        'public function connectarBD():void {}',
        'public function prepare(string $sql):SyntheticStmt {',
        "if(!str_starts_with(ltrim($sql),'SELECT ')) throw new RuntimeException('Write forbidden');",
        'return new SyntheticStmt(); }',
        'public function closeStmt():void {}',
        'public function desconectarBD():void {}',
        '}',
    ].join('\n'));
    write('web/inc/missatgesError.php', '<?php function missatgeError($x){return "PAY_DENIED";} function mostrarPagina404(){return "NOT_FOUND";}');
    write('web/PagamentGrupAutomatic.php', '<?php class PagamentGrupAutomatic {public function __construct(private int $id){} public function mostrar():string{return "PAY_VIEW:".$this->id;}}');
    for (const file of ['web/inc/buscarPaginaStmt.php','web/Numero.php','web/Edicio.php']) write(file,'<?php // synthetic');
    write('web/Text.php','<?php // synthetic\n?>\n ');
    write('router.php', [
        '<?php',
        "require __DIR__.'/sif/src/Http/PayBrowserPrivacy.php';",
        "require __DIR__.'/sif/src/Http/PayWebRouter.php';",
        "$routes=['pages'=>['pagaments'=>'pagina_pagament_grup_automatic.php'],",
        "'post'=>[],'callbacks'=>[],'returns'=>[],",
        "'ajax'=>['mostrar_pagina_pagament_grup_automatic.php'],'scripts'=>[]];",
        '$route=(new \\Prisma\\Sif\\Http\\PayWebRouter($routes))->resolve($_SERVER["REQUEST_URI"],$_SERVER["REQUEST_METHOD"]);',
        'if($route["status"]!==200){http_response_code($route["status"]);exit;}',
        'if(\\Prisma\\Sif\\Http\\PayBrowserPrivacy::exchange($route,$_SERVER["REQUEST_URI"],$_SERVER["REQUEST_METHOD"]))exit;',
        'if($route["file"]==="pagina_pagament_grup_automatic.php"){echo "PAY_PAGE";exit;}',
        'chdir(__DIR__."/web/ajax");',
        'require __DIR__."/web/ajax/mostrar_pagina_pagament_grup_automatic.php";',
    ].join('\n'));
    const tokenProgram = [
        "require 'web/inc/GroupedPaymentAccessToken.php';",
        '$key=getenv("UC015_SYNTH_KEY");$now=new DateTimeImmutable("now");',
        '$valid=GroupedPaymentAccessToken::encode(8321,$key,$now->modify("+600 seconds"),$now);',
        '$past=$now->modify("-7200 seconds");',
        '$expired=GroupedPaymentAccessToken::encode(8321,$key,$past->modify("+600 seconds"),$past);',
        '$iv=str_repeat(chr(1),16);$cipher=openssl_encrypt("8321","AES-128-CBC",$key,OPENSSL_RAW_DATA,$iv);',
        '$legacy=base64_encode($iv.hash_hmac("sha256",$cipher,$key,true).$cipher);',
        'echo json_encode(compact("valid","expired","legacy"));',
    ].join('');
    const tokens=JSON.parse(execFileSync(php,['-r',tokenProgram],{
        cwd:temp,encoding:'utf8',env:{...process.env,UC015_SYNTH_KEY:key}}));
    const n=await port();
    server=spawn(php,['-d','output_buffering=0','-S','127.0.0.1:'+n,'router.php'],{
        cwd:temp,env:{...process.env,SIF_ENV:'development',UC015_SYNTH_KEY:key,
            SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED:'0'},stdio:['ignore','ignore','pipe']});
    let errors='';server.stderr.on('data',data=>{errors+=data.toString('utf8').slice(0,1000);});
    let ready=false;
    for(let i=0;i<40;i++){
        try {if((await request(n,'/__ready')).status===404){ready=true;break;}} catch (_) {}
        await new Promise(r=>setTimeout(r,100));
    }
    check(ready,'loopback server started');
    const post=t=>request(n,'/pagaments/','POST','accessToken='+encodeURIComponent(t),'','https://pay-dev.prisma.cat');
    const ajax=(res,suffix='')=>request(n,
        '/ajax/mostrar_pagina_pagament_grup_automatic.php'+res.headers.location.slice('/pagaments/'.length)+suffix,
        'GET','',res.headers['set-cookie'][0].split(';')[0]);
    const opened=await post(tokens.valid);
    check(opened.status===303,'valid gp2 exchanges with 303');
    check(/^\/pagaments\/\?view=[0-9a-f]{16}$/.test(opened.headers.location),'redirect has only opaque view');
    check(Array.isArray(opened.headers['set-cookie'])&&opened.headers['set-cookie'].length===1,'one cookie');
    const setCookie=opened.headers['set-cookie'][0];
    check(/Path=\/ajax\/mostrar_pagina_pagament_grup_automatic\.php/i.test(setCookie),'cookie path scoped');
    check(/;\s*Secure(?:;|$)/i.test(setCookie),'Secure cookie');
    check(/;\s*HttpOnly(?:;|$)/i.test(setCookie),'HttpOnly cookie');
    check(/;\s*SameSite=Strict(?:;|$)/i.test(setCookie),'SameSite strict cookie');
    check(!/;\s*Domain=/i.test(setCookie),'host-only cookie');
    const page=await request(n,opened.headers.location);
    check(page.status===200&&page.body==='PAY_PAGE','clean checkout shell');
    const success=await ajax(opened);
    check(success.status===200&&success.body.includes('PAY_VIEW:8321'),'real consumer read-only gp2');
    check(!success.body.includes(tokens.valid),'never reflect bearer');
    const brokenDb=await ajax(opened,'&simulate_offline_db=1');
    check(brokenDb.status===503&&brokenDb.body.includes('PAY_DENIED'),'DB error is 503, never success');
    check(!brokenDb.body.includes('SYNTHETIC_PRIVATE_DB_ERROR'),'no DB exception disclosure');
    check((await request(n,'/ajax/mostrar_pagina_pagament_grup_automatic.php?view=0000000000000000',
        'GET','',setCookie.split(';')[0])).status===400,'wrong tab denied');
    check((await request(n,'/ajax/mostrar_pagina_pagament_grup_automatic.php'+opened.headers.location.slice('/pagaments/'.length))).status===400,'missing cookie denied');
    const exp=await post(tokens.expired);
    check(exp.status===303,'expired token shape allowed into private cookie');
    const expRead=await ajax(exp);
    check(expRead.status===400&&expRead.body.includes('PAY_DENIED'),'expired token denied at verified reader');
    let tampered=tokens.valid.slice(0,15)+(tokens.valid[15]==='A'?'B':'A')+tokens.valid.slice(16);
    check((await ajax(await post(tampered))).status===400,'tampered token denied');
    check((await ajax(await post(tokens.legacy))).status===200,'legacy drain unchanged when OFF');
    // Historical V1 path links remain readable even though ALL new links
    // use #fragments. The canonical PAY gateway strips the path bearer.
    const oldPath = await request(n, '/pagaments/' + encodeURIComponent(tokens.legacy));
    check(oldPath.status === 303, 'historical V1 path returns redirect');
    check(/^\/pagaments\/\?view=[0-9a-f]{16}$/.test(oldPath.headers.location), 'historical path bearer scrubbed');
    check((await ajax(oldPath)).status === 200, 'historical V1 path remains usable');
    const badOldPath = await request(n, '/pagaments/' + encodeURIComponent('tampered!bearer'));
    check(badOldPath.status === 400, 'malformed old path rejected at gateway');
    check((await request(n,'/pagaments/','POST','accessToken=X','','https://other.invalid')).status===403,'foreign origin denied');
    check((await request(n,'/pagaments/','POST','accessToken=X')).status===403,'missing origin denied');
    check((await request(n,'/pagaments/','POST','accessToken%5B%5D=X','','https://pay-dev.prisma.cat')).status===400,'array token rejected');
    check((await post('gp2.'+'A'.repeat(2100))).status===400,'oversized token rejected');
    check(!errors.includes('Fatal error'),'no PHP fatal error');
    console.log('UC015 gp2 loopback HTTP: '+checks+' PASS / 0 FAIL (synthetic DB, no bank)');
}
run().catch(err=>{console.error('UC015 gp2 loopback failure:',err.message);process.exitCode=1;}).finally(()=>{
    if(server&&server.exitCode===null)server.kill('SIGTERM');
    fs.rmSync(temp,{recursive:true,force:true});
});
