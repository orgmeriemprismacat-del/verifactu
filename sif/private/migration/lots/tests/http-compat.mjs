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
    for(const p of ['public/migracio.php',...['bootstrap.php','control.php','model.php','adapters.php','view.php'].map(n=>'private/migration/lots/'+n)]){
        php.mkdir(path.dirname(vRoot+'/'+p));php.writeFile(vRoot+'/'+p,fs.readFileSync(path.join(root,p)));
    }
    php.mkdir(vRoot+'/config');php.mkdir(vRoot+'/private/migration-data/state');php.mkdir(vRoot+'/private/migration/produccio');
    php.writeFile(vRoot+'/config/load-runtime-secrets.php',"<?php putenv('SIF_ENV=production');");
    php.writeFile(lots+'/local.php',"<?php return ['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>'unit-https-test-001','user'=>'operator','password_hash'=>password_hash(str_repeat('x',24),PASSWORD_BCRYPT,['cost'=>4]),'state'=>dirname(__DIR__,2).'/migration-data/state','size'=>20,'interval'=>60,'margin_percent'=>25,'reserve_minutes'=>null,'tables'=>[],'manifests'=>[],'permit'=>null,'config'=>['sif_root'=>dirname(__DIR__,3)]];");
    // No DB: the fixture is a sentinel at the real engine loading boundary.
    php.writeFile(vRoot+'/private/migration/produccio/engine.php',"<?php throw new DomainException('FIXTURE_ENGINE_REACHED');");
    assert.equal((await php.run({code:"<?php chmod('/repo/sif/private/migration-data/state',0700);"})).exitCode,0);
    const auth='Basic '+Buffer.from('operator:'+('x'.repeat(24))).toString('base64');
    const run=async(method, extra={}, body='')=>php.run({scriptPath:vRoot+'/public/migracio.php',method,relativeUri:'/migracio.php',
        $_SERVER:{HTTPS:'on',HTTP_HOST:'pay.prisma.cat',QUERY_STRING:'',REQUEST_METHOD:method,HTTP_AUTHORIZATION:auth},
        headers:{Host:'pay.prisma.cat',Authorization:auth,...extra},body:new TextEncoder().encode(body)});
    for(const legacy of [false,true]){
        if(legacy){
            const file=lots+'/bootstrap.php';let s=php.readFileAsText(file);
            const i=s.indexOf('/** Browser form diagnostics.'),j=s.indexOf('/** Sanitized fixed codes',i);
            assert(i>=0&&j>i);
            // Model a staged FTP install without either of the new helper functions.
            s=s.slice(0,i)+s.slice(j);php.writeFile(file,s);
        }
        const g=await run('GET');assert.equal(g.httpStatusCode,200,g.errors);
        const token=g.text.match(/name="token" value="([a-f0-9]{64})"/)[1],ticket=g.text.match(/name="ticket" value="([a-f0-9]{64})"/)[1];
        const cookie=(g.headers['set-cookie']??g.headers['Set-Cookie'])[0].split(';')[0];
        const headers={'Cookie':cookie,'Origin':'https://pay.prisma.cat','Content-Type':'application/x-www-form-urlencoded'};
        const form=(override={})=>new URLSearchParams({action:'inventory',token,ticket,...override}).toString();
        for(const [h,body,code] of [
            [{...headers,Origin:'https://pay-dev.prisma.cat'},form(),'POST_ORIGIN_MISMATCH'],
            [{...headers,Origin:''},form(),'POST_ORIGIN_MISSING'],
            [{...headers,Cookie:''},form(),'POST_SESSION_COOKIE_MISSING'],
            [headers,form({token:'b'.repeat(64)}),'POST_TOKEN_MISMATCH'],
            [headers,form({action:'cron'}),'POST_ACTION']
        ]){
            const reject=await run('POST',h,body);assert.equal(reject.httpStatusCode,503,reject.errors);
            assert(reject.errors.includes('code='+code),reject.errors);assert(!reject.errors.includes('FIXTURE_ENGINE_REACHED'));
        }
        const post=await run('POST',headers,form());assert.equal(post.httpStatusCode,303,post.errors);
        assert(post.errors.includes('code=FIXTURE_ENGINE_REACHED'),post.errors);
        const next=await run('GET',{'Cookie':cookie});assert.equal(next.httpStatusCode,200,next.errors);
        assert(next.text.includes('FIXTURE_ENGINE_REACHED'));
        console.log('HTTP GET/POST, cookie and CSRF, five rejections, engine sentinel: '+(legacy?'older bootstrap':'current bootstrap')+' PASS');
    }
}finally{php.exit();}
