'use strict';
// Check actual canonical builder bytes without executing application handlers.
// A dirty-stage pass is not an independent clean release certification.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const {inspect}=require('../tools/inspect-web-runtime-integrations.cjs');
if(process.argv.length!==3){console.error('Usage: node web/tests/legacy-web-flow-release-boundary-no-db.cjs <stage>');process.exit(2);}
const root=path.resolve(__dirname,'../..');
const stage=path.resolve(process.argv[2]);
const manifest=JSON.parse(fs.readFileSync(path.join(stage,'manifest.json'),'utf8'));
const sha=bytes=>crypto.createHash('sha256').update(bytes).digest('hex');
let checks=0;
function check(name, callback){callback();checks++;}
for(const file of ['inc/NewsletterSubmissionRequest.php','inc/NewsletterConfirmationCapability.php',
 'inc/NewsletterConfirmation.php','inc/Uc111EvidencePortalHandoff.php',
 'scripts/prune-newsletter-confirmations.php']){
 const source='web/app/'+file;
 const bytes=fs.readFileSync(path.join(root,source));
 for(const destination of ['web-dev/htdocs/app/'+file,
   'pay-dev/htdocs/private/checkout-release/'+file]){
  check('one private canonical helper in each channel '+destination,()=>{
   const record=manifest.files.find(x=>x.destination===destination);
   assert.equal(record?.source,source);
   assert.equal(record.sha256,sha(bytes));
   assert.ok(fs.readFileSync(path.join(stage,destination)).equals(bytes));
  });
 }
 check('helper is never HTTP-visible '+file,()=>assert.ok(!manifest.files.some(x=>
   x.destination.startsWith('web-dev/htdocs/public/')&&x.source===source)));
}
check('retired public upload remains the exact reviewed quarantine source',()=>{
 const file='web-dev/htdocs/public/ajax/enviarImatgeSocRecentTitulat.php';
 const bytes=fs.readFileSync(path.join(stage,file));
 const gitBlob=crypto.createHash('sha1').update(Buffer.concat([Buffer.from('blob '+bytes.length+'\0'),bytes])).digest('hex');
 assert.equal(gitBlob,'baf60d3c3fcad7acd56d04e8b60a8a0d0203668d');
 assert.doesNotMatch(bytes.toString('utf8'),/move_uploaded_file|connectarBD|new Mail|require_once|include\s/);
});
check('private campus source is never copied into a public WEB package',()=>{
 assert.ok(!manifest.files.some(x=>x.source.startsWith('intranet-alumne/')));
 assert.ok(!manifest.files.some(x=>x.destination.startsWith('web-dev/htdocs/public/')&&
   /(?:titulacio-docent-novell|enviarTitulacioNovell)/.test(x.destination)));
});
check('source availability matches the standalone inspector without inventing consent',()=>{
 const reportBytes=fs.readFileSync(path.join(stage,'web-runtime-integrations-report.json'));
 const report=JSON.parse(reportBytes.toString('utf8'));
 assert.deepEqual(report,inspect(path.join(root,'web')));
 assert.equal(sha(reportBytes),manifest.webIntegrationSourcesReportSha256);
 assert.equal(manifest.webIntegrationSourcesComplete,report.complete);
 assert.deepEqual(manifest.webMissingIntegrationSources,report.missingSources);
 assert.equal(manifest.webNewsletterConfirmationSemanticsVerified,false);
 assert.equal(report.newsletterConfirmation.subscriptionConfirmed,false);
});
check('reviewed confirmation handler is copied from its single canonical source',()=>{
 const source='web/public/mailing/subscripcio.php';
 const destination='web-dev/htdocs/public/mailing/subscripcio.php';
 const bytes=fs.readFileSync(path.join(root,source));
 const record=manifest.files.find(x=>x.destination===destination);
 assert.equal(record?.source,source);
 assert.equal(record.sha256,sha(bytes));
 assert.ok(fs.readFileSync(path.join(stage,destination)).equals(bytes));
 assert.deepEqual(manifest.files.filter(x=>x.destination.startsWith('web-dev/htdocs/public/mailing/'))
   .map(x=>x.destination),[destination]);
 assert.ok(!manifest.files.some(x=>x.source.startsWith('original/')));
});
check('mailing has no unreviewed release source or runtime subscriber data in either channel',()=>{
 for(const record of manifest.files){
  assert.ok(!record.source.startsWith('original/'));
  assert.ok(!record.source.startsWith('web/database/'));
  assert.doesNotMatch(record.source,/(?:^|\/)newsletter-confirmations(?:\/|$)/);
  assert.doesNotMatch(record.destination,/(?:^|\/)newsletter-confirmations(?:\/|$)/);
  if(record.source.startsWith('web/public/mailing/'))
   assert.equal(record.source,'web/public/mailing/subscripcio.php');
  if(record.destination.includes('/mailing/'))
   assert.ok(record.destination.endsWith('/mailing/subscripcio.php'));
 }
});
check('existing private campus component retains its declared eight-file PAY closure',()=>{
 const module=JSON.parse(fs.readFileSync(path.join(root,
  'intranet-alumne/config/uc106-channel-module.json'),'utf8'));
 const files=module.uc111_private_evidence_layout.private_shared_web_files;
 assert.equal(files.length,8);
 assert.ok(files.includes('PrismaWebLayout.php'));
 assert.ok(files.includes('CourseCheckoutToken.php'));
 for(const logical of files){
  const source='web/app/'+logical;
  const destination='pay-dev/htdocs/private/checkout-release/'+logical;
  const bytes=fs.readFileSync(path.join(root,source));
  const record=manifest.files.find(x=>x.destination===destination);
  assert.equal(record?.source,source);
  assert.equal(record.sha256,sha(bytes));
  assert.ok(fs.readFileSync(path.join(stage,destination)).equals(bytes));
 }
 assert.ok(!manifest.files.some(x=>x.destination===
  'web-dev/htdocs/app/CourseCheckoutToken.php'),
  'WEB release is intentionally not the complete private campus component');
});
console.log(JSON.stringify({ok:true,scope:'REAL_CANONICAL_LEGACY_FLOW_PACKAGE_BOUNDARY_NO_DB',checks,
 sourceWorkingTreeModified:manifest.sourceWorkingTreeModified,
 cleanReleaseCertified:false,confirmationSemanticsVerified:false}));
