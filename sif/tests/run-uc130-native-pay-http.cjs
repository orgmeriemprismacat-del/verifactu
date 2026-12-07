/* Real native PHP endpoint, Docker MySQL and browser cookies on localhost TLS.
 * The fixture reverse proxy translates ONLY localhost Host/Origin to the DEV
 * headers expected by unchanged production PHP. It never forwards to an external
 * hostname. Browser network is restricted to localhost and the TPV is not opened.
 * This proves local HTTP/session behavior, not hosting/DNS/TLS acceptance.
 * UC130_NATIVE_HTTP_TEST=1 UC130_TEST_MYSQL_HOST=uc130-test-mysql
 * UC130_TEST_MYSQL_PASSWORD=<synthetic container password> node this-file.cjs
 */
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const https = require('node:https');
const tls = require('node:tls');
const {spawnSync} = require('node:child_process');
const {chromium} = require(process.env.UC130_PLAYWRIGHT_MODULE || '/opt/codex/cua_node/lib/node_modules/playwright-core');
const assert = require('node:assert/strict');

if (process.env.UC130_NATIVE_HTTP_TEST !== '1' || process.env.UC130_TEST_MYSQL_HOST !== 'uc130-test-mysql') {
    console.error('Explicit isolated native PAY HTTP fixture required'); process.exit(2);
}
const repository = path.resolve(__dirname, '../..');
const mainRoot = process.env.UC130_TEST_MAIN_ROOT || '/workspace/verifactu';
const mysqlPassword = process.env.UC130_TEST_MYSQL_PASSWORD;
if (!mysqlPassword) throw new Error('Synthetic MySQL password selector required');
const nonce = crypto.randomBytes(16).toString('hex');
const taskEnvironment = {...process.env};
for (const selector of ['DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH']) delete taskEnvironment[selector];
function docker(args, allowFailure = false) {
    const result = spawnSync('docker', ['--host=unix:///var/run/docker.sock', ...args], {env: taskEnvironment, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024});
    if (result.error || (!allowFailure && result.status !== 0)) throw new Error('Local Docker fixture command failed: ' + (result.stderr || result.error?.message || result.status));
    return result.stdout.trim();
}
function fixture(operation) {
    const out = docker(['run','--rm','--network','uc130-test-net','-v',repository+':/owner:ro','-v',mainRoot+':/source:ro',
        '-e','UC130_NATIVE_HTTP_TEST=1','-e','UC130_TEST_MYSQL_HOST=uc130-test-mysql',
        '-e','UC130_TEST_MYSQL_PASSWORD='+mysqlPassword,'-e','UC130_NATIVE_HTTP_NONCE='+nonce,
        'verifactu-php:8.4','php','/owner/sif/tests/uc130-native-pay-http-fixture.php',operation]);
    return operation === 'cleanup' ? out : JSON.parse(out);
}
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

(async () => {
    const label = docker(['inspect','uc130-test-mysql','--format','{{ index .Config.Labels "codex.task" }}']);
    assert.match(label, /^uc130-/u, 'Only this task’s disposable MySQL may hold synthetic DEV aliases');
    const temporary = fs.mkdtempSync('/workspace/work/uc130-native-http-');
    const phpName = 'uc130-native-php-' + nonce.slice(0,8), proxyName = 'uc130-native-tls-' + nonce.slice(0,8);
    let browser, setupDone = false, checks = 0;
    const check = (condition, name) => {assert.ok(condition, name); checks++;};
    try {
        const seeded = fixture('setup'); setupDone = true;
        check(seeded.owner_amount === '75.01', 'Canonical owner created the agreed 75.01 intent');
        fs.writeFileSync(path.join(temporary,'runtime.php'), `<?php return ['commercial_db'=>new PDO('mysql:host=uc130-test-mysql;dbname=intra_dev;charset=utf8mb4','root',getenv('UC130_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]),'grant_secret'=>str_repeat('synthetic-native-http-130-',3)];\n`);
        const certificate = path.join(temporary,'certificate.pem'), privateKey = path.join(temporary,'private-key.pem');
        const openssl = spawnSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-keyout',privateKey,'-out',certificate,
            '-days','1','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost,IP:127.0.0.1'],{encoding:'utf8'});
        if (openssl.status !== 0) throw new Error('Synthetic local TLS certificate generation failed');
        const certificateBytes = fs.readFileSync(certificate);
        const publicKey = crypto.createPublicKey(certificateBytes).export({format:'der',type:'spki'});
        const spki = crypto.createHash('sha256').update(publicKey).digest('base64');
        fs.writeFileSync(path.join(temporary,'proxy.cjs'), `const https=require('node:https'),http=require('node:http'),fs=require('node:fs');
https.createServer({key:fs.readFileSync('/fixture/private-key.pem'),cert:fs.readFileSync('/fixture/certificate.pem')},(request,response)=>{
 if(request.headers.host==='localhost'||request.headers.host==='localhost:443')request.headers.host='pay-dev.prisma.cat';
 if(request.headers.origin==='https://localhost')request.headers.origin='https://pay-dev.prisma.cat';
 response.on('finish',()=>console.log(JSON.stringify({method:request.method,host:request.headers.host,origin:request.headers.origin||null,fetchSite:request.headers['sec-fetch-site']||null,status:response.statusCode})));
 const upstream=http.request({hostname:'${phpName}',port:8000,path:request.url,method:request.method,headers:request.headers},incoming=>{
  response.writeHead(incoming.statusCode,incoming.headers);incoming.pipe(response);
 });upstream.on('error',()=>{response.writeHead(502);response.end('Local fixture unavailable');});request.pipe(upstream);
}).listen(8443,'0.0.0.0');\n`);
        const env = {
            SIF_ENV:'development', PRISMA_UC130_ENABLED:'1',
            SIF_UC130_RUNTIME_FILE:'/fixture/runtime.php', SIF_PAY_WEB_ROOT:'/owner/web',
            SIF_DB_DSN:'mysql:host=uc130-test-mysql;dbname=sif_dev;charset=utf8mb4', SIF_DB_USER:'root', SIF_DB_PASSWORD:mysqlPassword,
            UC130_TEST_MYSQL_PASSWORD:mysqlPassword, SIF_LEGACY_DB_DSN:'', SIF_LEGACY_DB_USER:'', SIF_LEGACY_DB_PASSWORD:'',
            SIF_LEGACY_INTRANET_DB_DSN:'', SIF_LEGACY_INTRANET_DB_USER:'', SIF_LEGACY_INTRANET_DB_PASSWORD:'',
            REDSYS_MERCHANT_CODE:'999008881', REDSYS_MERCHANT_KEY:'synthetic-sdk-key-only', REDSYS_TERMINAL:'1',
            SIF_REDSYS_CALLBACK_URL:'https://pay-dev.prisma.cat/api/redsys/callback.php', SIF_REDSYS_EXPECTED_PAY_HOST:'pay-dev.prisma.cat',
            SIF_REDSYS_EXPECTED_GATEWAY_HOST:'sis-t.redsys.es', REDSYS_GATEWAY_URL:'https://sis-t.redsys.es:25443/sis/realizarPago',
        };
        docker(['run','-d','--rm','--name',phpName,'--network','uc130-test-net','-v',repository+':/owner:ro','-v',temporary+':/fixture:ro',
            ...Object.entries(env).flatMap(([key,value])=>['-e',key+'='+value]),'verifactu-php:8.4','php','-d','display_errors=0','-S','0.0.0.0:8000','-t','/owner/sif/public']);
        docker(['run','-d','--rm','--name',proxyName,'--network','uc130-test-net','-p','127.0.0.1:443:8443',
            '-v',process.execPath+':/fixture-node:ro','-v',temporary+':/fixture:ro','verifactu-php:8.4','/fixture-node','/fixture/proxy.cjs']);
        const localRequest = (method, requestPath, headers = {}, body = '') => new Promise((resolve,reject) => {
            const request = https.request({hostname:'127.0.0.1',port:443,servername:'localhost',
                checkServerIdentity:(_name,peer)=>tls.checkServerIdentity('localhost',peer),ca:certificateBytes,
                method,path:requestPath,headers:{Host:'pay-dev.prisma.cat',...headers}},response=>{
                let text='';response.setEncoding('utf8');response.on('data',chunk=>{text+=chunk;});response.on('end',()=>resolve({status:response.statusCode,headers:response.headers,text}));
            });request.on('error',reject);if(body)request.write(body);request.end();
        });
        let ready = false;
        for(let attempt=0;attempt<40;attempt++) {
            try {if((await localRequest('GET','/uc130-checkout.php')).status===409){ready=true;break;}}catch(_){}
            await wait(100);
        }
        check(ready, 'The actual native PHP endpoint is reachable only through the synthetic local TLS server');
        browser = await chromium.launch({executablePath:process.env.UC130_CHROMIUM||'/usr/bin/chromium',headless:true,
            args:['--no-sandbox','--ignore-certificate-errors-spki-list='+spki]});
        const context = await browser.newContext();
        const external = [];
        const localOrigin='https://localhost';
        const localOnly = async route => {
            const url=new URL(route.request().url());
            if(url.origin!==localOrigin) {external.push(url.origin);return route.abort('blockedbyclient');}
            return route.continue();
        };
        await context.route('**/*',localOnly);
        const page = await context.newPage(), pageErrors = [], viewRequests = [];
        page.on('pageerror',error=>pageErrors.push(error.message));
        page.on('request',request=>{if(request.url().includes('?view='))viewRequests.push(request);});
        const initial = fixture('report');
        check(initial.intents===1&&initial.invoices===0&&initial.payments===0&&initial.historical_web_amount==='80.00', 'HTTP starts from one native 75.01 intent and unchanged WEB80, without money or invoice');
        const accessURL=new URL(seeded.launch_url);
        const response = await page.goto(localOrigin+accessURL.pathname+accessURL.search);
        check(response.status()===200, 'Valid access capability completes the real 303 exchange and summary GET');
        check(/^https:\/\/localhost\/uc130-checkout\.php\?view=[a-f0-9]{32}$/u.test(page.url()), 'Only an opaque view selector survives in the local browser URL');
        check(!page.url().includes('access='), 'Encrypted access capability is removed from the final URL');
        const requestBeforeRedirect = response.request().redirectedFrom();
        check(requestBeforeRedirect!==null&&(await requestBeforeRedirect.response()).status()===303, 'The native access handler returns an actual HTTP303');
        check(response.headers()['cache-control'].includes('no-store')&&response.headers()['referrer-policy']==='no-referrer', 'Native privacy headers are effective');
        check(viewRequests.every(request=>!request.headers().referer), 'The exchanged capability is not sent in the redirected Referer');
        check((await page.locator('main').innerText()).includes('75.01 €'), 'Summary renders the persisted agreed amount');
        check((await page.locator('main').innerText()).includes('Synthetic Native HTTP SL'), 'Summary reads the actual frozen fiscal recipient');
        check((await page.locator('main').innerText()).includes('Synthetic Native Payer'), 'Declared payer remains separate from recipient');
        check(await page.locator('[name=Ds_MerchantParameters]').count()===0, 'A GET summary does not build or submit a bank form');
        const cookies = await context.cookies(); const launchCookie = cookies.find(cookie=>cookie.name==='PRISMA_UC130_LAUNCH');
        check(launchCookie&&launchCookie.secure&&launchCookie.httpOnly&&launchCookie.sameSite==='Strict'&&launchCookie.domain==='localhost'&&launchCookie.path==='/uc130-checkout.php', 'Real browser retains a host-only Secure/HttpOnly/Strict scoped launch cookie');
        const csrf = await page.locator('[name=csrf]').inputValue(), view = await page.locator('[name=view]').inputValue();
        check(/^[a-f0-9]{64}$/u.test(csrf), 'Native page issues its session-bound CSRF token');
        const forged = await page.evaluate(async({view})=>(await fetch('/uc130-checkout.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({view,csrf:'forged'})})).status,{view});
        check(forged===403, 'Forged CSRF fails at the actual endpoint');
        const missing = await page.evaluate(async({view})=>(await fetch('/uc130-checkout.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({view})})).status,{view});
        check(missing===403, 'Missing CSRF fails at the actual endpoint');
        const cookieHeader = (await context.cookies()).map(cookie=>cookie.name+'='+cookie.value).join('; ');
        const foreign = await localRequest('POST','/uc130-checkout.php',{Origin:'https://foreign.example.invalid','Sec-Fetch-Site':'same-origin','Content-Type':'application/x-www-form-urlencoded',Cookie:cookieHeader},new URLSearchParams({view,csrf}).toString());
        check(foreign.status===403, 'Even a valid session and CSRF cannot override the native Origin boundary');
        const nullCrossSite=await localRequest('POST','/uc130-checkout.php',{Origin:'null','Sec-Fetch-Site':'cross-site','Content-Type':'application/x-www-form-urlencoded',Cookie:cookieHeader},new URLSearchParams({view,csrf}).toString());
        check(nullCrossSite.status===403, 'Opaque Origin from a cross-site request remains denied even with session and CSRF');
        const nullMissingSite=await localRequest('POST','/uc130-checkout.php',{Origin:'null','Content-Type':'application/x-www-form-urlencoded',Cookie:cookieHeader},new URLSearchParams({view,csrf}).toString());
        check(nullMissingSite.status===403, 'Opaque Origin without browser same-origin evidence remains denied');
        const nullBadCsrf=await localRequest('POST','/uc130-checkout.php',{Origin:'null','Sec-Fetch-Site':'same-origin','Content-Type':'application/x-www-form-urlencoded',Cookie:cookieHeader},new URLSearchParams({view,csrf:'forged'}).toString());
        check(nullBadCsrf.status===403, 'Same-origin opaque Origin does not bypass the session-bound CSRF check');
        const method = await localRequest('DELETE','/uc130-checkout.php');
        check(method.status===405&&method.headers.allow==='GET, POST', 'Unsupported method is rejected before business work');
        const host = await localRequest('GET','/uc130-checkout.php',{Host:'pay.prisma.cat'});
        check(host.status===404, 'Production Host cannot activate the DEV-only endpoint');
        const anon = await browser.newContext();
        await anon.route('**/*',localOnly);
        const anonymousPage = await anon.newPage();
        check((await anonymousPage.goto(page.url())).status()===409, 'A clean view selector without the session grants no access');
        await anon.close();
        check(JSON.stringify(fixture('report'))===JSON.stringify(initial), 'GET and rejected HTTP operations create no invoice, charge or additional intent');
        const post = page.waitForNavigation(); await page.getByRole('button',{name:'Continuar amb el pagament',exact:true}).click();
        const posted=await post;
        if(posted.status()!==200)throw new Error('Native form POST returned '+posted.status()+'; sanitized fixture transport: '+docker(['logs',proxyName],true));
        check(posted.status()===200, 'Valid native form POST passes actual session/origin/CSRF validation');
        const form = page.locator('form');
        check(await form.getAttribute('action')==='https://sis-t.redsys.es:25443/sis/realizarPago', 'DEV bank form targets only the canonical Redsys test gateway');
        check(await page.getByRole('button',{name:'Obrir el TPV segur',exact:true}).count()===1, 'Bank submission still requires another explicit user action');
        check(await page.locator('[name=Ds_SignatureVersion]').inputValue()==='HMAC_SHA512_V2', 'Native HTTP response emits canonical V2 signatures');
        const merchantParameters = await page.locator('[name=Ds_MerchantParameters]').inputValue();
        const parameters = JSON.parse(Buffer.from(merchantParameters,'base64url').toString('utf8'));
        check(Number(parameters.DS_MERCHANT_AMOUNT)===7501, 'Native HTTP form freezes 7501 cents rather than historical8000');
        check(parameters.DS_MERCHANT_ORDER===seeded.ds_order&&parameters.DS_MERCHANT_MERCHANTDATA==='UC014I700A7501F0', 'Literal owner order, original IDPAG and canonical fraction marker are preserved');
        check(parameters.DS_MERCHANT_MERCHANTURL==='https://pay-dev.prisma.cat/api/redsys/callback.php', 'Callback remains the canonical SIF endpoint');
        check(/^https:\/\/pay-dev\.prisma\.cat\/respostaOkPagamentAutomatic\.php\?view=[a-f0-9]{32}$/u.test(parameters.DS_MERCHANT_URLOK), 'Return URL uses the existing opaque native return context');
        check(!parameters.DS_MERCHANT_URLOK.includes(seeded.ds_order)&&!parameters.DS_MERCHANT_URLOK.includes('700'), 'No bank order or IDPAG is placed in the return URL');
        const cipher = crypto.createCipheriv('aes-128-cbc',Buffer.from('synthetic-sdk-key-only'.slice(0,16)),Buffer.alloc(16));
        const derived = Buffer.concat([cipher.update(seeded.ds_order,'utf8'),cipher.final()]).toString('base64');
        const expectedSignature = crypto.createHmac('sha512',derived).update(merchantParameters).digest('base64url');
        check(expectedSignature===await page.locator('[name=Ds_Signature]').inputValue(), 'HTTP-generated native SDK signature verifies independently');
        const returnCookie = (await context.cookies()).find(cookie=>cookie.name==='PRISMA_PAY_RETURN');
        check(returnCookie&&returnCookie.secure&&returnCookie.httpOnly&&returnCookie.sameSite==='Strict'&&returnCookie.path==='/', 'Native bank return cookie is also real and secure');
        check(JSON.stringify(fixture('report'))===JSON.stringify(initial), 'Successful form preparation does not create or settle money');
        const token = new URL(seeded.launch_url).searchParams.get('access'), index=Math.floor(token.length/2);
        const tampered=token.slice(0,index)+(token[index]==='a'?'b':'a')+token.slice(index+1);
        check((await localRequest('GET','/uc130-checkout.php?access='+encodeURIComponent(tampered))).status===401, 'Tampered capability is denied through native HTTP');
        await wait(Math.max(0,Date.parse(seeded.short_expires_at)-Date.now()+50));
        check((await localRequest('GET',new URL(seeded.short_url).pathname+new URL(seeded.short_url).search)).status===409, 'Expired capability is denied through native HTTP');
        check(external.length===0, 'No browser request reached a bank, hosting or any external origin');
        check(pageErrors.length===0, 'Native browser flow has no page errors');
        console.log(JSON.stringify({suite:'UC130 native PAY HTTPS/browser',checks,failed:0,php:seeded.php,mysql:seeded.mysql,
            scope:'Actual native PHP endpoint and localhost TLS/browser, real isolated MySQL/owner; fixture reverse proxy translates only local Host/Origin, no business-response mocks or real hosting validation',
            bankRequests:0,hostingAccess:false},null,2));
    } finally {
        if(browser)await browser.close();
        docker(['rm','-f',proxyName,phpName],true);
        if(setupDone)fixture('cleanup');
        fs.rmSync(temporary,{recursive:true,force:true});
    }
})().catch(error=>{console.error(String(error.stack||error).replace(/access=[A-Za-z0-9_%\-]+/gu,'access=[synthetic-redacted]'));process.exit(1);});
