'use strict';

// Static non-DB guard: WEB/PAY diagnostics must be read-only and must not leak
// request tokens, personal information, raw transport exceptions or secrets.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const source = p => fs.readFileSync(path.join(root, p), 'utf8');

const web = source('web/public/ajax/requestSensitiveDiscountPendingEnrollment.php');
const webPreflight = source('web/app/scripts/preflight-course-dev.php');
const payPreflight = source('sif/scripts/preflight-uc014-dev.php');
const pay = source('sif/public/api/discount-sensitive/stage-pending.php');

assert.ok(web.includes('UC020B_STAGE_FAILURE ref='));
assert.ok(web.includes("'stageReference'=>$stageReference"));
assert.ok(web.includes("reason=STAGE_DISABLED"));
assert.ok(web.includes("'SIF_HTTP_REJECTED'"));
assert.ok(web.includes("'paymentEnabled'=>false,'placeReserved'=>false"));
assert.ok(!web.includes("error_log($stageError->getMessage())"));
assert.ok(!web.includes("error_log($stageError)"));
assert.ok(!web.includes("echo $stageError"));

for (const id of [
  'uc020b_pending_enrollment_enabled',
  'uc020b_web_stage_enabled',
  'uc020b_web_stage_url_exact',
  'uc020b_web_stage_hmac_key_id_format',
  'uc020b_web_stage_hmac_secret_length',
  'uc020b_web_stage_curl_available',
  'uc020b_web_stage_local_config_ready_not_http_tested',
]) assert.ok(webPreflight.includes(id), id);

for (const id of [
  'uc020b_sif_stage_enabled',
  'uc020b_sif_stage_endpoint_present',
  'uc020b_sif_stage_role_allowed',
  'uc020b_sif_stage_pending_status_canonical',
  'uc020b_sif_stage_hmac_secret_length',
  'uc020b_sif_stage_local_config_ready_not_authenticated',
]) assert.ok(payPreflight.includes(id), id);

assert.ok(pay.includes('UC020B_SIF_STAGE_FAILURE phase='));
assert.ok(pay.includes("'HMAC_AUTH'"));
assert.ok(pay.includes("'WEB_READER'"));
assert.ok(pay.includes("'COMMERCIAL_STAGE'"));
assert.ok(pay.includes("JsonResponse::send(['ok'=>false,'error'=>'UC020B_STAGE_REJECTED']"));
assert.ok(!pay.includes("error_log($e->getMessage())"));
assert.ok(!pay.includes("error_log($body)"));

console.log('UC020b stage diagnostics: static no-DB contract PASS');
