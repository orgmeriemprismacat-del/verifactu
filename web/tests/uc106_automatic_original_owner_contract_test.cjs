'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-106: original Moodle username -> WEB.USUARI, no manual verification.
// Runs without HTTP/DB/Moodle; production PHP is tested separately.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(sourcePath(path.join(root,p)),'utf8');
const access=read('web/inc/Uc106VerifiedCampusAccess.php');
const original=read('web/inc/ExistingCoursePaymentAccess.php');
const v2=read('web/inc/Uc107ConfirmationRecovery.php');
const preflight=read('web/scripts/preflight-uc107-readonly.php');
const decision=read('00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md');
const manifest=JSON.parse(read('intranet-alumne/config/uc106-channel-module.json'));
const obsoleteDDL=read('web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql');
const obsoleteSQL=read('web/database/diagnostics/UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql');
let count=0;const ok=(x,label)=>{assert.ok(x,label);count++};
ok(decision.includes('ACORDADA expressament')&&decision.includes('SUPERADA'),
   'owner rule ratified and supersedes unapproved manual verification');
ok(access.includes('ExistingCoursePaymentAccess::courses($db, self::username($principal))'),
   'existing academic courses use original authenticated username');
ok(access.includes('return ExistingCoursePaymentAccess::link('),
   'existing payment handoff reused, no second issuer');
ok(original.includes('WHERE i.IDPAG = ? AND i.USUARI = ?'),
   'existing course handoff requires IDPAG AND WEB owner');
ok(original.includes("self::ownerMatches($row['USUARI'] ?? null, $username)"),
   'exact recheck after DB numeric/coercion comparison');
ok(access.includes("preg_match('/^[1-9][0-9]*$/D', $username)"),
   'only canonical numeric authenticated username is eligible');
ok(access.includes("(string) (int) $username !== $username"),
   'no leading zero, float or overflow account keys');
ok(access.includes('WHERE i.ID = ? AND i.USUARI = ?'),
   'UC107 original enrollment and WEB owner authorization');
ok(access.includes('NOT EXISTS (SELECT 1 FROM inscripcions other'),
   'IDPAG unicity includes inactive sibling');
ok(access.includes('bind_param(\'ss\', $id, $username)'),
   'parameterized owner uses strings, never floats');
ok(access.includes('(string) $owner !== $username'),
   'literal WEB owner recheck even after SQL match');
ok(access.includes("['0', '1']"),
   'only active state can reissue UC107 confirmation');
ok(access.includes('FOR UPDATE'),
   'confirmation owner query can lock under WEB V2 transaction');
ok(!access.includes('JOIN uc106_campus_enrollment_binding'),
   'no manual VERIFIED binding or join in actual access bridge');
ok(!/\bINSERT\s+INTO\b/i.test(access),'auto-lookup makes no assignment writes');
ok(v2.includes('Uc106VerifiedCampusAccess::assertBoundEnrollment('),
   'V2 issuer must independently recheck original academic owner');
ok(v2.includes('self::assertInnoDb($db);'),
   'V2 preflight checks transactional tables');
ok(v2.includes("$required=['inscripcions','uc107_confirmation_reissue_audit']"),
   'V2 only depends on academic and audit InnoDB tables');
ok(!v2.includes('uc106_campus_enrollment_binding'),
   'V2 never requires old manual mapping table');
ok(v2.includes('$db->begin_transaction()')&&v2.includes('$db->commit()'),
   'transaction and audit remain on V2');
ok(!preflight.includes('uc106_campus_enrollment_binding'),
   'release preflight no longer requires the old migration');
ok(preflight.includes("'INSC CURS','IDPAG','USUARI'"),
   'preflight confirms presence of original WEB owner column');
ok(manifest.version===13
   && manifest.portal_identity_contract?.manual_secretary_linking_or_verification===false,
   'manifest correctly records no Secretary linking');
ok(manifest.portal_identity_contract?.requires_verified_binding_per_enrollment===false,
   'manifest no per-enrollment VERIFIED requirement');
ok(obsoleteDDL.includes('NO APLICAR')
   && !/^\s*CREATE\s+TABLE/m.test(obsoleteDDL),
   'obsolete migration cannot be applied');
ok(obsoleteSQL.startsWith('-- SUPERADA PER DEC-UC106')
   && obsoleteSQL.split('\n').every(line=>line.trim()===''||line.trim().startsWith('--')),
   'obsolete diagnostic is not executable');
console.log('UC106 original Moodle.username → WEB.USUARI source contract: '+count+' PASS / 0 FAIL');
