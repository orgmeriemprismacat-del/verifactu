'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const client=fs.readFileSync(sourcePath(path.join(root,'web/inc/UC020bWebStageClient.php')),'utf8');
const stager=fs.readFileSync(sourcePath(path.join(root,'sif/src/Service/SensitiveDiscountPendingCommercialStager.php')),'utf8');
const webTest=fs.readFileSync(sourcePath(path.join(root,'web/tests/uc020b_web_stage_hmac_pure.php')),'utf8');
const sifTest=fs.readFileSync(sourcePath(path.join(root,'sif/tests/run-uc020b-web-commercial-stager-fakepdo.php')),'utf8');
const api=fs.readFileSync(sourcePath(path.join(root,'sif/public/api/discount-sensitive/stage-pending.php')),'utf8');
const sifConfig=fs.readFileSync(sourcePath(path.join(root,'sif/config/sif.php')),'utf8');
const bootstrap=api.indexOf("$config=require dirname(__DIR__,3).'/config/sif.php';");
const devGate=api.indexOf("if(getenv('SIF_ENV')");
const checks=[
 ['private PAY runtime is loaded before stage gates',bootstrap>=0 && devGate>bootstrap
  && sifConfig.includes("require_once __DIR__ . '/load-runtime-secrets.php';")],
 ['SIF stage reads request body exactly once',(api.match(/file_get_contents\('php:\/\/input'/g)||[]).length===1],
 ['SIF stage does not duplicate DEV enable guard',(api.match(/getenv\('SIF_UC020B_WEB_STAGE_DEV_ENABLED'\)/g)||[]).length===1],
 ['WEB response accepts canonical status only',client.includes("($op['status']??null)!=='PENDING_VALIDATION'")],
 ['WEB rejects malformed or missing op',client.includes("!is_array($op)")],
 ['WEB binds source ID and party',client.includes("($op['subject_party_key']??null)!=='INSCRIPCIO:'.$idInsc")],
 ['WEB requires non-payable/non-fiscal state',client.includes("($op['fiscal_authorized']??null)!==false")&&client.includes("($op['payment_enabled']??null)!==false")],
 ['SIF stage enforces same canonical status',stager.includes("if($key==='pending_status' && $label!=='PENDING_VALIDATION')")],
 ['SIF status checked before operation starts',stager.indexOf('UC020b pending operation status not approved.')<stager.indexOf('public function stage(')],
 ['WEB test covers terminal and unsupported state',webTest.includes("['REJECTED','CANCELLED','FAILED','PENDING_PAYMENT','PENDING_REVIEW']")],
 ['SIF test covers terminal and unsupported policy',sifTest.includes("['REJECTED','CANCELLED','FAILED','PENDING_PAYMENT','PENDING_REVIEW']")],
 ['positive pending status still supported',webTest.includes("'status'=>'PENDING_VALIDATION'") && sifTest.includes("'pending_status'=>'PENDING_VALIDATION'")],
 ['signed stage requires all curl settings',client.includes("if (curl_setopt_array($curl,[")&&client.includes("]) !== true) {")],
 ['signed stage pins TLS and rejects redirects',client.includes("CURLOPT_SSL_VERIFYPEER=>true")&&client.includes("CURLOPT_SSL_VERIFYHOST=>2")&&client.includes("CURLOPT_FOLLOWLOCATION=>false")],
 ['curl option failure stops request',client.indexOf("UC020b signed transport configuration unavailable.")<client.indexOf("if(curl_exec($curl)===false)")],
  ['no stage grants payment in response',client.includes("'payment_enabled'=>false")&&stager.includes("'payment_enabled'=>false")],
 ['SIF API only confirms PENDING_VALIDATION',api.includes("($result['status']??null)!=='PENDING_VALIDATION'")],
 ['SIF API binds exact enrollment and beneficiary',api.includes("($result['id_insc']??null)!==$request['id_insc']")&&api.includes("($result['subject_party_key']??null)!=='INSCRIPCIO:'.$request['id_insc']")],
 ['SIF API requires boolean replay',api.includes("!is_bool($result['idempotency_reused']??null)")],
 ['SIF API payment and fiscal flags remain false',api.includes("($result['payment_enabled']??null)!==false")&&api.includes("($result['fiscal_authorized']??null)!==false")],

];
for(const [name,ok] of checks)assert.ok(ok,name);
console.log('UC020b WEB/SIF stage status parity: '+checks.length+' PASS (static, no PHP/DB)');
