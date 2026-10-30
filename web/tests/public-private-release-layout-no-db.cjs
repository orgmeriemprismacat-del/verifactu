'use strict';
/**
 * Inventory proof against the CANONICAL PAY/WEB source manifest. No FTP, DB,
 * PHP execution, downloads or copy into DocumentRoot.
 */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const web=path.join(root,'web');
const m=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
const {classify}=require('../tools/audit-public-private-layout.cjs');
const builder=fs.readFileSync(path.join(root,'sif/scripts/build-pay-dev-overlay.cjs'),'utf8');
const compiler=fs.readFileSync(path.join(web,'tools/compile-web-public-entry.php'),'utf8');
const entry=fs.readFileSync(path.join(web,'app/WebPublicBootstrap.php'),'utf8');
const docroot=fs.readFileSync(path.join(web,'public/.htaccess'),'utf8');
const files=[...m.webFiles,...m.webRuntimeFiles];
assert.equal(new Set(files).size,files.length,'Canonical WEB manifest contains duplicate source');
assert.equal(m.webFiles.includes('.htaccess'),true);
let publicPhp=0,privatePhp=0,assets=0,vendor=0;
const paths=new Map([['public/.htaccess','web/public/.htaccess']]);
const unavailable=[
 'inc/PayPackReturnContext.php','inc/PayPackStatusClient.php',
 'ajax/consultar_estat_pagament_pack.php','js1619773569/pay-pack-return.js',
 'respostaPagamentPack.php','inc/PayGroupReturnContext.php',
 'inc/PayGroupStatusClient.php','ajax/consultar_estat_pagament_grup.php',
 'js1619773569/pay-group-return.js',
];
for(const file of files) {
  if(file==='.htaccess')continue;
  assert.ok(fs.statSync(path.join(web,file)).isFile(),'Missing WEB source '+file);
  const item=classify(file);
  assert.notEqual(item.target,null,'Unclassified WEB source '+file);
  assert.notEqual(item.kind,'REPOSITORY_ONLY','Repository-only file in WEB package: '+file);
  assert.notEqual(item.kind,'UNCLASSIFIED','Unknown WEB destination: '+file);
  assert.ok(!item.target.startsWith('public/vendor/'),'Published vendor '+file);
  assert.ok(!item.target.startsWith('public/inc/'),'Published inc '+file);
  assert.ok(!item.target.startsWith('public/app/'),'Published app '+file);
  if (item.kind==='PUBLIC_HTTP_REVIEW') {
    assert.ok(file.endsWith('.php'));
    assert.equal(item.target,'public/'+file);
    const privatePath='app/'+file;
    assert.ok(!paths.has(privatePath),'Private duplicate '+file);
    paths.set(privatePath,file);
    publicPhp++;
  } else if (file.endsWith('.php')) {
    assert.ok(!item.target.startsWith('public/'),
      'Non-entrypoint PHP must never be under public: '+file);
    privatePhp++;
  } else if (item.kind==='PUBLIC_ASSET' || item.kind==='PUBLIC_STATIC_REVIEW' ||
      item.kind==='PUBLIC_SECURITY_CONFIG') assets++;
  else if(item.kind==='PRIVATE_VENDOR') vendor++;
  if(paths.has(item.target)) throw new Error('WEB destination collision '+item.target);
  paths.set(item.target,file);
}
assert.ok(publicPhp>90,'Expected both root routes and AJAX entrypoints');
assert.ok(privatePhp>90,'Expected private classes and templates');
assert.ok(vendor>100,'Expected complete Dompdf vendor to remain private');
assert.ok(assets>50,'Expected frontend assets');
assert.ok(!entry.includes('$_GET['),'HTTP bootstrap cannot trust query input as file');
assert.ok(compiler.includes('token_get_all($original)'),'Must tokenize PHP source');
assert.ok(compiler.includes('T_DIR')&&compiler.includes('T_FILE'),'Must rewrite magic source paths');
assert.ok(!entry.includes('$_POST['),'HTTP bootstrap cannot trust post input as file');
for(const piece of [
 'DOCUMENT_ROOT','SCRIPT_FILENAME',"basename($publicRoot) !== 'public'",
 "realpath(dirname(__DIR__) . '/public')",'chdir($privateDir)',
 'set_include_path($appRoot . PATH_SEPARATOR . $privateDir . PATH_SEPARATOR . get_include_path())',
 'WEB_PRIVATE_SOURCE_DIR','WEB_PRIVATE_SOURCE_FILE',
])assert.ok(entry.includes(piece),'Private root bootstrap missing '+piece);
for(const piece of [
 "process.argv.includes('--web-public-layout')",
 "copy('web/public/.htaccess','web-dev/htdocs/public/.htaccess')",
 "compileRealWebEntrypoint(file)",
 "'web-dev/htdocs/app/' + file",
 "webDocumentRoot:webPublicLayout ? 'web-dev/htdocs/public' : 'web-dev/htdocs'",
 "webLayoutHostingVerified:false",
])assert.ok(builder.includes(piece),'Canonical builder migration missing '+piece);
for(const file of unavailable) {
  // Sensitive consumer endpoints remain a controlled PAY-only release boundary.
  // The current builder explicitly filters these file names in its private sets.
  assert.ok(builder.includes("'"+file+"'"),'PAY-only file not protected: '+file);
}
assert.ok(docroot.includes('https://pay-dev.prisma.cat%1'));
assert.ok(docroot.includes('Require not ip 91.192.110.79'));
assert.ok(docroot.includes('RewriteRule ^regal/dompdf(?:/|$)'));
assert.ok(fs.existsSync(path.join(web,'regal/dompdf/vendor/autoload.php')),
  'Dompdf vendor source missing');
console.log('WEB-DEV split inventory PASS: '+files.length+' canonical sources, '+
  publicPhp+' real public PHP sources, '+privatePhp+' private PHP files, '+
  vendor+' vendored files, '+assets+' public asset/security files; no files deployed.');
