<?php
declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePayerV2 as Payer;

require dirname(__DIR__).'/src/autoload.php';
function check(bool $ok):void { if (!$ok) throw new LogicException('Payer receipt assertion'); }
function denied(Closure $f,int $expected=409):void {
    try { $f(); } catch (SifException $e) { check($e->getCode()===$expected); return; }
    throw new LogicException('Unexpected receipt');
}
putenv('SIF_ENV=development');
putenv('SIF_PAYER_V2_DEV=1');
putenv('SIF_PAYMENT_ACCESS_OTP_ENABLED=1');
putenv('SIF_PAYER_V2_WRITE_DEV=0'); // no private provider, no real side effects
$db=new PDO('sqlite::memory:');
$db->exec('CREATE TABLE course_payer_v2(
 request_key TEXT PRIMARY KEY, authorization_uuid TEXT, enrollment_id INTEGER,idpag INTEGER,actor TEXT,
 digest TEXT,profile_json TEXT,pending_cents INTEGER,debt_cents INTEGER,mail_json TEXT,mail_state TEXT,directory_state TEXT,created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$cmd=['id_insc'=>8,'order'=>9,'action'=>'SET','request'=>str_repeat('a',32),'paid'=>4000,'pending'=>6000,
    'profile'=>['debt'=>false,'rotate'=>false,'send'=>false,'sync'=>false,'invoice'=>false,'release'=>false]];
check(!Payer::hasReceipt($db,$cmd,'secretary'));
denied(fn()=>Payer::record($db,$cmd,'secretary','auth'));
$db->beginTransaction();
Payer::record($db,$cmd,'secretary','auth');
$db->rollBack();
check(!Payer::hasReceipt($db,$cmd,'secretary'));
$db->beginTransaction();
Payer::record($db,$cmd,'secretary','auth');
$db->commit();
check(Payer::hasReceipt($db,$cmd,'secretary'));
check(Payer::hasReceipt($db,$cmd,'secretary')); // exact retry, no record/provider call
foreach ([
 ['pending'=>5000]+$cmd,['id_insc'=>18]+$cmd,['order'=>10]+$cmd,
 ['profile'=>['send'=>true]+$cmd['profile']]+$cmd
] as $different) denied(fn()=>Payer::hasReceipt($db,$different,'secretary'));
denied(fn()=>Payer::hasReceipt($db,$cmd,'other-actor'));
denied(fn()=>Payer::hasReceipt($db,['request'=>'bad']+$cmd,'secretary'),422);
check((int)$db->query('SELECT COUNT(*) FROM course_payer_v2')->fetchColumn()===1);
check($db->query('SELECT mail_state FROM course_payer_v2')->fetchColumn()==='NONE');
$history=Payer::receiptHistory($db,8,9);
check(count($history)===1 && $history[0]['request_key']===$cmd['request'] && !isset($history[0]['digest']));
check(Payer::receiptHistory($db,18,9)===[] && Payer::receiptHistory($db,8,10)===[]);
$approval=static fn()=>[];
check(Payer::receiptOnlyProviders(['ownership_receipt_approval'=>$approval])['ownership_receipt_only']===true);
foreach (['ownership','ownership_receipt','ownership_course_change','ownership_receipt_only','destination_consent','destination_consent_service'] as $mode) {
    $explicit=['ownership_receipt_approval'=>$approval,$mode=>false];
    check(Payer::receiptOnlyProviders($explicit)===$explicit); // don't override explicit modes
}
echo "PASS exact immutable payer receipt, actor/scope collision, rollback and receipt-only composition\n";
