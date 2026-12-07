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
const {classify,sourcePath}=require('./audit-public-private-layout.cjs');
const {inspect:inspectPublicAssets}=require('./inspect-public-assets.cjs');
const {inspect:inspectRuntimeIntegrations}=require('./inspect-web-runtime-integrations.cjs');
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
  // UC-088 return/status consumers require a PAY host-bound receipt capability.
  'ajax/consultar_estat_pagament_receptor.php',
  'respostaPagamentReceptor.php',
  'js1619773569/pay-recipient-return.js',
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
      release.webPublicEntrypointAdapterStaged!==false||
      release.webPublicImplementationsStaged!==true||
      release.webDocumentRoot!=='web-dev/htdocs/public' ||
      release.webLayoutHostingVerified!==false ||
      release.sourceWorkingTreeModified!==false||
      release.codeDependenciesComplete!==true||
      !Array.isArray(release.missingRuntimeDependencies)||
      release.missingRuntimeDependencies.length!==0)
    throw new Error('Not a clean, inactive, public-WEB staging build');
  const revision=spawnSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8',windowsHide:true});
  const status=spawnSync('git',['status','--porcelain'],{cwd:root,encoding:'utf8',windowsHide:true});
  if(revision.status!==0||status.status!==0||status.stdout.trim()!==''||
      !/^[a-f0-9]{40}$/.test(release.sourceCommit)||
      revision.stdout.trim()!==release.sourceCommit)
    throw new Error('WEB stage does not match the current clean source commit');
  const resourceBytes=readSafe(dest,'web-public-assets-report.json');
  const resources=JSON.parse(resourceBytes.toString('utf8'));
  const actualResources=inspectPublicAssets(path.join(root,'web'));
  if(resources.ok!==true || sha(resourceBytes)!==release.webPublicAssetsReportSha256 ||
      JSON.stringify(resources)!==JSON.stringify(actualResources) ||
      release.webPublicAssetsComplete!==resources.complete ||
      JSON.stringify(release.webMissingPublicAssetPaths)!==JSON.stringify(resources.missingPaths) ||
      release.webPublicAssetScope!=='STATIC_PUBLIC_LITERAL_ASSETS_ONLY' ||
      release.webDynamicAssetsVerified!==false || resources.dynamicAssetsVerified!==false)
    throw new Error('Untrusted WEB public resource report');
  const integrationBytes=readSafe(dest,'web-runtime-integrations-report.json');
  const integrations=JSON.parse(integrationBytes.toString('utf8'));
  const actualIntegrations=inspectRuntimeIntegrations(path.join(root,'web'));
  if(integrations.ok!==true || sha(integrationBytes)!==release.webIntegrationSourcesReportSha256 ||
      JSON.stringify(integrations)!==JSON.stringify(actualIntegrations) ||
      release.webIntegrationSourcesComplete!==integrations.complete ||
      JSON.stringify(release.webMissingIntegrationSources)!==JSON.stringify(integrations.missingSources) ||
      release.webIntegrationSourceScope!=='LOCAL_INTEGRATION_SOURCE_PRESENCE_ONLY' ||
      release.webNewsletterConfirmationSemanticsVerified!==false ||
      integrations.newsletterConfirmation?.handlerSemanticsVerified!==false ||
      integrations.newsletterConfirmation?.subscriptionConfirmed!==false)
    throw new Error('Untrusted WEB runtime integration source report');
  const copied=release.files;
  if(!Array.isArray(copied))throw new Error('Missing release file ledger');
  const prefix='web-dev/htdocs/';
  const webEntries=copied.filter(x=>x.destination.startsWith(prefix));
  const expected=new Map();
  function expect(source,target){
    const destPath=prefix+target;
    if(expected.has(destPath))throw new Error('Target collision: '+target);
    expected.set(destPath,'web/'+sourcePath(source));
  }
  expect('public/.htaccess','public/.htaccess');
  for(const file of sourcePaths){
    if(file==='.htaccess'||excluded.has(file))continue;
    const d=classify(file);
    if(d.target===null||d.kind==='UNCLASSIFIED'||d.kind==='REPOSITORY_ONLY')
      throw new Error('Unapproved classification: '+file);
    expect(file,d.target);
  }
  if(webEntries.length!==expected.size)
    throw new Error('WEB stage file count differs from reviewed manifest');
  const got=new Set();
  for(const record of webEntries){
    if(typeof record.source!=='string'||typeof record.destination!=='string'||
        !/^[a-f0-9]{64}$/.test(record.sha256))
      throw new Error('Malformed WEB source/dest/hash');
    const wanted=expected.get(record.destination);
    if(wanted!==record.source)
      throw new Error('Unexpected WEB stage file or source: '+record.destination);
    if(got.has(record.destination))throw new Error('Duplicate WEB stage file');
    got.add(record.destination);
    const saved=readSafe(dest,record.destination);
    const gitSource=readSafe(root,record.source);
    if(sha(saved)!==record.sha256||sha(gitSource)!==record.sha256)
      throw new Error('Source/stage SHA mismatch: '+record.destination);
    const rel=record.destination.slice(prefix.length);
    if(rel.startsWith('public/')&&rel.endsWith('.php') &&
        (!record.source.startsWith('web/public/') ||
         classify(record.source.slice(4)).kind!=='PUBLIC_HTTP_REVIEW'))
      throw new Error('WEB private PHP source leaked to public: '+rel);
  }
  for(const file of expected.keys()){
    if(!got.has(file))throw new Error('Missing WEB stage file: '+file);
  }
  for(const f of ['public/index.php','public/ajax/enviarInscripcio.php',
      'app/PrismaWebLayout.php','app/inc/PrismaPayUrls.php',
      // Course pages must not ship without the private helpers used by
      // the shared error handler, related packs and edition limit parser.
      'app/inc/LegacyWebErrorLogger.php',
      'app/inc/PublicCourseRelatedPack.php',
      'app/inc/PublicCourseEditionLimit.php',
      'vendor/phpmailer/src/PHPMailer.php',
      'vendor/dompdf/autoload.inc.php','vendor/dompdf/vendor/autoload.php']){
    if(!got.has(prefix+f))throw new Error('Critical WEB file missing: '+f);
  }
  if(got.has(prefix+'public/regal/dompdf/autoload.inc.php')||
     got.has(prefix+'.htaccess')||
     got.has(prefix+'app/index.php')||
     got.has(prefix+'public/_web-entrypoint.php')||
     got.has(prefix+'public/vendor/phpmailer/src/PHPMailer.php'))
    throw new Error('Legacy private path leaked into WEB public');
  // Do not trust the release ledger alone. Reject even an unlisted PHP/JSON/
  // SQL member added to the physical WEB tree after the builder finished.
  function scan(directory, relative=''){
    for(const entry of fs.readdirSync(directory,{withFileTypes:true})){
      const rel=relative ? relative+'/'+entry.name : entry.name;
      const full=path.join(directory,entry.name);
      if(entry.isSymbolicLink())throw new Error('WEB stage symlink: '+rel);
      if(entry.isDirectory())scan(full,rel);
      else if(!entry.isFile()||!got.has(prefix+rel))
        throw new Error('Unlisted physical WEB stage member: '+rel);
    }
  }
  scan(path.join(dest,prefix));
  // The signed PAY release is not changed by this verifier; it checks only
  // exact WEB destinations to avoid weakening canonical PAY safety gates.
  return {ok:true,scope:'WEB_DEV_PUBLIC_PRIVATE_CODE_ONLY',
      webFiles:got.size,publicEntrypoints:[...got].filter(x=>
          x.startsWith(prefix+'public/')&&x.endsWith('.php')).length,
      webPublicAssetsComplete:resources.complete,
      webMissingPublicAssetPaths:resources.missingPaths,
      webPublicAssetScope:resources.scope,webDynamicAssetsVerified:false,
      webIntegrationSourcesComplete:integrations.complete,
      webMissingIntegrationSources:integrations.missingSources,
      webIntegrationSourceScope:integrations.scope,
      webNewsletterConfirmationSemanticsVerified:false,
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
