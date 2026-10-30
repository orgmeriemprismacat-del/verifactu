<?php
declare(strict_types=1);

/** Native closed metadata-contract regressions. Only new inert lab schemas. */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureCanonicalCreateContract;

$socket=getenv('MIGRATION_CREATE_LAB_SOCKET')?:'';$uuid=getenv('MIGRATION_CREATE_LAB_UUID')?:'';
if($socket===''||preg_match('/^[a-f0-9-]{36}$/D',$uuid)!==1)throw new RuntimeException('EXPLICIT_ISOLATED_LAB_SOCKET_UUID_REQUIRED');
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4','root','',$options);
$identity=$admin->query('SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated')->fetch(PDO::FETCH_ASSOC);
if($identity!==['uuid'=>$uuid,'version'=>'8.0.40','isolated'=>1])throw new RuntimeException('WRONG_OR_NETWORKED_LAB');
$path=dirname(__DIR__).'/src/Database/structure-remaining-prefix-contracts.json';
if(hash_file('sha256',$path)!=='1f97daad6892bd6605058dd924fad28770e56a5f1b08ae0fa084f0449aed5c56')throw new RuntimeException('CLOSED_NATIVE_MANIFEST_CHANGED');
$manifest=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
$parentPath=dirname(__DIR__).'/src/Database/structure-canonical-parent-contracts.json';
if(hash_file('sha256',$parentPath)!=='82a5766ebf70d2a689fbcac3bdbc3a431f1353223e5b1c345a20e96ea436bdac')throw new RuntimeException('CLOSED_PARENT_MANIFEST_CHANGED');
$parentManifest=json_decode(file_get_contents($parentPath),true,512,JSON_THROW_ON_ERROR);
$intermediate=json_decode(file_get_contents(dirname(__DIR__).'/src/Database/structure-intermediate-prefix-contracts.json'),true,512,JSON_THROW_ON_ERROR);
$forecasts=$manifest['tables']+['uc090_late_discount_choice'=>$intermediate['steps']['55']['uc090_late_discount_choice']];
final class CreateSelectOnlyPdo extends PDO
{
    public int $reads=0;public int $writes=0;
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(!str_starts_with(ltrim($query),'SELECT')){++$this->writes;throw new LogicException('GUARD_PREPARE_WRITE');}
        ++$this->reads;return parent::prepare($query,$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        if(!str_starts_with(ltrim($query),'SELECT')){++$this->writes;throw new LogicException('GUARD_QUERY_WRITE');}
        ++$this->reads;return$fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
    }
    public function exec(string $statement):int|false{++$this->writes;throw new LogicException('GUARD_EXEC_WRITE');}
}
$passed=0;$failures=[];$assertions=0;
function nativeCreateProve(bool $ok,string $message):void{global$assertions;++$assertions;if(!$ok)throw new RuntimeException($message);}
function nativeCreateCase(string $name,callable $test):void{global$passed,$failures;try{$test();++$passed;echo'PASS '.$name."\n";}catch(Throwable$e){$failures[]=$name.': '.$e->getMessage();echo'FAIL '.$name.': '.$e->getMessage()."\n";}}
function nativeCreateReview(callable $test,?string $fragment=null):void{try{$test();}catch(RuntimeException$e){nativeCreateProve(str_starts_with($e->getMessage(),'SIF canonical CREATE REVIEW:'),'UNEXPECTED_EXCEPTION '.$e->getMessage());if($fragment!==null)nativeCreateProve(str_contains($e->getMessage(),$fragment),'Unexpected review reason '.$e->getMessage());return;}throw new RuntimeException('EXPECTED_REVIEW');}
$schema='migration_lab_create20_'.bin2hex(random_bytes(12));
$admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$writer=new PDO('mysql:unix_socket='.$socket.';dbname='.$schema.';charset=utf8mb4','root','',$options);
$reader=new CreateSelectOnlyPdo('mysql:unix_socket='.$socket.';dbname='.$schema.';charset=utf8mb4','root','',$options);
$guard=new StructureCanonicalCreateContract();
// Synthetic FK-parent fixtures reproduce closed schema-only column metadata.
// No original business rows or migration source data are imported.
$parents=[];
foreach($manifest['tables']as$spec)foreach($spec['foreign']as$fk){
 $parent=$fk['REFERENCED_TABLE_NAME'];if(isset($manifest['tables'][$parent]))continue;
 $field=$fk['REFERENCED_COLUMN_NAME'];$column=$spec['columns'][$fk['COLUMN_NAME']];
 if(isset($parents[$parent][$field]))nativeCreateProve($parents[$parent][$field]['COLUMN_TYPE']===$column['COLUMN_TYPE'],'Conflicting synthetic parent type');
 $parents[$parent][$field]=$column;
}
$writer->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
try{
 foreach($parents as$table=>$references){
  if($table==='uc090_late_discount_choice'){$writer->exec(file_get_contents(dirname(__DIR__).'/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql'));continue;}
  $expected=$parentManifest['parents'][$table];$defs=[];$auto=[];
  foreach($expected['columns']as$name=>$column){
   $definition='`'.$name.'` '.$column['COLUMN_TYPE'];
   if($column['CHARACTER_SET_NAME']!==null)$definition.=' CHARACTER SET '.$column['CHARACTER_SET_NAME'].' COLLATE '.$column['COLLATION_NAME'];
   $definition.=$column['IS_NULLABLE']==='YES'?' NULL':' NOT NULL';
   if($column['COLUMN_DEFAULT']!==null){$default=$column['COLUMN_DEFAULT'];$definition.=' DEFAULT '.(preg_match('/^CURRENT_TIMESTAMP(?:\([0-6]\))?$/i',$default)?$default:$writer->quote($default));}
   elseif($column['IS_NULLABLE']==='YES')$definition.=' DEFAULT NULL';
   $extra=str_replace('DEFAULT_GENERATED','',$column['EXTRA']);
   if(str_contains($extra,'auto_increment'))$auto[]=$name;
   $definition.=' '.$extra.' COMMENT '.$writer->quote($column['COLUMN_COMMENT']);$defs[]=$definition;
  }
  if($auto!==[])$defs[]='PRIMARY KEY(`'.implode('`,`',$auto).'`)';
  $defs[]='UNIQUE KEY uq_synthetic_parent(`'.implode('`,`',array_keys($references)).'`)';
  $writer->exec('CREATE TABLE `'.$table.'`('.implode(',',$defs).') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE '.$expected['collation']);
 }
 foreach($manifest['files']as$record)foreach($record['creates']as$create)$writer->exec($create['sql']);
}finally{$writer->exec('SET SESSION FOREIGN_KEY_CHECKS=1');}
nativeCreateProve($writer->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'Fixture FK checks not restored');
foreach($manifest['tables']as$table=>$spec)nativeCreateCase('exact native CREATE '.$table,static function()use($guard,$reader,$spec,$forecasts):void{
 nativeCreateProve($guard->inspect($reader,$spec,$forecasts),'Closed canonical table not present');nativeCreateProve($reader->writes===0,'Preflight wrote');
});
foreach($manifest['extensions']as$step=>$extension)nativeCreateCase('native nullable extension '.$step,static function()use($writer,$reader,$guard,$extension,$forecasts):void{
 $writer->exec($extension['sql']);nativeCreateProve($guard->inspect($reader,$extension['spec'],$forecasts),'Closed nullable extension not present');
});
nativeCreateCase('extra column stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec('ALTER TABLE uc090_postpayment_coverage ADD COLUMN UNKNOWN_COLUMN INT NULL');nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_postpayment_coverage'],$forecasts));
});
nativeCreateCase('changed default stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec("ALTER TABLE uc090_postpayment_commercial_approval ALTER COLUMN CREATED_AT SET DEFAULT '2000-01-01 00:00:00'");nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_postpayment_commercial_approval'],$forecasts));
});
nativeCreateCase('not enforced CHECK stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec('ALTER TABLE uc090_canonical_outcome ALTER CHECK chk_uc090_canonical_amount NOT ENFORCED');nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_canonical_outcome'],$forecasts));
});
nativeCreateCase('invisible index stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec('ALTER TABLE uc090_postpayment_approved_price ALTER INDEX idx_uc090_approved_price_enrollment INVISIBLE');nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_postpayment_approved_price'],$forecasts));
});
nativeCreateCase('table comment drift stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec("ALTER TABLE uc090_family_contract_scope COMMENT='synthetic drift'");nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_family_contract_scope'],$forecasts));
});
nativeCreateCase('unexpected trigger stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec('CREATE TRIGGER trg_create20_unknown BEFORE INSERT ON uc090_family_fiscal_allocation FOR EACH ROW SET NEW.ID_INSC=NEW.ID_INSC');nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_family_fiscal_allocation'],$forecasts));
});
nativeCreateCase('existing FK orphan stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 $writer->exec('SET SESSION FOREIGN_KEY_CHECKS=0');try{$writer->exec("INSERT INTO fiscal_audit_grant_invoice(UUID_GRANT,UUID_FACTURA) VALUES('00000000-0000-4000-8000-000000000001','00000000-0000-4000-8000-000000000002')");}finally{$writer->exec('SET SESSION FOREIGN_KEY_CHECKS=1');}
 nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['fiscal_audit_grant_invoice'],$forecasts));nativeCreateProve($writer->query('SELECT COUNT(*) FROM fiscal_audit_grant_invoice')->fetchColumn()===1,'Orphan was changed');
});
nativeCreateCase('additional CHECK stays REVIEW',static function()use($writer,$reader,$guard,$manifest,$forecasts):void{
 // No DROP: extend an existing allowed domain with a separately named CHECK,
 // which must be rejected because the complete CHECK set is part of contract.
 $writer->exec('ALTER TABLE uc090_family_refund_attestation ADD CONSTRAINT chk_create20_unknown CHECK(1=1)');nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_family_refund_attestation'],$forecasts));
});

foreach([
 'parent default collation'=>"ALTER TABLE payment_transaction DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci",
 'parent table comment'=>"ALTER TABLE payment_transaction COMMENT='synthetic parent drift'",
 'parent nullable key'=>"ALTER TABLE payment_transaction MODIFY COLUMN UUID_PAYMENT CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL",
 'parent key default'=>"ALTER TABLE payment_transaction ALTER COLUMN UUID_PAYMENT SET DEFAULT 'synthetic'",
 'parent key comment'=>"ALTER TABLE payment_transaction MODIFY COLUMN UUID_PAYMENT CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'synthetic'",
]as$label=>$alter)nativeCreateCase($label.' stays REVIEW',static function()use($admin,$socket,$options,$schema,$guard,$manifest,$forecasts,$alter):void{
 $next='migration_lab_parent20_'.bin2hex(random_bytes(12));$admin->exec('CREATE DATABASE `'.$next.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 $writer=new PDO('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);$reader=new CreateSelectOnlyPdo('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);
 $writer->exec('CREATE TABLE payment_transaction LIKE `'.$schema.'`.payment_transaction');
 nativeCreateProve($guard->inspect($reader,$manifest['tables']['uc090_postpayment_commercial_approval'],$forecasts)===false,'Absent-child known-parent preview rejected');
 $writer->exec($alter);nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_postpayment_commercial_approval'],$forecasts),'FK parent');nativeCreateProve($reader->writes===0,'Parent review wrote SQL');
});
nativeCreateCase('parent auto_increment EXTRA drift stays REVIEW',static function()use($admin,$socket,$options,$schema,$guard,$manifest,$forecasts):void{
 $next='migration_lab_parent20_'.bin2hex(random_bytes(12));$admin->exec('CREATE DATABASE `'.$next.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 $writer=new PDO('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);$reader=new CreateSelectOnlyPdo('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);
 $writer->exec('CREATE TABLE factura_documents LIKE `'.$schema.'`.factura_documents');
 $writer->exec('ALTER TABLE factura_documents MODIFY COLUMN ID BIGINT NOT NULL');
 nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['fiscal_document_access_grant'],$forecasts),'referenced column attributes');nativeCreateProve($reader->writes===0,'Parent EXTRA review wrote SQL');
});
nativeCreateCase('absent target schema-wide CHECK name collision stays REVIEW',static function()use($admin,$socket,$options,$guard,$manifest,$forecasts):void{
 $next='migration_lab_parent20_'.bin2hex(random_bytes(12));$admin->exec('CREATE DATABASE `'.$next.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
 $writer=new PDO('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);$reader=new CreateSelectOnlyPdo('mysql:unix_socket='.$socket.';dbname='.$next.';charset=utf8mb4','root','',$options);
 $writer->exec('CREATE TABLE unrelated(ID INT,CONSTRAINT chk_uc090_postpay_pending CHECK(ID>0)) ENGINE=InnoDB');
 nativeCreateReview(fn()=>$guard->inspect($reader,$manifest['tables']['uc090_postpayment_commercial_approval'],$forecasts),'schema-wide constraint name collision');nativeCreateProve($reader->writes===0,'Collision review wrote SQL');
});
nativeCreateProve($reader->writes===0,'SELECT-only inspector attempted SQL writes');
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'assertions'=>$assertions,'failures'=>$failures,
 'schema'=>$schema,'guard_reads'=>$reader->reads,'guard_writes'=>$reader->writes,'fixture_fk_checks_restored'=>$writer->query('SELECT @@foreign_key_checks')->fetchColumn(),
 'business_services_invoked'=>false,'ledger_writes'=>false],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
