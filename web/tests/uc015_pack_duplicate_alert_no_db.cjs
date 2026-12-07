'use strict';
// UC015 / UC107: a proven academic duplicate needs a specific, safe modal.
// Source + callback tests only: no HTTP, MySQL, SMTP, IDS or credentials.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {sourcePath} = require('./support/source-tree.cjs');

const js = fs.readFileSync(sourcePath(path.join(__dirname,
  '..', 'js1619773569', 'mostrarInscripcioPack.min.js')), 'utf8');
const php = fs.readFileSync(sourcePath(path.join(__dirname,
  '..', 'ajax', 'enviarInscripcioPack.php')), 'utf8');
const page = fs.readFileSync(sourcePath(path.join(__dirname,
  '..', 'pagina_inscripcio_pack.php')), 'utf8');
let checks = 0;
function check(ok, reason) {assert.ok(ok, reason); ++checks;}

new vm.Script(js, {filename:'mostrarInscripcioPack.min.js'});
check(true, 'PACK JS parses');
check(page.includes('-safe-retry-20261105-path-multi-buyer-1'),
  'latest duplicate and multi-buyer JS cache marker deployed with page');
check(php.indexOf('$uc107Attempted = true;') > 0 &&
  php.indexOf('Uc107EnrollmentBatchScope::begin(') > php.indexOf('$uc107Attempted = true;') &&
  php.indexOf('Uc107EnrollmentBatchScope::begin(') < php.indexOf('$connexio->reserveIdPag();'),
  'duplicate admission check precedes IDPAG reservation');
check(php.includes("=== 'UC107_EXISTING_ACTIVE_ENROLLMENT'"),
  'only the explicit stored academic duplicate is recognized');
check(php.includes('&& !$packCommitAttempted && !$packEnrollmentCommitted'),
  'no already-enrolled claim for a possibly committed attempt');
check(php.includes('&& !$uc107CleanupFailed'),
  'no already-enrolled claim after uncertain lock cleanup');
check(php.includes("header('X-Prisma-Enrollment-Result: ALREADY_ENROLLED');"),
  'exact safe header only in verified duplicate branch');
check(php.includes('UC107_PACK_ALREADY_ENROLLED'),
  'duplicate server outcome is auditable without DNI');
check(php.includes("Error: no s'ha pogut confirmar la inscripció. Consulta secretaria abans de tornar a provar-ho."),
  'non-duplicate 409 fallback preserved');

const m = js.match(/sendInscr\.fail\((function\(jqXHRMailing, textStatusMailing, errorThrownMailing\) \{[\s\S]*?\n\t\})\);/);
check(m && m[1], 'isolated real AJAX failure handler');
function handle(status, marker) {
  const state = {message:null, blocked:0, modalHidden:false};
  const context = {
    bloquejarReintentPack(message) {state.message=message; state.blocked++;},
    mostrarModalError(message) {state.message=message;},
    $() {
      return {
        prop() {return this;},
        modal(action) {if(action==='hide')state.modalHidden=true; return this;}
      };
    },
    inscripcioPackEnviant:true
  };
  const callback = vm.runInNewContext('(' + m[1] + ')', context);
  callback({
    status,
    responseText:'<img src=x onerror=alert(1)>',
    getResponseHeader(name) {
      return name === 'X-Prisma-Enrollment-Result' ? marker : null;
    }
  }, 'error', '');
  state.enviant = context.inscripcioPackEnviant;
  return state;
}
const duplicate = handle(409,'ALREADY_ENROLLED');
check(duplicate.blocked === 1 && duplicate.enviant,
  'verified duplicate blocks second POST and preserves the original RID');
check(duplicate.message.includes('Ja existeix una inscripció'),
  'verified duplicate shows the correct user-facing alert');
check(duplicate.message.includes('enllaç del correu'),
  'duplicate directs user to the prior payment invitation');
check(!duplicate.message.includes('onerror'),
  'raw server responses never injected into the modal');
const ambiguous = handle(409,null);
check(ambiguous.blocked === 1 && !ambiguous.message.includes('Ja existeix'),
  'unknown 409 is NOT misrepresented as a confirmed duplicate');
check(handle(409,'UC107_ATTEMPT_REVIEW_REQUIRED').message.includes('No s\'ha pogut confirmar'),
  'receipt-review marker never becomes duplicate alert');
check(!handle(503,'ALREADY_ENROLLED').message.includes('Ja existeix'),
  '503 never becomes a duplicate even with a misleading header');
const invalid = handle(422,null);
check(invalid.blocked === 0 && !invalid.enviant && invalid.modalHidden,
  'pre-DB 422 validation still allows amending inputs');
console.log('UC015 PACK duplicate alert: '+checks+' PASS / 0 FAIL (no HTTP/DB)');
