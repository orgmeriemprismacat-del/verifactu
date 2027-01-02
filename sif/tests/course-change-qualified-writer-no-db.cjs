'use strict';
// Static checks of the UC071 deployment contract; never opens a DB or issues grants.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const src=read('sif/config/TransitionalDedicatedWebWriter.php');
for(const p of ['web/app/inc/TransitionalDedicatedWebWriter.php','sif/private/checkout-release/inc/TransitionalDedicatedWebWriter.php']) assert.equal(read(p),src,p);
const manifest=JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const digest=crypto.createHash('sha256').update(src).digest('hex');
assert.ok(JSON.stringify(manifest).includes(digest));
const grants=read('sif/database/permissions/transitional-dedicated-web-writers.sql.example');
// INTRA reuses its qualified existing WEB and notice owners; its exact SQL
// scope is covered by intranet/tests/course-change-reuse-web-scope.cjs.
const intra=read('intranet/app/TransitionalDedicatedWebWriter.php');
assert.ok(intra.includes('IntranetCourseChangeWebScope::'));
assert.equal(intra.split("'COURSE_CHANGE_SIF'=>[")[1].split('\n')[0],src.split("'COURSE_CHANGE_SIF'=>[")[1].split('\n')[0]);
for(const profile of ['COURSE_CHANGE_INTRA','COURSE_CHANGE_SIF']){
 const definition=src.split("'"+profile+"'=>[")[1].split('\n')[0];
 assert.ok(definition);
 const permissionMap={};
 for(const match of definition.matchAll(/'([a-z0-9_]+)'=>\[((?:'(?:INSERT|UPDATE)'=>\[[^\]]+\],?)+)\]/g)){
  for(const verb of match[2].matchAll(/'(INSERT|UPDATE)'=>\[([^\]]+)\]/g)){
   permissionMap[match[1]+':'+verb[1]]=[...verb[2].matchAll(/'([^']+)'/g)].map(m=>m[1]).sort();
  }
 }
 const sqlMap={};
 const relevant=grants.split('\n').filter(l=>l.includes('<DEV_'+profile+'>'));
 assert.ok(relevant.every(l=>l.startsWith('-- GRANT ')));
 assert.equal(relevant.filter(l=>l.includes('GRANT SELECT')).length,2);
 assert.ok(relevant.some(l=>l.includes('GRANT SELECT ON `intra_dev`.`intra_course_change_notice_2007`')));
 assert.ok(!relevant.some(l=>l.includes('`web_dev`.`intra_course_change_notice_2007`')));
 for(const line of relevant){
  const m=line.match(/GRANT (INSERT|UPDATE) \((.*)\) ON `(?:web_dev|intra_dev)`\.\x60([^\x60]+)\x60/);
  if(m) sqlMap[m[3]+':'+m[1]]=[...m[2].matchAll(/\x60([^\x60]+)\x60/g)].map(x=>x[1]).sort();
 }
 assert.ok(Object.keys(permissionMap).length>=5);
 assert.deepEqual(sqlMap,permissionMap);
 for(const forbidden of ['pagament','a_pagar','factura','factura_relacionada','idpag','data pag','fraccio'])
  assert.ok(!permissionMap['inscripcions:UPDATE'].includes(forbidden),profile+':'+forbidden);
}
assert.match(src,/\$schema!=='web_dev'/);
assert.match(src,/self::courseChange\(\$profile\)&&\$suffix!=='DEV'/);
assert.match(src,/if\(!self::requested\(\)\)\{if\(self::courseChange\(\$profile\)\)self::deny\(\)/);
const writer=read('sif/src/Service/TransitionalCourseChangeWebWriter.php');
for(const s of ['assertDedicatedWebWriter','assertIndependent','assertPdo','COURSE_CHANGE_SIF','SIF_UC071_WEB_WRITE_DSN','SIF_UC071_WEB_WRITE_USER','SIF_UC071_WEB_WRITE_PASSWORD']) assert.ok(writer.includes(s),s);
for(const file of ['transitional-advance.php','transitional-unpaid-invitation.php']) assert.ok(read('sif/public/api/course-changes/'+file).includes('TransitionalCourseChangeWebWriter::open($config)'));
for(const file of ['IntranetCourseChangeCommand','IntranetPaidCourseChangePreparation','IntranetEqualPriceCourseChange']) assert.ok(read('intranet/app/'+file+'.php').includes("new LegacyConnexioWeb('COURSE_CHANGE_INTRA')"));
assert.ok(read('intranet/app/IntranetCourseChangeUnpaidNoticeRuntime.php').includes("assertPdo($db,'COURSE_CHANGE_INTRA')"));
const funds=read('sif/src/Service/TransitionalCourseChangeFunds.php');
for(const s of ['invoice_scope_proposal','invoice_scope','TransitionalCourseChangeScopedTransfer::execute','TransitionalCourseChangeScopedTransfer::replay']) assert.ok(funds.includes(s));
const binding=read('sif/src/Service/TransitionalCourseChangeEventBinding.php');
for(const s of ['TransitionalCourseChangeFiscalHandoff::facts','TransitionalCourseChangeFiscalHandoff::record','TransitionalCourseChangeFiscalHandoff::verify','TransitionalCourseChangeFiscalResolution::envelope','manual_fiscal_resolution','management_fee_breakdown','native handoff requires canonical invoice scope']) assert.ok(binding.includes(s),s);
// Main's custody history must retain its seventh positional argument.
const collection=read('sif/src/Service/CourseBeforePaymentCollectionGuard.php');
assert.match(collection,/\?RedsysCustodyReturnedPriorGraph \$custodyHistory = null,\s*\?int \$idpag = null/);
assert.ok(collection.includes('array_diff_key($verifiedCustodyReturns,$seenReturns)!==[]'));
assert.ok(collection.includes('Mixed UC071 and custody return coverage requires review.'));
for(const name of ['RedsysCoursePaymentIntentService','RedsysCourseSettlementHandler'])
 assert.ok(read('sif/src/Service/'+name+'.php').includes('idpag: $idpag'));
const owner=read('sif/src/Service/TransitionalCourseChangeOwner.php');
assert.ok(owner.includes("$new&&array_key_exists('fiscal_issue_plan',$newApproval)"));
assert.ok(owner.includes('$producer=($new&&!$native)?null:'));
assert.ok(owner.indexOf('$producer=($new&&!$native)?null:')<owner.indexOf('$markAttempt()'));
assert.ok(binding.includes('TransitionalCourseChangeMultiFiscalHandoff::assertEnvelope'));
const gateway=read('intranet/app/ajax/alumnes/consulta.php');
assert.ok(gateway.includes("$postActions[]='course_change_command'"));
assert.ok(gateway.includes("if ($action==='course_change_command')"));
// The new native V2 preparation must remain distinct from the manual/unpaid V1 plans.
const prep=read('intranet/app/IntranetPaidCourseChangePreparation.php');
const closure=read('sif/src/Service/TransitionalCourseChangeAcademicClosure.php');
assert.ok(prep.includes('$fiscalIntent=!$manual&&!$unpaid'));
assert.ok(prep.includes('PAID_COURSE_CHANGE_PREPARATION_V2'));
assert.ok(prep.includes('UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'));
assert.ok(closure.includes('mixed native and manual fiscal preparation'));
assert.ok(closure.includes('PAID_COURSE_CHANGE_PREPARATION_V2'));
assert.ok(owner.includes('$payConfig,$channelProof,$evidenceProviders)'));
console.log('PASS qualified DEV UC071 writer mirrors, exact grants, dedicated routes and distinct fiscal scopes (static, no DB)');
