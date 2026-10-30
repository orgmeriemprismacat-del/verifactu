'use strict';
/**
 * Verify the WEB half of the existing canonical WEB/PAY builder output.
 *   node web/tools/verify-web-dev-public-staging.cjs <output-directory>
 * Read-only, fail-closed: no FTP, no DB, no flags/cutover.
 */
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const {classify}=require('./audit-public-private-layout.cjs');
const manifest=JSON.parse(fs.readFileSync(
    path.join(root,'sif/config/pay-domain-deployment.json'),'utf8'));
const sourcePaths=[...manifest.webFiles,...manifest.webRuntimeFiles];
const excluded=new Set([
  'inc/PayPackReturnContext.php',
  'inc/PayPackStatusClient.php',
  'ajax/consultar_estat_pagament_pack.php',
  'js1619773569/pay-pack-return.js',
  'respostaPagamentPack.php',
  'inc/PayGroupReturnContext.php',
  'inc/PayGroupStatusClient.php',
  'ajax/consultar_estat_pagament_grup.php',
  'js1619773569/pay-group-return.js',
  // Existing canonical PAY session/intent boundaries must never leak to WEB.
  'CourseCheckoutToken.php',
  'CourseCheckoutPostGuard.php',
  'SifRedsysCourseIntentClient.php',
  'inc/JasomNovicePaymentGate.php'
]);
function sha(bytes){return crypto.createHash('sha256').update(bytes).digest('hex');}
function readSafe(base, rel){
  if(!rel || rel.includes('..') || path.isAbsolute(rel) || rel.includes('\\'))
    throw new Error('Unsafe stage path');
  const full=path.join(base,rel);
  const st=fs.lstatSync(full);
  if(!st.isFile()||st.isSymbolicLink()||
      !fs.realpathSync(full).startsWith(fs.realpathSync(base)+path.sep))
    throw new Error('Unsafe non-regular stage member: '+rel);
  return fs.readFileSync(full);
}
function verify(output){
  const dest=path.resolve(output);
  const release=JSON.parse(readSafe(dest,'manifest.json').toString('utf8'));
  if(release.environment!=='development'||release.readyToActivate!==false||
      release.webPublicLayoutSelected!==true||
      release.webDocumentRoot!=='web-dev/htdocs/public' ||
      release.webLayoutHostingVerified!==false ||
      release.sourceWorkingTreeModified!==false)
    throw new Error('Not a clean, inactive, public-WEB staging build');
  const copied=release.files;
  if(!Array.isArray(copied))throw new Error('Missing release file ledger');
  const prefix='web-dev/htdocs/';
  const webEntries=copied.filter(x=>x.destination.startsWith(prefix));
  const expected=new Map();
  function expect(source,target){
    const destPath=prefix+target;
    if(expected.has(destPath))throw new Error('Target collision: '+target);
    expected.set(destPath,{source:'web/'+source,compiledRelative:null});
  }
  expect('public/.htaccess','public/.htaccess');
  expect('app/WebPublicBootstrap.php','app/WebPublicBootstrap.php');
  for(const file of sourcePaths){
    if(file==='.htaccess'||excluded.has(file))continue;
    const d=classify(file);
    if(d.target===null||d.kind==='UNCLASSIFIED'||d.kind==='REPOSITORY_ONLY')
      throw new Error('Unapproved classification: '+file);
    if(d.kind==='PUBLIC_HTTP_REVIEW'){
      expect(file,'app/'+file);
      expect(file,'public/'+file);
      expected.get(prefix+'public/'+file).compiledRelative=file;
    }else expect(file,d.target);
  }
  if(webEntries.length!==expected.size)
    throw new Error('WEB stage file count differs from reviewed manifest');
  const got=new Set();
  for(const record of webEntries){
    if(typeof record.source!=='string'||typeof record.destination!=='string'||
        !/^[a-f0-9]{64}$/.test(record.sha256))
      throw new Error('Malformed WEB source/dest/hash');
    const wanted=expected.get(record.destination);
    if(!wanted || wanted.source!==record.source)
      throw new Error('Unexpected WEB stage file or source: '+record.destination);
    if(got.has(record.destination))throw new Error('Duplicate WEB stage file');
    got.add(record.destination);
    const saved=readSafe(dest,record.destination);
    const gitSource=readSafe(root,record.source);
    if(sha(saved)!==record.sha256)
      throw new Error('WEB stage SHA mismatch: '+record.destination);
    if(wanted.compiledRelative!==null){
      const compiled=spawnSync(process.env.PHP_BINARY||'php',
        [path.join(root,'web/tools/compile-web-public-entry.php'),wanted.compiledRelative],
        {input:gitSource,encoding:null,windowsHide:true,
          timeout:30000,maxBuffer:6*1024*1024});
      if(compiled.error || compiled.status!==0 ||
         !Buffer.isBuffer(compiled.stdout) ||
         sha(compiled.stdout)!==record.sha256)
        throw new Error('WEB compiled PHP source mismatch: '+record.destination);
    }else if(sha(gitSource)!==record.sha256){
      throw new Error('WEB source/stage SHA mismatch: '+record.destination);
    }
    const rel=record.destination.slice(prefix.length);
    if(rel.startsWith('public/')&&rel.endsWith('.php') &&
        wanted.compiledRelative===null)
      throw new Error('WEB private PHP source leaked to public: '+rel);
  }
  for(const file of expected.keys()){
    if(!got.has(file))throw new Error('Missing WEB stage file: '+file);
  }
  for(const f of ['public/index.php','public/ajax/enviarInscripcio.php',
      'app/index.php','app/inc/PrismaPayUrls.php','app/ajax/enviarInscripcio.php',
      'vendor/phpmailer/src/PHPMailer.php',
      'vendor/dompdf/autoload.inc.php','vendor/dompdf/vendor/autoload.php',
      'app/WebPublicBootstrap.php']){
    if(!got.has(prefix+f))throw new Error('Critical WEB file missing: '+f);
  }
  if(got.has(prefix+'public/_web-entrypoint.php')||
     got.has(prefix+'public/regal/dompdf/autoload.inc.php')||
     got.has(prefix+'.htaccess')||
     got.has(prefix+'public/vendor/phpmailer/src/PHPMailer.php'))
    throw new Error('Legacy private path leaked into WEB public');
  // The signed PAY release is not changed by this verifier; it checks only
  // exact WEB destinations to avoid weakening canonical PAY safety gates.
  return {ok:true,scope:'WEB_DEV_PUBLIC_PRIVATE_CODE_ONLY',
      webFiles:got.size,publicEntrypoints:[...got].filter(x=>
          x.startsWith(prefix+'public/')&&x.endsWith('.php')).length,
      webDocumentRoot:'htdocs/public',deploymentAuthorized:false};
}
if(require.main===module){
  if(process.argv.length!==3){
    console.error('Usage: node web/tools/verify-web-dev-public-staging.cjs <output-directory>');
    process.exit(2);
  }
  try{console.log(JSON.stringify(verify(process.argv[2]),null,2));}
  catch(error){console.error(error.message);process.exit(1);}
}
module.exports={verify};
