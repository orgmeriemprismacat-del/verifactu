'use strict';
// UC106 contract-only regression. Run: node web/tests/uc106_verified_binding_contract_test.cjs
// Static source checks; actual PHP/MySQL and Moodle authorization require other tests.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const a=read('web/inc/Uc106VerifiedCampusAccess.php');
const session=read('intranet-alumne/inc/CampusPaymentSession.php');
const page=read('intranet-alumne/pagaments-cursos.php');
const pay=read('intranet-alumne/ajax/cursos/obtenirUrlPagament.php');
const confirm=read('intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php');
const sql=read('web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql');
const diagnostic=read('web/database/diagnostics/UC106_VERIFIED_BINDING_PREFLIGHT_READ_ONLY.sql');
const manifest=JSON.parse(read('intranet-alumne/config/uc106-channel-module.json'));
let pass=0;
function ok(value,label){assert.ok(value,label);++pass;}
ok(a.includes('JOIN uc106_campus_enrollment_binding b'),'per-enrollment verified join');
ok(a.includes('b.ENROLLMENT_ID = i.ID'),'exact academic ID');
ok(a.includes('b.IDPAG_SNAPSHOT = i.IDPAG'),'stable IDPAG snapshot');
ok(a.includes('BINARY CAST(i.USUARI AS CHAR) = BINARY b.WEB_OWNER_SNAPSHOT'),'exact WEB owner snapshot');
ok(a.includes('BINARY b.MOODLE_ORIGIN = BINARY ?'),'exact campus instance');
ok(a.includes('b.MOODLE_USER_ID = ?'),'stable Moodle account ID');
ok(a.includes("b.STATUS = 'VERIFIED'"),'verified only');
ok(a.includes('b.REVOKED_AT IS NULL'),'revocation respected');
ok(a.includes('b.VERIFIED_AT IS NOT NULL'),'verification required');
ok(a.includes('NOT EXISTS (SELECT 1 FROM inscripcions other'),'global IDPAG uniqueness');
ok(a.includes('private static function assertBinding'),'PHP double-check');
ok(a.includes('hash_equals($origin, $storedOrigin)'),'strict origin PHP');
ok(a.includes('hash_equals($snapshot, $ownerText)'),'strict owner snapshot PHP');
ok(!/\b(?:UPDATE|INSERT INTO|DELETE FROM)\b/i.test(a),'reader never mutates');
ok(session.includes('public static function principal()'),'live Moodle principal');
ok(session.includes("self::open()"),'principal reauthenticates');
ok(session.includes("'user_id' => $id"),'principal uses Moodle id, not WEB.USUARI');
ok(session.includes("'origin' => $CFG->wwwroot"),'origin from Moodle config');
ok(page.includes('Uc106VerifiedCampusAccess::courses($db, $principal)'),'page binds to attested enrollment');
ok(!page.includes('ExistingCoursePaymentAccess::courses($db, $username)'),'no weak page listing');
ok(pay.includes('Uc106VerifiedCampusAccess::link($db, $principal, $idpag)'),'AJAX token issuance uses binding');
ok(!pay.includes('ExistingCoursePaymentAccess::link($db, $username, $idpag)'),'no weak AJAX token path');
ok(confirm.includes('Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$rawId)'),
   'UC107 portal preflight bound');
ok(sql.includes('PRIMARY KEY (ENROLLMENT_ID)'),'one binding per enrollment');
ok(sql.includes('ENGINE=InnoDB'),'additive InnoDB');
ok(sql.includes('VERIFICATION_REF_SHA256'),'proof reference, not raw identity');
ok(sql.includes("STATUS ENUM('PENDING','VERIFIED','REVOKED')"),'review statuses');
ok(sql.includes('CONSTRAINT ck_uc106_binding_verified'),'no automatic VERIFIED without proof');
ok(!/\bINSERT INTO\b/i.test(sql),'migration has no auto-generated mappings');
ok(diagnostic.startsWith('-- UC-106'),'diagnostic trace');
const statements=diagnostic.split('\n').filter(line=>!/\s*--/.test(line)).join('\n')
    .split(';').map(s=>s.trim()).filter(Boolean);
ok(statements.length===6,'six read-only queries');
ok(statements.every(s=>/^SELECT\b/i.test(s)),'metadata/aggregates SELECT-only');
ok(manifest.private_shared_web_files.includes('inc/Uc106VerifiedCampusAccess.php'),'portal private runtime dependency');
ok(manifest.portal_identity_contract?.requires_verified_binding_per_enrollment===true,'explicit ownership policy');
ok(manifest.portal_identity_contract?.physical_schema_status==='MIGRATION_PREPARED_NOT_APPLIED','no deployed claims');
ok(manifest.layout_deltas.every(x=>x.applied===true),'previous two screens remain integrated');
console.log('UC106 verified Moodle binding static: '+pass+' PASS / 0 FAIL (no PHP/MySQL/HTTP)');
