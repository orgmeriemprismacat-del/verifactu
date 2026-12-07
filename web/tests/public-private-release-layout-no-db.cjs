'use strict';
/** Canonical source/manifest coverage. No DB, SMTP, PSP or deployment. */
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const web=path.join(root,'web');
const m=JSON.parse(fs.readFileSync(path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
const {classify,sourcePath}=require('../tools/audit-public-private-layout.cjs');
const files=[...m.webFiles,...m.webRuntimeFiles];
assert.equal(new Set(files).size,files.length,'Canonical manifest contains duplicate logical paths');
let publicPhp=0,privatePhp=0,assets=0,vendor=0;
const paths=new Map();
for(const logical of files){
  if(logical==='.htaccess')continue; // retained only for the flat legacy build
  const item=classify(logical);
  assert.notEqual(item.target,null,'Unclassified WEB source '+logical);
  assert.notEqual(item.kind,'REPOSITORY_ONLY','Repository-only file in WEB release '+logical);
  assert.notEqual(item.kind,'UNCLASSIFIED','Unknown destination '+logical);
  const source=sourcePath(logical);
  assert.equal(source,item.target,'WEB release and repository must share the physical layout');
  assert.equal(classify(source).target,source,'Canonical classification must be idempotent');
  assert.ok(fs.statSync(path.join(web,source)).isFile(),'Missing canonical source '+source);
  assert.ok(!paths.has(item.target),'Duplicate destination '+item.target);
  paths.set(item.target,logical);
  if(item.kind==='PUBLIC_HTTP_REVIEW'){
    assert.ok(source.startsWith('public/')&&source.endsWith('.php'));
    assert.ok(!fs.existsSync(path.join(web,'app',logical)),'Private duplicate of public implementation '+logical);
    const bytes=fs.readFileSync(path.join(web,source),'utf8');
    assert.ok(!bytes.includes('require $target'),'Public implementation must not be an entrypoint adapter');
    publicPhp++;
  }else if(item.kind==='PRIVATE_VENDOR')vendor++;
  else if(logical.endsWith('.php')){
    assert.ok(source.startsWith('app/'),'Internal PHP must stay in app '+logical);
    privatePhp++;
  }else if(item.kind.startsWith('PUBLIC_'))assets++;
}
assert.ok(publicPhp>90);assert.ok(privatePhp>90);assert.ok(vendor>100);assert.ok(assets>50);
for(const logical of ['index.php','pagina.php','pagina_curs.php','pagina_inscripcions.php',
  'ajax/enviarInscripcio.php','ajax/enviarInscripcioRegal.php']){
  assert.ok(files.includes(logical),'Critical public page not declared '+logical);
  assert.ok(sourcePath(logical).startsWith('public/'));
}
assert.ok(m.webRuntimeFiles.includes('PrismaWebLayout.php'),'Layout helper must accompany both WEB and PAY');
assert.ok(fs.existsSync(path.join(web,'vendor/dompdf/vendor/autoload.php')));
assert.ok(fs.existsSync(path.join(web,'vendor/phpmailer/src/PHPMailer.php')));
assert.ok(!fs.existsSync(path.join(web,'public/_web-entrypoint.php')),'Retire provisional adapter');
assert.ok(files.includes('mailing/subscripcio.php'),'Reviewed newsletter confirmation must be explicitly declared');
assert.ok(m.webRuntimeFiles.includes('scripts/prune-newsletter-confirmations.php'),
  'Private CLI capability retention maintenance must be explicitly declared');
assert.equal(classify('scripts/prune-newsletter-confirmations.php').target,
  'app/scripts/prune-newsletter-confirmations.php');
assert.equal(classify('mailing/admin.php').target,null,'Never promote the original mailing directory as a wildcard');
assert.ok(!files.some(file=>file.startsWith('mailing/')&&file!=='mailing/subscripcio.php'),
  'Only the reviewed confirmation entrypoint may be public under mailing/');
console.log(JSON.stringify({ok:true,scope:'CANONICAL_WEB_PHYSICAL_LAYOUT',logicalSources:files.length,
  publicPhp,privatePhp,vendor,assets,deploymentAuthorized:false}));
