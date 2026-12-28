<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\PendingRefundIncidentNotice as Notice;
use Prisma\Sif\Service\PendingRefundInboxSync as Sync;
use Prisma\Sif\Service\RefundRegistrationJournal;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
require dirname(__DIR__).'/src/autoload.php';

if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) { echo "SKIP PDO SQLite\n"; return; }
// SQLite exercises the real queries; strip only MySQL lock/timestamp syntax.
final class RefundProjectionFixtureDb extends PDO {
    public function __construct() {parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace([' FOR UPDATE NOWAIT',' FOR UPDATE','CURRENT_TIMESTAMP(6)'],
            ['','','CURRENT_TIMESTAMP'],$query),$options);
    }
}
$db=new RefundProjectionFixtureDb();
@$db->sqliteCreateFunction('DATEDIFF',static fn($today,$created)=>2,2);
@$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($value)=>$value,1);
$db->exec('CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY,created_at TEXT,display_json TEXT,state TEXT,
    version INTEGER,requested_cents INTEGER,authorized_cents INTEGER,confirmed_cents INTEGER,reserved_cents INTEGER)');
$db->exec('CREATE TABLE pending_refund_access(case_id TEXT,actor_id TEXT,can_manage INTEGER,can_decide INTEGER)');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,created_at TEXT,actor_name TEXT,reason TEXT,actor_id TEXT)');
$db->exec('CREATE TABLE pending_refund_settlement(case_id TEXT,version INTEGER,registration_id TEXT,uuid_payment TEXT,cents INTEGER)');
$db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,
    CORRELATION_ID TEXT,ACTION TEXT,RESULT TEXT,CAUSATION_ID TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)');

$id='11111111-1111-4111-8111-111111111111';
$display=['reference'=>'R1','dni'=>'TEST','enrollment_ids'=>[12],'charges'=>[],'invoices'=>[]];
$db->prepare("INSERT INTO pending_refund_case VALUES (?,CURRENT_DATE,?,'COMPLETED',3,5000,5000,5000,0)")
    ->execute([$id,json_encode($display,JSON_THROW_ON_ERROR)]);
// Read-only actors may see status, but never receive internal operation IDs.
$db->prepare("INSERT INTO pending_refund_access VALUES (?,'reader',0,0)")->execute([$id]);
$db->prepare("INSERT INTO pending_refund_access VALUES (?,'operator',1,1)")->execute([$id]);
$event=$db->prepare("INSERT INTO pending_refund_event VALUES (?,?,?,CURRENT_DATE,'Gestió','','operator')");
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
        'evidence'=>['amount'=>number_format($cents/100,2,'.',''),'allocations'=>[['amount'=>number_format($cents/100,2,'.',''),'source_enrollment_id'=>12]]]];
    $journal->execute([sprintf('44444444-4444-4444-8444-%012d',$version),'REFUND_REGISTRATION_CASE',
        $registration,$registration,'REFUND_REGISTRATION_COMPLETED','SUCCEEDED',null,null,null,
        json_encode(['schema_version'=>1,'case'=>$case,'case_sha256'=>(new RefundRegistrationJournal())->hash($case)],JSON_THROW_ON_ERROR)]);
    $plans[$version]=Projection::plan('REFUND',[['movement_uuid'=>$movement,'origin'=>12,'destination'=>null,'cents'=>$cents]],
        [12=>['idpag'=>20,'before_cents'=>$version===2?5000:3000]],$registration);
    $prepare[$version]=sprintf('55555555-5555-4555-8555-%012d',$version);
}
$service=new PendingRefundCases($db);
$db->exec('CREATE TABLE notification_outbox(ID INTEGER PRIMARY KEY,UUID_NOTIFICATION TEXT,RECIPIENT_TYPE TEXT,
    RECIPIENT_HASH TEXT,IDEMPOTENCY_KEY TEXT,TEMPLATE_VERSION TEXT,TEMPLATE_CODE TEXT,CORRELATION_ID TEXT,
    PAYLOAD_JSON TEXT,STATUS TEXT,NEXT_ATTEMPT_AT TEXT)');
foreach ([2=>Notice::MANAGEMENT_INTERNAL,3=>Notice::MANAGEMENT_INTERNAL,1=>Notice::CASE_INTERNAL] as $v=>$code) {
    $db->prepare("INSERT INTO notification_outbox VALUES(NULL,?,'REFUND_OPERATOR',?,?,?,?,?,?, 'PENDING',NULL)")
        ->execute([sprintf('77777777-7777-4777-8777-%012d',$v),hash('sha256','FAC044_AUTHORIZED_OPERATORS'),
            hash('sha256',"FAC044|$id|$v|intranet"),Notice::VERSION,$code,$id,
            json_encode(['case_id'=>$id,'version'=>$v,'target'=>'intranet'],JSON_THROW_ON_ERROR)]);
}
putenv('SIF_INTERNAL_SYNC_ACTOR=fixture-sync');
putenv('SIF_PENDING_REFUNDS_NOTICE_SYNC_DEV=1');
$identity=['actor_id'=>'fixture-sync','roles'=>['FAC044_SYNC']];
$run=static fn(array $cmd)=>Sync::run($db,$identity,$cmd);
$notices=static function(array $kinds,int $reviews) use($run):void {
    $page=$run(['action'=>'notice_list']);
    if (array_column($page['events'],'kind')!==$kinds || $page['review_count']!==$reviews
        || $page!==$run(['action'=>'notice_list'])) throw new RuntimeException('Unexpected effective notice sweep');
    foreach ($page['events'] as $entry) {
        if ($entry['accounts']!==['operator','reader'] || count($entry)!==6)
            throw new RuntimeException('Notice audience or data leak');
    }
};
$beforeAck=static function(int $v) use($db,$run):void {
    $uuid=sprintf('77777777-7777-4777-8777-%012d',$v);
    try {
        $run(['action'=>'notice_ack','uuid'=>$uuid,'local_id'=>1,'binding'=>str_repeat('a',64)]);
    } catch (DomainException $e) {
        if ($e->getMessage()==='Refund projection not acknowledged') return;
        throw $e;
    }
    throw new RuntimeException('ACK of undeliverable notice accepted');
};
$prior=static function(int $version,int $confirmed,bool $allowed) use($db,$service,$id):void {
    $db->beginTransaction();
    try {
        $ok=true;
        try {$service->assertPriorSettlementAcknowledged($id,['version'=>$version,'confirmed_cents'=>$confirmed]);}
        catch (DomainException) {$ok=false;}
        if ($ok!==$allowed) throw new RuntimeException('Previous settlement gate mismatch');
    } finally {$db->rollBack();}
};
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
$notices(['authorized'],2);
$prior(1,0,true); $prior(2,2000,false); $prior(3,5000,false);
$beforeAck(2);
foreach ($plans as $version=>$plan) {
    $journal->execute([$prepare[$version],'TRANSITIONAL_FUND_PROJECTION','12',$plan['operation'],
        'FUND_PROJECTION_PREPARED','PENDING',null,null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
}
$check('PENDING','PENDING','PENDING');
$notices(['authorized'],0); // Pending is not a malformed notice, later rows still reach Gestió.
$prior(2,2000,false); $beforeAck(2); $beforeAck(3);
foreach ($plans as $version=>$plan) {
    $journal->execute([sprintf('66666666-6666-4666-8666-%012d',$version),'TRANSITIONAL_FUND_PROJECTION','12',$plan['operation'],
        'FUND_PROJECTION_ACK','APPLIED',$prepare[$version],null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
    if ($version===2) {
        $check('PENDING','ACKNOWLEDGED','PENDING');
        $notices(['PARTIAL','authorized'],0);
        $prior(2,2000,true); $prior(3,5000,false); $beforeAck(3);
    }
}
$check('ACKNOWLEDGED','ACKNOWLEDGED','ACKNOWLEDGED');
$notices(['PARTIAL','COMPLETED','authorized'],0);
$prior(3,5000,true);
// A final ACK on its own is insufficient; every previous tranche is causal.
$db->exec("DELETE FROM sif_audit_event WHERE ACTION='FUND_PROJECTION_ACK' AND CAUSATION_ID='".$prepare[2]."'");
$notices(['authorized'],0);
$beforeAck(3);
$prior(3,5000,false);
$plan=$plans[2];
$journal->execute(['66666666-6666-4666-8666-000000000002','TRANSITIONAL_FUND_PROJECTION','12',$plan['operation'],
    'FUND_PROJECTION_ACK','APPLIED',$prepare[2],null,$plan['sha256'],json_encode($plan,JSON_THROW_ON_ERROR)]);
$notices(['PARTIAL','COMPLETED','authorized'],0);
$db->exec("UPDATE pending_refund_settlement SET cents=3001 WHERE version=3");
$check('REVIEW','ACKNOWLEDGED','REVIEW');
$notices(['PARTIAL','authorized'],1);
$prior(3,5000,false);
$db->exec("UPDATE pending_refund_settlement SET cents=3000 WHERE version=3");
$db->exec("INSERT INTO pending_refund_event VALUES ('$id',0,'PARTIAL',CURRENT_DATE,'Gestió','','operator')");
if ($service->page('reader','',true)['cases'][0]['projection_status']!=='REVIEW'
    || $service->page('reader','')['cases'][0]['projection_status']!=='REVIEW') throw new RuntimeException('Missing historical settlement accepted');
if ($service->page('unknown','')['cases']!==[]||$service->page('unknown','',true)['cases']!==[]) throw new RuntimeException('ACL or summary leak');
echo "PASS SQLite FAC044 settlement projection status, causal ACK, partials, notice delivery, ACL and prior-return gate\n";
