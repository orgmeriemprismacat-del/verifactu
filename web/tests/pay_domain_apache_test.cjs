// Real Apache + TLS + PHP FastCGI, with synthetic checkout handlers and no DB.
// Required: APACHE_BINARY, APACHE_MODULE_DIR, PHP_CGI_BINARY, OPENSSL_BINARY.
// Uses ephemeral loopback ports. Does not change services, hosts files or trust stores.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const net = require('node:net');
const http = require('node:http');
const https = require('node:https');
const assert = require('node:assert/strict');
const {spawn, execFileSync} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const binary = process.env.APACHE_BINARY;
const modules = process.env.APACHE_MODULE_DIR;
const php = process.env.PHP_CGI_BINARY;
const openssl = process.env.OPENSSL_BINARY || 'openssl';
assert.ok(binary && modules && php, 'Configure APACHE_BINARY, APACHE_MODULE_DIR and PHP_CGI_BINARY');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-pay-apache-'));
const quote = value => '"' + value.replaceAll('\\', '/').replaceAll('"', '\\"') + '"';
const copy = (source, target) => {
    fs.mkdirSync(path.dirname(target), {recursive: true});
    fs.copyFileSync(path.join(root, source), target);
};
const write = (target, content) => {
    fs.mkdirSync(path.dirname(target), {recursive: true});
    fs.writeFileSync(target, content);
};
const pay = path.join(temp, 'pay');
const pub = path.join(pay, 'public');
const www = path.join(temp, 'www');
const runtime = path.join(temp, 'checkout');
for (const file of ['public/.htaccess', 'public/pay-web.php', 'public/robots.txt',
    'config/pay-web-routes.php', 'config/load-runtime-secrets.php', 'src/autoload.php', 'src/Http/PayWebRouter.php']) {
    copy('sif/' + file, path.join(pay, file));
}
copy('web/.htaccess', path.join(www, '.htaccess'));
const echo = `<?php header('Content-Type: application/json'); echo json_encode([
    'method'=>$_SERVER['REQUEST_METHOD'], 'uri'=>$_SERVER['REQUEST_URI'], 'handler'=>basename(__FILE__),
    'query'=>$_GET, 'post'=>$_POST, 'body'=>file_get_contents('php://input')]);`;
const cli = process.env.PHP_BINARY || path.join(path.dirname(php),process.platform==='win32'?'php.exe':'php');
const routes = JSON.parse(execFileSync(cli, ['-n', '-r', 'echo json_encode(require ' +
    "'" + path.join(root,'sif/config/pay-web-routes.php').replaceAll('\\','/') + "');"], {encoding:'utf8',windowsHide:true}));
for (const group of ['pages','post','callbacks','returns','ajax']) {
    for (const file of Object.values(routes[group])) {
        const relative = (group === 'ajax' ? 'ajax/' : '') + file;
        write(path.join(runtime,relative),echo);
        write(path.join(www,relative),echo);
    }
}
write(path.join(www,'pagina.php'),echo);
write(path.join(www,'pagina_curs.php'),echo);
for (const file of ['pagina_bescanvia.php','pagina_bescanvia_prova.php','pagina_confirmacio_inscripcio_automatic_prova.php',
    'pagina_regal.php','pagina_taller.php','pagina_inscripcions.php','pagina_inscripcio_pack.php',
    'pagina_inscripcions_tastets.php','pagina_inscripcio_taller.php','pagina_inscripcio_afiliats.php'])
    write(path.join(www,file),echo);
const blockedWebFiles=['.env','.git/config','private/secret.txt','config/secret.txt','database/dump.sql',
    'dump.sql','backup.zip','foo.log','parametres-connexio.php','inc/parametres_connexio.php'];
for (const file of blockedWebFiles) write(path.join(www,file),'MUST_NEVER_BE_SERVED');
const blockedTransactionalPhp = [
    'pagina_confirmacio_inscripcio.php',
    'pagina_pagament.php',
    'pagina_efectuar_pagament.php',
    'pagina_descompte_amic.php',
    'pagina_descompte_grup.php'
];
// Simulate a mistakenly restored legacy file on the WEB document root.
for (const file of blockedTransactionalPhp)
    write(path.join(www,file), "<?php echo 'MUST_NEVER_BE_SERVED';");

for (const file of ['api/private/secret.txt','api/settings.ini','api/backup.zip','sif/dump.sql','maintenance/config/secret.txt'])
    write(path.join(pub,file),'MUST_NEVER_BE_SERVED');
for (const file of routes.scripts) copy('web/js1619773569/'+file,path.join(runtime,'js1619773569',file));
for (const file of ['.env','dump.sql','backup.zip','foo.log','.git/config','private/config/runtime-secrets.ini',
    'config/secret.php','inc/secret.php','unknown.php','confirmacioProva/key','regal/pagamentProva/key']) {
    write(path.join(pub,file),'MUST_NEVER_BE_SERVED');
}
write(path.join(pub,'api/probe.php'),echo);
write(path.join(pub,'api/error.php'),"<?php http_response_code(503); echo 'fixture unavailable';");
write(path.join(pub,'maintenance/probe.php'),echo);
const conf = path.join(temp,'httpd.conf').replaceAll('\\','/');
const cert = path.join(temp,'test.crt');
const key = path.join(temp,'test.key');
write(path.join(temp,'openssl.cnf'),'[req]\ndistinguished_name=dn\n[dn]\n');
execFileSync(openssl, ['req','-x509','-newkey','rsa:2048','-nodes','-days','1',
    '-config',path.join(temp,'openssl.cnf'),'-subj','/CN=pay-dev.prisma.cat','-keyout',key,'-out',cert], {stdio:'pipe',windowsHide:true});
const processes = [];
let assertions = 0;
const freePort = async () => {
    const server = net.createServer();
    await new Promise(r=>server.listen(0,'127.0.0.1',r));
    const port = server.address().port;
    await new Promise(r=>server.close(r)); return port;
};
const request = (port, tls, host, url, method='GET', body='') => new Promise((resolve,reject)=>{
    const req = (tls ? https : http).request({hostname:'127.0.0.1',port,path:url,method,
        servername:host,rejectUnauthorized:false,headers:{Host:host,
            'Content-Type':'application/x-www-form-urlencoded','Content-Length':Buffer.byteLength(body)}}, res=>{
        let data='';res.setEncoding('utf8');res.on('data',c=>data+=c);
        res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:data}));
    });
    req.setTimeout(5000,()=>req.destroy(new Error('HTTP fixture timeout')));
    req.on('error',reject);req.end(body);
});
const headers = result => {
    assert.match(result.headers['cache-control'],/no-store/);
    assert.match(result.headers['x-robots-tag'],/noindex, nofollow, noarchive/);
    assert.equal(result.headers['strict-transport-security'],undefined);
    assertions += 3;
};
(async()=>{
    const port = await freePort(), sslPort = await freePort(), fcgi = await freePort();
    const moduleNames = ['authz_core','authz_host','access_compat','mime','dir','alias','headers',
        'rewrite','expires','filter','deflate','env','setenvif','proxy','proxy_fcgi','ssl','socache_shmcb'];
    if (process.platform !== 'win32') moduleNames.unshift('mpm_event','unixd','log_config');
    const loadModules = moduleNames.map(name => {
        const file = path.join(modules,'mod_'+name+'.so');
        return fs.existsSync(file) ? `LoadModule ${name}_module ${quote(file)}` : '';
    }).join('\n');
    const tlsConfig = `SSLEngine on\nSSLCertificateFile ${quote(cert)}\nSSLCertificateKeyFile ${quote(key)}`;
    const directory = location => `<Directory ${quote(location)}>\nRequire all granted\nOptions FollowSymLinks\nAllowOverride All\n</Directory>`;
    const vhost = (listen, ssl, domain, aliases, docroot) => `<VirtualHost 127.0.0.1:${listen}>
ServerName ${domain}
ServerAlias ${aliases.join(' ')}
DocumentRoot ${quote(docroot)}
AllowEncodedSlashes NoDecode
${ssl ? tlsConfig : ''}
${directory(docroot)}
</VirtualHost>`;
    write(conf,`ServerRoot ${quote(temp)}
ServerName localhost
PidFile ${quote(path.join(temp,'httpd.pid'))}
Listen 127.0.0.1:${port}
Listen 127.0.0.1:${sslPort}
${loadModules}
ErrorLog ${quote(path.join(temp,'error.log'))}
LogLevel warn
${process.platform === 'win32' ? 'ThreadsPerChild 16' : 'User www-data\nGroup www-data'}
TypesConfig ${quote(path.join(temp,'mime.types'))}
<Directory />
Require all denied
</Directory>
<FilesMatch "\\.php$">
SetHandler "proxy:fcgi://127.0.0.1:${fcgi}/"
ProxyFCGIBackendType GENERIC
${process.platform === 'win32' ? `ProxyFCGISetEnvIf "reqenv('SCRIPT_FILENAME') =~ m#^/([A-Za-z]:/.*)$#" SCRIPT_FILENAME "$1"` : ''}
</FilesMatch>
${[false,true].map(ssl=>[
    vhost(ssl?sslPort:port,ssl,'pay-dev.prisma.cat',['pay.prisma.cat','pay-test.prisma.cat','pay-pre.prisma.cat'],pub),
    vhost(ssl?sslPort:port,ssl,'www.prisma.cat',['prisma.cat','web-dev.prisma.cat','web-pre.prisma.cat','unconfigured.web.example'],www)
].join('\n')).join('\n')}
`);
    write(path.join(temp,'mime.types'),'text/plain txt\napplication/javascript js\ntext/html html\n');
    // This temp directory contains only synthetic data and must be traversable by CI Apache.
    if (process.platform !== 'win32') fs.chmodSync(temp,0o755);
    const apacheArgs=['-d',temp.replaceAll('\\','/'),'-f',conf];
    execFileSync(binary,['-t',...apacheArgs],{stdio:'pipe',windowsHide:true});
    const env = {...process.env,SIF_ENV:'development',SIF_PAY_WEB_ROOT:runtime,
        SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini'),PHP_FCGI_MAX_REQUESTS:'1000'};
    processes.push(spawn(php,['-b','127.0.0.1:'+fcgi],{env,windowsHide:true,stdio:'pipe'}));
    processes.push(spawn(binary,['-X',...apacheArgs],{env,windowsHide:true,stdio:'pipe'}));
    let processLog='';for (const child of processes) { child.stderr.on('data',c=>processLog+=c);child.on('error',e=>processLog+=e.message); }
    let ready=false, lastResponse;
    for(let i=0;i<50;i++) {
        try { const r=await request(sslPort,true,'pay-dev.prisma.cat','/confirmacio/test');lastResponse=r;if(r.status===200){ready=true;break;} }
        catch {} await new Promise(r=>setTimeout(r,100));
    }
    assert.ok(ready,JSON.stringify(lastResponse)+'\n'+processLog+'\n'+(fs.existsSync(path.join(temp,'error.log'))?fs.readFileSync(path.join(temp,'error.log'),'utf8'):''));
    const payHosts=[['www.prisma.cat','pay.prisma.cat'],['prisma.cat','pay.prisma.cat'],
        ['web-dev.prisma.cat','pay-dev.prisma.cat'],['web-pre.prisma.cat','pay-pre.prisma.cat']];
    for (const [host,destination] of payHosts) {
        for (const prefix of Object.keys(routes.pages)) {
            for (const method of ['GET','HEAD']) {
                const url='/'+prefix+'/course/a%2Bb%2Fc%3D?q=%2B%2F%3D&x=1&x=2';
                const r=await request(sslPort,true,host,url,method);
                assert.equal(r.status,302,host+url);assert.equal(r.headers.location,'https://'+destination+url);
                headers(r);assertions+=2;
            }
        }
    }
    const body='Ds_MerchantParameters=a%2Bb%2Fc%3D&Ds_Signature=sign%2B%2F%3D';
    for (const host of ['www.prisma.cat','web-dev.prisma.cat','pay-dev.prisma.cat']) {
        for (const url of ['/efectPagAuto/','/efectPagGrupsAuto/','/tallers/efectuarPagament/','/regal/efectuarPagament/','/realitzaPagamentAutomatic.php']) {
            const r=await request(sslPort,true,host,url,'POST',body);
            assert.equal(r.status,200,host+url);assert.equal(r.headers.location,undefined);
            assert.equal(JSON.parse(r.body).body,body);assertions+=3;
        }
    }
    for (const prefix of Object.keys(routes.pages)) {
        const url='/'+prefix+'/course/a%2Bb%2Fc%3D?key=evil&q=%2B%2F%3D';
        const r=await request(sslPort,true,'pay-dev.prisma.cat',url);
        assert.equal(r.status,200,url);assert.equal(JSON.parse(r.body).query.key,'course/a+b/c=');
        assert.equal(JSON.parse(r.body).query.q,'+/=');headers(r);assertions+=3;
    }
    for (const url of ['/','/cursos/foo','/inscripcions/foo','/confirmacioProva/key','/regal/pagamentProva/key','/.env',
        '/dump.sql','/backup.zip','/foo.log','/.git/config','/private/config/runtime-secrets.ini','/config/secret.php','/inc/secret.php','/unknown.php']) {
        const r=await request(sslPort,true,'pay-dev.prisma.cat',url);
        assert.equal(r.status,404,url);assert.doesNotMatch(r.body,/MUST_NEVER_BE_SERVED/);headers(r);assertions+=2;
    }
    for (const [url,expected] of [['/efectPagAuto/',405],['/api/error.php',503],['/api/probe.php',200],['/robots.txt',200]]) {
        const r=await request(sslPort,true,'pay-dev.prisma.cat',url);assert.equal(r.status,expected,url);headers(r);assertions++;
    }
    for (const file of routes.returns) for(const method of ['GET','HEAD','POST']) {
        const r=await request(sslPort,true,'pay-dev.prisma.cat','/'+file,method,method==='POST'?body:'');
        assert.equal(r.status,200);headers(r);assertions++;
    }
    assert.equal((await request(sslPort,true,'pay.prisma.cat','/maintenance/probe.php')).status,404);assertions++;
    assert.equal((await request(sslPort,true,'pay-dev.prisma.cat','/maintenance/probe.php')).status,200);assertions++;
    for(const method of ['GET','HEAD','POST']) for(const suffix of ['a%2Bb%2Fc%3D','a%252Bb%252Fc%253D']) {
        const url='/confirmacio/course/'+suffix+'?x=%2B%2F%3D';
        const r=await request(port,false,'pay-dev.prisma.cat',url,method,method==='POST'?body:'');
        assert.equal(r.status,method==='POST'?400:302);
        assert.equal(r.headers.location,method==='POST'?undefined:'https://pay-dev.prisma.cat'+url);headers(r);assertions+=2;
    }
    const publicPage=await request(sslPort,true,'www.prisma.cat','/cursos/foo');
    assert.equal(publicPage.status,200);assert.equal(publicPage.headers.location,undefined);assertions+=2;
    const oldHttpPost=await request(port,false,'www.prisma.cat','/efectPagAuto/','POST',body);
    assert.equal(oldHttpPost.status,200);assert.equal(oldHttpPost.headers.location,undefined);
    assert.equal(JSON.parse(oldHttpPost.body).body,body);assertions+=3;


    // The source URL itself and its internally rewritten PHP target must
    // both be rejected, irrespective of scheme/host/method. No redirect to PAY,
    // no leaking the original token, and no execution after a stray FTP upload.
    const retiredLegacyRoutes = [
        '/confirmacio_antic/a%2Bb%2Fc%3D',
        '/confirmacio_antic/a%2Bb%2Fc%3D?token=opaque%2Bplus',
        '/pagament_antic/secret%2B%2F%3D',
        '/pagament_antic/secret%2B%2F%3D?dni=must-not-echo',
        '/efectuarPagament_antic/',
        '/efectuarPagament_antic/abc?import=123'
    ];
    for (const host of ['www.prisma.cat','prisma.cat','web-dev.prisma.cat','web-pre.prisma.cat']) {
        for (const tls of [false,true]) {
            for (const method of ['GET','HEAD','POST']) {
                for (const url of retiredLegacyRoutes) {
                    const r = await request(tls?sslPort:port,tls,host,url,method,method==='POST'?body:'');
                    assert.equal(r.status,404,'untrusted legacy source must be denied: '+host+' '+method+' '+url);
                    assert.equal(r.headers.location,undefined,'must not redirect old token to PAY');
                    assert.doesNotMatch(r.body,/MUST_NEVER_BE_SERVED|dni=must-not-echo/);
                    assertions+=3;
                }
                for (const file of blockedTransactionalPhp) {
                    const r = await request(tls?sslPort:port,tls,host,'/'+file,method,method==='POST'?body:'');
                    assert.equal(r.status,404,'accidental legacy PHP upload denied: '+file);
                    assert.equal(r.headers.location,undefined);
                    assert.doesNotMatch(r.body,/MUST_NEVER_BE_SERVED/);
                    assertions+=3;
                }
            }
        }
    }

    // WEB rules must reject old test entrypoints, even when physical PHP files exist.
    const testUrls=['/confirmacioProva/key','/pagamentProva/key','/efectPagAutoProva/',
        '/packs/confirmacioProva/key','/pagamentsProva/key','/efectPagGrupsAutoProva/',
        '/regal/confirmacioProva/key','/regal/pagamentProva/key','/regal/efectuarPagamentProva/',
        '/bescanvia/confirmacioProva/key','/bescanvia-regal-prova','/descompte-curs-grup-prova',
        '/descompte-curs-grup/confirmacioProva/key','/pagina_bescanvia_prova.php',
        '/pagina_confirmacio_inscripcio_automatic_prova.php'];
    for(const host of ['www.prisma.cat','web-dev.prisma.cat','web-pre.prisma.cat']) {
        for(const url of [...testUrls,...blockedWebFiles.map(f=>'/'+f)]) for(const method of ['GET','POST']) {
            const r=await request(sslPort,true,host,url,method,method==='POST'?body:'');
            assert.equal(r.status,404,host+' '+method+' '+url);
            assert.equal(r.headers.location,undefined);assert.doesNotMatch(r.body,/MUST_NEVER_BE_SERVED/);assertions+=3;
        }
        for(const suffix of ['', '/']) {
            const r=await request(sslPort,true,host,'/bescanvia-regal'+suffix);
            assert.equal(r.status,200);assert.equal(JSON.parse(r.body).handler,'pagina_bescanvia.php');assertions+=2;
        }
        for(const url of ['/efectPagAuto','/efectPagGrupsAuto','/tallers/efectuarPagament','/regal/efectuarPagament']) {
            const r=await request(sslPort,true,host,url,'POST',body);
            assert.equal(r.status,200,host+url);assert.equal(r.headers.location,undefined);
            assert.equal(JSON.parse(r.body).body,body);assertions+=3;
        }
    }
    for(const file of ['api/private/secret.txt','api/settings.ini','api/backup.zip','sif/dump.sql','maintenance/config/secret.txt']) {
        const r=await request(sslPort,true,'pay-dev.prisma.cat','/'+file);
        assert.equal(r.status,404);assert.doesNotMatch(r.body,/MUST_NEVER_BE_SERVED/);headers(r);assertions+=2;
    }
    for(const [host,destination] of [['web-dev.prisma.cat','web-dev.prisma.cat'],['web-pre.prisma.cat','web-pre.prisma.cat'],
        ['www.prisma.cat','www.prisma.cat'],['prisma.cat','www.prisma.cat']]) {
        const url='/cursos/a%2Bb%2Fc%3D?q=%2B%2F%3D&x=1&x=2';
        const r=await request(port,false,host,url);
        assert.equal(r.status,301);assert.equal(r.headers.location,'https://'+destination+url);assertions+=2;
    }
    const canonical=await request(sslPort,true,'prisma.cat','/cursos/a%2Bb%2Fc%3D?q=%2B');
    assert.equal(canonical.headers.location,'https://www.prisma.cat/cursos/a%2Bb%2Fc%3D?q=%2B');assertions++;
    const unknown=await request(port,false,'unconfigured.web.example','/cursos/a');
    assert.equal(unknown.status,400);assert.equal(unknown.headers.location,undefined);assertions+=2;
    const opaque=await request(sslPort,true,'web-dev.prisma.cat','/confirmacio/AbProvaCd');
    assert.equal(opaque.status,302);assert.equal(opaque.headers.location,'https://pay-dev.prisma.cat/confirmacio/AbProvaCd');assertions+=2;
    console.log(`PAY Apache: ${assertions} assertions PASS (real TLS, WWW redirects, POST, opaque tokens, error headers, native SIF and private files)`);
})().catch(error=>{console.error(error);console.error('Inspect '+temp);process.exitCode=1;}).finally(async()=>{
    await Promise.all(processes.map(child=>new Promise(resolve=>{
        if (child.exitCode !== null || child.signalCode !== null || !child.pid) return resolve();
        child.once('exit',resolve);
        child.kill();
    })));
    // Keep a failed fixture for diagnosis; remove successful synthetic runs.
    if (!process.exitCode) fs.rmSync(temp,{recursive:true,force:true,maxRetries:5,retryDelay:100});
});
