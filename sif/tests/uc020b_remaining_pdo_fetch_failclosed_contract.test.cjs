'use strict';
// Source-level guard for the remaining UC-020b price/write/notification boundaries.
// No PHP, MySQL, notification, checkout, fiscal issuance or real secrets.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const pf=read('src/Service/SensitiveDiscountProjectionPreflight.php');
const wr=read('src/Service/SensitiveDiscountWebProjectionWriter.php');
const ob=read('src/Service/SensitiveDiscountNeutralNotificationOutboxService.php');
const pt=read('tests/run-uc020b-projection-preflight-fakepdo.php');
const wt=read('tests/run-uc020b-web-projection-writer-fakepdo.php');
const ot=read('tests/run-uc020b-neutral-notification-outbox-fakepdo.php');
const checks=[
 ['preflight row fetch PDOException unavailable',pf.includes('UC020b SIF preflight row fetch failed.')],
 ['preflight set fetch PDOException and false unavailable',pf.includes('UC020b SIF preflight rows fetch failed.')&&pf.includes('if (!is_array($rows))')],
 ['preflight test synthetic single fetch error',pt.includes('SIF preflight row fetch PDOException fails closed')],
 ['preflight test synthetic multiple fetch error',pt.includes('WEB preflight set fetch PDOException fails closed')],
 ['writer requires metadata fetch array before mutation',wr.includes('UC020b WEB engine metadata fetch failed.')&&wr.includes('if (!is_array($rows))')],
 ['writer row fetch PDOException unavailable',wr.includes('UC020b WEB/SIF projection row fetch failed.')],
 ['writer multi fetch PDOException and false unavailable',wr.includes('UC020b WEB/SIF projection rows fetch failed.')],
 ['writer test single fetch 503 and no CAS',wt.includes('SIF projection row fetch error denied before WEB mutation')&&wt.includes('SIF row fetch error has no WEB CAS')],
 ['writer test metadata fetchAll 503 and no CAS',wt.includes('WEB metadata fetchAll error denied before WEB mutation')&&wt.includes('WEB metadata error has no CAS')],
 ['writer retains CAS and immutable receipt',wr.includes('UPDATE inscripcions SET')&&wr.includes('uc020b_web_projection_receipt')],
 ['outbox row fetch PDOException unavailable',ob.includes('UC020b outbox row fetch unavailable.')],
 ['outbox multi fetch PDOException and false unavailable',ob.includes('UC020b outbox rows fetch unavailable.')],
 ['outbox tests single fetch error and no enqueue',ot.includes('SIF PDO fetch error blocks neutral outbox')&&ot.includes('SIF PDO fetch failure does not enqueue')],
 ['outbox tests multi fetch error and no enqueue',ot.includes('WEB PDO fetchAll error blocks neutral outbox')&&ot.includes('WEB PDO fetchAll failure does not enqueue')],
 ['outbox delivery never performed synchronously',ob.includes("'delivery_performed'=>false")],
];
for(const [label,ok] of checks)assert.ok(ok,label);
console.log('UC020b PDO fetch safety source: '+checks.length+' PASS (static, no PHP or DB)');
