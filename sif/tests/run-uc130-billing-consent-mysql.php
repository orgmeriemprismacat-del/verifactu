<?php

declare(strict_types=1);

// Destructive fixture is limited to this exact disposable Docker host/schema.
// UC130_CONSENT_MYSQL_TEST=1 UC130_MYSQL_HOST=uc130-test-mysql
// UC130_MYSQL_PASSWORD=<synthetic container password> php this-file.php
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc130BillingConsentService;
use Prisma\Sif\Service\Uc130CourseCheckoutContext;

if (getenv('UC130_CONSENT_MYSQL_TEST')!=='1' || getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"SKIP: requires explicit consent-test opt-in and exact disposable MySQL host\n"); exit(2);
}
$dsn='mysql:host=uc130-test-mysql;port=3306;charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO($dsn,'root',(string)getenv('UC130_MYSQL_PASSWORD'),$options);
$schema='uc130_consent_test';
$admin->exec('DROP DATABASE IF EXISTS '.$schema);
$admin->exec('CREATE DATABASE '.$schema.' CHARACTER SET utf8mb4 COLLATE utf8mb4_bin');
$admin->exec("DROP USER IF EXISTS 'uc130_consent_test_writer'@'%'");
$admin->exec("CREATE USER 'uc130_consent_test_writer'@'%' IDENTIFIED BY 'synthetic-consent-test-only'");
$sif=new PDO($dsn.';dbname='.$schema,'root',(string)getenv('UC130_MYSQL_PASSWORD'),$options);
$commercial=new PDO($dsn.';dbname='.$schema,'root',(string)getenv('UC130_MYSQL_PASSWORD'),$options);
$checks=0;
function check(bool $ok,string $message): void {
    global $checks; ++$checks;
    if(!$ok) throw new RuntimeException('FAIL '.$message);
}
function rejected(callable $call,string $message): void {
    try { $call(); } catch(SifException $e) { check(in_array($e->getCode(),[409,422,503],true),$message); return; }
    throw new RuntimeException('FAIL accepted '.$message);
}
function execute(PDO $db,string $sql,array $args=[]): PDOStatement {
    $q=$db->prepare($sql); $q->execute($args); return $q;
}
function applyCandidate(PDO $db,string $file): void {
    $delimiter=';'; $buffer='';
    foreach(file($file) as $line) {
        if(preg_match('/^DELIMITER\s+(\S+)/',$line,$m)) { $delimiter=$m[1]; continue; }
        if(preg_match('/^\s*--/',$line) || trim($line)==='') continue;
        $buffer.=$line;
        if(str_ends_with(rtrim($buffer),$delimiter)) {
            $statement=substr(rtrim($buffer),0,-strlen($delimiter));
            $db->exec($statement); $buffer='';
        }
    }
    if(trim($buffer)!=='') throw new RuntimeException('Unterminated candidate DDL');
}

try {
    applyCandidate($sif,dirname(__DIR__).'/database/schema-candidates/uc130_billing_consent_mysql8.sql');
    $commercial->exec('CREATE TABLE uc130_commercial_group (
        group_id CHAR(36) PRIMARY KEY, company_reference VARCHAR(128),commercial_version BIGINT,
        editor_state VARCHAR(16)) ENGINE=InnoDB');
    $commercial->exec('CREATE TABLE uc130_membership (
        membership_id BIGINT AUTO_INCREMENT PRIMARY KEY,group_id CHAR(36),source_system VARCHAR(64),
        enrollment_id BIGINT,started_version BIGINT,ended_at DATETIME NULL,
        UNIQUE KEY active_member(group_id,source_system,enrollment_id)) ENGINE=InnoDB');
    $commercial->exec('CREATE TABLE uc130_commercial_line (
        group_id CHAR(36),commercial_version BIGINT,source_system VARCHAR(64),enrollment_id BIGINT,
        course_edition_reference VARCHAR(128),origin_idpag_reference VARCHAR(128),commercial_cents BIGINT,
        source_reference VARCHAR(128),tariff_version VARCHAR(128),price_basis VARCHAR(16),
        agreement_reason VARCHAR(500),agreement_actor VARCHAR(120),agreement_valid_from DATETIME(6),
        agreement_valid_until DATETIME(6),PRIMARY KEY(group_id,commercial_version,source_system,enrollment_id)) ENGINE=InnoDB');
    $commercial->exec('CREATE TABLE uc130_commercial_draft (
        draft_id CHAR(36) PRIMARY KEY,group_id CHAR(36),state VARCHAR(16)) ENGINE=InnoDB');
    $group='11111111-1111-4111-8111-111111111111';
    execute($commercial,'INSERT INTO uc130_commercial_group VALUES (?,?,1,?)',[$group,'COMPANY:SYNTHETIC','ACTIVE']);
    foreach([101=>501,102=>502] as $id=>$idpag) {
        execute($commercial,"INSERT INTO uc130_membership (group_id,source_system,enrollment_id,started_version) VALUES (?,'WEB',?,1)",[$group,$id]);
        execute($commercial,"INSERT INTO uc130_commercial_line
            (group_id,commercial_version,source_system,enrollment_id,course_edition_reference,origin_idpag_reference,
             commercial_cents,source_reference,tariff_version,price_basis)
             VALUES (?,1,'WEB',?,?,?,7501,?,'SYNTHETIC-V1','tariff')",
            [$group,$id,'2026/10/TEST · '.$id,(string)$idpag,'WEB:inscripcions:'.$id.'|curs:'.$id]);
    }
    $secret=str_repeat('synthetic-consent-key-',3);
    $service=new Uc130BillingConsentService($secret);
    $scope=['group_id'=>$group,'commercial_version'=>1,'enrollment_ids'=>[101,102],'company_reference'=>'COMPANY:SYNTHETIC'];
    $proof=$service->describeScope($commercial,$scope);
    $billing=['name'=>'Synthetic Training SL','nif'=>'B-12345678','address'=>'Synthetic Street 10',
        'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'es','email'=>'test@example.invalid'];
    $payer=['name'=>'Synthetic operator','document'=>'12345678Z','source'=>'UNTRUSTED_BROWSER'];
    $request='22222222-2222-4222-8222-222222222222';
    $claims=$scope+['contract'=>'UC130-BILLING-CONSENT-GRANT-V1','request_id'=>$request,
        'actor'=>'synthetic-economic-operator','terminal'=>'001','expires_at'=>time()+180,'scope_hash'=>$proof['scope_hash']];
    $grant=Uc130CourseCheckoutContext::signBillingConsentGrant($claims,$secret);
    $tampered=$grant; $tampered['actor']='other';
    rejected(fn()=>$service->confirm($sif,$commercial,$tampered,$billing,$payer),'forged grant');
    $bad=$claims; $bad['scope_hash']=str_repeat('0',64);
    rejected(fn()=>$service->confirm($sif,$commercial,Uc130CourseCheckoutContext::signBillingConsentGrant($bad,$secret),$billing,$payer),'stale signed commercial hash');
    $invalid=$billing; $invalid['email']='invalid';
    rejected(fn()=>$service->confirm($sif,$commercial,$grant,$invalid,$payer),'existing billing policy rejects invalid data');
    check((int)$sif->query('SELECT COUNT(*) FROM uc130_billing_consent')->fetchColumn()===0,'failed confirmations write nothing');
    $admin->exec("GRANT SELECT ON uc130_consent_test.* TO 'uc130_consent_test_writer'@'%'");
    $admin->exec("GRANT INSERT ON uc130_consent_test.uc130_billing_consent TO 'uc130_consent_test_writer'@'%'");
    $writerSif=new PDO($dsn.';dbname='.$schema,'uc130_consent_test_writer','synthetic-consent-test-only',$options);
    $writerCommercial=new PDO($dsn.';dbname='.$schema,'uc130_consent_test_writer','synthetic-consent-test-only',$options);
    $first=$service->confirm($writerSif,$writerCommercial,$grant,$billing,$payer);
    check(is_string($first['consent_uuid']),'limited SELECT commercial + SELECT/INSERT consent grants execute real confirmation');
    check($first['confirmation']['billing']['nif']==='B12345678','owner policy normalizes fiscal document');
    check($first['confirmation']['payer']['source']==='PAY_CHECKOUT_DECLARED','payer provenance is server assigned');
    check(abs(time()-strtotime($first['confirmed_at']))<3,'server generates explicit confirmation time');
    check(strtotime($first['expires_at'])-strtotime($first['confirmed_at'])===1800,'fixed 1800 second TTL');
    check(array_keys($first['bindings'])===[101,102],'one receiver covers exact selected enrollments');
    check($first['bindings'][101]['origin_idpag_reference']==='501','original IDPAG bound unchanged');
    check($sif->query("SHOW TABLES LIKE 'redsys_payment_intent'")->fetchColumn()===false,'first consent requires no existing intent');
    $before=[$first['consent_uuid'],$first['confirmed_at']];
    usleep(1100000);
    $replay=$service->confirm($sif,$commercial,$grant,$billing,$payer);
    check([$replay['consent_uuid'],$replay['confirmed_at']]===$before,'idempotent replay preserves original confirmation timestamp');
    check((int)$sif->query('SELECT COUNT(*) FROM uc130_billing_consent')->fetchColumn()===1,'replay creates no new consent');
    $changed=$billing; $changed['address']='Different Street 20';
    rejected(fn()=>$service->confirm($sif,$commercial,$grant,$changed,$payer),'same request changed fiscal payload');
    $ownerClaims=$scope+['contract'=>'UC130-OWNER-GRANT-V1','handoff_id'=>'33333333-3333-4333-8333-333333333333',
        'checkout_request_id'=>'12121212-1212-4212-8212-121212121212',
        'payload_hash'=>str_repeat('a',64),'actor'=>$claims['actor'],'terminal'=>'001',
        'expires_at'=>time()+180,'consent_uuid'=>$first['consent_uuid']];
    $ownerGrant=Uc130CourseCheckoutContext::signGrant($ownerClaims,$secret);
    check($service->readConfirmation($sif,$commercial,$ownerGrant,101,$first['recipient'])===$first['confirmation'],'consumer reads canonical persisted consent');
    $mysqlRecipient=json_decode((string)execute($sif,'SELECT CAST(? AS JSON)',[json_encode($first['recipient'],JSON_THROW_ON_ERROR)])->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
    check($service->readConfirmation($sif,$commercial,$ownerGrant,101,$mysqlRecipient)===$first['confirmation'],'native MySQL JSON object key order is immaterial');
    foreach(['actor'=>'another-economic-operator','terminal'=>'002','company_reference'=>'OTHER:TENANT'] as $key=>$value) {
        $bad=$ownerClaims; $bad[$key]=$value;
        rejected(fn()=>$service->load($sif,$commercial,Uc130CourseCheckoutContext::signGrant($bad,$secret)),'different '.$key.' cannot use consent');
    }
    $other=$first['recipient']; $other['recipient_version']=str_repeat('0',64);
    rejected(fn()=>$service->readConfirmation($sif,$commercial,$ownerGrant,101,$other),'different fiscal recipient');
    rejected(fn()=>$service->readConfirmation($sif,$commercial,$ownerGrant,999,$first['recipient']),'unselected enrollment');
    $bad=$ownerClaims; $bad['enrollment_ids']=[101];
    rejected(fn()=>$service->load($sif,$commercial,Uc130CourseCheckoutContext::signGrant($bad,$secret)),'consent is bound to exact subset');
    $resolved=$service->resolveBindings($sif,$commercial,$scope);
    check($resolved[101]['consent_uuid']===$first['consent_uuid'],'first-link snapshot resolver reads fresh stored consent');
    check($service->resolveBindings($sif,$commercial,$scope+['actor'=>'other'])===[],'resolver respects optional actor scope');
    $subset=$scope; $subset['enrollment_ids']=[101];
    check($service->resolveBindings($sif,$commercial,$subset)===[],'preview cannot silently reuse consent from a different subset');
    foreach(['UPDATE uc130_billing_consent SET actor=actor','DELETE FROM uc130_billing_consent'] as $sql) {
        try { $sif->exec($sql); throw new RuntimeException('FAIL mutable consent'); }
        catch(PDOException $e) { check($e->getCode()==='45000','database rejects consent mutation'); }
    }
    // A genuine new explicit request creates a new immutable consent.
    $new=$claims; $new['request_id']='44444444-4444-4444-8444-444444444444';
    $sif->beginTransaction();
    $sif->query('SELECT COUNT(*) FROM uc130_billing_consent')->fetchColumn(); // pin an old repeatable-read snapshot
    $otherSif=new PDO($dsn.';dbname='.$schema,'root',(string)getenv('UC130_MYSQL_PASSWORD'),$options);
    $otherCommercial=new PDO($dsn.';dbname='.$schema,'root',(string)getenv('UC130_MYSQL_PASSWORD'),$options);
    $second=$service->confirm($otherSif,$otherCommercial,Uc130CourseCheckoutContext::signBillingConsentGrant($new,$secret),$changed,$payer);
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'current read sees a new correction despite an older caller transaction snapshot');
    $sif->rollBack();
    check($second['consent_uuid']!==$first['consent_uuid'],'new explicit confirmation gets a new immutable UUID');
    check($service->resolveBindings($sif,$commercial,$scope)[101]['recipient_version']===$second['recipient']['recipient_version'],'resolver chooses latest fresh explicit consent');
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'new explicit correction supersedes an already signed old grant');
    $ownerClaims['consent_uuid']=$second['consent_uuid'];
    $ownerGrant=Uc130CourseCheckoutContext::signGrant($ownerClaims,$secret);
    // Newest explicit consent supersedes older evidence for new handoff preparation.
    execute($commercial,"INSERT INTO uc130_commercial_draft VALUES ('55555555-5555-4555-8555-555555555555',?,'DRAFT')",[$group]);
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'unconfirmed commercial draft');
    $commercial->exec('DELETE FROM uc130_commercial_draft');
    execute($commercial,'UPDATE uc130_membership SET ended_at=UTC_TIMESTAMP() WHERE enrollment_id=102');
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'membership change without version bump');
    execute($commercial,'UPDATE uc130_membership SET ended_at=NULL WHERE enrollment_id=102');
    execute($commercial,'UPDATE uc130_commercial_line SET commercial_cents=7502 WHERE enrollment_id=102');
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'confirmed commercial price change');
    execute($commercial,'UPDATE uc130_commercial_line SET commercial_cents=7501 WHERE enrollment_id=102');
    execute($commercial,"UPDATE uc130_commercial_line SET origin_idpag_reference='999' WHERE enrollment_id=101");
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'historical IDPAG change');
    execute($commercial,"UPDATE uc130_commercial_line SET origin_idpag_reference='501' WHERE enrollment_id=101");
    execute($commercial,'UPDATE uc130_commercial_group SET commercial_version=2');
    rejected(fn()=>$service->load($sif,$commercial,$ownerGrant),'stale commercial version');
    execute($commercial,'UPDATE uc130_commercial_group SET commercial_version=1');
    check(!$sif->inTransaction()&&!$commercial->inTransaction(),'service closes only its own transactions');
    $sif->beginTransaction(); $commercial->beginTransaction();
    $service->load($sif,$commercial,$ownerGrant);
    check($sif->inTransaction()&&$commercial->inTransaction(),'owner source transactions remain open');
    $sif->rollBack(); $commercial->rollBack();
    // Insert a separate synthetic expired row without mutating the original.
    $stored=execute($sif,'SELECT * FROM uc130_billing_consent WHERE consent_uuid=?',[$first['consent_uuid']])->fetch(PDO::FETCH_ASSOC);
    unset($stored['consent_id']);
    $stored['consent_uuid']='66666666-6666-4666-8666-666666666666';
    $stored['request_id']='77777777-7777-4777-8777-777777777777';
    $expired=$first['confirmation']; $expired['confirmed_at']=gmdate('Y-m-d\TH:i:s\Z',time()-1801);
    $stored['confirmation_json']=json_encode($expired,JSON_THROW_ON_ERROR);
    $stored['confirmation_hash']=Uc130CourseCheckoutContext::hash($expired);
    $stored['confirmed_at']=gmdate('Y-m-d H:i:s',time()-1801); $stored['expires_at']=gmdate('Y-m-d H:i:s',time()-1);
    execute($sif,'INSERT INTO uc130_billing_consent ('.implode(',',array_keys($stored)).') VALUES ('.implode(',',array_fill(0,count($stored),'?')).')',array_values($stored));
    $expiredGrant=$ownerClaims; $expiredGrant['consent_uuid']=$stored['consent_uuid'];
    rejected(fn()=>$service->load($sif,$commercial,Uc130CourseCheckoutContext::signGrant($expiredGrant,$secret)),'expired consent cannot be renewed by loading');
    // Corrupt inserted metadata is rejected even if somebody could bypass immutable grants.
    $stored['consent_uuid']='88888888-8888-4888-8888-888888888888';
    $stored['request_id']='99999999-9999-4999-8999-999999999999';
    $stored['confirmation_json']=json_encode($first['confirmation'],JSON_THROW_ON_ERROR);
    $stored['confirmation_hash']=str_repeat('0',64);
    $stored['confirmed_at']=str_replace(['T','Z'],[' ',''],$first['confirmed_at']);
    $stored['expires_at']=str_replace(['T','Z'],[' ',''],$first['expires_at']);
    execute($sif,'INSERT INTO uc130_billing_consent ('.implode(',',array_keys($stored)).') VALUES ('.implode(',',array_fill(0,count($stored),'?')).')',array_values($stored));
    $corrupt=$ownerClaims; $corrupt['consent_uuid']=$stored['consent_uuid'];
    rejected(fn()=>$service->load($sif,$commercial,Uc130CourseCheckoutContext::signGrant($corrupt,$secret)),'corrupt confirmation hash');
    echo "PASS UC130 immutable initial billing consent: {$checks} MySQL checks\n";
} finally {
    if($sif->inTransaction()) $sif->rollBack();
    if($commercial->inTransaction()) $commercial->rollBack();
    $admin->exec('DROP DATABASE IF EXISTS '.$schema);
    $admin->exec("DROP USER IF EXISTS 'uc130_consent_test_writer'@'%'");
}
