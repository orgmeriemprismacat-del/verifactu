<?php
declare(strict_types=1);

/** Native PAY HTTP fixture: DEV aliases exist only in the named disposable
 * Docker MySQL. Never point this program at a hosting or operational server.
 */
if(PHP_SAPI!=='cli'||getenv('UC130_NATIVE_HTTP_TEST')!=='1'
    ||getenv('UC130_TEST_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"Explicit isolated native PAY HTTP fixture required\n");exit(2);
}
$operation=$argv[1]??'setup';
$nonce=getenv('UC130_NATIVE_HTTP_NONCE');
if(!is_string($nonce)||!preg_match('/^[a-f0-9]{32}$/D',$nonce))throw new RuntimeException('Synthetic fixture nonce required');
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{LegacyCourseSnapshotRepository,RedsysPaymentIntentRepository};
use Prisma\Sif\Service\{Uc130BillingConsentService,Uc130CourseCheckoutContext,Uc130CourseCheckoutConsumer,
    Uc130CheckoutLaunch,RedsysCoursePaymentIntentService,RedsysPaymentIntentService,RedsysDsOrderGenerator};

$host='uc130-test-mysql';$password=(string)getenv('UC130_TEST_MYSQL_PASSWORD');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO('mysql:host='.$host.';charset=utf8mb4','root',$password,$options);
$names=['sif_dev','intra_dev','uc130_native_http_web'];
$connect=static fn(string$name):PDO=>new PDO('mysql:host='.$host.';dbname='.$name.';charset=utf8mb4','root',$password,$options);
$query=static function(PDO$db,string$sql,array$args=[]):PDOStatement{$q=$db->prepare($sql);$q->execute($args);return$q;};
$marker=static function()use($connect,$nonce):void {
    $q=$connect('sif_dev')->query('SELECT nonce FROM uc130_native_http_fixture_marker');
    if($q->fetchColumn()!==$nonce||$q->fetchColumn()!==false)throw new RuntimeException('Fixture ownership marker mismatch');
};
if($operation==='cleanup') {
    $marker();foreach($names as$name)$admin->exec('DROP DATABASE `'.$name.'`');echo "Synthetic native HTTP schemas removed\n";exit;
}
if($operation==='report') {
    $marker();$s=$connect('sif_dev');$w=$connect('uc130_native_http_web');
    echo json_encode(['intents'=>(int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn(),
        'invoices'=>(int)$s->query('SELECT COUNT(*) FROM factura')->fetchColumn(),
        'payments'=>(int)$s->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn(),
        'historical_web_amount'=>$w->query('SELECT A_PAGAR FROM inscripcions WHERE ID=410')->fetchColumn(),
        'owner_amount'=>$s->query('SELECT EXPECTED_AMOUNT FROM redsys_payment_intent')->fetchColumn()],JSON_THROW_ON_ERROR);exit;
}
if($operation!=='setup')throw new RuntimeException('Unknown synthetic fixture operation');
foreach($names as$name) {
    $q=$admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);
    if((int)$q->fetchColumn()!==0)throw new RuntimeException('Native HTTP fixture refuses existing DEV aliases');
}
$created=[];
try {
    foreach($names as$name){$admin->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created[]=$name;}
    $sif=$connect('sif_dev');$commercial=$connect('intra_dev');$web=$connect('uc130_native_http_web');
    $sif->exec('CREATE TABLE uc130_native_http_fixture_marker(nonce CHAR(32) PRIMARY KEY) ENGINE=InnoDB');
    $query($sif,'INSERT INTO uc130_native_http_fixture_marker VALUES(?)',[$nonce]);
    // The real runner, complete ordered migration set and immutable ledger.
    (new MigrationRunner(dirname(__DIR__).'/database'))->migrate($sif);
    $sql=file_get_contents(dirname(__DIR__).'/database/schema-candidates/uc130_billing_consent_mysql8.sql');
    $parts=explode('DELIMITER //',$sql,2);$sif->exec($parts[0]);
    foreach(explode('//',str_replace('DELIMITER ;','',$parts[1]))as$statement)if(trim($statement)!=='')$sif->exec($statement);
    $source=getenv('UC130_TEST_MAIN_ROOT')?:'/source';
    foreach(['uc130_commercial_groups_mysql8.sql','uc130_payment_handoff_mysql8.sql']as$file)
        $commercial->exec(file_get_contents($source.'/intranet/database/schema-candidates/'.$file));
    $web->exec('CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY,IDPAG BIGINT,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),NOM VARCHAR(40),COGNOMS VARCHAR(40),DNI VARCHAR(20),CORREU VARCHAR(100),ADRECA VARCHAR(100),Codi_Postal VARCHAR(10),Poblacio VARCHAR(60),FACTURA_RELACIONADA BIGINT NULL,A_PAGAR DECIMAL(12,2),PAGAMENT DECIMAL(12,2),FRACCIONAT INT,FRACCIO INT,TIPUS_DESC INT,VALID_DESC INT,TIPUS_INSC CHAR(1),`INSC CURS` CHAR(1),DATA_INSC DATE,Grup VARCHAR(40),DATA_BAIXA DATETIME NULL,ENTITAT VARCHAR(40) NULL,INDEX(IDPAG)) ENGINE=InnoDB');
    $web->exec('CREATE TABLE aula(ID_AULA INT PRIMARY KEY,AULA VARCHAR(40)) ENGINE=InnoDB');
    $web->exec("INSERT INTO aula VALUES(1,'A')");
    $web->exec('CREATE TABLE curs(ID_CURS VARCHAR(40) PRIMARY KEY,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),NOM_CURS VARCHAR(100),DATAI DATE,DATAF DATE,HORES INT,ID_PREU INT,ID_AULA INT,ESTAT VARCHAR(3)) ENGINE=InnoDB');
    $web->exec("INSERT INTO curs VALUES('EDITION-410',2026,'10','C410','Synthetic native HTTP course','2026-11-01','2026-12-01',10,1,1,'1')");
    $web->exec("INSERT INTO inscripcions VALUES(410,700,2026,'10','C410','Native','Fixture','12345678Z','native@example.test','Carrer Fixture 1','08001','Barcelona',NULL,'80.00','0.00',0,0,0,0,'G','1','2026-10-01','A',NULL,NULL)");
    $group='aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';$handoff='bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb';
    $query($commercial,"INSERT INTO uc130_commercial_group(group_id,company_reference,label,commercial_version,editor_state,created_by)VALUES(?,'COMPANY:1','Synthetic native HTTP',1,'ACTIVE','native-http-fixture')",[$group]);
    $query($commercial,"INSERT INTO uc130_membership(group_id,source_system,enrollment_id,started_version)VALUES(?,'WEB',410,1)",[$group]);
    $line=['id_insc'=>410,'commercial_cents'=>7501,'course_edition'=>'2026/10/C410 · EDITION-410',
        'source_reference'=>'WEB:inscripcions:410|curs:EDITION-410','tariff_version'=>'NATIVE-HTTP-1','price_basis'=>'tariff','origin_idpag_reference'=>'700'];
    $query($commercial,"INSERT INTO uc130_commercial_line(group_id,commercial_version,source_system,enrollment_id,course_edition_reference,origin_idpag_reference,commercial_cents,price_basis,source_reference,tariff_version)VALUES(?,1,'WEB',410,?,'700',7501,'tariff',?,'NATIVE-HTTP-1')",[$group,$line['course_edition'],$line['source_reference']]);
    $key=str_repeat('synthetic-native-http-130-',3);
    $billing=['name'=>'Synthetic Native HTTP SL','nif'=>'B12345674','address'=>'Carrer Fixture 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'native@example.test'];
    $payer=['name'=>'Synthetic Native Payer','document'=>'12345678Z'];
    $scope=['group_id'=>$group,'company_reference'=>'COMPANY:1','commercial_version'=>1,'enrollment_ids'=>[410]];
    $consents=new Uc130BillingConsentService($key);$description=$consents->describeScope($commercial,$scope);
    $consent=$consents->confirm($sif,$commercial,Uc130CourseCheckoutContext::signBillingConsentGrant($scope+[
        'contract'=>'UC130-BILLING-CONSENT-GRANT-V1','actor'=>'native-http-fixture','terminal'=>'1','expires_at'=>time()+300,
        'request_id'=>'cccccccc-cccc-4ccc-accc-cccccccccccc','scope_hash'=>$description['scope_hash']],$key),$billing,$payer);
    $snapshot=['contract_version'=>'UC130-PAYMENT-SNAPSHOT-V1']+$scope+['recipient'=>$consent['recipient'],'lines'=>[$line],'total_cents'=>7501];
    $hash=Uc130CourseCheckoutContext::hash($snapshot);
    $query($commercial,"INSERT INTO uc130_payment_handoff(handoff_id,group_id,commercial_version,recipient_reference,recipient_version,payload_hash,snapshot_json,state,created_by,request_id)VALUES(?,?,1,?,?,?,?,'QUEUED','native-http-fixture','REQ-HTTP')",[$handoff,$group,$consent['recipient']['recipient_reference'],$consent['recipient']['recipient_version'],$hash,json_encode($snapshot,JSON_THROW_ON_ERROR)]);
    $grant=Uc130CourseCheckoutContext::signGrant($scope+['contract'=>'UC130-OWNER-GRANT-V1','handoff_id'=>$handoff,'payload_hash'=>$hash,
        'consent_uuid'=>$consent['consent_uuid'],'checkout_request_id'=>'eeeeeeee-eeee-4eee-aeee-eeeeeeeeeeee',
        'actor'=>'native-http-fixture','terminal'=>'1','expires_at'=>time()+300],$key);
    $owner=new RedsysCoursePaymentIntentService(new LegacyCourseSnapshotRepository(),new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),new RedsysDsOrderGenerator());
    $intent=(new Uc130CourseCheckoutConsumer($owner,$key))->consume($sif,$web,$commercial,$grant)['owner_intents'][0];
    $launch=new Uc130CheckoutLaunch($key,'https://pay-dev.prisma.cat');
    $normal=$launch->mint($sif,$commercial,$grant)[0];
    $short=$grant;$short['expires_at']=time()+2;$short=Uc130CourseCheckoutContext::signGrant($short,$key);
    $expired=$launch->mint($sif,$commercial,$short)[0];
    echo json_encode(['launch_url'=>$normal['launch_url'],'short_url'=>$expired['launch_url'],'short_expires_at'=>$expired['expires_at'],
        'ds_order'=>$intent['ds_order'],'uuid_intent'=>$intent['uuid_intent'],'owner_amount'=>$intent['amount'],
        'php'=>PHP_VERSION,'mysql'=>$sif->getAttribute(PDO::ATTR_SERVER_VERSION)],JSON_THROW_ON_ERROR);
} catch(Throwable$error) {
    foreach(array_reverse($created)as$name)$admin->exec('DROP DATABASE `'.$name.'`');
    throw$error;
}
