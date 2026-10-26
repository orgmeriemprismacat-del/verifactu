<?php
declare(strict_types=1);

/** Isolated Docker fixture only. Never accepts a hosting DSN or existing schema.
 * docker network create uc044-tests
 * docker run -d --name uc044-mysql --network uc044-tests -e MYSQL_ALLOW_EMPTY_PASSWORD=yes mysql:8.4 --mysqlx=OFF
 * docker run --rm --network uc044-tests -v "$PWD":/app -w /app verifactu-php:8.4 php sif/tests/run-uc044-mysql.php --disposable-container
 */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Repository\PdoFactRelationMaintenanceStore;
use Prisma\Sif\Service\FactRelationMaintenanceService;
use Prisma\Sif\Domain\UuidGenerator;

if (($argv[1]??'')!=='--disposable-container') {
    fwrite(STDERR,"Requires a fresh disposable uc044-mysql container; no hosting DSN accepted.\n"); exit(2);
}
const U44_UUID='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
function check44(bool $ok,string $message='Assertion failed'):void { if(!$ok) throw new RuntimeException($message); }
function connect44(string $database='',string $user='root',string $password=''):PDO {
    return new PDO('mysql:host=uc044-mysql;'.($database!==''?'dbname='.$database.';':'').'charset=utf8mb4',$user,$password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
function deny44(callable $f):void { try {$f();} catch(Throwable) {return;} throw new RuntimeException('Expected refusal'); }
// Two fresh PHP processes exercise the same persisted command concurrently.
if (($argv[2]??'')==='--worker') {
    $input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
    echo json_encode(confirm44(service44(),$input['actor'],$input['command']),JSON_THROW_ON_ERROR);
    exit;
}
final class Uc044FaultConnection extends PDO {
    public bool $loseCommitAck=false;
    public bool $failFinalAudit=false;
    private int $audits=0;
    public function commit():bool {
        $ok=parent::commit();
        if($this->loseCommitAck) {$this->loseCommitAck=false;throw new PDOException('Synthetic lost commit acknowledgement');}
        return $ok;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if($this->failFinalAudit && str_contains($query,'INSERT INTO sif_audit_event') && ++$this->audits===2) {
            $this->failFinalAudit=false;throw new PDOException('Synthetic final audit outage');
        }
        return parent::prepare($query,$options);
    }
}
function fault44(string $database,string $user,string $password):Uc044FaultConnection {
    return new Uc044FaultConnection('mysql:host=uc044-mysql;dbname='.$database.';charset=utf8mb4',$user,$password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
$root=dirname(__DIR__,2);
$admin=connect44();
check44(str_starts_with((string)$admin->query('SELECT VERSION()')->fetchColumn(),'8.4.'),'MySQL 8.4 required');
foreach(['sif_dev','web_dev'] as $name) {
    $q=$admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');$q->execute([$name]);
    check44((int)$q->fetchColumn()===0,'Refusing existing schema: '.$name.'; create a fresh disposable container');
}
$admin->exec('CREATE DATABASE sif_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$admin->exec('CREATE DATABASE web_dev CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$sif=connect44('sif_dev');$web=connect44('web_dev');
$sif->exec(file_get_contents($root.'/sif/database/migrations/2026_06_02_000001_create_sif_core.sql'));
// Exercise canonical audit DDL; the remaining UC schemas are outside this fixture.
$audit=file_get_contents($root.'/sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql');
foreach(['sif_audit_event','operational_event'] as $table) {
    check44(preg_match('/CREATE TABLE IF NOT EXISTS '.$table.' \(.*?\) ENGINE=InnoDB[^;]*;/s',$audit,$m)===1);
    $sif->exec($m[0]);
}
$sif->exec(file_get_contents($root.'/sif/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_commands.sql'));
$schema=file_get_contents($root.'/web/database/schema-candidates/web_pre_separated_candidate_2026-10-11.sql');
check44(preg_match('/CREATE TABLE `fact_rels` \(.*?\) ENGINE=InnoDB[^;]*;/s',$schema,$m)===1);
$web->exec($m[0]);
$web->exec('CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY, FACTURA_RELACIONADA INT NULL, `ANY` VARCHAR(32), ENTITAT BIGINT NULL, INDEX(FACTURA_RELACIONADA)) ENGINE=InnoDB');
$web->exec(file_get_contents($root.'/web/database/migrations/2026_10_16_000044_add_fact_relation_maintenance_history.sql'));
// These credentials exist only in this disposable container.
$admin->exec("CREATE USER 'uc044_sif'@'%' IDENTIFIED BY 'fixture_sif_only'; CREATE USER 'uc044_web'@'%' IDENTIFIED BY 'fixture_web_only'");
foreach(['factura','factura_linia','fact_rels','factura_rectificacio'] as $table) $admin->exec("GRANT SELECT ON sif_dev.$table TO 'uc044_sif'@'%'");
foreach(['fact_relation_maintenance_command','sif_audit_event','operational_event'] as $table) $admin->exec("GRANT SELECT,INSERT ON sif_dev.$table TO 'uc044_sif'@'%'");
$admin->exec("GRANT UPDATE (STATUS,RESULT_JSON,FINISHED_AT) ON sif_dev.fact_relation_maintenance_command TO 'uc044_sif'@'%'");
$admin->exec("GRANT SELECT ON web_dev.inscripcions TO 'uc044_web'@'%'; GRANT SELECT,UPDATE (FACTURA_RELACIONADA,SYNC_STATE) ON web_dev.fact_rels TO 'uc044_web'@'%'; GRANT SELECT,INSERT ON web_dev.fact_relation_maintenance_event TO 'uc044_web'@'%'");
$sif->prepare("INSERT INTO factura (UUID_FACTURA,IDEMPOTENCY_KEY,TIPUS_SERIE,ANY_FACT,NUM_SEQ,NUM_VISIBLE,DATA_EMISSIO,BILLING_NOM_RAO,BILLING_NIF_CIF,IMPORT_BASE,BASE_IMPOSABLE,TOTAL,SOURCE_CHANNEL) VALUES (?,'fixture-invoice','A',2026,1,'A/2026/1',NOW(),'Synthetic company','SYNTHETIC',200,200,200,'INTRANET')")->execute([U44_UUID]);
foreach([101,102,103] as $id) {
    $sif->prepare("INSERT INTO fact_rels (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,FACTURA_RELACIONADA,VISIBLE_ALUMNE) VALUES (?,'INSCRIPCIO',?,'ORIGIN',700,0)")->execute([U44_UUID,$id]);
    $web->prepare('INSERT INTO inscripcions VALUES (?,700,\'2026\',NULL)')->execute([$id]);
}
$web->prepare("INSERT INTO fact_rels (FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,SYNC_STATE,IDEMPOTENCY_KEY) VALUES (999,?,'INVOICE','REVIEW_REQUIRED','historical-key')")->execute([strtoupper(U44_UUID)]);
$actor=['actor_id'=>'staff-1','roles'=>['MAINTAINER'],'request_id'=>(new UuidGenerator())->generate()];
function service44(?PDO $sif=null,?PDO $web=null):FactRelationMaintenanceService {
    return new FactRelationMaintenanceService(new PdoFactRelationMaintenanceStore(
        $sif??connect44('sif_dev','uc044_sif','fixture_sif_only'),$web??connect44('web_dev','uc044_web','fixture_web_only'),'development'),['AUDITOR'],['MAINTAINER']);
}
function command44(FactRelationMaintenanceService $s,array $actor,string $operation='REPAIR_GROUP'):array {
    $p=['action'=>'preview','uuid_factura'=>U44_UUID,'link_id'=>1,'operation'=>$operation];
    if($operation==='REPAIR_GROUP') $p['target_group']=700;
    $preview=$s->handle($actor,$p);
    return $p+['confirmed'=>true,'reason'=>'ORIGIN_MAPPING_CORRECTION','expected_fingerprint'=>$preview['preview']['fingerprint'],
        'idempotency_key'=>(new UuidGenerator())->generate(),'correlation_id'=>(new UuidGenerator())->generate()];
}
function confirm44(FactRelationMaintenanceService $s,array $actor,array $c):array {$c['action']='confirm';return $s->handle($actor,$c);}
$tests=[];$service=service44();
$tests['group_three_sources_null_lines_no_individual_rights']=function()use($service,$actor):void {
    $v=$service->handle($actor,['action'=>'view','uuid_factura'=>U44_UUID]);
    check44(count($v['snapshot']['relations'])===3 && $v['snapshot']['lines']===[] && !$v['individual_invoice_access_authorized']);
};
$tests['repair_native_pdo_and_column_grants']=function()use($service,$actor,$web,$sif):void {
    $r=confirm44($service,$actor,command44($service,$actor));
    check44($r['ok'] && $r['status']==='APPLIED',json_encode($r));
    check44((int)$web->query('SELECT FACTURA_RELACIONADA FROM fact_rels')->fetchColumn()===700);
    check44((int)$sif->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===2);
    check44((int)$sif->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()===2);
    check44((int)$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn()===1);
};
$tests['terminal_replay_after_native_json_roundtrip']=function()use($service,$actor,$sif):void {
    $c=command44($service,$actor,'VERIFY_LINK');$r=confirm44($service,$actor,$c);
    check44($r['status']==='NO_CHANGE');$a=$actor;$a['request_id']=(new UuidGenerator())->generate();
    $rr=confirm44($service,$a,$c);check44($rr['ok'] && $rr['replayed'] && $rr['uuid_item']===$r['uuid_item']);
    $c['reason']='OTHER_REASON';deny44(fn()=>confirm44($service,$a,$c));
};
$tests['stale_preview_no_web_receipt']=function()use($service,$actor,$web):void {
    $c=command44($service,$actor,'VERIFY_LINK');$web->exec("UPDATE inscripcions SET `ANY`='2027' WHERE ID=101");
    $count=$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn();
    $r=confirm44($service,$actor,$c);check44(!$r['ok'] && $r['status']==='REVIEW_REQUIRED');
    check44($count===$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn());
    $web->exec("UPDATE inscripcions SET `ANY`='2026' WHERE ID=101");
};
$tests['web_commit_ack_lost_recovers_native_receipt']=function()use($actor,$web):void {
    $w=fault44('web_dev','uc044_web','fixture_web_only');$s=service44(null,$w);
    $c=command44($s,$actor,'VERIFY_LINK');$w->loseCommitAck=true;
    deny44(fn()=>confirm44($s,$actor,$c));
    $count=$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn();
    $r=confirm44($s,$actor,$c);
    check44($r['ok'] && $r['recovered_from_web_receipt'] && $r['result_is_historical']);
    check44($count===$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn());
};
$tests['sif_final_audit_outage_recovers_after_web_commit']=function()use($actor,$web):void {
    $a=fault44('sif_dev','uc044_sif','fixture_sif_only');$s=service44($a);$a->failFinalAudit=true;
    $c=command44($s,$actor,'VERIFY_LINK');deny44(fn()=>confirm44($s,$actor,$c));
    $count=$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn();
    $r=confirm44($s,$actor,$c);
    check44($r['ok'] && $r['recovered_from_web_receipt']);
    check44($count===$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn());
};
$tests['two_process_same_command_exactly_one_receipt']=function()use($service,$actor,$web):void {
    $c=command44($service,$actor,'VERIFY_LINK');$processes=[];
    $count=(int)$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn();
    for($i=0;$i<2;$i++) {
        $a=$actor;$a['request_id']=(new UuidGenerator())->generate();
        $proc=proc_open([PHP_BINARY,__FILE__,'--disposable-container','--worker'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        check44(is_resource($proc));fwrite($pipes[0],json_encode(['actor'=>$a,'command'=>$c]));fclose($pipes[0]);
        $processes[]=[$proc,$pipes];
    }
    $results=[];
    foreach($processes as [$proc,$pipes]) {
        $out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
        check44(proc_close($proc)===0 && $err==='', $out.' '.$err);
        $r=json_decode($out,true,64,JSON_THROW_ON_ERROR);check44($r['ok']);$results[]=$r;
    }
    check44($results[0]['uuid_item']===$results[1]['uuid_item']);
    check44((int)$web->query('SELECT COUNT(*) FROM fact_relation_maintenance_event')->fetchColumn()===$count+1);
};
$tests['shared_source_lock_blocks_concurrent_enrollment_change']=function()use($web):void {
    $reader=connect44('web_dev','uc044_web','fixture_web_only');$writer=connect44('web_dev');
    $writer->exec('SET SESSION innodb_lock_wait_timeout=1');$reader->beginTransaction();
    try {
        $reader->query('SELECT ID FROM inscripcions WHERE ID=101 FOR SHARE')->fetchAll();
        try {$writer->exec('UPDATE inscripcions SET FACTURA_RELACIONADA=999 WHERE ID=101');throw new RuntimeException('Write bypassed source lock');}
        catch(PDOException $e) {check44(($e->errorInfo[1]??null)===1205,'Expected real InnoDB lock wait timeout');}
    } finally {$reader->rollBack();}
    check44((int)$web->query('SELECT FACTURA_RELACIONADA FROM inscripcions WHERE ID=101')->fetchColumn()===700);
};
$tests['history_native_json']=function()use($service,$actor):void {
    $r=$service->handle($actor,['action'=>'history','uuid_factura'=>U44_UUID]);
    check44(count($r['history'])===6 && $r['history'][0]['ACTOR_ID']==='staff-1');
};
$tests['immutable_history_trigger_even_for_owner']=function()use($web):void {
    deny44(fn()=>$web->exec("UPDATE fact_relation_maintenance_event SET REASON_CODE='FORGED'"));
    deny44(fn()=>$web->exec('DELETE FROM fact_relation_maintenance_event'));
};
$tests['restricted_accounts_cannot_rewrite_identity_or_fiscal_data']=function():void {
    $s=connect44('sif_dev','uc044_sif','fixture_sif_only');$w=connect44('web_dev','uc044_web','fixture_web_only');
    deny44(fn()=>$s->exec("UPDATE factura SET TOTAL=0"));
    deny44(fn()=>$s->exec("UPDATE fact_relation_maintenance_command SET INPUT_HASH=REPEAT('0',64)"));
    deny44(fn()=>$w->exec("UPDATE fact_rels SET SIF_UUID_FACTURA='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee'"));
    deny44(fn()=>$w->exec('UPDATE inscripcions SET FACTURA_RELACIONADA=999'));
};
$tests['auditor_cannot_confirm']=function()use($service,$actor):void {
    $c=command44($service,$actor,'VERIFY_LINK');$a=$actor;$a['roles']=['AUDITOR'];deny44(fn()=>confirm44($service,$a,$c));
};
$tests['fiscal_graph_and_money_unchanged']=function()use($sif,$web):void {
    check44($sif->query('SELECT TOTAL FROM factura')->fetchColumn()==='200.00');
    foreach(['factura_registres','payment_transaction','payment_allocation','fiscal_queue'] as $t) check44((int)$sif->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()===0);
    check44((int)$sif->query('SELECT COUNT(*) FROM fact_rels WHERE VISIBLE_ALUMNE=0 AND ID_FACTURA_LINIA IS NULL')->fetchColumn()===3);
    check44($web->query('SELECT SIF_UUID_FACTURA FROM fact_rels')->fetchColumn()===strtoupper(U44_UUID));
};
// Canonical writer/outbox migrations; no edits to the historical DDL.
$sif->exec(file_get_contents($root.'/sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql'));
$sif->exec(file_get_contents($root.'/sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql'));
$admin->exec("CREATE USER 'uc044_outbox'@'%' IDENTIFIED BY 'fixture_outbox_only'; CREATE USER 'uc044_writer'@'%' IDENTIFIED BY 'fixture_writer_only'");
foreach(['factura','fact_rels','factura_linia','factura_rectificacio'] as $table) $admin->exec("GRANT SELECT ON sif_dev.$table TO 'uc044_outbox'@'%'");
$admin->exec("GRANT SELECT,INSERT,UPDATE ON sif_dev.web_invoice_relation_outbox TO 'uc044_outbox'@'%'; GRANT SELECT,INSERT ON sif_dev.web_invoice_relation_projection_event TO 'uc044_outbox'@'%'");
// The existing writer uses FOR UPDATE on sources. LOCK TABLES allows those
// reads without granting the worker any enrollment UPDATE permission.
$admin->exec("GRANT SELECT ON web_dev.inscripcions TO 'uc044_writer'@'%'; GRANT LOCK TABLES ON web_dev.* TO 'uc044_writer'@'%'; GRANT SELECT,INSERT,UPDATE (SYNC_STATE) ON web_dev.fact_rels TO 'uc044_writer'@'%'");
function projectionWorker44(string $root):array {
    $environment=[
        'SIF_ENV'=>'development','SIF_RUNTIME_SECRETS_FILE'=>$root.'/sif/tests/uc044-no-private-file.ini',
        'SIF_DB_DSN'=>'mysql:host=uc044-mysql;dbname=sif_dev;charset=utf8mb4',
        'SIF_DB_USER'=>'uc044_outbox','SIF_DB_PASSWORD'=>'fixture_outbox_only',
        'WEB_BRIDGE_WRITE_DSN'=>'mysql:host=uc044-mysql;dbname=web_dev;charset=utf8mb4',
        'WEB_BRIDGE_WRITE_USER'=>'uc044_writer','WEB_BRIDGE_WRITE_PASSWORD'=>'fixture_writer_only',
        'SIF_WEB_FACT_RELS_WORKER_ENABLED'=>'1','SIF_WEB_FACT_RELS_OUTBOX_ENABLED'=>'1',
    ];
    $proc=proc_open([PHP_BINARY,$root.'/sif/scripts/sync-web-invoice-relations.php','--max=1'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$environment);
    check44(is_resource($proc));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);fclose($pipes[2]);check44(proc_close($proc)===0,$out.' '.$err);
    return json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
$tests['worker_mixed_evidence_review_retry_and_same_uuid_recovery']=function()use($sif,$web,$root):void {
    $before=$web->query('SELECT * FROM fact_rels')->fetchAll();
    $sif->prepare("INSERT INTO fact_rels (UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,FACTURA_RELACIONADA,VISIBLE_ALUMNE) VALUES (?,'INSCRIPCIO',101,NULL,0)")->execute([U44_UUID]);
    $duplicate=(int)$sif->lastInsertId();
    $outbox=new \Prisma\Sif\Service\WebInvoiceRelationOutbox();
    $sif->beginTransaction();$outbox->enqueue($sif,U44_UUID);$sif->commit();
    try {
        $r=projectionWorker44($root);check44($r['states']['REVIEW_REQUIRED']===1);
        check44($sif->query('SELECT STATUS FROM web_invoice_relation_outbox')->fetchColumn()==='REVIEW_REQUIRED');
        $r=projectionWorker44($root);check44($r['processed']===0,'review must not auto-retry');
        // Explicit synthetic operator recheck: same source is still contradictory.
        $sif->exec("UPDATE web_invoice_relation_outbox SET STATUS='RETRY',NEXT_ATTEMPT_AT=NOW(6)");
        $r=projectionWorker44($root);check44($r['states']['REVIEW_REQUIRED']===1);
        check44($before===$web->query('SELECT * FROM fact_rels')->fetchAll(),'conflict/recheck mutated WEB');
        check44((int)$sif->query('SELECT COUNT(*) FROM web_invoice_relation_projection_event')->fetchColumn()===2);
    } finally {
        // Restore only this test's synthetic duplicate, never a production source.
        $sif->prepare('DELETE FROM fact_rels WHERE ID=?')->execute([$duplicate]);
    }
    $sif->exec("UPDATE web_invoice_relation_outbox SET STATUS='RETRY',NEXT_ATTEMPT_AT=NOW(6)");
    $r=projectionWorker44($root);check44($r['states']['DONE']===1);
    check44($before===$web->query('SELECT * FROM fact_rels')->fetchAll(),'recovery duplicated or changed link');
    check44((int)$sif->query('SELECT COUNT(*) FROM factura')->fetchColumn()===1,'recovery reissued invoice');
};
$tests['worker_web_outage_retries_same_document_without_second_link']=function()use($sif,$web,$root):void {
    $before=$web->query('SELECT * FROM fact_rels')->fetchAll();
    $sif->exec("UPDATE web_invoice_relation_outbox SET STATUS='RETRY',NEXT_ATTEMPT_AT=NOW(6)");
    $web->exec('RENAME TABLE fact_rels TO uc044_fixture_unavailable_fact_rels');
    try {
        $r=projectionWorker44($root);check44($r['states']['RETRY']===1);
        check44($sif->query('SELECT LAST_CODE FROM web_invoice_relation_outbox')->fetchColumn()==='WEB_PROJECTION_UNAVAILABLE');
    } finally {$web->exec('RENAME TABLE uc044_fixture_unavailable_fact_rels TO fact_rels');}
    $sif->exec('UPDATE web_invoice_relation_outbox SET NEXT_ATTEMPT_AT=NOW(6)');
    $r=projectionWorker44($root);check44($r['states']['DONE']===1);
    check44($before===$web->query('SELECT * FROM fact_rels')->fetchAll(),'outage recovery changed identity/key');
    foreach(['payment_transaction','factura_registres','fiscal_queue'] as $t) check44((int)$sif->query('SELECT COUNT(*) FROM '.$t)->fetchColumn()===0);
};
// Real local HTTP -> HMAC/anti-replay -> service -> native MySQL.
$sif->exec(file_get_contents($root.'/sif/database/migrations/2026_09_29_000009_add_internal_api_replay_guard.sql'));
$admin->exec("GRANT SELECT,INSERT ON sif_dev.internal_api_request TO 'uc044_sif'@'%'");
$socket=stream_socket_server('tcp://127.0.0.1:0');check44(is_resource($socket));
$address=stream_socket_get_name($socket,false);fclose($socket);
$secret=bin2hex(random_bytes(32));$httpLog=tempnam(sys_get_temp_dir(),'uc044-http-');
$httpEnv=[
    'SIF_ENV'=>'development','SIF_RUNTIME_SECRETS_FILE'=>$httpLog.'.absent',
    'SIF_DB_DSN'=>'mysql:host=uc044-mysql;dbname=sif_dev;charset=utf8mb4',
    'SIF_DB_USER'=>'uc044_sif','SIF_DB_PASSWORD'=>'fixture_sif_only',
    'SIF_UC044_WEB_DSN'=>'mysql:host=uc044-mysql;dbname=web_dev;charset=utf8mb4',
    'SIF_UC044_WEB_USER'=>'uc044_web','SIF_UC044_WEB_PASSWORD'=>'fixture_web_only',
    'SIF_UC044_ENABLED'=>'1','SIF_UC044_READ_ROLES'=>'AUDITOR','SIF_UC044_WRITE_ROLES'=>'MAINTAINER',
    'SIF_INTERNAL_API_KEY_ID'=>'uc044-test','SIF_INTERNAL_API_SECRET'=>$secret,
];
$server=proc_open([PHP_BINARY,'-S',$address,'-t',$root.'/sif/public'],
    [0=>['pipe','r'],1=>['file',$httpLog,'a'],2=>['file',$httpLog,'a']],$serverPipes,null,$httpEnv);
check44(is_resource($server));fclose($serverPipes[0]);
for($i=0;$i<40;$i++) {
    $probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.1);
    if(is_resource($probe)) {fclose($probe);break;}usleep(50000);
}
function http44(string $address,string $secret,array $payload,string $role='MAINTAINER',?string $request=null,bool $valid=true,string $method='POST'):array {
    $raw=json_encode($payload,JSON_THROW_ON_ERROR);$request??=(new UuidGenerator())->generate();$time=(string)time();
    $path='/api/fact-relations/manage.php';
    $canonical=implode("\n",[$method,$path,$time,$request,'staff-1',$role,hash('sha256',$raw)]);
    $signature=hash_hmac('sha256',$canonical,$valid?$secret:'wrong-fixture-secret');
    $headers=['Content-Type: application/json','X-SIF-Key-ID: uc044-test','X-SIF-Timestamp: '.$time,
        'X-SIF-Request-ID: '.$request,'X-SIF-Actor-ID: staff-1','X-SIF-Actor-Roles: '.$role,'X-SIF-Signature: '.$signature];
    $body=file_get_contents('http://'.$address.$path,false,stream_context_create(['http'=>[
        'method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$raw,'ignore_errors'=>true,'timeout'=>5]]));
    preg_match('/HTTP\/\S+ (\d+)/',$http_response_header[0]??'',$status);
    return [(int)($status[1]??0),json_decode((string)$body,true,64,JSON_THROW_ON_ERROR),$http_response_header];
}
$tests['http_method_denied']=function()use($address,$secret):void {
    [$status]=http44($address,$secret,[],method:'GET');check44($status===405);
};
$tests['http_invalid_hmac_denied']=function()use($address,$secret):void {
    [$status]=http44($address,$secret,['action'=>'view','uuid_factura'=>U44_UUID],valid:false);check44($status===401);
};
$tests['http_authenticated_view_and_replay_guard']=function()use($address,$secret):void {
    $id=(new UuidGenerator())->generate();$p=['action'=>'view','uuid_factura'=>U44_UUID];
    [$status,$r,$headers]=http44($address,$secret,$p,request:$id);check44($status===200 && $r['ok']);
    check44(in_array('Cache-Control: private, no-store, max-age=0',$headers,true));
    [$status]=http44($address,$secret,$p,request:$id);check44($status===409);
};
$tests['http_preview_confirm_and_fresh_request_replay']=function()use($address,$secret):void {
    $p=['action'=>'preview','uuid_factura'=>U44_UUID,'link_id'=>1,'operation'=>'VERIFY_LINK'];
    [$status,$r]=http44($address,$secret,$p);check44($status===200,json_encode($r));
    $c=$p;$c['action']='confirm';$c+=['confirmed'=>true,'reason'=>'OPERATOR_VERIFICATION',
        'expected_fingerprint'=>$r['preview']['fingerprint'],'idempotency_key'=>(new UuidGenerator())->generate(),
        'correlation_id'=>(new UuidGenerator())->generate()];
    [$status,$r]=http44($address,$secret,$c);check44($status===200 && $r['status']==='NO_CHANGE',json_encode($r));
    [$status,$rr]=http44($address,$secret,$c);check44($status===200 && $rr['replayed'] && $rr['uuid_item']===$r['uuid_item']);
};
$tests['http_read_role_cannot_confirm']=function()use($address,$secret):void {
    [$status]=http44($address,$secret,['action'=>'confirm','uuid_factura'=>U44_UUID],role:'AUDITOR');check44($status===403);
};
$passed=0;$failed=0;
foreach($tests as $name=>$test) {try{$test();$passed++;echo '[PASS] '.$name."\n";}catch(Throwable $e){$failed++;echo '[FAIL] '.$name.': '.$e->getMessage()."\n";}}
proc_terminate($server);proc_close($server);unlink($httpLog);
echo json_encode(['suite'=>'UC044_MYSQL_84','passed'=>$passed,'failed'=>$failed,'mysql_executed'=>true,'http_executed'=>true,'hosting_accessed'=>false,'schema_scope'=>'disposable uc044-mysql container only']),"\n";
exit($failed===0?0:1);
