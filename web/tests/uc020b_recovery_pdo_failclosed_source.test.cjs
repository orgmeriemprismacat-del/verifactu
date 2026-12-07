'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const code=fs.readFileSync(sourcePath(path.join(root,'inc/UC020bPendingStageRecovery.php')),'utf8');
const fake=fs.readFileSync(sourcePath(path.join(root,'tests/uc020b_pending_stage_recovery_fakepdo.php')),'utf8');
const checks=[
 ['page SELECT fail-closed',code.includes("self::readRows($stmt, 'UC020B_RECOVERY_LIST_INVALID')")],
 ['engine metadata fail-closed',code.includes("self::readRows($stmt, 'UC020B_RECOVERY_METADATA_INVALID')")],
 ['unique key metadata fail-closed',code.includes("self::readRows($stmt, 'UC020B_RECOVERY_KEYS_INVALID')")],
 ['all direct fetchAll loops removed',!code.includes('foreach ($stmt->fetchAll(')],
 ['typed rows and 503',code.includes('private static function readRows(PDOStatement $stmt, string $failure): array')&&code.includes('throw new RuntimeException($failure, 503)')],
 ['PDO exceptions normalized',code.includes('catch (PDOException $error) { throw new RuntimeException($failure, 503); }')],
 ['prepare and execute exceptions mapped to 503',code.includes("UC020B_RECOVERY_LIST_UNAVAILABLE', 503") && code.includes("UC020B_RECOVERY_METADATA_UNAVAILABLE', 503")
   && code.includes("UC020B_RECOVERY_KEYS_UNAVAILABLE', 503") && code.includes("UC020B_RECOVERY_SESSION_UNAVAILABLE', 503")],
 ['four PDO operation boundaries present',code.split('} catch (PDOException $error) {').length >= 5],
 ['synthetic PDO prepare exception covered',fake.includes("throw new PDOException('SYNTHETIC_PRIVATE_PREPARE')") && fake.includes('PDO prepare exception is technical 503')],
 ['synthetic PDO execute exception covered',fake.includes("throw new PDOException('SYNTHETIC_PRIVATE_EXECUTE')") && fake.includes('PDO execute exception is technical 503')],
 ['session fetch failed SQLSTATE not absence',code.includes("in_array($sqlstate, ['00000', '02000'], true)")],
 ['session SQLSTATE exception normalized',code.includes("catch (PDOException $error) { throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503); }")],
 ['fake SQLSTATE exception injection tested',fake.includes('failed session SQLSTATE inspection is technical 503') && fake.includes('SYNTHETIC_PRIVATE_SQLSTATE_FAILURE')],
 ['session fetch throws normalized',code.includes("catch (PDOException $error) { throw new RuntimeException('UC020B_RECOVERY_SESSION_UNAVAILABLE', 503); }")],
 ['fake injects failures by stage',fake.includes('public ?string $failReadStage = null;')&&fake.includes("return 'candidates';")],
 ['fake covers exceptions and silent returns',fake.includes("throw new PDOException('SYNTHETIC_PRIVATE_FETCHALL_ERROR')")&&fake.includes('return false;')],
 ['all 4 stage names covered',fake.includes("['session','tables','indexes','candidates']")],
 ['eight cases for 503',fake.includes('silent PDO fetch false ($part) is unavailable')&&fake.includes('PDO fetch exception ($part) is unavailable')],
 ['no SIF mutations in scanner',!code.includes('UPDATE uc020b_pending_enrollment_request')&&!code.includes('INSERT INTO uc020b_pending_enrollment_request')],
 ['replay never enables payment',code.includes("'payment_enabled' => false")&&code.includes("($result['payment_enabled'] ?? null) !== false")],
];
for(const [label,pass] of checks)assert.ok(pass,label);
console.log('UC020b WEB recovery PDO failclosed: '+checks.length+' static checks PASS; PHP/MySQL not executed');
