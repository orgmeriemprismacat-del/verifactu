'use strict';
// UC020b: fail closed if journal PDO returns false without throwing.
// No MySQL, PHP runtime, or financial action occurs here.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const service = fs.readFileSync(path.join(root, 'src/Service/SensitiveDiscountProjectionJournal.php'), 'utf8');
const runner = fs.readFileSync(path.join(root, 'tests/run-uc020b-projection-journal-fakepdo.php'), 'utf8');
const cases = [
  ['SELECT execute guard',
    service.includes('if ($s->execute($params) !== true)')
      && service.split('if ($s->execute($params) !== true)').length === 3],
  ['SELECT result checked',
    service.includes("throw SifException::unavailable('UC020b projection journal fetchAll failed.')")],
  ['INSERT execute guarded before affected rows',
    service.includes('if ($insert->execute([$requestId, $validation, $review[\'UUID_EVIDENCE\'], $actor, $payloadHash, $json]) !== true)')
      && service.indexOf('UC020b projection journal insert execution failed.')
         < service.indexOf('if ($insert->rowCount() !== 1)')],
  ['INSERT false explicitly unavailable',service.includes("SifException::unavailable('UC020b projection journal insert execution failed.')")],
  ['fake controls silent PDO failures',runner.includes('public ?string $returnFalseForSql = null')
    && runner.includes('return false; // PDO ERRMODE_SILENT')],
  ['fake INSERT failure produces 503', runner.includes("rejects(503,fn()=>call($db),'silent PDO INSERT false is a technical 503')")],
  ['fake SELECT one failure produces 503',runner.includes("rejects(503,fn()=>call($db),'silent PDO SELECT-one execute false is 503, not missing operation')")],
  ['fake SELECT all failure produces 503',runner.includes("rejects(503,fn()=>call($db),'silent PDO SELECT-all execute false is 503, not missing review')")],
  ['fake confirms rollback and no durable mutation',runner.includes("'silent PDO INSERT failure rolls back no durable work'")
     && runner.includes("'silent PDO SELECT-all failure leaves no work'")],
  ['journal still has one transaction',service.includes('if ($db->beginTransaction() !== true)')
     && service.includes('SensitiveDiscountCommitAcknowledgement::commit($db,')
     && service.includes('SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db)')],
];
for(const [name,passed] of cases) assert.ok(passed,name);
console.log('UC020b journal silent PDO source: '+cases.length+' PASS (static, no PHP/DB)');
