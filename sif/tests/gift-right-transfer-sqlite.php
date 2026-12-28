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
// The generic FAC044 transaction must exclude each native owner at both boundaries.
foreach (['beginTransaction','commit'] as $boundary) {
    $guards=array_values(array_filter(explode("\n",$api),static fn($line)=>str_contains($line,'$db->'.$boundary.'()')));
    check(count($guards)===1);
    $condition=explode('$db->',$guards[0],2)[0];
    foreach (['walletTransfer','walletMulti','usocInvoice','giftRight','giftStage'] as $owner) {
        check(str_contains($condition,'!$'.$owner.' &&'));
    }
}
// Native REGAL staging journal is durable before academic publication.
$stageClass=\Prisma\Sif\Service\GiftRightCourseChange::class;
$stageCmd=['action'=>'preview_gift_course_change','selected'=>['id'=>42,'dni'=>'TEST'],'edition'=>['2027','03','TEST'],'request_id'=>u(51)];
check($stageClass::command($stageCmd)===['preview_gift_course_change',u(51),42,'TEST',['2027','03','TEST'],null]);
foreach([$stageCmd+['amount_cents'=>500],$stageCmd+['counterpart'=>43],array_replace($stageCmd,['edition'=>['2027','13','TEST']]),array_replace($stageCmd,['action'=>'confirm_gift_course_change'])] as $bad)reject(fn()=>$stageClass::command($bad));
$ss=db();$ss->exec($s->query("SELECT sql FROM sqlite_master WHERE name='sif_audit_event'")->fetchColumn());
$stageScope=['schema'=>'GIFT_ACADEMIC_CHANGE_V1','request'=>u(51),'actor'=>'admin','gift'=>9,'entitlement'=>u(2),
    'origin'=>42,'old_idpag'=>101,'edition'=>['2027','03','TEST'],'source_hash'=>str_repeat('d',64),
    'previous_ack'=>null,'scope_hash'=>str_repeat('e',64)];
$ss->beginTransaction();$stage=$stageClass::prepare($ss,$stageScope,102,$scope['approval_hash']);$ss->commit();
check($stageClass::byRequest($ss,u(51))===$stage);
check($stageClass::pending($ss,9,Journal::read($ss,9,42,u(2)))===$stage);
check($stageClass::byRequest($ss,u(52))===null);
$ss->beginTransaction();$stageClass::prepare($ss,array_replace($stageScope,['request'=>u(52)]),103,$scope['approval_hash']);
reject(fn()=>$stageClass::pending($ss,9,Journal::read($ss,9,42,u(2))));$ss->rollBack();
$rightScope=array_replace($scope,['request'=>u(51)]);
$ss->beginTransaction();$x=Journal::append($ss,$rightScope,'PREPARED',null);$ss->commit();
check($stageClass::pending($ss,9,Journal::read($ss,9,42,u(2)))===$stage);
$ss->beginTransaction();Journal::append($ss,$rightScope,'ACKNOWLEDGED',$x);$ss->commit();
check($stageClass::pending($ss,9,Journal::read($ss,9,42,u(2)))===null);
// Actual INSERT/UPDATE/journal SQL on a transactional fixture, including
// rollback after a conflict. The production engine guard is never bypassed.
$ww=db();
if(method_exists($ww,'createFunction'))$ww->createFunction('NOW',fn()=>'2026-12-27 12:00:00',0);
else $ww->sqliteCreateFunction('NOW',fn()=>'2026-12-27 12:00:00',0);
$ww->exec("CREATE TABLE inscripcions(ID INTEGER PRIMARY KEY AUTOINCREMENT,IDPAG INTEGER,ANY TEXT,MES TEXT,CURS TEXT,DATA_INSC TEXT,
    NOM TEXT,COGNOMS TEXT,CORREU TEXT,DNI TEXT,TIPUS_DOCUMENT TEXT,PAIS_EMISSOR_DOCUMENT TEXT,ADRECA TEXT,Codi_Postal TEXT,Poblacio TEXT,PERFIL TEXT,
    Titulacio TEXT,TELEFON TEXT,A_PAGAR NUMERIC,FRACCIO NUMERIC,PAGAMENT NUMERIC,`DATA PAG` TEXT,FACTURA_RELACIONADA TEXT,`INSC CURS` TEXT,TIPUS_INSC TEXT,
    OBSERVACIONS TEXT,COMENTARIS TEXT,pag_observacions TEXT,FRACCIONAT INTEGER,usuari TEXT,INSC_MAILING TEXT,CONEGUT TEXT,TIPUS_DESC TEXT,VALID_DESC TEXT,
    PERENNE TEXT,GENERAT INTEGER,DATA_BAIXA TEXT,QUI_BAIXA TEXT,MOTIU_BAIXA TEXT);
    INSERT INTO inscripcions(ID,IDPAG,ANY,MES,CURS,NOM,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,A_PAGAR,FRACCIO,PAGAMENT,FACTURA_RELACIONADA,`INSC CURS`,TIPUS_INSC,OBSERVACIONS,pag_observacions,FRACCIONAT,PERENNE,GENERAT)
    VALUES(42,101,'2026','12','OLD','Student','12345678Z','DNI','ES',0,0,0,'FACT-9','0','R','CURS REGAL','GIFT-TEST',0,'0',0);
    CREATE TABLE intra_course_change_2007(source_id INTEGER UNIQUE,request_hash TEXT,snapshot_hash TEXT,actor TEXT,old_idpag INTEGER,new_idpag INTEGER,phase TEXT,moodle_plan TEXT,target_id INTEGER)");
$method=new ReflectionMethod($stageClass,'publishRows');
$ww->beginTransaction();$dest=$method->invoke(null,$ww,$stage);
check($dest===43);check($ww->query("SELECT `INSC CURS` FROM inscripcions WHERE ID=42")->fetchColumn()==='C');$ww->rollBack();
check((int)$ww->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn()===1);
check((int)$ww->query('SELECT COUNT(*) FROM intra_course_change_2007')->fetchColumn()===0);
$ww->beginTransaction();$dest=$method->invoke(null,$ww,$stage);$ww->commit();
check($dest===43);
check($ww->query("SELECT IDPAG||':'||CURS||':'||pag_observacions||':'||FACTURA_RELACIONADA FROM inscripcions WHERE ID=43")->fetchColumn()==='102:TEST:GIFT-TEST:FACT-9');
check($ww->query("SELECT phase||':'||target_id FROM intra_course_change_2007")->fetchColumn()==='COMPLETE:43');
$ww->beginTransaction();reject(fn()=>$method->invoke(null,$ww,$stage));$ww->rollBack();
check((int)$ww->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn()===2);
// V2 tests execute actual DML with a SQLite dialect fixture. Commit each
// boundary independently to model interrupted nontransactional publication;
// this is not a physical MyISAM or Moodle integration test.
final class RegalAcademicFixture extends PDO {
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace([' FOR UPDATE','DATABASE()','BINARY '],['',"'web_dev'",''],$sql),$options);
    }
}
$vv=new RegalAcademicFixture('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if(method_exists($vv,'createFunction'))$vv->createFunction('NOW',fn()=>'2026-12-27 12:00:00',0);
else @$vv->sqliteCreateFunction('NOW',fn()=>'2026-12-27 12:00:00',0);
$vv->exec("ATTACH DATABASE ':memory:' AS information_schema;CREATE TABLE information_schema.TABLES(TABLE_SCHEMA TEXT,TABLE_NAME TEXT,ENGINE TEXT);
    INSERT INTO information_schema.TABLES VALUES('web_dev','inscripcions','MyISAM'),('web_dev','intra_course_change_2007','InnoDB')");
foreach(['inscripcions','intra_course_change_2007'] as $table)$vv->exec($ww->query("SELECT sql FROM sqlite_master WHERE name='$table'")->fetchColumn());
foreach(['CERTIFICAT','ENTITAT','USOC_PAYMENT_MODEL','Grup'] as $col)$vv->exec("ALTER TABLE inscripcions ADD COLUMN $col TEXT");
$vv->exec("ALTER TABLE intra_course_change_2007 ADD COLUMN paid_moodle TEXT;
    INSERT INTO inscripcions(ID,IDPAG,ANY,MES,CURS,DATA_INSC,NOM,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,A_PAGAR,FRACCIO,PAGAMENT,FACTURA_RELACIONADA,
        `INSC CURS`,TIPUS_INSC,OBSERVACIONS,pag_observacions,FRACCIONAT,PERENNE,GENERAT,Grup,usuari)
    VALUES(42,101,'2026','12','OLD','2026-10-01','Student','12345678Z','DNI','ES',0,0,0,'FACT-9','1','R','CURS REGAL','GIFT-TEST',0,'1',0,'A','student')");
$rc=\Prisma\Sif\Service\GiftRightAcademicRecovery::class;
$src=$stageClass::source($vv,42,'12345678Z');
$membership=['membership'=>10,'assignment'=>11,'student'=>12,'course'=>13,'enrol'=>'manual','shortname'=>'student','component'=>'','deleted'=>0];
$plan=[['CURRENT','2026OLD12A',$membership],['OLD','OLD',array_replace($membership,['membership'=>20,'assignment'=>21,'course'=>23])]];
$academic=$rc::academic($src,$plan);check($rc::validAcademic($academic));check(count($academic['plan'])===2);
reject(fn()=>$rc::academic($src,[$plan[0]]));reject(fn()=>$rc::academic($src,array_reverse($plan)));
$v2=array_replace($stage,['schema'=>'GIFT_ACADEMIC_CHANGE_V2','request'=>u(71),'source_hash'=>Digest::digest($src)])+['academic'=>$academic];
$vv->beginTransaction();$rc::ensureJob($vv,$v2);$vv->commit();
$vv->beginTransaction();check($rc::job($vv,$v2)['phase']==='PAY_PENDING');$rc::ensureJob($vv,$v2);$vv->commit();
$close=new ReflectionMethod($rc,'closeRow');$insert=new ReflectionMethod($rc,'insertRow');
// Interrupted after source CAS, before destination creation.
$vv->beginTransaction();check($close->invoke(null,$vv,$v2,$src)===1);$vv->commit();
$closed=$stageClass::source($vv,42,'12345678Z');
check($closed['state']==='C');check($rc::original($closed,$v2)===$src);
$vv->beginTransaction();$rc::closeVerified($vv,$v2,$closed);check($rc::reserved($vv,$v2,$closed)===null);$vv->commit();
// Interrupted after destination INSERT, before job target CAS.
$vv->beginTransaction();check($insert->invoke(null,$vv,$v2)===1);$vv->commit();
$vv->beginTransaction();check($rc::reserved($vv,$v2,$closed)===43);
check($rc::publish($vv,$v2,$closed)===43);$vv->commit();
check((int)$vv->query('SELECT COUNT(*) FROM inscripcions')->fetchColumn()===2);
$vv->beginTransaction();check($rc::completed($vv,$v2,'12345678Z',true)===43);
reject(fn()=>$rc::completed($vv,$v2,'12345678Z'));$vv->commit();
$proof=$rc::checkpoint($v2,43);$vv->prepare("UPDATE intra_course_change_2007 SET phase='COMPLETE',paid_moodle=?")->execute([json_encode($proof)]);
$vv->beginTransaction();check($rc::completed($vv,$v2,'12345678Z')===43);$vv->commit();
$vv->exec("UPDATE intra_course_change_2007 SET paid_moodle='{}'");
$vv->beginTransaction();reject(fn()=>$rc::completed($vv,$v2,'12345678Z'));$vv->rollBack();
$vv->prepare("UPDATE intra_course_change_2007 SET paid_moodle=?")->execute([json_encode($proof)]);
$vv->exec("UPDATE inscripcions SET MOTIU_BAIXA='Other operation' WHERE ID=42");
$vv->beginTransaction();reject(fn()=>$rc::completed($vv,$v2,'12345678Z'));$vv->rollBack();
$ss2=db();$ss2->exec($s->query("SELECT sql FROM sqlite_master WHERE name='sif_audit_event'")->fetchColumn());
$ss2->beginTransaction();$st2=$stageClass::prepare($ss2,array_diff_key($v2,['idpag'=>true,'approval_hash'=>true]),102,$v2['approval_hash']);$ss2->commit();
check(Digest::digest($stageClass::byRequest($ss2,u(71)))===Digest::digest($st2));
check($stageClass::command($stageCmd+['academic_plan'=>$plan])[6]===$plan);
reject(fn()=>$stageClass::command(array_replace($stageCmd,['action'=>'recover_gift_course_change','academic_plan'=>$plan])));
echo "OK gift right transfer journal, CAS, recovery and signed scope: $n assertions\n";
