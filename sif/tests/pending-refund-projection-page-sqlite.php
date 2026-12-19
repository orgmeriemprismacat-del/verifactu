<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\RefundRegistrationJournal;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
require dirname(__DIR__).'/src/autoload.php';

if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP PDO SQLite\n"; return; }
$db=new Pdo\Sqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->createFunction('DATEDIFF',static fn($today,$created)=>2,2);
$db->createFunction('JSON_UNQUOTE',static fn($value)=>$value,1);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,created_at TEXT,display_json TEXT,state TEXT,
    version INTEGER,requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,created_at TEXT,actor_name TEXT,reason TEXT)');
$db->exec('CREATE TABLE pending_refund_settlement(case_id TEXT,version INTEGER,registration_id TEXT,uuid_payment TEXT,cents INTEGER)');
$db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,
    CORRELATION_ID TEXT,ACTION TEXT,RESULT TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)');

$id='11111111-1111-4111-8111-111111111111';
$display=['reference'=>'R1','dni'=>'TEST','enrollment_ids'=>[12],'charges'=>[],'invoices'=>[]];
$db->prepare("INSERT INTO pending_refund_case VALUES (?,CURRENT_DATE,?,'COMPLETED',3,5000,5000,5000,0)")
    ->execute([$id,json_encode($display,JSON_THROW_ON_ERROR)]);
// Read-only actors may see status, but never receive internal operation IDs.
$db->prepare("INSERT INTO pending_refund_access VALUES (?,'reader',0,0)")->execute([$id]);
$event=$db->prepare("INSERT INTO pending_refund_event VALUES (?,?,?,CURRENT_DATE,'Gestió','')");
$event->execute([$id,1,'authorized']);
$event->execute([$id,2,'PARTIAL']);
$event->execute([$id,3,'COMPLETED']);
$settle=$db->prepare('INSERT INTO pending_refund_settlement VALUES (?,?,?,?,?)');
$journal=$db->prepare('INSERT INTO sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,ACTION,RESULT,
    CAUSATION_ID,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON) VALUES (?,?,?,?,?,?,?,?,?,?)');
$plans=[];$prepare=[];
foreach ([2=>2000,3=>3000] as $version=>$cents) {
    $registration=str_repeat((string)$version,64);
    $payment=sprintf('22222222-2222-4222-8222-%012d',$version);
    $movement=sprintf('33333333-3333-4333-8333-%012d',$version);
    $settle->execute([$id,$version,$registration,$payment,$cents]);
    $case=['case_id'=>$registration,'state'=>'COMPLETED','input'=>['decision_ref'=>'FAC044:'.$id],
        'reservation_proof'=>['case_id'=>$id,'version'=>$version-1],'result'=>['uuid_payment'=>$payment],
        'evidence'=>['amount'=>number_format($cents/100,2,'.','')]];
    $journal->execute([sprintf('44444444-4444-4444-8444-%012d',$version),'REFUND_REGISTRATION_CASE',
        $registration,$registration,'REFUND_REGISTRATION_COMPLETED','SUCCEEDED',null,null,null,
        json_encode(['schema_version'=>1,'case'=>$case,'case_sha256'=>(new RefundRegistrationJournal())->hash($case)],JSON_THROW_ON_ERROR)]);
    $plans[$version]=Projection::plan('REFUND',[['movement_uuid'=>$movement,'origin'=>12,'destination'=>null,'cents'=>$cents]],
        [12=>['idpag'=>20,'before_cents'=>$version===2?5000:3000]],$registration);
    $prepare[$version]=sprintf('55555555-5555-4555-8555-%012d',$version);
}
$service=new PendingRefundCases($db);
$check=static function(string $overall,string $first,string $second) use ($service):void {
    $case=$service->page('reader','')['cases'][0];
    $summary=$service->page('reader','',true)['cases'][0];
    if (($summary['projection_status']??null)!==$overall || count($summary)!==10 ||
        isset($summary['history']) || isset($summary['charges'])) throw new RuntimeException('Unexpected minimal closure projection');
    $history=array_column($case['history'],null,'version');
    if ($case['state']!=='COMPLETED'||$case['confirmed_cents']!==5000||$case['projection_status']!==$overall
        ||$history[2]['projection_status']!==$first||$history[3]['projection_status']!==$second
        ||str_contains(json_encode($case,JSON_THROW_ON_ERROR),'registration_id')
        ||str_contains(json_encode($case,JSON_THROW_ON_ERROR),'refund_case_id')) throw new RuntimeException('Unexpected projection status');
};
$check('REVIEW','REVIEW','REVIEW'); // No PREPARE is not a successful WEB projection.
foreach ($plans as $version=>$plan) {
    $journal->execute([$prepare[$version],'TRANSITIONAL_FUND_PROJECTION','12',$plan['operation'],
        'FUND_PROJECTION_PREPARED','PENDING',null,null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
}
$check('PENDING','PENDING','PENDING');
foreach ($plans as $version=>$plan) {
    $journal->execute([sprintf('66666666-6666-4666-8666-%012d',$version),'TRANSITIONAL_FUND_PROJECTION','12',$plan['operation'],
        'FUND_PROJECTION_ACK','APPLIED',$prepare[$version],null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
    if ($version===2) $check('PENDING','ACKNOWLEDGED','PENDING');
}
$check('ACKNOWLEDGED','ACKNOWLEDGED','ACKNOWLEDGED');
$db->exec("UPDATE pending_refund_settlement SET cents=3001 WHERE version=3");
$check('REVIEW','ACKNOWLEDGED','REVIEW');
$db->exec("UPDATE pending_refund_settlement SET cents=3000 WHERE version=3");
$db->exec("INSERT INTO pending_refund_event VALUES ('$id',0,'PARTIAL',CURRENT_DATE,'Gestió','')");
if ($service->page('reader','',true)['cases'][0]['projection_status']!=='REVIEW'
    || $service->page('reader','')['cases'][0]['projection_status']!=='REVIEW') throw new RuntimeException('Missing historical settlement accepted');
if ($service->page('unknown','')['cases']!==[]||$service->page('unknown','',true)['cases']!==[]) throw new RuntimeException('ACL or summary leak');
echo "PASS SQLite FAC044 settlement projection status, causal ACK, partials and ACL\n";
