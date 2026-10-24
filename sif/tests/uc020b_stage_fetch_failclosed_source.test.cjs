'use strict';
// READ-ONLY UC020b stage source contract, no MySQL, payment or file mutation.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const src=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountPendingCommercialStager.php'),'utf8');
const test=fs.readFileSync(path.join(root,'tests/run-uc020b-web-commercial-stager-fakepdo.php'),'utf8');
const checks=[
 ['stage read method present',src.includes('private function one(')&&src.includes('private function all(')],
 ['stage one execute check',src.includes("if($q===false||$q->execute($args)!==true)")],
 ['stage one fetch PDO error unavailable',src.includes("catch (\\PDOException $e) { throw SifException::unavailable('UC020b staging row fetch unavailable.'); }")],
 ['stage one scalar invalid',src.includes("if ($row !== false && !is_array($row))")],
 ['stage all fetch PDO error unavailable',src.includes("catch (\\PDOException $e) { throw SifException::unavailable('UC020b staging set fetch unavailable.'); }")],
 ['stage all false is technical failure',src.includes("if (!is_array($rows)) throw SifException::unavailable('UC020b staging set fetch unavailable.');")],
 ['FakePDO can inject individual fetch failure',test.includes('public bool $throwOnFetch=false,$throwOnFetchAll=false;')],
 ['FakePDO individual failure verified as 503',test.includes("'SIF schema fetch PDOException fails closed'")],
 ['FakePDO multiple failure verified as 503',test.includes("'WEB schema fetchAll PDOException fails closed'")],
 ['FakePDO asserts no commercial writes',test.includes("'failed WEB fetchAll has no SIF writes'")],
 ['No payment or fiscal rights granted',src.includes("'payment_enabled'=>false,'fiscal_authorized'=>false")],
];
for (const [name,ok] of checks)assert.ok(ok,name);
console.log('UC020b pending WEB→SIF stage fetch-failclosed source: '+checks.length+' PASS');
