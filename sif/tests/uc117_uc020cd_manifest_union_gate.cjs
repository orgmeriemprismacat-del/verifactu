'use strict';

/**
 * UC-117 + UC-020c/d additive PAY manifest gate. No HTTP, SQL or writes to
 * the checkout. Synthetic fixtures write only to an isolated OS temp folder.
 * --baseline=<path> also checks that every canonical main entry survives.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const GROUPS = Object.freeze({sifFiles: 'sif', webFiles: 'web', webRuntimeFiles: 'web'});
const STACKED_SIF = Object.freeze([
  'src/Repository/TemporalCourseSnapshotPolicy.php',
  'src/Repository/TemporalCourseSnapshotReader.php',
  'src/Repository/TemporalCourseStackedSnapshotPolicy.php',
  'src/Repository/TemporalCourseStackedSnapshotReader.php',
  'src/Service/TemporalCourseDiscountOverrideGuard.php',
  'src/Service/TemporalCourseInvoiceSnapshotGuard.php',
  'src/Service/TemporalCourseManualAmountGuard.php',
]);
const STACKED_WEB = Object.freeze([
  'inc/CoursePromotionClaimFingerprint.php',
  'inc/CoursePromotionMailDescription.php',
  'inc/CoursePromotionSequentialQuote.php',
  'inc/CourseTemporalPromotionAccumulationPolicy.php',
  'inc/CourseTemporalPromotionEnrollment.php',
  'inc/CourseTemporalPromotionProof.php',
  'inc/CourseTemporalStackedEvidence.php',
  'inc/CourseTemporalStackedSnapshotEnrollment.php',
  'inc/MeetingPromotionPreview.php',
]);
const MANIFEST = 'sif/config/pay-domain-deployment.json';
const OVERLAY = 'sif/config/uc117-pay-manifest-overlay.json';
const META = ['environment', 'kind', 'webScope'];

function isSafe(rel) {
  return typeof rel === 'string' && rel.length > 0 && !rel.startsWith('/')
    && !rel.includes('\\') && !rel.includes('//') && !rel.includes('\0')
    && !rel.split('/').some(bit => bit === '' || bit === '.' || bit === '..')
    && !/(^|\/)(?:original|codi-drive)(\/|$)/.test(rel);
}

function inspect(root, baseline = null) {
  const errors = [];
  let value;
  let overlay;
  try {
    value = JSON.parse(fs.readFileSync(path.join(root, MANIFEST), 'utf8'));
    overlay = JSON.parse(fs.readFileSync(path.join(root, OVERLAY), 'utf8'));
  } catch (error) {
    return {errors: ['MANIFEST_OR_OVERLAY_UNREADABLE'], counts: null};
  }
  const baselineObject = baseline || null;
  const gift = overlay && overlay.schema_version === 1 && Array.isArray(overlay.sifFiles)
    ? overlay.sifFiles : [];
  if (gift.length !== 4 || new Set(gift).size !== 4 || gift.some(x => !isSafe(x))) {
    errors.push('UC117_OVERLAY_INVALID');
  }
  const groups = {};
  for (const [key,dir] of Object.entries(GROUPS)) {
    const items = value && value[key];
    if (!Array.isArray(items)) {
      errors.push('INVALID_ARRAY_' + key);
      continue;
    }
    const seen = new Set();
    const base = path.resolve(root, dir);
    for (const rel of items) {
      if (!isSafe(rel)) { errors.push('INVALID_PATH_' + key); continue; }
      if (seen.has(rel)) errors.push('DUPLICATE_' + key + ':' + rel);
      seen.add(rel);
      const file = path.resolve(base, rel);
      try {
        if (!file.startsWith(base + path.sep) || !fs.statSync(file).isFile()
          || !fs.realpathSync(file).startsWith(fs.realpathSync(base) + path.sep)) {
          errors.push('SOURCE_NOT_REGULAR_' + dir + '/' + rel);
        }
      } catch (error) { errors.push('SOURCE_MISSING_' + dir + '/' + rel); }
    }
    groups[key] = seen;
    if (baselineObject) {
      if (!Array.isArray(baselineObject[key])) errors.push('INVALID_BASELINE_' + key);
      else for (const rel of baselineObject[key]) {
        if (!seen.has(rel)) errors.push('DROPPED_MAIN_' + key + ':' + rel);
      }
    }
  }
  for (const file of gift) if (!groups.sifFiles?.has(file)) errors.push('MISSING_UC117_' + file);
  for (const file of STACKED_SIF) if (!groups.sifFiles?.has(file)) errors.push('MISSING_UC020CD_SIF_' + file);
  for (const file of STACKED_WEB) if (!groups.webRuntimeFiles?.has(file)) errors.push('MISSING_UC020CD_WEB_' + file);
  if (baselineObject) for (const key of META) {
    if (JSON.stringify(value[key]) !== JSON.stringify(baselineObject[key])) {
      errors.push('MAIN_METADATA_CHANGED_' + key);
    }
  }
  return {errors, counts: Object.fromEntries(Object.entries(GROUPS).map(([k])=>[k, groups[k]?.size ?? 0]))};
}

function selfTest() {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc117-uc020cd-'));
  const baseline = {
    environment:'development', kind:'complete_dev_code_release_requires_server_configuration',
    webScope:'course_catalog_enrollment_and_existing_pay_routes',
    sifFiles:['config/pay-domain-deployment.json'], webFiles:['ajax/obtenirDadesPromo.php'],
    webRuntimeFiles:['inc/PersonalPromotionPreview.php'],
  };
  const overlay={schema_version:1,sifFiles:[
    'scripts/audit-uc117-entitlement-lifecycle.php',
    'src/Domain/CommercialEntitlementReplayEvidence.php',
    'src/Domain/GiftEntitlementTransitionGuard.php',
    'src/Service/CommercialEntitlementLifecycleAudit.php',
  ]};
  const combined={...baseline,sifFiles:[...baseline.sifFiles,...overlay.sifFiles,...STACKED_SIF],
    webRuntimeFiles:[...baseline.webRuntimeFiles,...STACKED_WEB]};
  function write(obj=combined, ov=overlay) {
    fs.mkdirSync(path.join(temp,'sif/config'),{recursive:true});
    fs.writeFileSync(path.join(temp,MANIFEST),JSON.stringify(obj));
    fs.writeFileSync(path.join(temp,OVERLAY),JSON.stringify(ov));
    for(const [key,dir] of Object.entries(GROUPS)) for(const rel of obj[key] || []) {
      if(!isSafe(rel))continue;
      const p=path.join(temp,dir,rel);
      fs.mkdirSync(path.dirname(p),{recursive:true});
      if(!fs.existsSync(p))fs.writeFileSync(p,'fixture');
    }
  }
  let passed=0;
  function test(condition,label){assert.ok(condition,label);passed++;}
  try {
    write();
    test(inspect(temp,baseline).errors.length===0,'complete union passes');
    write({...combined,sifFiles:combined.sifFiles.filter(p=>p!==overlay.sifFiles[0])});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('MISSING_UC117_')),'gift omitted blocked');
    write({...combined,sifFiles:combined.sifFiles.filter(p=>p!==STACKED_SIF[0])});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('MISSING_UC020CD_SIF_')),'SIF stacked omitted blocked');
    write({...combined,webRuntimeFiles:combined.webRuntimeFiles.filter(p=>p!==STACKED_WEB[0])});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('MISSING_UC020CD_WEB_')),'WEB stacked omitted blocked');
    write({...combined,sifFiles:[...combined.sifFiles,combined.sifFiles[1]]});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('DUPLICATE_')),'duplicate blocked');
    write({...combined,webFiles:[]});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('DROPPED_MAIN_')),'main loss blocked');
    write({...combined,webFiles:['../original/legacy.php']});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('INVALID_PATH_')),'path traversal blocked');
    write({...combined,kind:'old_or_unqualified_package'});
    test(inspect(temp,baseline).errors.some(e=>e.startsWith('MAIN_METADATA_CHANGED_')),'main metadata preserved');
    write(combined,{schema_version:1,sifFiles:overlay.sifFiles.slice(0,3)});
    test(inspect(temp,baseline).errors.some(e=>e==='UC117_OVERLAY_INVALID'),'incomplete gift overlay blocked');
    write();
    fs.rmSync(path.join(temp,'web/inc/MeetingPromotionPreview.php'));
    test(inspect(temp,baseline).errors.some(e=>e==='SOURCE_MISSING_web/inc/MeetingPromotionPreview.php'),'missing runtime blocked');
  } finally {fs.rmSync(temp,{recursive:true,force:true});}
  console.log('UC117/UC020cd union manifest fixtures: '+passed+' PASS, offline');
}

if(require.main===module){
  if(process.argv.includes('--self-test')) selfTest();
  else {
    const root=path.resolve(__dirname,'../..');
    const flag=process.argv.find(x=>x.startsWith('--baseline='));
    const baseline=flag?JSON.parse(fs.readFileSync(flag.slice('--baseline='.length),'utf8')):null;
    const result=inspect(root,baseline);
    if(result.errors.length){for(const error of result.errors)console.error(error);process.exitCode=1;}
    else console.log('UC117/UC020cd union PAY manifest PASS '+JSON.stringify(result.counts)
      +(baseline?' (retains main)':' (baseline not supplied)'));
  }
}
module.exports={inspect,isSafe,STACKED_SIF,STACKED_WEB};
