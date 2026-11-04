'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const web = path.resolve(__dirname, '..');
const source = (p) => fs.readFileSync(path.join(web, p), 'utf8');

const form = source('app/InscripcioCurs.php');
const js = source('public/js1619773569/mostrarInscripcions.min.js');
const route = source('public/ajax/requestSensitiveDiscountPendingEnrollment.php');
const writer = source('app/inc/UC020bPendingEnrollmentWriter.php');
const stage = source('app/inc/UC020bWebStageClient.php');
const manifest = JSON.parse(fs.readFileSync(path.join(web, '../sif/config/pay-domain-deployment.json'), 'utf8'));
const stagePolicy = fs.readFileSync(path.join(web, '../sif/config/uc020b-stage.php'), 'utf8');

assert.match(form, /data-uc020b-pending='1'/);
assert.match(form, /WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED/);
assert.match(form, /Encara no es poden enviar documents/);
assert.match(form, /data-uc020b-evidence-upload='1'/);
assert.match(form, /WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED/);
assert.match(js, /function uc020bEnrollmentIsPending\(\)/);
assert.match(js, /!uc020bEnrollmentIsPending\(\)/);
assert.match(js, /if \(uc020bEnrollmentIsPending\(\)\) \{/);
assert.match(route, /'evidenceStored'=>false/);
assert.match(route, /'reviewCaseCreated'=>false/);
assert.match(js, /pendingResponse\.evidenceStored === false/);
assert.match(js, /pendingResponse\.reviewCaseCreated === false/);
assert.match(js, /document acreditatiu encara no s\\'ha enviat ni desat/);
assert.match(js, /Document rebut per revisar/);
assert.match(js, /await uc020bUploader\(/);
assert.match(js, /\$\('#modalSuccessBody'\)\.text\(/);
assert.ok(js.indexOf("pendingResponse.evidenceStored === false") < js.indexOf('await uc116Uploader('),
    'A provisional receipt must not trigger the UC116 ordinary upload');
assert.match(writer, /UC020bPendingCatalogPolicy::fromEnvironment\(\)/);
assert.match(stage, /private const WEB_STAGE_ACTOR='web-uc020b'/);
assert.match(stage, /private const WEB_STAGE_ROLE='WEB_PENDING_OPERATOR'/);
assert.doesNotMatch(stage, /getenv\('WEB_UC020B_SIF_STAGE_ACTOR'\)/);
assert.doesNotMatch(stage, /getenv\('WEB_UC020B_SIF_STAGE_ROLES'\)/);
assert.match(stage, /getenv\('SIF_INTERNAL_API_SECRET'\)/);
assert.ok(manifest.webRuntimeFiles.includes('inc/UC020bPendingCatalogPolicy.php'),
    'the new WEB dependency must be included in the PAY runtime bundle');
assert.match(stagePolicy, /\$typeProducts=!is_string\(\$productsRaw\)/,
    'SIF product catalogue must be optional, but its roles remain explicit');
assert.match(route, /'paymentEnabled'=>false,'placeReserved'=>false,'sifCaseCreated'=>false/);
assert.match(route, /WEB_UC020B_SIF_STAGE_DEV_ENABLED/);
assert.match(js, /await uc116Uploader\(/, 'normal UC116 upload must remain present');
console.log('UC020b provisional receipt/custody boundary: 28 PASS (static contracts, no HTTP)');
