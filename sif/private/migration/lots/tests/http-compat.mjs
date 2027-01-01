// Optional HTTP regression: Node.js + @php-wasm/universal and @php-wasm/node (PHP 8.3).
// With locally installed packages: node sif/private/migration/lots/tests/http-compat.mjs
// Or set PHP_WASM_MODULE_ROOT to the directory containing @php-wasm/*.
import fs from 'node:fs';
import path from 'node:path';
import assert from 'node:assert/strict';
import {fileURLToPath,pathToFileURL} from 'node:url';
const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'../../../..');
const mod=async name=>import(process.env.PHP_WASM_MODULE_ROOT
    ?pathToFileURL(path.join(process.env.PHP_WASM_MODULE_ROOT,'@php-wasm',name,'index.js')).href
    :'@php-wasm/'+name);
const {PHP}=await mod('universal'),{loadNodeRuntime}=await mod('node');
const php=new PHP(await loadNodeRuntime('8.3',{emscriptenOptions:{processId:10001}}));
const vRoot='/repo/sif',lots=vRoot+'/private/migration/lots';
try{
    // Only copy reviewed source files into the isolated PHP fixture, never private data.
    for(const p of ['public/migracio.php','private/migration-master/form-operator.php',...['bootstrap.php','control.php','model.php','adapters.php','view.php'].map(n=>'private/migration/lots/'+n)]){
        php.mkdir(path.dirname(vRoot+'/'+p));php.writeFile(vRoot+'/'+p,fs.readFileSync(path.join(root,p)));
    }
    php.mkdir(vRoot+'/config');php.mkdir(vRoot+'/private/migration-data/state');php.mkdir(vRoot+'/private/migration/produccio');
    php.writeFile(vRoot+'/config/load-runtime-secrets.php',"<?php putenv('SIF_ENV=production');");
    // Fixed fixture hashes, just like the actual local.php. Never derive them from request fields.
    const operatorHash=(await php.run({code:"<?php echo password_hash(str_repeat('x',24),PASSWORD_BCRYPT,['cost'=>4]);"})).text.trim();
    const cronHash=(await php.run({code:"<?php echo password_hash(str_repeat('z',24),PASSWORD_BCRYPT,['cost'=>4]);"})).text.trim();
    php.writeFile(lots+'/local.php',"<?php return ['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>'unit-https-test-001','user'=>'operator','password_hash'=>'"+operatorHash+"','cron_hash'=>'"+cronHash+"','state'=>dirname(__DIR__,2).'/migration-data/state','size'=>20,'interval'=>60,'margin_percent'=>25,'reserve_minutes'=>null,'tables'=>[],'manifests'=>[],'permit'=>null,'config'=>['sif_root'=>dirname(__DIR__,3)]];");
    // No DB: the fixture is a sentinel at the real engine loading boundary.
    php.writeFile(vRoot+'/private/migration/produccio/engine.php',"<?php throw new DomainException('FIXTURE_ENGINE_REACHED');");
    assert.equal((await php.run({code:"<?php chmod('/repo/sif/private/migration-data/state',0700);"})).exitCode,0);
    const auth='Basic '+Buffer.from('operator:'+('x'.repeat(24))).toString('base64');
    const cronAuth='Basic '+Buffer.from('cron-migracio:'+('z'.repeat(24))).toString('base64');
    const run=async(method, extra={}, body='')=>php.run({scriptPath:vRoot+'/public/migracio.php',method,relativeUri:'/migracio.php',
        $_SERVER:{HTTPS:'on',HTTP_HOST:'pay.prisma.cat',QUERY_STRING:'',REQUEST_METHOD:method,REMOTE_ADDR:'192.0.2.11',
            ...(extra.Authorization?{HTTP_AUTHORIZATION:extra.Authorization}:{})},
        headers:{Host:'pay.prisma.cat',...extra},body:new TextEncoder().encode(body)});
    const header=(r,name)=>r.headers[name.toLowerCase()]??r.headers[name]??[];
    const cookie=r=>header(r,'Set-Cookie').at(-1).split(';')[0];
    const formHeaders=c=>({'Cookie':c,'Origin':'https://pay.prisma.cat','Content-Type':'application/x-www-form-urlencoded'});
    const formToken=r=>r.text.match(/name="token" value="([a-f0-9]{64})"/)[1];
    for(const legacy of [false,true]){
        if(legacy){
            const file=lots+'/bootstrap.php';let s=php.readFileAsText(file);
            const i=s.indexOf('/** Browser form diagnostics.'),j=s.indexOf('/** Sanitized fixed codes',i);
            assert(i>=0&&j>i);
            // Model a staged FTP install without either of the new helper functions.
            s=s.slice(0,i)+s.slice(j);php.writeFile(file,s);
        }
        // Cached operator Basic credentials must not force another dialog or grant access.
        const first=await run('GET',{'Authorization':auth});assert.equal(first.httpStatusCode,200,first.errors);
        assert(first.text.includes('Accés privat')&&!first.text.includes('Calcula el volum'));
        assert.equal(header(first,'WWW-Authenticate').length,0);
        const firstCookie=cookie(first),loginToken=formToken(first);
        const login=new URLSearchParams({action:'login',token:loginToken,operator:'operator',password:'x'.repeat(24)}).toString();
        const authenticated=await run('POST',formHeaders(firstCookie),login);
        assert.equal(authenticated.httpStatusCode,303,authenticated.errors);
        const authenticatedCookie=cookie(authenticated);assert.notEqual(firstCookie,authenticatedCookie);
        const g=await run('GET',{'Cookie':authenticatedCookie});assert.equal(g.httpStatusCode,200,g.errors);
        const [,token,ticket]=g.text.match(/name="token" value="([a-f0-9]{64})">\s*<input type="hidden" name="ticket" value="([a-f0-9]{64})"/);
        const headers=formHeaders(authenticatedCookie);
        const form=(override={})=>new URLSearchParams({action:'inventory',token,ticket,...override}).toString();
        for(const [h,body,code] of [
            [{...headers,Origin:'https://pay-dev.prisma.cat'},form(),'POST_ORIGIN_MISMATCH'],
            [{...headers,Origin:''},form(),'POST_ORIGIN_MISSING'],
            [headers,form({token:'b'.repeat(64)}),'POST_TOKEN_MISMATCH'],
            [headers,form({action:'cron'}),'POST_ACTION']
        ]){
            const reject=await run('POST',h,body);assert.equal(reject.httpStatusCode,503,reject.errors);
            assert(reject.errors.includes('code='+code),reject.errors);assert(!reject.errors.includes('FIXTURE_ENGINE_REACHED'));
        }
        const withoutCookie=await run('POST',{...headers,Cookie:'',Authorization:auth},form());
        assert.equal(withoutCookie.httpStatusCode,401,withoutCookie.errors);
        assert(withoutCookie.text.includes('no s’ha executat')&&!withoutCookie.errors.includes('FIXTURE_ENGINE_REACHED'));
        assert.equal(header(withoutCookie,'WWW-Authenticate').length,0);
        const post=await run('POST',headers,form());assert.equal(post.httpStatusCode,303,post.errors);
        assert(post.errors.includes('code=FIXTURE_ENGINE_REACHED'),post.errors);
        const next=await run('GET',{'Cookie':authenticatedCookie});assert.equal(next.httpStatusCode,200,next.errors);
        assert(next.text.includes('FIXTURE_ENGINE_REACHED'));
        const logoutToken=formToken(next);
        const logout=await run('POST',headers,new URLSearchParams({action:'logout',token:logoutToken}).toString());
        assert.equal(logout.httpStatusCode,303,logout.errors);
        const loggedOut=await run('GET',{'Cookie':authenticatedCookie});
        assert.equal(loggedOut.httpStatusCode,200,loggedOut.errors);
        assert(loggedOut.text.includes('Accés privat')&&!loggedOut.text.includes('Calcula el volum'));
        // A Basic credential is accepted only for the separate legacy POST cron, not a browser action.
        const cronRejected=await run('POST',{'Authorization':cronAuth,'Origin':'https://pay.prisma.cat'});
        assert.equal(cronRejected.httpStatusCode,503,cronRejected.errors);
        assert(cronRejected.errors.includes('stage=CRON code=CRON'),cronRejected.errors);
        const cron=await run('POST',{'Authorization':cronAuth});
        assert.equal(cron.httpStatusCode,503,cron.errors);
        assert(cron.errors.includes('stage=CRON code=BLOCKED'),cron.errors);
        console.log('PROD form login/logout, cookie rotation, five POST rejections, engine sentinel, separate Basic cron: '+(legacy?'older bootstrap':'current bootstrap')+' PASS');
    }
}finally{php.exit();}

