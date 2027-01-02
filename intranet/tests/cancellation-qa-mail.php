<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetCancellationQaMail.php';
require __DIR__.'/../app/IntranetCancellationCommand.php';
require __DIR__.'/../../sif/tests/cancellation-2008-notices.php';

final class Usuari {
    public function getNom(): Text { return new Text('Autor'); }
    public function getCognom(): Text { return new Text('QA'); }
    public function getDepart(): Text { return new Text('Secretaria'); }
}
function verifyMail(bool $ok): void {
    if (!$ok) throw new LogicException('Unexpected QA mail');
}
$web=new PDO('sqlite::memory:');
$web->exec("CREATE TABLE intra_course_cancellation_2008(request_id,enrollment_id INTEGER,phase,decision_json,input_hash);
    CREATE TABLE inscripcions(ID INTEGER,DNI,NOM,COGNOMS,CORREU,Grup,`INSC CURS`,ANY,MES,CURS,USUARI);
    INSERT INTO inscripcions VALUES(1,'QA','A<B','Test','alumne@example.org','A','X','2026','12','EE','qa');
    CREATE TABLE curs(ID_CURS,ID_AULA,NOM_CURS,DATAI,DATAF,ANY,MES,CURS);
    INSERT INTO curs VALUES('2026EE12',2,'Prova','2026-12-01','2099-12-31','2026','12','EE');
    CREATE TABLE aula(ID_AULA,AULA,ID_CUHO INTEGER);
    INSERT INTO aula VALUES(2,'A',3);
    CREATE TABLE rel_cuho(id_cuho INTEGER,id_hono);
    INSERT INTO rel_cuho VALUES(3,4);
    CREATE TABLE honoraris(ID,DNI_TUTOR,PERFIL);
    INSERT INTO honoraris VALUES(4,'T','tutor');
    CREATE TABLE personal(DNI,NOM,MAIL_PRISMA);
    INSERT INTO personal VALUES('T','Anna','tutor@example.org')");
$web->sqliteCreateFunction('NOW',fn()=>'2026-12-14');
$context=new ReflectionMethod(IntranetCancellationCommand::class,'mailContext');
$source=$web->query('SELECT *,USUARI AS usuari FROM inscripcions')->fetch(PDO::FETCH_ASSOC);
$sent=[];
$sink=static function($key,$target,$subject,$html) use (&$sent):bool {
    verifyMail(!isset($sent[$key]) && substr_count($html,'Autor QA')===1 && str_contains($html,'A&lt;B'));
    verifyMail(!str_contains($html,'INTERNAL') && !str_contains($html,'data-refund'));
    $tutor=str_contains($target,'TUTOR');
    verifyMail(str_contains($html,'Hola Anna,')===$tutor && str_contains($html,'alumne@example.org')!==$tutor);
    $sent[$key]=[$subject,$html];
    return true;
};
$reject=static function(array $row) use ($web,$sink):void {
    try { IntranetCancellationQaMail::prepare($web,$row); }
    catch (RuntimeException $error) { verifyMail($error->getCode()===409); return; }
    throw new LogicException('Invalid notification accepted');
};
putenv('INTRA_CANCELLATION_2008_QA=1');
foreach([true,false] as $skip) foreach([true,false] as $tutor) {
    $request='CANCEL-'.md5((int)$skip.'-'.(int)$tutor);
    $notices=['tutor_hash'=>$tutor?hash('sha256','tutor@example.org'):null];
    $mail=$context->invoke(null,$web,$source,new Usuari(),$notices);
    verifyMail(!isset($mail['CORREU']) && !isset($mail['NOM']));
    $intent=compact('skip','mail','notices')+['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'notes'=>'INTERNAL'];
    $web->prepare("INSERT INTO intra_course_cancellation_2008 VALUES(?,1,'COMPLETE',?,NULL)")->execute([$request,json_encode($intent)]);
    $db->prepare('INSERT INTO enrollment_cancellation_case VALUES(?,?,?,?,?,?,?,NULL)')->execute([
        $request,1,'ACADEMIC_APPLIED','admin','{"related_invoice_count":0,"available_funds":"0.00"}',
        '{"economic_action":"NO_RETURN","fiscal_action":"NO_FISCAL_EFFECT"}',
        json_encode(['academic'=>['recipient_hash'=>hash('sha256','alumne@example.org')]])]);
    $service->communicate($request,'admin',$skip,$notices);
    $q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
    $q->execute(['CANCELLATION|'.$request]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $reject(['RECIPIENT_HASH'=>str_repeat('f',64)]+$row);
        $reject(['STATUS'=>'SENT']+$row);
        $prepared=IntranetCancellationQaMail::prepare($web,$row);
        if ($row['RECIPIENT_TYPE']==='SECRETARIA') {
            $local=$prepared['target']==='INSCRIPCIONS'?'inscripcions':'resguard.secretaria';
            verifyMail($row['RECIPIENT_HASH']===hash('sha256',$local.'@formacio.prisma.cat'));
            $legacy=['RECIPIENT_HASH'=>hash('sha256',$local.'@prisma.cat')]+$row;
            verifyMail(IntranetCancellationQaMail::prepare($web,$legacy)===$prepared);
        }
        $sink($row['IDEMPOTENCY_KEY'],$prepared['target'],$prepared['subject'],$prepared['html']);
    }
    $key='NOTIFY|ENROLLMENT_CANCELLATION|'.$request;
    verifyMail(isset($sent[$key])===!$skip && $sent[$key.'|RESGUARD']===$sent[$key.'|INSCRIPCIONS']);
    if (!$skip) verifyMail($sent[$key]===$sent[$key.'|RESGUARD']);
    if ($tutor) verifyMail($sent[$key.'|TUTOR']===$sent[$key.'|RESGUARD_TUTOR']);
}
verifyMail(count($sent)===14);
putenv('INTRA_CANCELLATION_2008_QA=0');
$reject($row);
putenv('INTRA_CANCELLATION_2008_QA=1');
$web->exec("UPDATE inscripcions SET CORREU='changed@example.org'");
$reject($row);
$partial=IntranetCancellationModal::message($source+$mail,9000,'REFUND_PARTIAL',3000,false);
foreach (['30,00 €','60,00 €','90,00 €'] as $amount) verifyMail(str_contains($partial['body'],$amount));
echo "OK 14 QA messages from real SIF outbox rows and partial refund template\n";

foreach (['NotificationMailTransportInterface','NoviceSecretaryOutboxDeliveryGate','NotificationOutboxDeliveryService','CancellationQaWorker'] as $name) {
    require_once __DIR__.'/../../sif/src/Service/'.$name.'.php';
}
$web->exec("UPDATE inscripcions SET CORREU='alumne@example.org'");
$db->exec('ALTER TABLE notification_outbox ADD NEXT_ATTEMPT_AT;
    ALTER TABLE notification_outbox ADD SENT_AT;
    CREATE TABLE novice_secretary_decision_journal(UUID_JOURNAL,STUDENT_UUID_NOTIFICATION,SECRETARY_UUID_NOTIFICATION);
    CREATE TABLE notification_delivery_attempt(UUID_DELIVERY_ATTEMPT,UUID_NOTIFICATION,ATTEMPT_NO,CHANNEL,STATUS,
        STARTED_AT,FINISHED_AT,PROVIDER_REF,ERROR_CODE)');
$transport=new class implements Prisma\Sif\Service\NotificationMailTransportInterface {
    public int $calls=0;
    public function send(array $message,string $messageKey): string {
        verifyMail($message['to']==='qa@example.org');
        if (++$this->calls===2) throw new RuntimeException('Timeout');
        return 'QA-TEST';
    }
};
$compose=static fn(array $r)=>IntranetCancellationQaMail::prepare($web,$r);
$delivery=new Prisma\Sif\Service\NotificationOutboxDeliveryService($uuid);
$dry=new Prisma\Sif\Service\CancellationQaWorker($delivery,$compose);
$worker=new Prisma\Sif\Service\CancellationQaWorker($delivery,$compose,$transport);
$ids=$db->query("SELECT UUID_NOTIFICATION FROM notification_outbox WHERE CORRELATION_ID LIKE 'CANCELLATION|CANCEL-%'")->fetchAll(PDO::FETCH_COLUMN);
verifyMail($dry->processOne($db,$ids[0])==='READY');
verifyMail((int)$db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn()===0);
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
putenv('INTRA_CANCELLATION_2008_QA_SMTP=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.org');
verifyMail($worker->processOne($db,$ids[0])==='SENT');
verifyMail($worker->processOne($db,$ids[0])==='SENT');
verifyMail($worker->processOne($db,$ids[1])==='AMBIGUOUS_REVIEW');
verifyMail($worker->processOne($db,$ids[1])==='SENDING');
verifyMail($transport->calls===2);
$readStates=static fn(string $ref,int $id=1)=>Prisma\Sif\Repository\NotificationOutboxRepository::cancellationNoticeStates($db,$ref,$id);
$qaStates=$readStates('CANCEL-'.md5('1-1'));
verifyMail(!isset($qaStates['ALUMNE']) && in_array('SENT_QA',$qaStates,true) && in_array('SENDING',$qaStates,true));
echo "OK QA dry run, delivery, replay and ambiguous transport\n";

putenv('INTRA_CANCELLATION_2008_PAID=1');
putenv('SIF_CANCELLATION_2008_PAID=1');
$db->exec('ALTER TABLE enrollment_cancellation_case ADD UUID_CASE');
$notices=['tutor_hash'=>hash('sha256','tutor@example.org')];
$mail=$context->invoke(null,$web,$source,new Usuari(),$notices);
foreach (['KEEP'=>0,'REFUND_PARTIAL'=>3000,'REFUND_TOTAL'=>9000,'REVIEW'=>0,'RETAINED'=>0] as $variant=>$refund) {
    $request='CANCEL-'.md5($variant);
    $choice=$variant==='RETAINED'?'KEEP':$variant;
    $hold=$choice==='REVIEW'?9000:0;
    $keep=9000-$hold-$refund;
    $skip=$choice==='REVIEW';
    $intent=compact('mail','notices','choice','refund','keep','hold','skip')+['paid'=>9000];
    $digest=hash('sha256',json_encode($intent));
    $web->prepare("INSERT INTO intra_course_cancellation_2008 VALUES(?,1,'COMPLETE',?,?)")
        ->execute([$request,json_encode($intent),$digest]);
    $dec=compact('refund','hold','keep','skip')+$notices+['mode'=>'INTRA_2008','paid'=>9000,'economic_action'=>$choice,
        'fiscal_action'=>'RECTIFICATION_COMPLETED','input_hash'=>$digest];
    if ($variant==='RETAINED') {
        $dec['fiscal_action']='NO_FISCAL_EFFECT';
        $dec+=['obligation_disposition'=>'RETAINED','protected_cents'=>9000,'price_cents'=>9000];
    }
    $db->prepare('INSERT INTO enrollment_cancellation_case VALUES(?,?,?,?,?,?,?,NULL,?)')->execute([
        $request,1,'ACADEMIC_APPLIED','admin','{"related_invoice_count":2,"available_funds":"90.00"}',
        json_encode($dec),json_encode(['reservation_id'=>$choice==='KEEP'?null:'test','refund_confirmed'=>false,
            'academic'=>['recipient_hash'=>hash('sha256','alumne@example.org')]]),'test']);
    $service->communicate($request,'admin',$skip,$notices);
    $q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
    $q->execute(['CANCELLATION|'.$request]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    verifyMail(count($rows)===($skip?4:5));
    foreach ($rows as $item) {
        $message=IntranetCancellationQaMail::prepare($web,$item,$db);
        if ($variant==='RETAINED' && $message['target']==='ALUMNE') {
            $reject($item);
            $bad=['protected_cents'=>100]+$dec;
            $db->prepare('UPDATE enrollment_cancellation_case SET DECISION_JSON=? WHERE REQUEST_ID=?')->execute([json_encode($bad),$request]);
            try { IntranetCancellationQaMail::prepare($web,$item,$db); throw new LogicException('Unverified retention accepted'); }
            catch (RuntimeException $error) { verifyMail($error->getCode()===409); }
            $db->prepare('UPDATE enrollment_cancellation_case SET DECISION_JSON=? WHERE REQUEST_ID=?')->execute([json_encode($dec),$request]);
        }
        if (str_contains($message['target'],'TUTOR')) {
            verifyMail(!str_contains($message['html'],'€') && !str_contains($item['PAYLOAD_JSON'],$choice));
        } elseif ($choice==='REFUND_PARTIAL') {
            verifyMail(str_contains($message['html'],'60,00 €') && str_contains($message['html'],'30,00 €'));
        }
    }
    $web->prepare('UPDATE intra_course_cancellation_2008 SET input_hash=? WHERE request_id=?')->execute([str_repeat('a',64),$request]);
    $reject($rows[0]);
}
echo "OK paid cancellation notifications and binding\n";

foreach (['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'] as $fiscal) {
    $request='CANCEL-'.md5('unpaid-'.$fiscal);
    $choice='NO_PAYMENT';$refund=$hold=$keep=$paid=0;$skip=false;
    $intent=compact('mail','notices','choice','refund','keep','hold','skip','paid');
    $digest=hash('sha256',json_encode($intent));
    $web->prepare("INSERT INTO intra_course_cancellation_2008 VALUES(?,1,'COMPLETE',?,?)")
        ->execute([$request,json_encode($intent),$digest]);
    $dec=compact('refund','hold','keep','skip','paid')+$notices+['mode'=>'INTRA_2008','economic_action'=>$choice,
        'fiscal_action'=>$fiscal,'obligation_disposition'=>'UNCHANGED','input_hash'=>$digest];
    $db->prepare('INSERT INTO enrollment_cancellation_case VALUES(?,?,?,?,?,?,?,NULL,?)')->execute([
        $request,1,'ACADEMIC_APPLIED','admin','{"related_invoice_count":1,"available_funds":"0.00"}',
        json_encode($dec),json_encode(['reservation_id'=>null,'refund_confirmed'=>false,
            'academic'=>['recipient_hash'=>hash('sha256','alumne@example.org')]]),'test']);
    $service->communicate($request,'admin',$skip,$notices);
    $q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
    $q->execute(['CANCELLATION|'.$request]);
    $rows=$q->fetchAll(PDO::FETCH_ASSOC);
    verifyMail(count($rows)===5);
    foreach ($rows as $item) verifyMail(is_string($compose($item)['html']));
    putenv('INTRA_CANCELLATION_2008_PAID=0');
    $reject($rows[0]);
    putenv('INTRA_CANCELLATION_2008_PAID=1');
}
echo "OK unpaid invoice notifications with signed binding\n";

// PRE uses the original recipient and the same durable claim. No network transport.
foreach (['SIF_ENV=preproduction','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=1',
    'SIF_CANCELLATION_2008_PAID=1','SIF_NOTIFICATION_ALLOW_PRODUCTION=0'] as $setting) putenv($setting);
$db->sqliteCreateFunction('DATABASE',fn()=>'sif_pre');
$web->sqliteCreateFunction('DATABASE',fn()=>'web_pre');
$preCompose=static fn(array $r)=>IntranetCancellationQaMail::preparePre($web,$r,$db);
$preTransport=new class implements Prisma\Sif\Service\NotificationMailTransportInterface {
    public array $sent=[];
    public function send(array $message,string $key):string {
        verifyMail(!isset($this->sent[$key]) && !str_starts_with($message['subject'],'['));
        $this->sent[$key]=$message['to'];
        return 'PRE-FIXTURE';
    }
};
$preWorker=new Prisma\Sif\Service\CancellationQaWorker($delivery,$preCompose,$preTransport,true);
$preDry=new Prisma\Sif\Service\CancellationQaWorker($delivery,$preCompose,null,true);
foreach ($rows as $item) {
    try {$preCompose($item);throw new LogicException('DEV notice accepted');} catch (RuntimeException $e) {verifyMail($e->getCode()===409);}
}
$request='CANCEL-'.md5('pre-withdrawal');
$web->prepare("INSERT INTO intra_course_cancellation_2008 VALUES(?,1,'COMPLETE',?,?)")
    ->execute([$request,json_encode($intent),$digest]);
$db->prepare('INSERT INTO enrollment_cancellation_case VALUES(?,?,?,?,?,?,?,NULL,?)')->execute([
    $request,1,'ACADEMIC_APPLIED','admin','{"related_invoice_count":1,"available_funds":"0.00"}',
    json_encode($dec),json_encode(['reservation_id'=>null,'refund_confirmed'=>false,
        'academic'=>['recipient_hash'=>hash('sha256','alumne@example.org')]]),'pre-test']);
$service->communicate($request,'admin',false,$notices);
$q=$db->prepare('SELECT * FROM notification_outbox WHERE CORRELATION_ID=?');
$q->execute(['CANCELLATION|'.$request]);
$states=$readStates($request);
verifyMail(count($states)===5 && array_unique(array_values($states))===['PENDING']);
verifyMail($readStates($request,2)===[]);
$preIds=[];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $item) {
    $payload=json_decode($item['PAYLOAD_JSON'],true);
    verifyMail($payload['environment']==='preproduction');
    $preIds[$payload['destination']??'ALUMNE']=$item['UUID_NOTIFICATION'];
    verifyMail($preDry->processOne($db,$item['UUID_NOTIFICATION'])==='READY');
}
try {$preWorker->processOne($db,$preIds['ALUMNE']);throw new RuntimeException('Unexpected delivery');}
catch (LogicException $e) {verifyMail($e->getMessage()==='PRE cancellation delivery unavailable');}
verifyMail(!$preTransport->sent);
putenv('SIF_ENV=production');
verifyMail($readStates($request)===[]);
try {$preDry->processOne($db,$preIds['ALUMNE']);throw new RuntimeException('Unexpected PROD access');}
catch (LogicException $e) {verifyMail($e->getMessage()==='PRE cancellation delivery unavailable');}
putenv('SIF_ENV=preproduction');
$web->sqliteCreateFunction('DATABASE',fn()=>'web_dev');
try {$preDry->processOne($db,$preIds['ALUMNE']);throw new LogicException('Mixed WEB accepted');}
catch (RuntimeException $e) {verifyMail($e->getMessage()==='CRON_DATABASE_MISMATCH');}
$web->sqliteCreateFunction('DATABASE',fn()=>'web_pre');
putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
$web->exec("UPDATE personal SET MAIL_PRISMA='different@example.org'");
try {$preWorker->processOne($db,$preIds['TUTOR']);throw new LogicException('Tutor drift accepted');}
catch (RuntimeException $e) {verifyMail($e->getCode()===409);}
$web->exec("UPDATE personal SET MAIL_PRISMA='tutor@example.org'");
foreach ($preIds as $target=>$id) {
    verifyMail($preWorker->processOne($db,$id)==='SENT');
    verifyMail($preWorker->processOne($db,$id)==='SENT');
    verifyMail(end($preTransport->sent)===match($target){
        'TUTOR'=>'tutor@example.org','ALUMNE'=>'alumne@example.org',
        'RESGUARD','RESGUARD_TUTOR'=>'resguard.secretaria@formacio.prisma.cat',
        'INSCRIPCIONS'=>'inscripcions@formacio.prisma.cat'
    });
}
verifyMail(count($preTransport->sent)===5);
$states=$readStates($request);
verifyMail(count($states)===5 && array_unique(array_values($states))===['SENT']);
echo "OK PRE dry run, recipient checks, tutor drift, delivery and replay\n";

// Exercise the actual pending selector, including unacknowledged specialist cases.
$db->sqliteCreateFunction('JSON_UNQUOTE',fn($s)=>$s);
$db->sqliteCreateFunction('CONCAT',fn($a,$b)=>$a.$b);
$db->exec("ALTER TABLE enrollment_cancellation_case ADD CORRELATION_ID;
    UPDATE enrollment_cancellation_case SET CORRELATION_ID='CANCELLATION|'||REQUEST_ID;
    ATTACH DATABASE ':memory:' AS information_schema;
    CREATE TABLE information_schema.TABLES(TABLE_SCHEMA,TABLE_NAME);
    INSERT INTO information_schema.TABLES VALUES('sif_pre','individual_specialist_cancellation');
    CREATE TABLE individual_specialist_cancellation(enrollment_id INTEGER,approval_json,approval_hash,ack_json)");
$web->exec("ALTER TABLE inscripcions ADD QUI_BAIXA;
    ALTER TABLE inscripcions ADD MOTIU_BAIXA;
    UPDATE inscripcions SET QUI_BAIXA='fixture',MOTIU_BAIXA='Calendari'");
$approval=['binding'=>['enrollment_id'=>1,'actor'=>'fixture'],'request'=>'SPECIALIST-'.str_repeat('a',32),
    'intent'=>['skip'=>true,'reason'=>'Calendari'],'identity'=>['CORREU'=>'alumne@example.org'],
    'notice'=>compact('mail','notices')];
$json=json_encode($approval,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
$hash=hash('sha256',$json);
$db->prepare('INSERT INTO individual_specialist_cancellation VALUES(1,?,?,NULL)')->execute([$json,$hash]);
$db->beginTransaction();
Prisma\Sif\Service\IndividualSpecialistCancellationNotices::enqueue($db,$approval,$hash,
    ['legacy_status'=>'CANCELLED','moodle_status'=>'REVOKED']);
$db->commit();
verifyMail($preDry->processPending($db)['selected']===0);
$db->exec("UPDATE individual_specialist_cancellation SET ack_json='[]'");
verifyMail($preDry->processPending($db)===['selected'=>4,'counts'=>['READY'=>4]]);
verifyMail($preWorker->processPending($db)===['selected'=>4,'counts'=>['SENT'=>4]]);
verifyMail($preWorker->processPending($db)['selected']===0);
verifyMail(count($preTransport->sent)===9);
$states=$readStates($approval['request']);
verifyMail(count($states)===4 && array_unique(array_values($states))===['SENT']);
echo "OK PRE specialist suppression, ACK, batch delivery and replay\n";
