<?php
declare(strict_types=1);

use Prisma\Sif\Repository\GiftRightTransferJournal as Journal;
use Prisma\Sif\Service\GiftRightTransfer as Transfer;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Digest;
require dirname(__DIR__).'/src/autoload.php';

$n=0;
function check(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected gift right assertion '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException|JsonException $e){check(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $n):string{return sprintf('10000000-0000-4000-8000-%012d',$n);}
function db():PDO{
    return new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
$s=db();$w=db();
$s->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT UNIQUE,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,
ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,ACTOR_ID TEXT,
ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)');
$w->exec("CREATE TABLE regal(ID INTEGER PRIMARY KEY,CODI TEXT,USAT INTEGER);INSERT INTO regal VALUES(9,'GIFT-TEST',42)");
$s->exec("CREATE TABLE commercial_entitlement(UUID TEXT,CONSUMED_UUID_OPERATION TEXT); INSERT INTO commercial_entitlement VALUES('right','original')");
$s->exec("CREATE TABLE enrollment_fund_movement(UUID TEXT,IMPORT TEXT);INSERT INTO enrollment_fund_movement VALUES('compensation','100.00')");
$scope=['schema'=>'GIFT_RIGHT_TRANSFER_V1','request'=>u(1),'actor'=>'admin','gift'=>9,'entitlement'=>u(2),'redemption'=>u(3),
    'movement'=>u(4),'original'=>42,'origin'=>42,'target'=>43,'code_hash'=>hash('sha256','GIFT-TEST'),
    'identity_hash'=>str_repeat('a',64),'previous_ack'=>null,'approval_hash'=>str_repeat('b',64),'scope_hash'=>str_repeat('c',64)];
$original=Journal::read($s,9,42,u(2));check($original['current']===42&&$original['pending']===null);
$s->beginTransaction();$prepare=Journal::append($s,$scope,'PREPARED',null);$s->commit();
$pending=Journal::read($s,9,42,u(2));check($pending['current']===42&&$pending['last_ack']===null&&$pending['pending']['id']===$prepare);
$view=['scope'=>$scope,'existing'=>$pending['requests'][u(1)],'used'=>42,'code'=>'GIFT-TEST'];
// Actual WEB CAS; PREPARE survives a crash/cancel before ACK.
$w->beginTransaction();Transfer::project($w,$view);$w->commit();
check((int)$w->query('SELECT USAT FROM regal')->fetchColumn()===43);
check(Journal::read($s,9,42,u(2))['pending']!==null);
$w->beginTransaction();Transfer::project($w,array_replace($view,['used'=>43]));$w->commit();
check((int)$w->query('SELECT USAT FROM regal')->fetchColumn()===43);
$w->beginTransaction();reject(fn()=>Transfer::project($w,$view));$w->rollBack();
$s->beginTransaction();$ack=Journal::append($s,$scope,'ACKNOWLEDGED',$prepare);$s->commit();
$done=Journal::read($s,9,42,u(2));check($done['current']===43&&$done['pending']===null&&$done['last_ack']===$ack);
check($done['requests'][u(1)]['ack']===$ack);
check($s->query('SELECT CONSUMED_UUID_OPERATION FROM commercial_entitlement')->fetchColumn()==='original');
check($s->query('SELECT IMPORT FROM enrollment_fund_movement')->fetchColumn()==='100.00');
$cols='UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,RESOURCE_ID,SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_ID,AFTER_HASH,CHANGESET_JSON';
$events=$s->query("SELECT $cols FROM sif_audit_event ORDER BY ID")->fetchAll(PDO::FETCH_ASSOC);
reject(fn()=>Journal::decode([$events[1]],9,42,u(2)));
reject(fn()=>Journal::decode([$events[0],array_replace($events[1],['CAUSATION_ID'=>u(9)])],9,42,u(2)));
reject(fn()=>Journal::decode([$events[0],array_replace($events[1],['AFTER_HASH'=>str_repeat('0',64)])],9,42,u(2)));
reject(fn()=>Journal::decode([$events[0],$events[0]],9,42,u(2)));
reject(fn()=>Journal::decode($events,9,42,u(5)));
$next=array_replace($scope,['request'=>u(6),'origin'=>43,'target'=>44,'previous_ack'=>$ack,'approval_hash'=>str_repeat('d',64)]);
$s->beginTransaction();$p2=Journal::append($s,$next,'PREPARED',$ack);$s->commit();
$w->beginTransaction();Transfer::project($w,['scope'=>$next,'existing'=>Journal::read($s,9,42,u(2))['requests'][u(6)],'used'=>43,'code'=>'GIFT-TEST']);$w->commit();
$s->beginTransaction();$a2=Journal::append($s,$next,'ACKNOWLEDGED',$p2);$s->commit();
check(Journal::read($s,9,42,u(2))['current']===44);
$cycle=array_replace($next,['request'=>u(8),'origin'=>44,'target'=>42,'previous_ack'=>$a2]);
$s->beginTransaction();Journal::append($s,$cycle,'PREPARED',$a2);reject(fn()=>Journal::read($s,9,42,u(2)));$s->rollBack();
$cmd=['action'=>'preview_gift_right_transfer','selected'=>['id'=>42,'dni'=>'TEST'],'counterpart'=>43,'request_id'=>u(1)];
check(Transfer::command($cmd)===['preview_gift_right_transfer',u(1),42,43,'TEST',null]);
foreach([$cmd+['amount_cents'=>500],$cmd+['gift_id'=>9],array_replace($cmd,['counterpart'=>42]),array_replace($cmd,['action'=>'confirm_gift_right_transfer']),array_replace($cmd,['request_id'=>'../file'])] as $bad)reject(fn()=>Transfer::command($bad));
$approval=['schema'=>'FAC044_GIFT_RIGHT_APPROVAL_V1','request'=>u(1),'actor'=>'admin','scope_hash'=>$scope['scope_hash'],
    'action'=>'ACADEMIC_RIGHT_ONLY','approval_ref'=>'independent-review','valid_from'=>'2026-12-27 00:00:00.000000','valid_until'=>'2026-12-28 00:00:00.000000'];
check(Transfer::approval($approval,$scope,'2026-12-27 12:00:00.000000')===$approval);
reject(fn()=>Transfer::approval($approval,$scope,'2026-12-28 00:00:00.000000'));
reject(fn()=>Transfer::approval(array_replace($approval,['scope_hash'=>str_repeat('f',64)]),$scope,'2026-12-27 12:00:00.000000'));
reject(fn()=>Transfer::approval(array_replace($approval,['action'=>'CASH_TRANSFER']),$scope,'2026-12-27 12:00:00.000000'));
$a=['DATA_INSC'=>'2025-01-01','DATA_BAIXA'=>'2025-03-01','state'=>'C'];$b=['DATA_INSC'=>'2025-03-01','state'=>'R'];
check(Transfer::historicalStage($a,$b));check(!Transfer::historicalStage($a,array_replace($b,['DATA_INSC'=>'2025-02-01'])));
check(!Transfer::historicalStage(array_replace($a,['DATA_BAIXA'=>'0000-00-00']),$b));
check(!Transfer::historicalStage(array_replace($a,['state'=>'1']),$b));
// Reader accepts only the actual acknowledged new right, never the
// economic/cancellation VERIFIED permission at the new enrollment.
$rs=db();$rw=db();
$rs->exec($s->query("SELECT sql FROM sqlite_master WHERE name='sif_audit_event'")->fetchColumn());
$rs->exec("CREATE TABLE commercial_entitlement(UUID_ENTITLEMENT TEXT,ENTITLEMENT_TYPE TEXT,CODE_HASH TEXT,STATUS TEXT,
    CONSUMED_AT TEXT,ORIGIN_UUID_OPERATION TEXT,CONSUMED_UUID_OPERATION TEXT,HOLDER_PARTY_KEY TEXT);
    CREATE TABLE commercial_operation(UUID_OPERATION TEXT,OPERATION_TYPE TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,STATUS TEXT,
    CLASSIFICATION TEXT,CLASSIFICATION_REASON TEXT);
    CREATE TABLE commercial_operation_party(UUID_OPERATION TEXT,PARTY_ROLE TEXT,PARTY_KEY TEXT,NIF_CIF TEXT,SNAPSHOT_JSON TEXT);
    CREATE TABLE commercial_entitlement_event(UUID_ENTITLEMENT TEXT,UUID_OPERATION TEXT,ACTION TEXT,RESULT TEXT,TO_STATUS TEXT);");
$rw->exec("CREATE TABLE inscripcions(ID INTEGER,DNI TEXT,TIPUS_INSC TEXT,TIPUS_DOCUMENT TEXT,PAIS_EMISSOR_DOCUMENT TEXT);
    INSERT INTO inscripcions VALUES(42,'12345678Z','R','DNI','ES'),(43,'12345678Z','R','DNI','ES');
    CREATE TABLE regal(ID INTEGER,CODI TEXT,USAT INTEGER);INSERT INTO regal VALUES(9,'GIFT-TEST',42)");
$doc=\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::fromRow(['DNI'=>'12345678Z','TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']);
$holder=\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::newPartyKey($doc);
$rs->prepare('INSERT INTO commercial_entitlement VALUES(?,?,?,?,?,?,?,?)')->execute([u(2),'GIFT',$scope['code_hash'],'CONSUMED','2026-01-01',u(20),u(3),$holder]);
$rs->prepare('INSERT INTO commercial_operation VALUES(?,?,?,?,?,?,?)')->execute([u(20),'GIFT_PURCHASE','REGAL','9','COMPLETED','BILLABLE','GIFT_PURCHASE']);
$rs->prepare('INSERT INTO commercial_operation VALUES(?,?,?,?,?,?,?)')->execute([u(3),'ENROLLMENT','INSCRIPCIO','42','COMPLETED','NON_BILLABLE','GIFT_REDEMPTION']);
$rs->prepare('INSERT INTO commercial_operation_party VALUES(?,?,?,?,?)')->execute([u(3),'PARTICIPANT',$holder,'12345678Z',
    json_encode(['document_identity'=>\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::snapshot($doc)])]);
$rs->prepare('INSERT INTO commercial_entitlement_event VALUES(?,?,?,?,?)')->execute([u(2),u(3),'CONSUME','SUCCESS','CONSUMED']);
$reader=new \Prisma\Sif\Repository\GiftRedemptionEvidenceReader();
check($reader->read($rw,$rs,42,9)===$reader::VERIFIED);
$readScope=array_replace($scope,['identity_hash'=>hash('sha256',\Prisma\Sif\Service\GiftRedemptionDocumentIdentity::verificationKey($doc))]);
$rs->beginTransaction();$prep=Journal::append($rs,$readScope,'PREPARED',null);$rs->commit();
check($reader->read($rw,$rs,42,9)===$reader::CHANGE_UNVERIFIED);
$rw->exec('UPDATE regal SET USAT=43');
check($reader->read($rw,$rs,43,9)===$reader::CHANGE_UNVERIFIED);
$rs->beginTransaction();Journal::append($rs,$readScope,'ACKNOWLEDGED',$prep);$rs->commit();
check($reader->read($rw,$rs,43,9)===$reader::RIGHT_TRANSFERRED);
check($reader->read($rw,$rs,42,null)===$reader::RIGHT_MOVED);
$rw->exec("UPDATE inscripcions SET DNI='99999999R' WHERE ID=43");
check($reader->read($rw,$rs,43,9)===$reader::CHANGE_UNVERIFIED);
$api=file_get_contents(dirname(__DIR__).'/public/api/payments/pending-refunds.php');
check(substr_count($api,'!$walletTransfer && !$giftRight &&')===2);
echo "OK gift right transfer journal, CAS, recovery and signed scope: $n assertions\n";
