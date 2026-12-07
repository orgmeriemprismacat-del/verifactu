'use strict';
// Code-level regression for silent PDO execution failures in UC-020b.
// This does not execute PHP, MySQL, a real review, or a SIF payment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const base = path.resolve(__dirname, '..');
const code = fs.readFileSync(path.join(base, 'src/Service/SensitiveDiscountProjectionReconfirmation.php'), 'utf8');
const fake = fs.readFileSync(path.join(base, 'tests/run-uc020b-projection-reconfirmation-fakepdo.php'), 'utf8');
const checks = [
  ['update execute=false checked before affected rows',
    code.includes("if ($update->execute([$json,$nextHash,$requestId,$work['PAYLOAD_HASH']]) !== true)")
      && code.indexOf("if ($update->execute([$json,$nextHash,$requestId,$work['PAYLOAD_HASH']]) !== true)")
         < code.indexOf('if ($update->rowCount() !== 1)')],
  ['PDO update false raises technical unavailable', code.includes("SifException::unavailable('UC020b confirmation update did not execute.')")],
  ['PDO one() execute false raises technical unavailable', code.includes('if ($s->execute($args) !== true)')],
  ['PDO all() execute false separately guarded', code.split('if ($s->execute($args) !== true)').length === 3],
  ['PDO all() false fetchAll is not an empty valid set',code.includes("if (!is_array($rows))")
    && code.includes('UC020b confirmation reader fetch failed.')],
  ['fake has a silent execution failure injector',fake.includes('public ?string $returnFalseForSql = null;')
    && fake.includes('return false; // PDO with ERRMODE_SILENT')],
  ['fake asserts HTTP-equivalent technical 503 instead of CAS 409', fake.includes("rejection(503,fn()=>ack($db),'PDO execute false on confirmation UPDATE is 503, not 409')")],
  ['fake tests rollback, not successful READY', fake.includes("'PDO false on confirmation UPDATE rolls back without durable READY'")],
  ['reconfirmation still requires exact review and request ID', code.includes("WHERE REQUEST_ID=? AND WORK_KIND=\\'PRICE_PROJECTION\\'")
    && code.includes("($this->verifyConsent)($actor, $requestId, $freshProposal, $opaqueConfirmation)")],
];
for (const [name, ok] of checks) assert.ok(ok, name);
console.log('UC020b reconfirmation PDO false source: ' + checks.length + ' PASS (no DB / PHP execution)');
