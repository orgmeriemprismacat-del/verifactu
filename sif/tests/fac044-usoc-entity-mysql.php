<?php
declare(strict_types=1);

use Prisma\Sif\Service\StudentWalletDirectTransfer as Lease;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\Fac044UsocEntityTransfer as Transfer;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;

require dirname(__DIR__).'/src/autoload.php';

if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')throw new LogicException('Isolated CI runner required');
$connect=static fn()=>new PDO('mysql:host=127.0.0.1;dbname=fac044_usoc_test;charset=utf8mb4','root','root',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db=$connect();$observer=$connect();
$ddl=file_get_contents(dirname(__DIR__).'/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
$db->exec(explode(';',$ddl,2)[0]);
$check=static function(bool $ok):void{if(!$ok)throw new RuntimeException('Unexpected USOC journal state');};
$source='11111111-1111-4111-8111-111111111111';
$target='22222222-2222-4222-8222-222222222222';
$request='33333333-3333-4333-8333-333333333333';
$body=compact('source','target','request')+['actor'=>'test-operator','cents'=>500,
    'payment'=>'44444444-4444-4444-8444-444444444444','approval_sha256'=>str_repeat('a',64),'approval_ref'=>'test-only'];
$event=['resource_type'=>'FAC044_USOC_ENTITY_TRANSFER','action'=>'ENTITY_REALLOCATED','result'=>'SUCCEEDED',
    'request_id'=>$request,'correlation_id'=>'FAC044|ENTITY|'.$request,'actor_id'=>$body['actor'],
    'actor_type'=>'HUMAN','source_channel'=>'INTRANET','source_environment'=>'TEST',
    'after_hash'=>Binding::digest($body),'changeset'=>$body];
$repo=new SifAuditEventRepository();
$db->beginTransaction();
try{
    $check(!Transfer::hasEvents($db,$source));
    foreach([$source,$target] as $invoice){
        $repo->append($db,['resource_id'=>$invoice]+$event);
        $check(Transfer::hasEvents($db,$invoice));
    }
    $check((int)$observer->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===0);
    $observer->beginTransaction();
    try{
        $observer->query('SELECT ID FROM sif_audit_event FOR UPDATE NOWAIT');
        throw new RuntimeException('Concurrent lock was accepted');
    }catch(PDOException $e){
        $check((int)$e->errorInfo[1]===3572);
    }finally{$observer->rollBack();}
    $db->exec('SAVEPOINT duplicate_check');
    $repo->append($db,['resource_id'=>$source]+$event);
    try{
        Transfer::hasEvents($db,$source);
        throw new RuntimeException('Duplicate journal entry accepted');
    }catch(DomainException){}
    $db->exec('ROLLBACK TO SAVEPOINT duplicate_check');
    $check(Transfer::hasEvents($db,$source));
    $check((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===2);
}finally{$db->rollBack();}
$observer->beginTransaction();
try{
    $check(!Transfer::hasEvents($observer,$source)&&!Transfer::hasEvents($observer,$target));
}finally{$observer->rollBack();}
echo "USOC MySQL journal isolation, locking, duplicate detection and rollback PASS\n";
$check(Transfer::paid(3000,7000,7000)===['student_cents'=>3000,'entity_cents'=>7000,'total_cents'=>10000]);
$check(Transfer::paid(3000,2000,7000)['total_cents']===5000);
$check(Transfer::paid(3000,0,7000)['total_cents']===3000);
echo "USOC student total with actual entity payments PASS\n";

// Use the repository's own tables and frozen-document reader. No connection
// to WEB, DEV or an external provider is opened by this isolated CI test.
$schema=file_get_contents(dirname(__DIR__).'/database/bootstrap/sif_dev_full_2026-10-11.sql');
foreach(['factura','factura_linia','factura_registres','factura_rectificacio','payment_transaction',
    'payment_allocation','commercial_operation','usoc_financing_case','enrollment_fund_movement'] as $table){
    $check(preg_match('/CREATE TABLE IF NOT EXISTS '.$table.' \(.*?\) ENGINE=InnoDB[^;]+;/s',$schema,$match)===1);
    $db->exec($match[0]);
}
$uuid=new \Prisma\Sif\Domain\UuidGenerator();
$rect=$uuid->generate();$student1=$uuid->generate();$student2=$uuid->generate();
$case1=$uuid->generate();$case2=$uuid->generate();$charge=$uuid->generate();
$insert=static function(string $sql,array $values)use($db):void{$db->prepare($sql)->execute($values);};
$refundSchema=file_get_contents(dirname(__DIR__).'/database/migrations/2026_12_12_pending_refund_2178.sql');
foreach(['pending_refund_case','pending_refund_access'] as $table){
    $check(preg_match('/CREATE TABLE '.$table.' \(.*?\) ENGINE=InnoDB[^;]*;/s',$refundSchema,$match)===1);
    $db->exec($match[0]);
}
$caseId=$uuid->generate();
$refused=static function(callable $fn):void{
    try{$fn();}catch(DomainException){return;}
    throw new RuntimeException('Unexpected acceptance of a conflicting request');
};
$refused(fn()=>Transfer::paid(3000,7001,7000));
$lease=Lease::acquireRequest($db,$request);
$db->beginTransaction();
try{
    $hashes=[];
    foreach([$source,$target,$rect,$student1,$student2] as $i=>$invoice){
        $number='CI-'.($i+1);$total=$invoice===$rect?'-12.00':'12.00';
        $type=$invoice===$rect?'R1':'F1';
        $insert("INSERT INTO factura (UUID_FACTURA,IDEMPOTENCY_KEY,TIPUS_SERIE,ANY_FACT,NUM_SEQ,NUM_VISIBLE,TIPUS_FACTURA,
            DATA_EMISSIO,BILLING_NOM_RAO,BILLING_NIF_CIF,IMPORT_BASE,BASE_IMPOSABLE,TOTAL,SOURCE_CHANNEL,ESTAT_FACTURA,ESTAT_COBRAMENT)
            VALUES (?,?,'A',YEAR(UTC_DATE()),?,?,?,UTC_TIMESTAMP(),'CI','CI-ENTITY',?,?,?,'INTRANET',?,?)",
            [$invoice,$invoice,$i+1,$number,$type,$total,$total,$total,$invoice===$source?'RECTIFIED':'ISSUED',$invoice===$target?'PARTIAL':'PAID']);
        if($invoice!==$source&&$invoice!==$target)continue;
        $doc=['type'=>$type,'billing'=>['nif'=>'CI-ENTITY'],'totals'=>['total'=>$total],'lines'=>[]];
        $payload=$doc+['uuid_factura'=>$invoice,'num_visible'=>$number,'fiscal_snapshot'=>['invoice'=>$doc+['number'=>$number]]];
        $hashes[$invoice]=(new \Prisma\Sif\Domain\HashCalculator())->calculate($payload,null);
        $insert('INSERT INTO factura_registres (UUID_FACTURA,FISCAL_ORDER,HASH_FACT,PAYLOAD_JSON) VALUES (?,?,?,?)',
            [$invoice,$i+1,$hashes[$invoice],json_encode($payload,JSON_THROW_ON_ERROR)]);
    }
    foreach([[$case1,41,$student1,$source],[$case2,42,$student2,$target]] as [$case,$id,$student,$entity]){
        $insert("INSERT INTO usoc_financing_case (UUID_CASE,ID_INSC,IDPAG,UUID_STUDENT_INVOICE,UUID_ENTITY_INVOICE,
            STUDENT_AMOUNT,ENTITY_AMOUNT,CORRELATION_ID) VALUES (?,?,?,?,?,12,12,?)",[$case,$id,$id,$student,$entity,$case]);
    }
    $insert("INSERT INTO factura_rectificacio (UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_RECTIFICADA,MOTIU,MODE_RECTIFICACIO)
        VALUES (?,?,'CI','DIFERENCIES')",[$rect,$source]);
    foreach([[$charge,$source,'CHARGE','TRANSFERENCIA','12.00','INVOICE_PAYMENT',$charge],
        [$body['payment'],$target,'COMPENSATION','COMPENSACIO','5.00','FAC044_USOC_ENTITY',$event['correlation_id']]]
        as [$payment,$invoice,$kind,$method,$amount,$allocation,$key]){
        $insert("INSERT INTO payment_transaction (UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,METODE,SOURCE_CHANNEL,
            IMPORT,DATA_MOVIMENT,PAYLOAD_HASH) VALUES (?,?,?,?,'INTRANET',?,UTC_TIMESTAMP(),?)",
            [$payment,$key,$kind,$method,$amount,hash('sha256',$payment)]);
        $insert('INSERT INTO payment_allocation (UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO) VALUES (?,?,?,?)',
            [$payment,$invoice,$amount,$allocation]);
    }
    $insert("INSERT INTO pending_refund_case (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents)
        VALUES (?,?,?,'{}','AUTHORIZED',1200,1200,1200)",[$caseId,hash('sha256','UC013|ENTITY|'.$source,true),hash('sha256',$caseId,true)]);
    $insert('INSERT INTO pending_refund_access (case_id,actor_id,can_manage) VALUES (?,?,1)',[$caseId,$body['actor']]);
    $binding=$body+['case_id'=>$caseId,'from'=>41,'to'=>42,'funding'=>[$charge=>500],'origin_case'=>$case1,'target_case'=>$case2,
        'source_hash'=>$hashes[$source],'target_hash'=>$hashes[$target],'rectification'=>$rect,'holder_sha256'=>hash('sha256','CI-ENTITY')];
    unset($binding['approval_ref'],$binding['approval_sha256']);
    $binding['policy']=Transfer::POLICY;
    $binding['combined_key']=str_repeat('c',64);
    foreach([$source,$target] as $invoice)$repo->append($db,['resource_id'=>$invoice,'after_hash'=>Binding::digest($binding),'changeset'=>$binding]+$event);
    $check(Transfer::posted($db,$source)['remaining']===700);
    $check(Transfer::posted($db,$target)['funding']===[$charge=>500]);
    $refused(fn()=>Lease::acquireRequest($observer,$request));
    Lease::assertRequest($db,$lease);
    $db->commit();
}finally{
    if($db->inTransaction())$db->rollBack();
    Lease::releaseRequest($db,$lease);
}

// The second session did not receive the first response. Only the same
// operator and original proposal may recover the existing compensation.
$lease=Lease::acquireRequest($observer,$request);
$observer->beginTransaction();
try{
    $recover=['action'=>'recover_usoc_entity_transfer','origin'=>41,'selected'=>['id'=>42,'dni'=>'CI'],'request_id'=>$request];
    $confirm=['action'=>'confirm_usoc_entity_transfer','review_token'=>Transfer::originalToken($binding),
        'amount_cents'=>500,'funding'=>[$charge=>500]]+$recover;
    $scopes=[41=>['idpag'=>41],42=>['idpag'=>42]];
    $read=static fn(array $cmd)=>Transfer::replay($observer,$cmd,$scopes,$body['actor']);
    $from=['ID_INSC'=>41,'UUID_CASE'=>$case1,'UUID_ENTITY_INVOICE'=>$source];
    $to=['ID_INSC'=>42,'UUID_CASE'=>$case2,'UUID_ENTITY_INVOICE'=>$target];
    $plan=['key'=>$binding['combined_key'],'entity_cents'=>500];
    $resume=static fn(string $ref,array $dest,array $scope)=>Transfer::continuation($observer,$body['actor'],$ref,$from,$dest,$scope);
    $other=$uuid->generate();
    $check($resume($other,['UUID_ENTITY_INVOICE'=>null]+$to,$plan)===['phase'=>'INVOICE_PENDING']);
    $check($resume($other,$to,$plan)===['phase'=>'TRANSFER_PENDING']);
    $check($resume($request,$to,$plan)===['phase'=>'APPLIED','payment'=>$body['payment']]);
    $check(Transfer::continuation($observer,'other-operator',$request,$from,$to,$plan)===null);
    $refused(fn()=>$resume($request,$to,['key'=>str_repeat('d',64)]+$plan));
    $refused(fn()=>$resume($request,$to,['entity_cents'=>499]+$plan));
    $refused(fn()=>$resume($request,['ID_INSC'=>43]+$to,$plan));
    $observer->exec('SAVEPOINT before_denial');
    $observer->exec('DELETE FROM pending_refund_access');
    $check($resume($request,$to,$plan)===null&&$resume($other,$to,$plan)===null);
    $observer->exec('ROLLBACK TO SAVEPOINT before_denial');
    echo "USOC continuation stages, identity, revoked access and posted receipt PASS\n";
    $receipt=$read($recover);
    $check($receipt['status']==='APPLIED'&&$receipt['payment']===$body['payment']&&$receipt===$read($confirm));
    $check((int)$observer->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='COMPENSATION'")->fetchColumn()===1);
    $check($read(['request_id'=>$uuid->generate()]+$recover)===null);
    $refused(fn()=>$read(['review_token'=>str_repeat('0',64)]+$confirm));
    $refused(fn()=>$read(['funding'=>[$source=>500]]+$confirm));
    $refused(fn()=>Transfer::replay($observer,$recover,$scopes,'other-operator'));
    foreach(["DELETE FROM pending_refund_access","UPDATE pending_refund_case SET origin_key=UNHEX(SHA2('other',256))",
        "DELETE FROM sif_audit_event LIMIT 1","DELETE FROM sif_audit_event",
        "UPDATE payment_transaction SET IDEMPOTENCY_KEY='other' WHERE TIPUS_MOVIMENT='COMPENSATION'"] as $change){
        $observer->exec('SAVEPOINT before_change');
        $check($observer->exec($change)>0);
        $refused(fn()=>$read($recover));
        $observer->exec('ROLLBACK TO SAVEPOINT before_change');
    }
    Lease::assertRequest($observer,$lease);
}finally{
    $observer->rollBack();
    Lease::releaseRequest($observer,$lease);
}
echo "USOC concurrent reference, lost response, permission and orphan checks PASS\n";

$db->beginTransaction();
try{
    $check(Transfer::posted($db,$target)['remaining']===500);
    $observer->exec('SET SESSION innodb_lock_wait_timeout=1');
    $observer->beginTransaction();
    try{
        $observer->prepare('UPDATE payment_transaction SET IMPORT=11 WHERE UUID_PAYMENT=?')->execute([$charge]);
        throw new RuntimeException('An overlapping writer changed the locked source');
    }catch(PDOException $e){$check((int)$e->errorInfo[1]===1205);}
    finally{$observer->rollBack();}
    foreach([["UPDATE factura SET ESTAT_COBRAMENT='PAID' WHERE UUID_FACTURA=?",$target],
        ['UPDATE factura SET TOTAL=-11 WHERE UUID_FACTURA=?',$rect],
        ['UPDATE payment_allocation SET IMPORT_ASSIGNAT=6 WHERE UUID_PAYMENT=?',$body['payment']],
        ['DELETE FROM sif_audit_event WHERE RESOURCE_ID=?',$source]] as [$sql,$id]){
        $db->exec('SAVEPOINT inconsistent');
        $insert($sql,[$id]);
        try{
            Transfer::posted($db,$target);
            throw new RuntimeException('Unreconciled transfer accepted');
        }catch(DomainException){}
        $db->exec('ROLLBACK TO SAVEPOINT inconsistent');
    }
}finally{$db->rollBack();}
$observer->beginTransaction();
try{$check(Transfer::posted($observer,$source)['remaining']===700);}
finally{$observer->rollBack();}
echo "USOC MySQL partial attribution, concurrent writer and fiscal reconciliation PASS\n";
