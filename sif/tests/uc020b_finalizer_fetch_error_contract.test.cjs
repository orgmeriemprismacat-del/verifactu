'use strict';
// Static proof of finalizer read error classification, not MySQL execution.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const src=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountProjectionFinalizer.php'),'utf8');
const test=fs.readFileSync(path.join(root,'tests/run-uc020b-projection-finalizer-fakepdo.php'),'utf8');
const checks=[
 ['SELECT execute false guarded',src.includes("if ($s->execute($args) !== true)")],
 ['single fetch exception mapped to 503',src.includes("catch (\\PDOException $e) { throw SifException::unavailable('UC020b SIF reconciliation fetch failed.'); }")],
 ['multiple fetch exception mapped to 503',src.includes("catch (\\PDOException $e) { throw SifException::unavailable('UC020b SIF reconciliation fetchAll failed.'); }")],
 ['multiple fetch false not empty REVIEW',src.includes("if (!is_array($rows)) throw SifException::unavailable('UC020b SIF reconciliation fetchAll failed.');")],
 ['single fetch type checked',src.includes("if ($row !== false && !is_array($row))")],
 ['fake can inject single fetch failure',test.includes('public bool $throwOnFetch=false;')&&test.includes('SYNTHETIC_PDO_FETCH')],
 ['fake can inject multiple fetch failure',test.includes('public bool $throwOnFetchAll=false;')&&test.includes('SYNTHETIC_PDO_FETCH_ALL')],
 ['single read failed scenario',test.includes("'SIF fetch PDOException is normalized to technical 503'")],
 ['multiple read failed scenario',test.includes("'SIF fetchAll PDOException is normalized to technical 503'")],
 ['failures do not mutate work',test.includes("'fetch PDOException has no durable effect'")&&test.includes("'fetchAll PDOException has no durable effect'")],
 ['guard still requires payment fence and receipt',src.includes('($this->paymentFence)($sifDb,$webDb,$case,$op)')
   &&src.includes('($this->verifyDurableWebReceipt)($webDb,$case,$op,$payload)')],
];
for(const [desc,condition] of checks)assert.ok(condition,desc);
console.log('UC020b finalizer fetch-error source contract: '+checks.length+' PASS');
