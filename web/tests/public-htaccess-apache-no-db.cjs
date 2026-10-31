#!/usr/bin/env node
'use strict';

// Real Apache 2.4 + TLS + PHP FastCGI: synthetic routes and actual GRUP guards.
// Executes only pre-DB guard rejections; DB classes are absent. No mail or PAY.
// APACHE_BINARY, APACHE_MODULE_DIR and PHP_CGI_BINARY must be configured.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const http = require('node:http');
const https = require('node:https');
const {spawn, execFileSync} = require('node:child_process');

const apache = process.env.APACHE_BINARY;
const modules = process.env.APACHE_MODULE_DIR;
const php = process.env.PHP_CGI_BINARY;
assert.ok(apache && modules && php, 'Configure Apache and PHP CGI binaries');
const root = path.resolve(__dirname, '../..');
const rules = fs.readFileSync(path.join(root, 'web/public/.htaccess'), 'utf8');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'prisma-web-public-apache-'));
const pub = path.join(temp, 'htdocs/public');
const quote = value => '"' + value.replaceAll('\\', '/').replaceAll('"', '\\"') + '"';
const write = (file, contents) => {
  fs.mkdirSync(path.dirname(file), {recursive:true});
  fs.writeFileSync(file, contents);
};
const echo = `<?php header('Content-Type: application/json'); echo json_encode([
  'handler'=>basename(__FILE__), 'method'=>$_SERVER['REQUEST_METHOD'],
  'uri'=>$_SERVER['REQUEST_URI'], 'query'=>$_GET, 'body'=>file_get_contents('php://input'),
  'error'=>$_SERVER['REDIRECT_STATUS'] ?? null]);`;
write(path.join(pub, '.htaccess'), rules);
write(path.join(pub, 'index.php'), echo);
write(path.join(pub, 'mailing/subscripcio.php'), echo);
for (const match of rules.matchAll(/^RewriteRule\s+\S+\s+\/([A-Za-z0-9_./-]+\.php)(?:[?\s]|$)/gm)) {
  write(path.join(pub, match[1]), echo);
}
for (const file of ['realitzaPagamentAutomatic.php','realitzaPagamentRegalAutomatic.php',
  'resposta.php','pagina_bescanvia_prova.php','pagina_confirmacio_inscripcio_automatic_prova.php',
  'ajax/enviarInscripcio.php','ajax/enviarInscripcioPack.php','ajax/enviarInscripcioRegal.php']) {
  write(path.join(pub,file), echo);
}
write(path.join(pub,'css1619773569/probe.css'),'body{color:#123456}');
write(path.join(pub,'js1619773569/probe.js'),'window.probe=true;');
write(path.join(pub,'sitemap-generator/run_all.php'),'<?php echo "MUST_NEVER_BE_SERVED";');
write(path.join(pub,'sitemap-generator/static.css'),'MUST_NEVER_BE_SERVED');
for(const file of ['Gobold_CUTS.php','nested/probe.php','probe.php.ttf',
  ...['php3','php5','php8','php-s','pht','phtm','phtml','phar','phps','inc'].map(ext=>'probe.'+ext)]){
  write(path.join(pub,'fonts',file),'<?php echo "MUST_NEVER_BE_SERVED";');
}
const retainedPublicAssets=['sitemaps/sitemap.xml',
  ...['ttf','woff','woff2','otf','eot','svg'].map(ext=>'fonts/probe.'+ext)];
for(const file of retainedPublicAssets)write(path.join(pub,file),'PUBLIC_STATIC_ASSET_FIXTURE');
write(path.join(pub,'.well-known/acme-challenge/probe'),'acme-fixture');
write(path.join(temp,'htdocs/app/Secret.php'),'MUST_NEVER_BE_SERVED');
write(path.join(temp,'htdocs/vendor/secret.txt'),'MUST_NEVER_BE_SERVED');
const privateUrls = ['app/Secret.php','inc/Secret.php','vendor/secret.txt','templates/view.php',
  'checkout-support/Private.php','scripts/probe.php','tools/probe.php','config/settings.json',
  'private/config/secret.ini','database/schema.sql','tests/probe.php','public/index.php',
  'regal/dompdf/autoload.inc.php','_web-entrypoint.php','.env','.git/config','dump.sql',
  'backup.zip','settings.ini','runtime.log','parametres-connexio.php','file.php~',
  'app/reglets-cuisenaire/Secret.php',
  // Copy PAY-only sources into this fixture to prove deny rules survive a
  // mistaken full-source upload, independently of release manifest exclusions.
  ...['curs','grup','pack','receptor'].map(kind=>'ajax/consultar_estat_pagament_'+kind+'.php'),
  'respostaPagamentPack.php','respostaPagamentReceptor.php',
  ...['course','group','pack','recipient'].map(kind=>'js1619773569/pay-'+kind+'-return.js')];
privateUrls.push('mailing/admin.php','mailing/preferences.php','mailing/subscriptors.csv',
  'mailing/uploads/private.pdf','mailing/logs/subscriptions.log');
for(const file of privateUrls) {
  // The app content URL is virtual; no app/reglets directory belongs in a release.
  if(file !== 'app/reglets-cuisenaire/Secret.php') write(path.join(pub,file),'MUST_NEVER_BE_SERVED');
}
fs.mkdirSync(path.join(pub,'ajax/carnets'),{recursive:true});
fs.copyFileSync(path.join(root,'web/public/ajax/carnets/.htaccess'),path.join(pub,'ajax/carnets/.htaccess'));
write(path.join(pub,'ajax/carnets/evidence.pdf'),'MUST_NEVER_BE_SERVED');
write(path.join(pub,'ajax/resguards/evidence.pdf'),'MUST_NEVER_BE_SERVED');
write(path.join(pub,'forbidden/.htaccess'),'Require all denied\n');
write(path.join(pub,'forbidden/probe.txt'),'MUST_NEVER_BE_SERVED');
write(path.join(pub,'broken/.htaccess'),'UnknownFixtureDirective On\n');
write(path.join(pub,'broken/probe.txt'),'MUST_NEVER_BE_SERVED');
// Copy only actual guard endpoints and their pre-DB helpers. DB classes and all
// other application dependencies deliberately stay absent in this fixture.
const actualGroupEndpoints = ['mostrar_formulari_inscripcions_grup.php',
  'mostrar_formulari_dades_contacte.php','mostra_dades_curs_i_grup.php'];
for (const relative of ['app/PrismaWebLayout.php','app/inc/Uc118GroupFormTransport.php',
  'app/inc/PublicWebMutationAuthorization.php','public/ajax/mostrar_pagina_descompte_grup.php',
  ...actualGroupEndpoints.map(file=>'public/ajax/'+file)]) {
  write(path.join(temp,'htdocs',relative),fs.readFileSync(path.join(root,'web',relative)));
}
const conf = path.join(temp,'httpd.conf');
const cert = path.join(temp,'test.crt');
const key = path.join(temp,'test.key');
write(path.join(temp,'openssl.cnf'),'[req]\ndistinguished_name=dn\n[dn]\n');
execFileSync(process.env.OPENSSL_BINARY || 'openssl',['req','-x509','-newkey','rsa:2048',
  '-nodes','-days','1','-config',path.join(temp,'openssl.cnf'),'-subj','/CN=web-dev.prisma.cat',
  '-keyout',key,'-out',cert],{stdio:'pipe',windowsHide:true});

const processes = [];
let assertions = 0;
const eq = (actual,expected,message) => { assert.equal(actual,expected,message); assertions++; };
const noLeak = response => { assert.doesNotMatch(response.body,/MUST_NEVER_BE_SERVED/); assertions++; };
const freePort = async () => {
  const server=net.createServer();
  await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
  const port=server.address().port;
  await new Promise(resolve=>server.close(resolve));
  return port;
};
const request = (port,tls,host,url,method='GET',body='',extraHeaders={}) => new Promise((resolve,reject)=>{
  const req=(tls?https:http).request({hostname:'127.0.0.1',port,path:url,method,
    servername:host,rejectUnauthorized:false,headers:{Host:host,
      'Content-Type':'application/x-www-form-urlencoded','Content-Length':Buffer.byteLength(body),...extraHeaders}},res=>{
    let data='';res.setEncoding('utf8');res.on('data',chunk=>data+=chunk);
    res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:data}));
  });
  req.setTimeout(5000,()=>req.destroy(new Error('Apache fixture request timed out')));
  req.on('error',reject);req.end(body);
});

(async()=>{
  const port=await freePort(), sslPort=await freePort(), fcgi=await freePort();
  const names=['authz_core','authz_host','mime','dir','alias','headers','rewrite','expires',
    'filter','deflate','env','setenvif','proxy','proxy_fcgi','ssl','socache_shmcb'];
  if(process.platform!=='win32')names.unshift('mpm_event','unixd','log_config');
  const loads=names.map(name=>{
    const file=path.join(modules,'mod_'+name+'.so');
    return fs.existsSync(file)?`LoadModule ${name}_module ${quote(file)}`:'';
  }).join('\n');
  const vhost = tls => `<VirtualHost 127.0.0.1:${tls?sslPort:port}>
ServerName web-dev.prisma.cat
ServerAlias web-pre.prisma.cat www.prisma.cat prisma.cat unconfigured.web.example
DocumentRoot ${quote(pub)}
AllowEncodedSlashes NoDecode
${tls?`SSLEngine on\nSSLCertificateFile ${quote(cert)}\nSSLCertificateKeyFile ${quote(key)}`:''}
<Directory ${quote(pub)}>
Require all granted
Options FollowSymLinks
AllowOverride All
</Directory>
</VirtualHost>`;
  write(conf,`ServerRoot ${quote(temp)}
ServerName localhost
PidFile ${quote(path.join(temp,'httpd.pid'))}
Listen 127.0.0.1:${port}
Listen 127.0.0.1:${sslPort}
${loads}
ErrorLog ${quote(path.join(temp,'error.log'))}
LogLevel ${process.env.APACHE_TRACE ? 'rewrite:trace6' : 'warn'}
${process.platform==='win32'?'ThreadsPerChild 16':'User www-data\nGroup www-data'}
TypesConfig ${quote(path.join(temp,'mime.types'))}
DirectoryIndex index.php
<Directory />
Require all denied
</Directory>
<FilesMatch "\\.php$">
SetHandler "proxy:fcgi://127.0.0.1:${fcgi}/"
ProxyFCGIBackendType GENERIC
${process.platform==='win32'?`ProxyFCGISetEnvIf "reqenv('SCRIPT_FILENAME') =~ m#^/([A-Za-z]:/.*)$#" SCRIPT_FILENAME "$1"`:''}
</FilesMatch>
${vhost(false)}
${vhost(true)}
`);
  write(path.join(temp,'mime.types'),'text/plain txt\ntext/css css\napplication/javascript js\ntext/html html\n');
  if(process.platform!=='win32')fs.chmodSync(temp,0o755);
  const args=['-d',temp,'-f',conf];
  execFileSync(apache,['-t',...args],{stdio:'pipe',windowsHide:true});
  const env={...process.env,PHP_FCGI_MAX_REQUESTS:'1000'};
  processes.push(spawn(php,['-b','127.0.0.1:'+fcgi],{env,windowsHide:true,stdio:'pipe'}));
  processes.push(spawn(apache,['-X',...args],{env,windowsHide:true,stdio:'pipe'}));
  let logs='';
  for(const child of processes){child.stderr.on('data',c=>logs+=c);child.on('error',e=>logs+=e.message);}
  let ready=false,last;
  for(let i=0;i<50;i++){
    try{last=await request(sslPort,true,'web-dev.prisma.cat','/');if(last.status===200){ready=true;break;}}
    catch{}
    await new Promise(resolve=>setTimeout(resolve,100));
  }
  assert.ok(ready,JSON.stringify(last)+'\n'+logs+'\n'+fs.readFileSync(path.join(temp,'error.log'),'utf8'));
  assertions++;
  const hosts=[['web-dev.prisma.cat','pay-dev.prisma.cat'],['web-pre.prisma.cat','pay-pre.prisma.cat'],
    ['www.prisma.cat','pay.prisma.cat'],['prisma.cat','pay.prisma.cat']];
  const payPrefixes=['confirmacio','pagament','pagaments','packs/confirmacio','tallers/confirmacio',
    'regal/confirmacio','regal/pagament','bescanvia/confirmacio','tastets/confirmacio',
    'descompte-amic/confirmacio','descompte-curs-grup/confirmacio'];
  for(const [host,payHost]of hosts)for(const prefix of payPrefixes)for(const method of ['GET','HEAD']){
    const url='/'+prefix+'/course/a%2Bb%2Fc%3D?q=%2B%2F%3D&x=1&x=2';
    const r=await request(sslPort,true,host,url,method);
    eq(r.status,302,host+' '+method+' '+url);
    eq(r.headers.location,'https://'+payHost+url,'exact environment and encoded token');
    assert.match(r.headers['cache-control'],/no-store/);assertions++;
    assert.match(r.headers['x-robots-tag'],/noindex, nofollow, noarchive/);assertions++;
  }
  for(const host of hosts.map(x=>x[0]))for(const file of privateUrls)for(const method of ['GET','POST']){
    const r=await request(sslPort,true,host,'/'+file,method,method==='POST'?'a=1':'');
    eq(r.status,404,host+' '+method+' /'+file);eq(r.headers.location,undefined);noLeak(r);
  }
  const publicPrograms=[
    '/sitemap-generator','/sitemap-generator/','/sitemap-generator/run_all.php',
    '/sitemap-generator/run_all.php/extra','/sitemap-generator/static.css',
    '/%73itemap-generator/run_all.php','/sitemap-generator/run_all%2ephp',
    '/sitemap-generator%2frun_all.php',
    '/SITEMAP-GENERATOR/run_all.php','/fonts/Gobold_CUTS.php',
    '/fonts/Gobold_CUTS.php/extra','/fonts/Gobold_CUTS%2ephp',
    '/fonts/Gobold_CUTS.php%2fextra',
    '/fonts/%47obold_CUTS.php','/%66onts/Gobold_CUTS.php','/FONTS/Gobold_CUTS.PHP',
    '/fonts%2fGobold_CUTS.php',
    '/fonts/nested/probe.php','/fonts/probe.php.ttf',
    ...['php3','php5','php8','php-s','pht','phtm','phtml','phar','phps','inc'].map(ext=>'/fonts/probe.'+ext)];
  let publicProgramGuardAssertions=0;
  for(const host of hosts.map(x=>x[0]))for(const url of publicPrograms)for(const method of ['GET','HEAD','POST']){
    const r=await request(sslPort,true,host,url,method,method==='POST'?'operation=blocked':'');
    eq(r.status,404,host+' '+method+' '+url);eq(r.headers.location,undefined);noLeak(r);
    publicProgramGuardAssertions+=3;
  }
  // A non-TLS request must be rejected before an HTTPS redirect can hide it.
  for(const url of ['/sitemap-generator/run_all.php','/fonts/Gobold_CUTS.php',
    '/%73itemap-generator/run_all.php','/fonts/Gobold_CUTS%2ephp'])for(const method of ['GET','HEAD','POST']){
    const r=await request(port,false,'web-dev.prisma.cat',url,method,method==='POST'?'operation=blocked':'');
    eq(r.status,404,method+' HTTP '+url);eq(r.headers.location,undefined);noLeak(r);
    publicProgramGuardAssertions+=3;
  }
  let retainedPublicAssetAssertions=0;
  for(const host of hosts.map(x=>x[0]))for(const file of retainedPublicAssets)for(const method of ['GET','HEAD']){
    const before=assertions;
    const r=await request(sslPort,true,host,'/'+file,method);
    const canonicalRedirect=host==='prisma.cat';
    eq(r.status,canonicalRedirect?301:200,host+' '+method+' /'+file);
    eq(r.headers.location,canonicalRedirect?'https://www.prisma.cat/'+file:undefined);
    if(!canonicalRedirect)eq(r.body,method==='HEAD'?'':'PUBLIC_STATIC_ASSET_FIXTURE',file+' unchanged static bytes');
    retainedPublicAssetAssertions+=assertions-before;
  }
  // Only the reviewed confirmation route is reachable in this namespace;
  // accidental copies of the original mailing application cannot expose data.
  for(const host of hosts.map(x=>x[0]))for(const url of [
    '/mailing','/mailing/','/mailing/subscripcio.php/extra',
    '/mailing/%61dmin.php','/%6dailing/subscriptors.csv'])for(const method of ['GET','HEAD','POST']){
    const r=await request(sslPort,true,host,url,method,method==='POST'?'token=fixture':'');
    eq(r.status,404,host+' '+method+' '+url);eq(r.headers.location,undefined);noLeak(r);
  }
  for(const host of hosts.map(x=>x[0]))for(const method of ['GET','HEAD','POST']){
    const url='/mailing/subscripcio.php?token=a%2Bb%2Fc%3D';
    const body=method==='POST'?'token=a%2Bb%2Fc%3D&confirmation=1':'';
    const r=await request(sslPort,true,host,url,method,body);
    const canonicalRedirect=host==='prisma.cat'&&method!=='POST';
    eq(r.status,canonicalRedirect?301:200,host+' '+method+' newsletter routing');
    if(canonicalRedirect)eq(r.headers.location,'https://www.prisma.cat'+url,'newsletter WEB canonical host');
    else{
      eq(r.headers.location,undefined,'confirmation stays on WEB');
      if(method!=='HEAD'){
        eq(JSON.parse(r.body).method,method,'confirmation method preserved');
        eq(JSON.parse(r.body).body,body,'confirmation POST bytes preserved');
        eq(JSON.parse(r.body).query.token,'a+b/c=','confirmation query preserved');
      }
    }
  }
  // The bank-return/status URLs belong to PAY even if their canonical source
  // files are present in WEB's public source tree. Exercise encoded names,
  // queries and PATH_INFO, rather than merely matching htaccess source text.
  for(const host of hosts.map(x=>x[0]))for(const url of [
    '/ajax/consultar_estat_pagament_receptor.php?view=0123456789abcdef0123456789abcdef',
    '/ajax/consultar_estat_pagament_receptor.php/extra',
    '/ajax/consultar_estat_pagament_receptor%2ephp',
    '/ajax/%63onsultar_estat_pagament_receptor.php',
    '/respostaPagamentReceptor.php?view=0123456789abcdef0123456789abcdef',
    '/respostaPagamentReceptor.php/extra','/respostaPagamentReceptor%2ephp',
    '/%72espostaPagamentReceptor.php',
    '/js1619773569/pay-recipient-return.js/extra',
    '/js1619773569/pay-recipient-return%2ejs'])for(const method of ['GET','HEAD','POST']){
    const r=await request(sslPort,true,host,url,method,method==='POST'?'view=invalid':'');
    eq(r.status,404,host+' '+method+' '+url);eq(r.headers.location,undefined);noLeak(r);
  }
  const pages=[['/','index.php'],['/cursos/exemple','pagina_curs.php'],['/cursos/tema/art-creativitat','pagina_cursos.php'],
    ['/inscripcions/curs/2026/10','pagina_inscripcions.php'],['/inscripcions/packs/pack','pagina_inscripcio_pack.php'],
    ['/inscripcions/tallers/taller','pagina_inscripcio_taller.php'],
    ['/inscripcions/usoc/creacio-recursos-educatius-canva-inteligencia-artificial/2026/10','pagina_inscripcio_afiliats.php'],
    ['/packs/exemple','pagina_pack.php'],['/tallers/exemple','pagina_taller.php'],['/regal/exemple','pagina_regal.php'],
    ['/descompte-curs-grup/exemple','pagina_descompte_grup.php'],['/app/reglets-cuisenaire','pagina.php'],
    ['/app/reglets-cuisenaire/','pagina.php']];
  for(const[url,handler]of pages){const r=await request(sslPort,true,'web-dev.prisma.cat',url);eq(r.status,200,url+' '+JSON.stringify(r));eq(JSON.parse(r.body).handler,handler,url);}
  for(const url of ['/pagina_descompte_grup.php','/pagina_descompte_grup.php?q=1',
    '/pagina_descompte_grup.php/extra','/pagina_descompte_grup%2ephp','/%70agina_descompte_grup.php',
    '/pagina_confirmacio_inscripcio.php','/pagina_pagament.php','/pagina_efectuar_pagament.php',
    '/pagina_descompte_amic.php','/confirmacio_antic/key','/pagament_antic/key','/efectuarPagament_antic/key',
    '/confirmacioProva/key','/regal/pagamentProva/key','/pagina_bescanvia_prova.php'])for(const method of ['GET','HEAD','POST']){
    const r=await request(sslPort,true,'web-dev.prisma.cat',url,method,method==='POST'?'a=1':'');
    eq(r.status,404,method+' '+url);eq(r.headers.location,undefined);noLeak(r);
  }
  const body='token=a%2Bb%2Fc%3D&selection=one&selection=two';
  for(const url of ['/inscripcions/curs/2026/10','/efectPagAuto','/efectPagGrupsAuto',
    '/regal/efectuarPagament','/tallers/efectuarPagament','/ajax/enviarInscripcio.php',
    '/ajax/enviarInscripcioPack.php','/ajax/enviarInscripcioRegal.php','/resposta.php']){
    const r=await request(sslPort,true,'web-dev.prisma.cat',url,'POST',body);
    eq(r.status,200,url);eq(r.headers.location,undefined);eq(JSON.parse(r.body).body,body);eq(JSON.parse(r.body).method,'POST');
  }
  for(const url of ['/css1619773569/probe.css','/js1619773569/probe.js','/.well-known/acme-challenge/probe']){
    const r=await request(sslPort,true,'web-dev.prisma.cat',url);eq(r.status,200,url);eq(r.headers.location,undefined);
  }
  for(const[url,status]of [['/does-not-exist',404],['/documents/test/med/kilman/kilman.php',403],
    ['/ajax/carnets/evidence.pdf',403],['/ajax/resguards/evidence.pdf',403],['/forbidden/probe.txt',403],['/broken/probe.txt',500]]){
    const r=await request(sslPort,true,'web-dev.prisma.cat',url);eq(r.status,status,url);noLeak(r);
  }
  for(const host of ['web-dev.prisma.cat','web-pre.prisma.cat','www.prisma.cat'])
    for(const url of ['/realitzaPagamentAutomatic.php','/realitzaPagamentRegalAutomatic.php',
      '/realitzaPagamentAutomatic.php/extra','/realitzaPagamentRegalAutomatic%2ephp'])
      for(const method of ['GET','POST']){
        const r=await request(sslPort,true,host,url,method,method==='POST'?body:'');
        eq(r.status,host==='web-dev.prisma.cat'?503:200,host+' '+method+' '+url);
        eq(r.headers.location,undefined);
      }
  let actualGuardAssertions=0;
  for(const file of actualGroupEndpoints){
    for(const method of ['GET','HEAD']){
      const r=await request(sslPort,true,'web-dev.prisma.cat','/ajax/'+file,method);
      eq(r.status,405,method+' actual '+file);eq(r.headers.allow,'POST');actualGuardAssertions+=2;
    }
    for(const headers of [{}, {'X-Requested-With':'XMLHttpRequest','Origin':'https://evil.example'},
      {'X-Requested-With':'XMLHttpRequest','Origin':'https://web-dev.prisma.cat'}]){
      const r=await request(sslPort,true,'web-dev.prisma.cat','/ajax/'+file,'POST','csrf_token=invalid',headers);
      eq(r.status,403,'POST actual '+file);assert.match(r.headers['cache-control'],/no-store/);
      assertions++;actualGuardAssertions+=2;
    }
  }
  for(const [method,url]of [['GET','/ajax/mostrar_pagina_descompte_grup.php'],
    ['POST','/ajax/mostrar_pagina_descompte_grup.php'],
    ['GET','/ajax/mostrar_pagina_descompte_grup.php?dispositiu=invalid']]){
    const r=await request(sslPort,true,'web-dev.prisma.cat',url,method);
    eq(r.status,405,method+' invalid actual group initial page');actualGuardAssertions++;
  }
  const notFound=await request(sslPort,true,'web-dev.prisma.cat','/does-not-exist');
  eq(JSON.parse(notFound.body).handler,'pagina.php','legacy 404 renderer retained');
  eq(JSON.parse(notFound.body).error,'404');
  const url='/cursos/a%2Bb%2Fc%3D?q=%2B&x=1&x=2';
  for(const[host]of hosts){
    const r=await request(port,false,host,url);
    eq(r.status,301);eq(r.headers.location,'https://'+(host==='prisma.cat'?'www.prisma.cat':host)+url);
  }
  for(const host of ['web-dev.prisma.cat','web-pre.prisma.cat','www.prisma.cat','prisma.cat']){
    const r=await request(port,false,host,'/app/reglets-cuisenaire');
    eq(r.status,301);eq(r.headers.location,'https://'+(host==='prisma.cat'?'www.prisma.cat':host)+'/app/reglets-cuisenaire');
  }
  const post=await request(port,false,'web-dev.prisma.cat','/inscripcions/exemple','POST',body);
  eq(post.status,200);eq(post.headers.location,undefined);eq(JSON.parse(post.body).body,body);
  const badHost=await request(port,false,'unconfigured.web.example','/cursos/exemple');
  eq(badHost.status,400);eq(badHost.headers.location,undefined);
  console.log(JSON.stringify({scope:'REAL_APACHE_2_4_TLS_ROUTE_FIXTURES_AND_ACTUAL_GROUP_GUARDS_NO_DB',
    passed:assertions,actualGuardAssertions,publicProgramGuardAssertions,retainedPublicAssetAssertions,
    failed:0,hostingVerified:false,payOrDatabaseContacted:false}));
})().catch(error=>{
  console.error(error);console.error('Inspect Apache fixture: '+temp);process.exitCode=1;
}).finally(async()=>{
  await Promise.all(processes.map(child=>new Promise(resolve=>{
    if(child.exitCode!==null||child.signalCode!==null||!child.pid)return resolve();
    child.once('exit',resolve);child.kill();
  })));
  if(!process.exitCode)fs.rmSync(temp,{recursive:true,force:true,maxRetries:5,retryDelay:100});
});
