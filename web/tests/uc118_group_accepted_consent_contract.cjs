'use strict';
// Native Node source checks on the actual controller, handoff and consent gate.
// These are source contracts, NOT HTTP, SQL-lock or SMTP execution tests.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const post = read('web/ajax/enviaDades_DescompteGrup.php');
const handoff = read('web/inc/Uc118Uc091GroupHandoff.php');
const gate = read('web/inc/Uc118GroupPresentedQuoteGate.php');
const native = read('scripts/uc118-uc091-native-gate.cjs');
let pass = 0;
function check(name, fn) { fn(); ++pass; }
function before(source, a, b) {
  const left = source.indexOf(a), right = source.indexOf(b);
  assert.ok(left >= 0 && right > left, `${a} must precede ${b}`);
}
check('csrf before acceptance', () => before(post,
  'hash_equals($expectedCsrf, $providedCsrf)', '::captureAccepted('));
check('read-only recovery before acceptance', () => before(post,
  "($_POST['recuperar_confirmada'] ?? null) === '1'", '::captureAccepted('));
check('academic read before acceptance', () => before(post,
  'Uc118GroupEditionDetailsReader::read(', '::captureAccepted('));
check('commercial HMAC before academic capture', () => before(post,
  'Uc118Uc091GroupHandoff::verifyPost(', '::captureAccepted('));
check('capture before writer', () => before(post, '::captureAccepted(', '->enviarDades('));
check('explicit checkbox forwarded', () => assert.match(post,
  /captureAccepted\([\s\S]*?\$_POST\['confirmacio_oferta'\] \?\? null/));
check('acceptance time comes from verified POST', () => assert.match(post,
  /captureAccepted\([\s\S]*?\$uc091Handoff\['verified_at'\]/));
const ingress = handoff.slice(handoff.indexOf('public static function assertVerifiedBeforeEffects('),
  handoff.indexOf('public static function stageBeforeCommit('));
const stage = handoff.slice(handoff.indexOf('public static function stageBeforeCommit('),
  handoff.indexOf('public static function invalidate('));
check('entry requires live PHP session', () => assert.match(ingress,
  /session_status\(\) !== PHP_SESSION_ACTIVE/));
check('entry binds current session ID', () => assert.match(ingress,
  /hash_equals\(session_id\(\), \$handoff\['session_id'\]\)/));
check('HMAC uses live session', () => assert.match(ingress,
  /verifySubmitted\(\s*\$_SESSION,/));
check('academic entry uses live session', () => assert.match(ingress,
  /verifyAccepted\(\s*\$_SESSION,/));
check('entry freezes accepted time', () => assert.match(ingress,
  /\['accepted_at'\] \?\? null\) !== \(\$handoff\['verified_at'\]/));
check('stage requires live session', () => assert.match(stage,
  /session_status\(\) !== PHP_SESSION_ACTIVE/));
check('stage validates academic before journal', () => before(stage,
  'Uc118GroupPresentedQuoteGate::verifyAcceptedLocked(',
  'Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary('));
check('stage journal uses live session', () => assert.match(stage,
  /stageFromConfirmedSummary\(\s*\$db, \$_SESSION,/));
check('stage preserves original acceptance time', () => assert.match(stage,
  /self::signingSecret\(\), \$handoff\['verified_at'\]/));
check('stage rejects noninteger inserted IDs', () => assert.match(stage,
  /!is_int\(\$insertedId\) \|\| \$insertedId <= 0/));
check('stage checks actual member count', () => assert.match(stage,
  /count\(\$insertedIds\) !== \$context\['member_count'\]/));
check('stage rejects reused-uncommitted as initial success', () => assert.match(stage,
  /\$stage !== 'STAGED_UNCOMMITTED'/));
check('no mutable legacy fingerprint recalculation', () => assert.doesNotMatch(handoff,
  /obtenirEmpremtaOfertaGrup\(/));
check('receipt contains digest not bearer', () => assert.match(gate,
  /\$session\[self::ACCEPTED_SLOT\] = \[\s*'proof_sha256' => self::digest\(\$proof\),\s*'accepted_at' => \$now,\s*\];/));
check('stage requires same-request entry', () => assert.match(gate,
  /\$beforeCommit && self::\$activeProof !== \$digest/));
check('accepted time cannot be rewritten', () => assert.match(gate,
  /\$stored\['accepted_at'\] \?\? null\) !== \$proof\['accepted_at'\]/));
check('locked edition is authoritative', () => assert.match(gate,
  /Uc118GroupEditionDetailsReader::read\([\s\S]*?\$scope\['price_id'\], true/));
check('locked edition compares original accepted values', () => assert.match(gate,
  /assertUnchanged\(\$accepted\['academic'\], \$locked\)/));
check('presentation revokes prior acceptance', () => assert.match(gate,
  /unset\(\$session\[self::SLOT\], \$session\[self::ACCEPTED_SLOT\]\)/));
check('scope agrees on max year', () => {
  assert.match(gate, /\$context\['year'\] > 2199/);
  assert.match(handoff, /\$context\['year'\] > 2199/);
});
check('no standalone writer in consent gate', () => assert.doesNotMatch(gate,
  /INSERT INTO|UPDATE [a-z_]|DELETE FROM|->commit\(|->begin_transaction\(|new MailSMTP/));
check('both native fake tests registered', () => {
  assert.ok(native.includes('uc118_group_academic_consent_fake_mysqli_no_db.php'));
  assert.ok(native.includes('uc118_uc091_accepted_stage_fake_mysqli_no_db.php'));
});
check('this source contract registered', () => assert.ok(native.includes(
  'web/tests/uc118_group_accepted_consent_contract.cjs')));
console.log(`UC118 accepted consent source contract: ${pass} PASS / 0 FAIL; not DB/HTTP/E2E`);
