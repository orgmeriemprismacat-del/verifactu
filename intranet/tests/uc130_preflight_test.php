<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/scripts/uc130-preflight.php';

$passed=0;
function check(bool $condition,string $name):void { global $passed; if(!$condition)throw new RuntimeException($name);++$passed; }
function state(array $report,string $id):?string { foreach($report['checks']as$c)if($c['id']===$id)return $c['status'];return null; }
function erase(string $path):void { if(is_link($path)||is_file($path)){unlink($path);return;}foreach(scandir($path)as$name)if($name!=='.'&&$name!=='..')erase($path.'/'.$name);rmdir($path); }
final class Uc130PreflightIdentityColumn extends PDOStatement
{
    public function __construct(private mixed $value) {}
    public function fetchColumn(int $column=0):mixed { return $this->value; }
}
final class Uc130PreflightIdentityPdo extends PDO
{
    public function __construct(private mixed $server,private mixed $account) {}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false
    {
        $value=match($query){'SELECT @@server_uuid'=>$this->server,'SELECT CURRENT_USER()'=>$this->account,
            default=>throw new RuntimeException('Only read-only identity queries expected')};
        if($value instanceof Throwable)throw $value;
        return new Uc130PreflightIdentityColumn($value);
    }
}
function relationship(PDO $reader,PDO $owner):array
{ $preflight=new Uc130Preflight();$preflight->inspectOwnerRelationship($reader,$owner);return $preflight->report(); }
$repo=dirname(__DIR__,2);$tmp=sys_get_temp_dir().'/uc130-preflight-'.bin2hex(random_bytes(6));
mkdir($tmp.'/source/intranet/config',0700,true);mkdir($tmp.'/source/sif/src/Service',0700,true);mkdir($tmp.'/public',0700);mkdir($tmp.'/private',0700);
file_put_contents($tmp.'/source/intranet/page.php','<?php // fixture');copy($tmp.'/source/intranet/page.php',$tmp.'/public/page.php');
copy($repo.'/sif/src/Service/Uc130ReceiptFence.php',$tmp.'/source/sif/src/Service/Uc130ReceiptFence.php');
copy($repo.'/sif/src/Service/Uc130ReceiptFence.php',$tmp.'/private/fence.php');
file_put_contents($tmp.'/private/runtime.php','<?php file_put_contents('.var_export($tmp.'/EXECUTED',true).',"bad");');
$manifest=['entries'=>[['source'=>'intranet/page.php','destination'=>'public-intranet/page.php','category'=>'public-intranet']]];
file_put_contents($tmp.'/source/intranet/config/uc130-deployment-manifest.json',json_encode($manifest));
$options=['root'=>$tmp.'/source','document-root'=>$tmp.'/public','runtime-file'=>$tmp.'/private/runtime.php','receipt-fence-code'=>$tmp.'/private/fence.php'];
$oldOrigin=getenv('INTRANET_ALLOWED_ORIGINS');$oldEnabled=getenv('PRISMA_UC130_ENABLED');
putenv('INTRANET_ALLOWED_ORIGINS=https://fixture.invalid');putenv('PRISMA_UC130_ENABLED=0');
try {
    $report=(new Uc130Preflight())->run($options);
    check($report['status']==='BLOCKED'&&state($report,'sif.database')==='BLOCKED','offline remains BLOCKED');
    check(state($report,'runtime.private_file')==='PASS'&&!file_exists($tmp.'/EXECUTED'),'private config inspected without execution');
    check(state($report,'hosting.file.page.php')==='PASS','installed public hash matches');
    check(state($report,'runtime.receipt_code')==='PASS','private canonical fence code matches');
    file_put_contents($tmp.'/public/page.php','changed');
    check(state((new Uc130Preflight())->run($options),'hosting.file.page.php')==='FAIL','changed deployed source rejected');
    unlink($tmp.'/public/page.php');symlink($tmp.'/source/intranet/page.php',$tmp.'/public/page.php');
    check(state((new Uc130Preflight())->run($options),'hosting.file.page.php')==='FAIL','public symlink escape rejected');
    unlink($tmp.'/public/page.php');copy($tmp.'/source/intranet/page.php',$tmp.'/public/page.php');
    copy($tmp.'/private/runtime.php',$tmp.'/public/runtime.php');
    check(state((new Uc130Preflight())->run(array_replace($options,['runtime-file'=>$tmp.'/public/runtime.php'])),'runtime.private_file')==='FAIL','public runtime rejected');
    check(state((new Uc130Preflight())->run(array_replace($options,['document-root'=>$tmp.'/public/runtime.php'])),'runtime.document_root')==='FAIL','DocumentRoot must be a directory');
    check(state((new Uc130Preflight())->run(array_replace($options,['document-root'=>'/'])),'runtime.private_file')==='FAIL','Filesystem root DocumentRoot cannot have an outside private runtime');
    symlink($tmp.'/public/runtime.php',$tmp.'/private/alias.php');
    check(state((new Uc130Preflight())->run(array_replace($options,['runtime-file'=>$tmp.'/private/alias.php'])),'runtime.private_file')==='FAIL','private runtime symlink into public rejected');
    copy($tmp.'/private/fence.php',$tmp.'/public/fence.php');
    check(state((new Uc130Preflight())->run(array_replace($options,['receipt-fence-code'=>$tmp.'/public/fence.php'])),'runtime.receipt_code')==='FAIL','public fence code rejected');
    file_put_contents($tmp.'/source/intranet/config/uc130-deployment-manifest.json','{"entries":[]}');
    check(state((new Uc130Preflight())->run($options),'package.manifest')==='FAIL','empty allowlist rejected');
    putenv('PRISMA_UC130_ENABLED=1');
    check(state((new Uc130Preflight())->run($options),'runtime.activation_gate')==='BLOCKED','already enabled cannot authorize activation');
    $minimal=Uc130Preflight::summarizeGrants([
        'GRANT SELECT ON `fixture`.* TO `fixture`@`%`',
        'GRANT UPDATE ON `fixture`.`uc130_receipt_fence_mutex` TO `fixture`@`%`',
        'GRANT REPLICATION CLIENT ON *.* TO `fixture`@`%`',
        'GRANT TRIGGER ON `fixture`.`factura` TO `fixture`@`%`'], 'fixture');
    check(!$minimal['data_write_capability']&&$minimal['replication_client'],'mutex-only update is separate from fiscal DML');
    check($minimal['trigger_ddl_capability']&&$minimal['table_rights']['factura']['TRIGGER'],'trigger DDL capability surfaced');
    check(!Uc130Preflight::summarizeGrants(['GRANT ALL PRIVILEGES ON `other`.* TO `fixture`@`%`'],'fixture')['data_write_capability'],'other schema grant ignored');
    check(Uc130Preflight::summarizeGrants(['GRANT DELETE ON `fixture`.`uc130_receipt_fence_mutex` TO `fixture`@`%`'],'fixture')['data_write_capability'],'mutex delete is excessive');
    check(Uc130Preflight::summarizeGrants(['GRANT `role`@`%` TO `fixture`@`%`'],'fixture')['role_or_unparsed_grants'],'roles require effective grant review');
    check(Uc130Preflight::summarizeGrants(['GRANT UPDATE (`note`) ON `fixture`.`factura` TO `fixture`@`%`'],'fixture')['role_or_unparsed_grants'],'column grants never inferred as table privileges');
    check(Uc130Preflight::summarizeGrants(['GRANT ALL PRIVILEGES ON *.* TO `fixture`@`%`'],'fixture')['data_write_capability'],'global write privileges rejected');
    check(!str_contains(json_encode($report),'file_put_contents')&&!str_contains(json_encode($minimal),'`fixture`@'),'reports contain no config bodies or raw grants');
    $uuid='12345678-1234-1234-1234-123456789abc';$otherUuid='12345678-1234-1234-1234-123456789def';
    $reader=new Uc130PreflightIdentityPdo($uuid,'fixture_reader@private-host');
    $owner=new Uc130PreflightIdentityPdo($uuid,'fixture_owner@private-host');
    $identity=relationship($reader,$owner);
    check(state($identity,'owner.connection_separation')==='PASS','separate PDO handles confirmed');
    check(state($identity,'owner.server_identity')==='PASS','same actual SIF authority confirmed');
    check(state($identity,'owner.account_separation')==='PASS','distinct effective SIF accounts confirmed');
    check(!str_contains(json_encode($identity),$uuid)&&!str_contains(json_encode($identity),'private-host'),'identity report never emits UUIDs or account names');
    check(state(relationship($reader,$reader),'owner.connection_separation')==='FAIL','same PDO cannot substitute for separate owner');
    check(state(relationship($reader,$reader),'owner.account_separation')==='FAIL','same effective account fails identity separation');
    check(state(relationship($reader,new Uc130PreflightIdentityPdo($uuid,'fixture_reader@private-host')),'owner.account_separation')==='FAIL','separate PDO using same effective account rejected');
    check(state(relationship($reader,new Uc130PreflightIdentityPdo($otherUuid,'fixture_owner@private-host')),'owner.server_identity')==='FAIL','same schema on a different SIF server cannot be accepted');
    check(state(relationship($reader,new Uc130PreflightIdentityPdo('invalid','fixture_owner@private-host')),'owner.server_identity')==='FAIL','malformed owner UUID rejected');
    check(state(relationship(new Uc130PreflightIdentityPdo(false,'fixture_reader@private-host'),$owner),'owner.server_identity')==='FAIL','missing reader UUID fails closed');
    $unavailable=new Uc130PreflightIdentityPdo(new PDOException('UC130-PRIVATE-METADATA-ERROR'),'fixture_owner@private-host');
    $identity=relationship($reader,$unavailable);
    check(state($identity,'owner.server_identity')==='BLOCKED','unavailable UUID metadata stays blocked');
    check(!str_contains(json_encode($identity),'UC130-PRIVATE-METADATA-ERROR'),'metadata exception details remain private');
    check(state(relationship($reader,new Uc130PreflightIdentityPdo($uuid,new PDOException('private account'))),'owner.account_separation')==='BLOCKED','unavailable account metadata stays blocked');
    check(state(relationship($reader,new Uc130PreflightIdentityPdo($uuid,'')),'owner.account_separation')==='BLOCKED','missing effective account never claims separation');
    $process=proc_open([PHP_BINARY,$repo.'/intranet/scripts/uc130-preflight.php','--password=UC130-NOT-A-REAL-SECRET'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Cannot launch safe CLI fixture');fclose($pipes[0]);$cli=stream_get_contents($pipes[1]);$cliError=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    check($exit===1&&json_decode($cli,true,32,JSON_THROW_ON_ERROR)['status']==='FAIL','unsupported credential argument rejected by CLI');
    check(!str_contains($cli.$cliError,'UC130-NOT-A-REAL-SECRET'),'invalid CLI values are never echoed');
}finally{
    erase($tmp);putenv($oldOrigin===false?'INTRANET_ALLOWED_ORIGINS':'INTRANET_ALLOWED_ORIGINS='.$oldOrigin);
    putenv($oldEnabled===false?'PRISMA_UC130_ENABLED':'PRISMA_UC130_ENABLED='.$oldEnabled);
}

if(getenv('UC130_PREFLIGHT_MYSQL_TEST')==='1'){
    if(getenv('UC130_PREFLIGHT_MYSQL_HOST')!=='uc130-test-mysql')throw new RuntimeException('Disposable fixture host required');
    $password=getenv('UC130_PREFLIGHT_MYSQL_PASSWORD')?:'';
    $connect=static fn(?string$name=null):PDO=>new PDO('mysql:host=uc130-test-mysql;'.($name?'dbname='.$name.';':'').'charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $root=$connect();$names=['intranet'=>'uc130_preflight_intra_test','web'=>'uc130_preflight_web_test','sif'=>'uc130_preflight_sif_test'];
    $load=static function(PDO$db,string$file,array$tables):void{ $sql=file_get_contents($file);foreach($tables as$table){if(!preg_match('/CREATE TABLE(?: IF NOT EXISTS)? `?'.preg_quote($table,'/').'`?\s*\([\s\S]*?\) ENGINE=[^;]+;/',$sql,$m))throw new RuntimeException('Fixture DDL unavailable');$db->exec($m[0]);}};
    $readerCreated=false;
    try{
        foreach($names as$name){$root->exec('DROP DATABASE IF EXISTS '.$name);$root->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4');}
        $i=$connect($names['intranet']);$w=$connect($names['web']);$s=$connect($names['sif']);
        $load($i,$repo.'/intranet/database/schema-candidates/uc130_commercial_groups_mysql8.sql',array_slice(Uc130Preflight::INTRA_TABLES,0,6));
        $load($i,$repo.'/intranet/database/schema-candidates/uc130_uc107_association_mysql8.sql',['uc130_uc107_association']);
        $load($i,$repo.'/intranet/database/schema-candidates/uc130_payment_handoff_mysql8.sql',['uc130_payment_handoff','uc130_payment_handoff_request']);
        $load($i,$repo.'/intranet/database/schema-candidates/uc130_owner_checkout_mysql8.sql',['uc130_owner_checkout_request']);
        foreach(Uc130Preflight::WEB_TABLES as$table)$w->exec('CREATE TABLE '.$table.' (id INT PRIMARY KEY) ENGINE=InnoDB');
        foreach(Uc130Preflight::SIF_TABLES as$table)$s->exec('CREATE TABLE '.$table.' (id INT PRIMARY KEY) ENGINE=InnoDB');
        $s->exec('CREATE TABLE uc130_billing_consent (id INT PRIMARY KEY) ENGINE=InnoDB');
        $delimiter=';';$buffer='';foreach(file($repo.'/sif/database/schema-candidates/uc130_receipt_fence_mysql8.sql')as$line){
            if(preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i',$line,$m)){$delimiter=$m[1];continue;}$buffer.=$line;
            if(str_ends_with(rtrim($buffer),$delimiter)){$sql=substr(rtrim($buffer),0,-strlen($delimiter));$buffer='';if(trim($sql)!=='')$s->exec($sql);}
        }
        $inspect=static function(PDO$db,string$channel,bool$lock=false)use($names,$repo):array{$p=new Uc130Preflight();$p->inspectDatabase($db,$channel,$names[$channel],$repo,$lock);return $p->report();};
        $r=$inspect($i,'intranet');
        check(state($r,'intranet.active_membership_expression')==='PASS','MySQL stored generated expression accepted');
        foreach($r['checks']as$c)if(str_starts_with($c['id'],'intranet.index.'))check($c['status']==='PASS','exact MySQL commercial key');
        check(state($r,'intranet.audit_grants')==='FAIL','root account fails append-only audit privilege check');
        $i->exec('ALTER TABLE uc130_membership DROP INDEX exclusive_active_enrollment');
        check(state($inspect($i,'intranet'),'intranet.index.uc130_membership.exclusive_active_enrollment')==='FAIL','missing exclusivity key detected');
        $i->exec('ALTER TABLE uc130_membership MODIFY active_enrollment_id BIGINT GENERATED ALWAYS AS (CASE WHEN ended_at IS NULL THEN enrollment_id+1 ELSE NULL END) STORED');
        check(state($inspect($i,'intranet'),'intranet.active_membership_expression')==='FAIL','wrong generated expression detected');
        $w->exec('ALTER TABLE preu ENGINE=MyISAM');
        check(state($inspect($w,'web'),'web.table.preu')==='FAIL','nontransactional engine detected');
        $w->exec('ALTER TABLE preu ENGINE=InnoDB');
        $wrong=new Uc130Preflight();$wrong->inspectDatabase($i,'intranet','not_the_fixture',$repo);
        check(state($wrong->report(),'intranet.schema')==='FAIL','database boundary mismatch detected');
        $r=$inspect($s,'sif',true);
        check(state($r,'sif.triggers')==='PASS','exact27 trigger metadata accepted');
        check(state($r,'sif.lock_probe')==='PASS','explicit no-write protocol probe executes once');
        check(state($r,'sif.primary')==='PASS'&&state($r,'sif.incoming_replica')==='PASS','local writable nonreplica fixture detected');
        check(state($r,'sif.data_write_privilege')==='FAIL','fiscal root DML privilege detected');
        $expected=\Prisma\Sif\Service\Uc130ReceiptFence::expectedTriggers();$trigger=array_key_first($expected);$e=$expected[$trigger];
        $s->exec('DROP TRIGGER '.$trigger);
        check(state($inspect($s,'sif'),'sif.triggers')==='BLOCKED','missing or invisible trigger blocks');
        $s->exec('CREATE TRIGGER '.$trigger.' '.$e['timing'].' '.$e['event'].' ON '.$e['table'].' FOR EACH ROW BEGIN SET @uc130_fixture_noop=1; END');
        check(state($inspect($s,'sif'),'sif.triggers')==='FAIL','altered visible trigger body fails');
        $s->exec('DROP TRIGGER '.$trigger);$s->exec('CREATE TRIGGER '.$trigger.' '.$e['timing'].' '.$e['event'].' ON '.$e['table'].' FOR EACH ROW '.$e['body']);
        $s->exec("UPDATE uc130_receipt_fence_mutex SET protocol_version='wrong' WHERE mutex_id=1");
        check(state($inspect($s,'sif'),'sif.sentinel')==='FAIL','wrong protocol sentinel detected');
        $s->exec("UPDATE uc130_receipt_fence_mutex SET protocol_version='UC130-RF-1' WHERE mutex_id=1");
        $s->exec('CREATE TABLE unguarded_parent (id INT PRIMARY KEY) ENGINE=InnoDB');
        $s->exec('ALTER TABLE payment_transaction ADD parent_id INT NULL, ADD CONSTRAINT fixture_parent FOREIGN KEY (parent_id) REFERENCES unguarded_parent(id) ON DELETE CASCADE');
        check(state($inspect($s,'sif'),'sif.cascades')==='FAIL','unguarded cascade parent detected');
        check(state($inspect($w,'web'),'web.data_write_privilege')==='FAIL','WEB root financial DML privilege detected');
        check(state($inspect($s,'sif'),'sif.lock_probe')==='BLOCKED','lock probe remains explicit opt-in');
        $root->exec("DROP USER IF EXISTS 'uc130_preflight_reader'@'%'");
        $root->exec("CREATE USER 'uc130_preflight_reader'@'%' IDENTIFIED BY 'uc130-preflight-synthetic-only'");$readerCreated=true;
        $root->exec('GRANT SELECT ON '.$names['sif'].".* TO 'uc130_preflight_reader'@'%'");
        $reader=new PDO('mysql:host=uc130-test-mysql;dbname='.$names['sif'].';charset=utf8mb4','uc130_preflight_reader','uc130-preflight-synthetic-only',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $r=$inspect($reader,'sif',true);
        check(state($r,'sif.incoming_replica')==='BLOCKED','replication metadata permission failure blocks');
        check(state($r,'sif.triggers')==='BLOCKED','invisible trigger bodies cannot pass');
        check(state($r,'sif.mutex_privileges')==='BLOCKED','missing mutex update capability blocks');
        check(state($r,'sif.replication_privilege')==='BLOCKED','missing replication capability blocks');
        check(state($r,'sif.lock_probe')==='BLOCKED','actual fence cannot run on incomplete grants');
        check(state($r,'sif.data_write_privilege')==='PASS','read-only fiscal grant is detected');
        $ownerCheck=new Uc130Preflight();$ownerCheck->inspectOwnerDatabase($reader,$names['sif']);
        check(state($ownerCheck->report(),'owner.consent_capabilities')==='BLOCKED','source reader cannot substitute for consent writer');
        $ownerCheck=new Uc130Preflight();$ownerCheck->inspectOwnerDatabase($s,$names['sif']);
        check(state($ownerCheck->report(),'owner.consent_append_only')==='FAIL','owner root account fails immutable consent grant rule');
        $identity=relationship($reader,$s);
        check(state($identity,'owner.connection_separation')==='PASS','real MySQL PDO handles are distinct');
        check(state($identity,'owner.server_identity')==='PASS','real MySQL reader and owner UUID metadata matches');
        check(state($identity,'owner.account_separation')==='PASS','real MySQL effective accounts are distinct');
        check(state(relationship($reader,$reader),'owner.account_separation')==='FAIL','real MySQL reused reader identity fails owner separation');
        // Exercise run() with auto-created SIF connections, not only injected
        // PDOs. Fixture schema names deliberately differ from environment
        // names, so the overall report must still fail its schema boundary.
        $oldSelectors=[];
        $selectors=['SIF_DB_DSN'=>'mysql:host=uc130-test-mysql;dbname='.$names['sif'].';charset=utf8mb4',
            'SIF_DB_USER'=>'uc130_preflight_reader','SIF_DB_PASSWORD'=>'uc130-preflight-synthetic-only',
            'SIF_UC130_OWNER_DB_DSN'=>'mysql:host=uc130-test-mysql;dbname='.$names['sif'].';charset=utf8mb4',
            'SIF_UC130_OWNER_DB_USER'=>'root','SIF_UC130_OWNER_DB_PASSWORD'=>$password];
        try {
            foreach($selectors as$key=>$value){$oldSelectors[$key]=getenv($key);putenv($key.'='.$value);}
            $auto=(new Uc130Preflight())->run(['root'=>$repo,'database'=>true,'owner-database'=>true,'environment'=>'test'],['intranet'=>$i,'web'=>$w]);
            check(state($auto,'owner.server_identity')==='PASS','auto-connected fiscal reader is retained for server comparison');
            check(state($auto,'owner.connection_separation')==='PASS'&&state($auto,'owner.account_separation')==='PASS','auto-connected reader and owner remain distinct');
            check($auto['status']==='FAIL'&&state($auto,'sif.schema')==='FAIL','identity match cannot override fixture schema mismatch');
        }finally{foreach($oldSelectors as$key=>$value)putenv($value===false?$key:$key.'='.$value);}
        $lockingDenied=false;try{$reader->query('SELECT id FROM payment_transaction FOR UPDATE')->fetchAll();}catch(PDOException){$lockingDenied=true;}
        check($lockingDenied,'MySQL84 FOR UPDATE needs more than SELECT');
        $root->exec('GRANT LOCK TABLES ON '.$names['sif'].".* TO 'uc130_preflight_reader'@'%'");
        $reader=new PDO('mysql:host=uc130-test-mysql;dbname='.$names['sif'].';charset=utf8mb4','uc130_preflight_reader','uc130-preflight-synthetic-only',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $reader->query('SELECT id FROM payment_transaction FOR UPDATE')->fetchAll();
        check(true,'LOCK TABLES allows FOR UPDATE without fiscal UPDATE privilege');
    }finally{if($readerCreated)$root->exec("DROP USER 'uc130_preflight_reader'@'%'");foreach($names as$name)$root->exec('DROP DATABASE IF EXISTS '.$name);}
}
echo json_encode(['suite'=>'UC130 preflight','passed'=>$passed,'mysql_fixture'=>getenv('UC130_PREFLIGHT_MYSQL_TEST')==='1'],JSON_THROW_ON_ERROR)."\n";
