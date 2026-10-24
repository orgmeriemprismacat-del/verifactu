<?php
/** Isolated MySQL integration: canonical owner service, no fake payment writer. */
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\{Uc130CourseCheckoutConsumer,Uc130CourseCheckoutContext,RedsysCoursePaymentIntentService,
    RedsysPaymentIntentService,RedsysDsOrderGenerator,CoursePaymentCommercialStager,Uc130BillingConsentService};
use Prisma\Sif\Repository\{LegacyCourseSnapshotRepository,RedsysPaymentIntentRepository};
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\MigrationRunner;
if (getenv('UC130_OWNER_MYSQL_TEST')!=='1') {fwrite(STDERR, "Set UC130_OWNER_MYSQL_TEST=1 for isolated Docker fixture only.\n");exit(2);}
$host=getenv('UC130_TEST_MYSQL_HOST');
if ($host!=='uc130-test-mysql') throw new RuntimeException('Only the explicitly named synthetic Docker MySQL is accepted');
$password=getenv('UC130_TEST_MYSQL_PASSWORD')?:'uc130-synthetic-only';
foreach(['SIF_ENV'=>'test','SIF_ISSUER_ADDRESS'=>'Carrer Synthetic 130','SIF_ISSUER_POSTAL_CODE'=>'08001','SIF_ISSUER_CITY'=>'Barcelona','SIF_ISSUER_COUNTRY'=>'ES'] as $k=>$v) putenv($k.'='.$v);
$connect=static fn(string $schema):PDO=>new PDO('mysql:host='.$host.';dbname='.$schema.';charset=utf8mb4','root',$password,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$admin=new PDO('mysql:host='.$host,'root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ((int)$admin->query("SELECT GET_LOCK('uc130:consumer:testfixture',30)")->fetchColumn()!==1) throw new RuntimeException('Another isolated UC130 owner fixture is running');
register_shutdown_function(static function()use($admin):void {
    try {foreach(['uc130_consumer_sif','uc130_consumer_web','uc130_consumer_commercial'] as $schema) $admin->exec('DROP DATABASE IF EXISTS '.$schema);}
    finally {$admin->query("SELECT RELEASE_LOCK('uc130:consumer:testfixture')");}
});
foreach (['uc130_consumer_sif','uc130_consumer_web','uc130_consumer_commercial'] as $schema) {
    $admin->exec('DROP DATABASE IF EXISTS '.$schema);
    $admin->exec('CREATE DATABASE '.$schema.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
$sif=$connect('uc130_consumer_sif');$web=$connect('uc130_consumer_web');$commercial=$connect('uc130_consumer_commercial');
// Ownerbase contains an unrelated outbox FK collation mismatch. Its optional
// WEB projection is outside this checkout test; apply every other fresh-schema SQL.
foreach ((new MigrationRunner(dirname(__DIR__).'/database'))->files() as $file) {
    if (basename($file)==='2026_10_14_000001_add_web_invoice_relation_outbox.sql') continue;
    $sif->exec(file_get_contents($file));
}
$consentSql=file_get_contents(dirname(__DIR__).'/database/schema-candidates/uc130_billing_consent_mysql8.sql');
$parts=explode('DELIMITER //',$consentSql,2);$sif->exec($parts[0]);
foreach(explode('//',str_replace('DELIMITER ;','',$parts[1])) as $statement) if(trim($statement)!=='') $sif->exec($statement);
$source=$argv[1]??'/source/intranet/database/schema-candidates';
foreach ([$commercial,$web] as $db) {
    $db->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) $db->exec('DROP TABLE `'.$table.'`');
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
}
$commercial->exec(file_get_contents($source.'/uc130_commercial_groups_mysql8.sql'));
$commercial->exec(file_get_contents($source.'/uc130_payment_handoff_mysql8.sql'));
$web->exec('CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY,IDPAG BIGINT,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),NOM VARCHAR(40),COGNOMS VARCHAR(40),DNI VARCHAR(20),CORREU VARCHAR(100),ADRECA VARCHAR(100),Codi_Postal VARCHAR(10),Poblacio VARCHAR(60),FACTURA_RELACIONADA BIGINT NULL,A_PAGAR DECIMAL(12,2),PAGAMENT DECIMAL(12,2),FRACCIONAT INT,FRACCIO INT,`DATA PAG` DATETIME NULL,OBSERVACIONS TEXT NULL,TIPUS_DESC INT,VALID_DESC INT,TIPUS_INSC CHAR(1),`INSC CURS` CHAR(1),DATA_INSC DATE,Grup VARCHAR(40) NOT NULL DEFAULT "A",DATA_BAIXA DATETIME NULL,ENTITAT VARCHAR(40) NULL, INDEX (IDPAG)) ENGINE=InnoDB');
$web->exec('CREATE TABLE curs (ID_CURS VARCHAR(40) PRIMARY KEY,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),NOM_CURS VARCHAR(100),DATAI DATE,DATAF DATE,HORES INT,ID_PREU INT,ID_AULA INT NULL DEFAULT 1,ESTAT VARCHAR(3) DEFAULT "1") ENGINE=InnoDB');
$web->exec('CREATE TABLE aula(ID_AULA INT PRIMARY KEY,AULA VARCHAR(40)) ENGINE=InnoDB');
$key=str_repeat('synthetic-key-130-',3);
$owner=new RedsysCoursePaymentIntentService(new LegacyCourseSnapshotRepository(),new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),new RedsysDsOrderGenerator());
$consumer=new Uc130CourseCheckoutConsumer($owner,$key);
$group='aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';$handoff='bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb';
$billing=['name'=>'Empresa Prova SL','nif'=>'B12345674','address'=>'Carrer Major 20','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'prova@example.test'];
$payer=['name'=>'Empresa Prova SL','document'=>'B12345674','source'=>'PAY_CHECKOUT_DECLARED'];
function check(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
function rejects(callable $action,?string $reason=null):void {try{$action();}catch(Throwable $e){if($reason!==null && !str_contains($e->getMessage(),$reason))throw new RuntimeException('Unexpected rejection: '.$e->getMessage(),0,$e);return;}throw new RuntimeException('Expected owner rejection');}
$setup=function(array $selected=[410,411])use($sif,$web,$commercial,$group,$handoff,$billing,$payer,$key):array {
    foreach([$sif,$commercial,$web] as $db){
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){
            if(in_array($table,['sif_schema_migration','sif_seed_migration'],true))continue;
            $db->exec('TRUNCATE TABLE `'.$table.'`');
        }
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    $web->exec("INSERT INTO aula VALUES(1,'A')");
    foreach((new MigrationRunner(dirname(__DIR__).'/database'))->seedFiles() as $file) $sif->exec(file_get_contents($file));
    $sif->exec('INSERT IGNORE INTO sif_version_state(ID,ACTIVE_UUID_VERSION,LOCK_VERSION) VALUES(1,NULL,0)');
    $commercial->prepare('INSERT INTO uc130_commercial_group(group_id,company_reference,label,commercial_version,editor_state,created_by)VALUES(?,?,?,1,?,?)')->execute([$group,'COMPANY:1','Synthetic group','ACTIVE','test-130']);
    $identity=hash('sha256',$billing['nif']);
    $recipient=['recipient_reference'=>'SIF:NIF-SHA256:'.$identity,'recipient_version'=>Uc130CourseCheckoutContext::hash($billing),'identity_hash'=>$identity];
    $lines=[];
    foreach([[410,700,'75.01',7501,'80.00'],[411,701,'65.03',6503,'70.00']] as [$id,$idpag,$approved,$cents,$old]){
        $edition='2026/10/C'.$id.' · EDITION-'.$id;
        $reference='WEB:inscripcions:'.$id.'|curs:EDITION-'.$id;
        $web->prepare('INSERT INTO inscripcions(ID,IDPAG,ANY,MES,CURS,NOM,COGNOMS,DNI,CORREU,ADRECA,Codi_Postal,Poblacio,A_PAGAR,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,VALID_DESC,TIPUS_INSC,`INSC CURS`,DATA_INSC,FACTURA_RELACIONADA) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([$id,$idpag,2026,'10','C'.$id,'Client','Prova','12345678Z','client@example.test','Carrer 1','08001','Barcelona',$old,'0.00',0,0,0,0,'G','1','2026-10-01',null]);
        $web->prepare('INSERT INTO curs(ID_CURS,ANY,MES,CURS,NOM_CURS,DATAI,DATAF,HORES,ID_PREU) VALUES(?,2026,?,?,?, ?,?,10,1)')->execute(['EDITION-'.$id,'10','C'.$id,'Curs '.$id,'2026-11-01','2026-12-01']);
        $commercial->prepare("INSERT INTO uc130_membership(group_id,source_system,enrollment_id,started_version)VALUES(?,'WEB',?,1)")->execute([$group,$id]);
        $commercial->prepare("INSERT INTO uc130_commercial_line(group_id,commercial_version,source_system,enrollment_id,course_edition_reference,origin_idpag_reference,commercial_cents,price_basis,source_reference,tariff_version)VALUES(?,1,'WEB',?,?,?,?,'tariff',?,'TARIFF-130')")->execute([$group,$id,$edition,(string)$idpag,$cents,$reference]);
        $lines[]=['id_insc'=>$id,'commercial_cents'=>$cents,'course_edition'=>$edition,'source_reference'=>$reference,'tariff_version'=>'TARIFF-130','price_basis'=>'tariff','origin_idpag_reference'=>(string)$idpag];
    }
    $consentService=new Uc130BillingConsentService($key);
    $scope=['group_id'=>$group,'company_reference'=>'COMPANY:1','commercial_version'=>1,'enrollment_ids'=>$selected];
    $described=$consentService->describeScope($commercial,$scope);
    $consentGrant=Uc130CourseCheckoutContext::signBillingConsentGrant($scope+['contract'=>'UC130-BILLING-CONSENT-GRANT-V1',
        'actor'=>'test-130','terminal'=>'1','expires_at'=>time()+120,'request_id'=>'cccccccc-cccc-4ccc-accc-cccccccccccc','scope_hash'=>$described['scope_hash']],$key);
    $consent=$consentService->confirm($sif,$commercial,$consentGrant,$billing,$payer);
    $recipient=$consent['recipient'];
    $lines=array_values(array_filter($lines,static fn(array $line):bool=>in_array($line['id_insc'],$selected,true)));
    $snapshot=['contract_version'=>'UC130-PAYMENT-SNAPSHOT-V1','group_id'=>$group,'commercial_version'=>1,'company_reference'=>'COMPANY:1','recipient'=>$recipient,'enrollment_ids'=>$selected,'lines'=>$lines,'total_cents'=>array_sum(array_column($lines,'commercial_cents'))];
    $hash=Uc130CourseCheckoutContext::hash($snapshot);
    $commercial->prepare("INSERT INTO uc130_payment_handoff(handoff_id,group_id,commercial_version,recipient_reference,recipient_version,payload_hash,snapshot_json,state,created_by,request_id)VALUES(?,?,1,?,?,?,?,'QUEUED','test-130','REQ-130')")->execute([$handoff,$group,$recipient['recipient_reference'],$recipient['recipient_version'],$hash,json_encode($snapshot)]);
    $grant=Uc130CourseCheckoutContext::signGrant(['checkout_request_id'=>'eeeeeeee-eeee-4eee-aeee-eeeeeeeeeeee','company_reference'=>'COMPANY:1','enrollment_ids'=>$selected,'consent_uuid'=>$consent['consent_uuid'],'contract'=>'UC130-OWNER-GRANT-V1','handoff_id'=>$handoff,'group_id'=>$group,'commercial_version'=>1,'payload_hash'=>$hash,'actor'=>'test-130','terminal'=>'1','expires_at'=>time()+120],$key);
    // Consent seeding is supplied by the real owner policy once its candidate
    // consent service has created the corresponding immutable current record.
    return [$grant,$snapshot];
};
function settleOwner(PDO $db,string $order,string $amount):array {
    $tx=new \Prisma\Sif\Database\TransactionRunner($db);
    $uuids=new UuidGenerator();$notifications=new \Prisma\Sif\Repository\RedsysNotificationRepository();
    $paymentRepo=new \Prisma\Sif\Repository\PaymentRepository($uuids,new \Prisma\Sif\Domain\PaymentStatusCalculator());
    $paymentValidator=new \Prisma\Sif\Service\PaymentPayloadValidator();
    $invoices=new \Prisma\Sif\Service\InvoiceService($tx,new \Prisma\Sif\Service\InvoicePayloadValidator(),
        new \Prisma\Sif\Repository\FiscalSequenceRepository(),new \Prisma\Sif\Repository\InvoiceRepository($uuids,new \Prisma\Sif\Domain\HashCalculator()),
        $paymentValidator,$paymentRepo,courseInvoiceCoverage:new \Prisma\Sif\Repository\CommercialCourseInvoiceCoverageRepository());
    $funds=new \Prisma\Sif\Service\CourseEnrollmentFundAllocationService(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository($uuids));
    $issuer=new \Prisma\Sif\Service\RedsysCourseInvoiceService($notifications,new LegacyCourseSnapshotRepository(),
        new \Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder(),new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications),$invoices,fundAllocations:$funds);
    $payments=new \Prisma\Sif\Service\PaymentService($tx,$paymentValidator,$paymentRepo);
    $handler=new \Prisma\Sif\Service\RedsysCourseSettlementHandler($issuer,$payments,$funds,$notifications);
    $parameters=base64_encode(json_encode(['Ds_Order'=>$order,'Ds_Amount'=>(string)\Prisma\Sif\Domain\DecimalAmount::cents($amount),
        'Ds_Response'=>'0000','Ds_Currency'=>'978','Ds_Terminal'=>'1','Ds_MerchantCode'=>'999008881','Ds_TransactionType'=>'0',
        'Ds_Date'=>rawurlencode(gmdate('d/m/Y')),'Ds_Hour'=>rawurlencode(gmdate('H:i'))]));
    $key='synthetic-130-key';$derived=base64_encode(openssl_encrypt($order,'aes-128-cbc',substr($key,0,16),OPENSSL_RAW_DATA,str_repeat("\0",16)));
    $signature=rtrim(strtr(base64_encode(hash_hmac('sha512',$parameters,$derived,true)),'+/','-_'),'=');
    $signed=(new \Prisma\Sif\Service\RedsysSignatureValidator($key,'999008881'))->decodeAndVerify([
        'Ds_SignatureVersion'=>'HMAC_SHA512_V2','Ds_MerchantParameters'=>$parameters,'Ds_Signature'=>$signature]);
    (new \Prisma\Sif\Service\RedsysCallbackService(new RedsysPaymentIntentRepository(),$notifications,
        new \Prisma\Sif\Repository\RedsysCallbackQueueRepository($uuids),new \Prisma\Sif\Repository\IncidentRepository()))->receiveAuthorizedCallback($db,$signed);
    $worker=new \Prisma\Sif\Service\RedsysCallbackWorker(new \Prisma\Sif\Repository\RedsysCallbackQueueRepository($uuids),
        new \Prisma\Sif\Service\RedsysCallbackDispatcher([$handler]),new \Prisma\Sif\Repository\IncidentRepository(),3);
    $result=$worker->runOneForDsOrder($db,$order,'synthetic-130-worker',new DateTimeImmutable('+1 minute'));
    check(is_array($result) && ($result['ok'] ?? false)===true,'Canonical callback worker did not settle: '.json_encode($result));
    return $result;
}
$tests=[];
$tests['new-price-and-replay']=function()use($setup,$consumer,$sif,$web,$commercial){
    [$grant]=$setup();
    $one=$consumer->consume($sif,$web,$commercial,$grant);$two=$consumer->consume($sif,$web,$commercial,$grant);
    check(count($one['owner_intents'])===2,'Two canonical intents expected');
    foreach($one['owner_intents'] as $i=>$item){check($item['uuid_intent']===$two['owner_intents'][$i]['uuid_intent'],'Replay created a duplicate intent');check($item['ds_order']===$two['owner_intents'][$i]['ds_order'],'Replay changed DS_ORDER');}
    check($one['owner_intents'][0]['amount']==='75.01','New commercial 75.01 must replace old WEB80 only in frozen owner context');
    check($web->query('SELECT A_PAGAR FROM inscripcions WHERE ID=410')->fetchColumn()==='80.00','WEB historical amount rewritten');
    check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,'Duplicate intent');
    check((int)$sif->query('SELECT COUNT(*) FROM factura')->fetchColumn()===0,'Consumer issued invoice');
    check((int)$sif->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===0,'Consumer charged payment');
    $launch=new \Prisma\Sif\Service\Uc130CheckoutLaunch(str_repeat('synthetic-key-130-',3),'https://pay-dev.prisma.cat');
    $links=$launch->mint($sif,$commercial,$grant);
    check(count($links)===2,'Canonical pending owner intents did not receive launch links');
    $token=substr($links[0]['launch_url'],strrpos($links[0]['launch_url'],'=')+1);
    $resolved=$launch->resolve($sif,$commercial,rawurldecode($token));
    check($resolved['intent']['UUID_INTENT']===$one['owner_intents'][0]['uuid_intent'],'Launch did not resolve exact persisted owner intent');
    $q=$sif->prepare('SELECT * FROM redsys_payment_intent WHERE UUID_INTENT=?');$q->execute([$one['owner_intents'][0]['uuid_intent']]);$saved=$q->fetch(PDO::FETCH_ASSOC);
    $changed=json_decode($saved['SNAPSHOT_JSON'],true);$changed['payment']['amount']='70.00';$changed['uc130_checkout']['requested_cents']=7000;
    $sif->prepare('UPDATE redsys_payment_intent SET EXPECTED_AMOUNT=?,SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute(['70.00',json_encode($changed),$saved['UUID_INTENT']]);
    rejects(fn()=>$launch->resolve($sif,$commercial,rawurldecode($token)));
    $sif->prepare('UPDATE redsys_payment_intent SET EXPECTED_AMOUNT=?,SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([$saved['EXPECTED_AMOUNT'],$saved['SNAPSHOT_JSON'],$saved['UUID_INTENT']]);
    foreach(['DS_ORDER'=>'999999999999','TERMINAL'=>'2'] as $field=>$drift) {
        $sif->prepare('UPDATE redsys_payment_intent SET '.$field.'=? WHERE UUID_INTENT=?')->execute([$drift,$saved['UUID_INTENT']]);
        rejects(fn()=>$launch->resolve($sif,$commercial,rawurldecode($token)));
        $sif->prepare('UPDATE redsys_payment_intent SET '.$field.'=? WHERE UUID_INTENT=?')->execute([$saved[$field],$saved['UUID_INTENT']]);
    }
    $changed=json_decode($saved['SNAPSHOT_JSON'],true);$changed['declared_payer']['name']='Other Payer';
    $sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($changed),$saved['UUID_INTENT']]);
    rejects(fn()=>$launch->resolve($sif,$commercial,rawurldecode($token)));
    $sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([$saved['SNAPSHOT_JSON'],$saved['UUID_INTENT']]);
};
$tests['signed-callback-75.01-projection-and-paid-replay']=function()use($setup,$consumer,$sif,$web,$commercial){
    [$grant]=$setup();$before=$consumer->consume($sif,$web,$commercial,$grant);$first=$before['owner_intents'][0];
    $receipt=settleOwner($sif,$first['ds_order'],'75.01');
    $projected=(new \Prisma\Sif\Service\CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$receipt['uuid_factura'],$receipt['num_visible'],$first['ds_order']);
    check($projected['status']==='PAID' && $projected['projected_payment']==='75.01','Canonical projection did not mark frozen75.01paid');
    check($web->query('SELECT A_PAGAR FROM inscripcions WHERE ID=410')->fetchColumn()==='80.00','Projection rewrote historical price');
    $after=$consumer->consume($sif,$web,$commercial,$grant);
    check($after['owner_intents'][0]['uuid_intent']===$first['uuid_intent'],'Paid replay created new first intent');
    check($after['owner_intents'][1]['uuid_intent']===$before['owner_intents'][1]['uuid_intent'],'Paid replay changed sibling pending intent');
    check($sif->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn()==='75.01','Callback invoice used stale WEB80');
    check((int)$sif->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===1,'Paid replay charged twice');
};
$tests['new-request-with-paid-member-fails-before-any-owner-write']=function()use($setup,$consumer,$sif,$web,$commercial,$key){
    [$grant]=$setup();$before=$consumer->consume($sif,$web,$commercial,$grant);$paid=$before['owner_intents'][1];
    $receipt=settleOwner($sif,$paid['ds_order'],'65.03');
    (new \Prisma\Sif\Service\CourseLegacyPaymentSyncService())->sync($sif,$web,701,411,$receipt['uuid_factura'],$receipt['num_visible'],$paid['ds_order']);
    $grant['checkout_request_id']='ffffffff-ffff-4fff-afff-ffffffffffff';$grant=Uc130CourseCheckoutContext::signGrant($grant,$key);
    rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant),'UC130_SELECT_REMAINING_ONLY');
    check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,'New multi-member request wrote an intent before validating every member');
};
$tests['tampered-grant']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$g['actor']='attacker';rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g));};
$tests['stale-version']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$commercial->exec('UPDATE uc130_commercial_group SET commercial_version=2');rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g));};
$tests['tampered-snapshot']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$commercial->exec("UPDATE uc130_payment_handoff SET snapshot_json=JSON_SET(snapshot_json,'$.total_cents',1)");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g));};
$tests['changed-edition']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$web->exec("UPDATE curs SET CURS='OTHER' WHERE ID_CURS='EDITION-410'");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g));};
$tests['changed-aula-and-withdrawal']=function()use($setup,$consumer,$sif,$web,$commercial){
    [$g]=$setup();$web->exec("UPDATE inscripcions SET Grup='B' WHERE ID=410");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'aula/edition changed');
    [$g]=$setup();$web->exec("UPDATE inscripcions SET DATA_BAIXA='2026-10-24' WHERE ID=410");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'historical enrollment/payment source changed');
};
$tests['company-assignment-and-existing-coupon-owner']=function()use($setup,$consumer,$sif,$web,$commercial){
    [$g]=$setup();$web->exec("UPDATE inscripcions SET ENTITAT='B87654321' WHERE ID=410");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'company assignment changed');
    [$g]=$setup();$web->exec('CREATE TABLE IF NOT EXISTS course_enrollment_pricing_snapshot(ID_INSC BIGINT PRIMARY KEY) ENGINE=InnoDB');$web->exec('INSERT INTO course_enrollment_pricing_snapshot VALUES(410)');rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'existing coupon owner');
};
$tests['shared-idpag']=function()use($setup,$consumer,$sif,$web,$commercial,$key){
    [$g,$snapshot]=$setup();
    $web->exec('UPDATE inscripcions SET IDPAG=700 WHERE ID=411');
    $commercial->exec("UPDATE uc130_commercial_line SET origin_idpag_reference='700' WHERE enrollment_id=411");
    $snapshot['lines'][1]['origin_idpag_reference']='700';
    $snapshot['total_cents']=14004;$hash=Uc130CourseCheckoutContext::hash($snapshot);
    $commercial->prepare('UPDATE uc130_payment_handoff SET snapshot_json=?,payload_hash=?')->execute([json_encode($snapshot),$hash]);
    // The changed source requires a fresh explicit consent, never an old-scope reuse.
    $scope=['group_id'=>$g['group_id'],'company_reference'=>'COMPANY:1','commercial_version'=>1,'enrollment_ids'=>[410,411]];
    $service=new Uc130BillingConsentService($key);$described=$service->describeScope($commercial,$scope);
    $cg=Uc130CourseCheckoutContext::signBillingConsentGrant($scope+['contract'=>'UC130-BILLING-CONSENT-GRANT-V1','actor'=>'test-130','terminal'=>'1','expires_at'=>time()+120,'request_id'=>'dddddddd-dddd-4ddd-addd-dddddddddddd','scope_hash'=>$described['scope_hash']],$key);
    global $billing,$payer;$consent=$service->confirm($sif,$commercial,$cg,$billing,$payer);
    $g['payload_hash']=$hash;$g['consent_uuid']=$consent['consent_uuid'];$g=Uc130CourseCheckoutContext::signGrant($g,$key);
    $result=$consumer->consume($sif,$web,$commercial,$g);
    check(count($result['owner_intents'])===2,'Same originalIDPAG did not produce separately scoped intents');
    check($result['owner_intents'][0]['idpag']===700 && $result['owner_intents'][1]['idpag']===700,'Historical IDPAG rewritten');
    $one=$result['owner_intents'][0];$receipt=settleOwner($sif,$one['ds_order'],'75.01');
    (new \Prisma\Sif\Service\CourseLegacyPaymentSyncService())->sync($sif,$web,700,410,$receipt['uuid_factura'],$receipt['num_visible'],$one['ds_order']);
    check($web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=411')->fetchColumn()==='0.00','Shared projection touched other enrollment');
    $resumed=$consumer->consume($sif,$web,$commercial,$g);
    check($resumed['owner_intents'][1]['uuid_intent']===$result['owner_intents'][1]['uuid_intent'],'Sibling paid receipt blocked exact pending replay');
    $two=$result['owner_intents'][1];$receipt=settleOwner($sif,$two['ds_order'],'65.03');
    $projected=(new \Prisma\Sif\Service\CourseLegacyPaymentSyncService())->sync($sif,$web,700,411,$receipt['uuid_factura'],$receipt['num_visible'],$two['ds_order']);
    check($projected['status']==='PAID' && $projected['projected_payment']==='65.03','Shared receipt was summed across enrollments');
    check($web->query('SELECT PAGAMENT FROM inscripcions WHERE ID=410')->fetchColumn()==='75.01','Second shared projection touched first enrollment');
    $again=$consumer->consume($sif,$web,$commercial,$g);
    check(count($again['owner_intents'])===2 && (int)$sif->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===2,'Settled aggregate replay duplicated charge');
};
$tests['old-frozen-obligation']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$sif->exec("INSERT INTO redsys_course_balance_lock(ID_INSC,IDPAG,CONTRACT_TOTAL)VALUES(410,700,'80.00')");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'differs from the SIF frozen obligation');check($sif->query('SELECT CONTRACT_TOTAL FROM redsys_course_balance_lock WHERE ID_INSC=410')->fetchColumn()==='80.00','Old obligation overwritten');};
$tests['existing-other-family-checkout']=function()use($setup,$consumer,$sif,$web,$commercial){
    foreach(['GRUP','PACK'] as $family){[$g]=$setup();$snapshot=['items'=>[['inscription'=>['ID'=>'410','IDPAG'=>700,'A_PAGAR'=>'80.00']]]];
        $sif->prepare("INSERT INTO redsys_payment_intent(UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,SOURCE_ID,EXPECTED_AMOUNT,CURRENCY,TERMINAL,SNAPSHOT_JSON,STATUS)VALUES(?,?,700,?,?,'80.00','EUR','1',?,'PENDING')")->execute([(new UuidGenerator())->generate(),'888888888888',$family,'IDPAG:700',json_encode($snapshot)]);
        rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'existing GRUP/PACK checkout');
        check((int)$sif->query("SELECT COUNT(*) FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS'")->fetchColumn()===0,'A different pending owner family was double-collected');
    }
};
$tests['old-frozen-idpag']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$sif->exec("INSERT INTO redsys_course_balance_lock(ID_INSC,IDPAG,CONTRACT_TOTAL)VALUES(410,999,'75.01')");rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'differs from the SIF frozen obligation');check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Stale frozen IDPAG produced a payment intent');};
$tests['old-staged-operation']=function()use($setup,$consumer,$sif,$web,$commercial){[$g]=$setup();$row=$web->query('SELECT * FROM inscripcions WHERE ID=410')->fetch(PDO::FETCH_ASSOC);$course=$web->query("SELECT * FROM curs WHERE ID_CURS='EDITION-410'")->fetch(PDO::FETCH_ASSOC);$sif->beginTransaction();(new CoursePaymentCommercialStager(new UuidGenerator()))->stage($sif,['inscription'=>$row,'course'=>$course],700,'80.00','0.00','80.00',false,'test-old');$sif->commit();rejects(fn()=>$consumer->consume($sif,$web,$commercial,$g),'commercial operation conflicts');check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Conflicting old staging bypassed');};
$tests['admission-precedes-commercial-and-web-locks']=function()use($setup,$consumer,$sif,$web,$commercial,$connect,$host,$password,$key,$group){
    [$grant]=$setup();$blocker=$connect('uc130_consumer_sif');$observer=$connect('uc130_consumer_commercial');
    $name='uc130:admission:'.substr(hash('sha256','uc130_consumer_sif'),0,32);
    $q=$blocker->prepare('SELECT GET_LOCK(?,1)');$q->execute([$name]);check((int)$q->fetchColumn()===1,'Synthetic admission blocker failed');
    $code= <<<'CHILD'
$in=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);require $in['autoload'];
$c=static fn($name)=>new PDO('mysql:host='.$in['host'].';dbname='.$name.';charset=utf8mb4','root',$in['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$c('uc130_consumer_sif');$w=$c('uc130_consumer_web');$i=$c('uc130_consumer_commercial');
$o=new Prisma\Sif\Service\RedsysCoursePaymentIntentService(new Prisma\Sif\Repository\LegacyCourseSnapshotRepository(),new Prisma\Sif\Service\RedsysPaymentIntentService(new Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new Prisma\Sif\Domain\UuidGenerator()),new Prisma\Sif\Service\RedsysDsOrderGenerator());
echo json_encode(['sif_connection_id'=>(int)$s->query('SELECT CONNECTION_ID()')->fetchColumn()])."\n";fflush(STDOUT);
try{$r=(new Prisma\Sif\Service\Uc130CourseCheckoutConsumer($o,$in['key']))->consume($s,$w,$i,$in['grant']);echo json_encode(['ok'=>count($r['owner_intents'])===2]);}
catch(Throwable $e){fwrite(STDERR,$e->getMessage());exit(1);}
CHILD;
    $process=proc_open([PHP_BINARY,'-r',$code],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    check(is_resource($process),'Synthetic parallel PHP process unavailable');
    fwrite($pipes[0],json_encode(['host'=>$host,'password'=>$password,'key'=>$key,'grant'=>$grant,'autoload'=>dirname(__DIR__).'/src/autoload.php']));fclose($pipes[0]);
    try {
        $ready=json_decode((string)fgets($pipes[1]),true);check(is_int($ready['sif_connection_id']??null),'Parallel consumer did not announce connection');
        $waiting=false;$until=microtime(true)+3;
        do {$q=$blocker->prepare('SELECT INFO FROM information_schema.PROCESSLIST WHERE ID=?');$q->execute([$ready['sif_connection_id']]);$sql=(string)$q->fetchColumn();$waiting=str_contains(strtoupper($sql),'GET_LOCK');if(!$waiting)usleep(20000);}while(!$waiting&&microtime(true)<$until);
        check($waiting,'Consumer did not wait at outer SIF admission');
        // This current row lock would fail NOWAIT if the waiting consumer had
        // acquired commercial rows before joining SIF admission.
        $observer->beginTransaction();$q=$observer->prepare('SELECT group_id FROM uc130_commercial_group WHERE group_id=? FOR UPDATE NOWAIT');$q->execute([$group]);check($q->fetchColumn()===$group,'Commercial group became unavailable before admission');$observer->rollBack();
        check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Waiting consumer wrote an intent before admission');
    } finally {
        if($observer->inTransaction())$observer->rollBack();$q=$blocker->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);
    }
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    check($exit===0 && (json_decode($out,true)['ok']??false)===true,'Consumer did not resume after admission release: '.$err);
};
if (defined('UC130_OWNER_FIXTURE_ONLY') && UC130_OWNER_FIXTURE_ONLY) return compact('sif','web','commercial','consumer','setup','key','billing','payer');
$pass=0;$fail=0;foreach($tests as $name=>$test){try{$test();echo "PASS $name\n";++$pass;}catch(Throwable $e){echo "FAIL $name: {$e->getMessage()}\n{$e->getTraceAsString()}\n";++$fail;}}
echo "UC130 owner consumer: $pass PASS / $fail FAIL\n";exit($fail?1:0);
