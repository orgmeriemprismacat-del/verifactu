<?php
declare(strict_types=1);
use Prisma\Sif\Service\StudentWalletFiscalProducer as Producer;
use Prisma\Sif\Service\StudentWalletDirectTransfer as Wallet;
use Prisma\Sif\Service\StudentWalletFiscalHandoff as Handoff;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected FAC044 producer result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException|InvalidArgumentException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $id):string{return sprintf('11111111-1111-4111-8111-%012d',$id);}
$l1=u(1);$l2=u(2);$o1=u(3);$o2=u(4);$s1=u(5);$s2=u(6);$r1=u(7);$r2=u(8);$f1=u(9);$f2=u(10);$request=u(11);
$payload=static fn(string $amount):array=>['series'=>'A','type'=>'F1','source_channel'=>'INTRANET','billing'=>['nif'=>'TEST'],
 'totals'=>['total'=>$amount],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>'43','total'=>$amount]],
 'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>'43','relation_type'=>'ORIGIN','idpag'=>22]]];
$a=['schema'=>Producer::APPROVAL,'request_id'=>$request,'actor_id'=>'actor','origin'=>42,'destination'=>43,
 'fiscal_resolved'=>false,'scope_sha256'=>str_repeat('a',64),'approval_ref'=>'REF','valid_from'=>'2026-12-27 00:00:00.000000',
 'valid_until'=>'2026-12-29 00:00:00.000000','parts'=>[$l1=>1100,$l2=>900],'destinations'=>[$l1=>$s1,$l2=>$s2],
 'requires_invoice_scope'=>true,'fiscal_issue_plan'=>['schema'=>'FAC044_FREE_FISCAL_ISSUE_PLAN_V1','corrections'=>[
 $o1=>['case_uuid'=>u(12),'proposal_fingerprint'=>str_repeat('b',64),'confirmed'=>true],
 $o2=>['case_uuid'=>u(13),'proposal_fingerprint'=>str_repeat('c',64),'confirmed'=>true]],
 'replacements'=>[$s1=>$payload('11.00'),$s2=>$payload('9.00')]]];
$scope=['parts'=>$a['parts'],'reserved_lots'=>[],'baseline'=>[42=>['idpag'=>11,'before_cents'=>5000],43=>['idpag'=>22,'before_cents'=>0]],
 'attributions'=>[$l1=>['current_invoice_uuid'=>$o1,'root_movement_uuid'=>$l1,'uuid_factura'=>$o1,'root_enrollment_id'=>42],
 $l2=>['current_invoice_uuid'=>$o2,'root_movement_uuid'=>$l2,'uuid_factura'=>$o2,'root_enrollment_id'=>42]],
 'terms'=>['destination_capacity'=>[]]];
$a['scope_sha256']=Binding::digest($scope);
$now='2026-12-28 00:00:00.000000';
$a=Wallet::approval($a,$request,'actor',42,43,$now);
$p=Producer::partition($a,$scope);
ck($p['originals']===[$o1=>1100,$o2=>900]&&$p['slots']===[$s1=>1100,$s2=>900]);
Producer::assertScope($a,$scope,[]);ck(true);
$shared=$scope;
$shared['baseline'][42]['shared_family']=['owner'=>'PACK','members'=>[42=>'2026:12:AAA',44=>'2026:12:BBB']];
$shared['baseline'][43]['shared_family']=['owner'=>'GRUP','members'=>[43=>'2027:01:CCC',45=>'2027:01:DDD']];
ck(Producer::partition($a,$shared)===$p);
$mult=$scope;$mult['fiscal_owners_by_lot']=[$l1=>str_repeat('a',64),$l2=>str_repeat('b',64)];
ck(Producer::partition($a,$mult)===$p);
reject(fn()=>Producer::partition($a,array_replace_recursive($mult,['attributions'=>[$l2=>['current_invoice_uuid'=>$o1,'uuid_factura'=>$o1]]])));
reject(fn()=>Producer::partition(array_replace($a,['destinations'=>[$l1=>$s1,$l2=>$s1]]),$mult));
reject(fn()=>Producer::partition($a,array_replace($mult,['fiscal_owners_by_lot'=>[$l1=>str_repeat('a',64)]])));
$usoc=$scope;$usoc['baseline'][43]['shared_family']=['owner'=>'USOC','members'=>[43=>'2027:01:CCC']];
Handoff::assertFamilyScope(array_replace($a,['schema'=>Handoff::APPROVAL]),$usoc);ck(true);
reject(fn()=>Producer::partition($a,$usoc));

$bad=$shared;$bad['baseline'][42]['shared_family']['owner']='USOC';$bad['baseline'][42]['shared_family']['members']=[42=>'2026:12:AAA'];
Producer::partition($a,$bad);ck(true);
$bad=$shared;$bad['baseline'][42]['shared_family']['members'][43]='2027:01:CCC';
reject(fn()=>Producer::partition($a,$bad));

reject(fn()=>Producer::plan(array_replace($a,['fiscal_resolved'=>true])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['replacements'=>[$s1=>['payment'=>['amount'=>'11.00']]]]])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['replacements'=>[$s1=>['totals'=>['total'=>'11.01']]]]])));
reject(fn()=>Producer::plan(array_replace_recursive($a,['fiscal_issue_plan'=>['corrections'=>[$o2=>['case_uuid'=>u(12)]]]])));
reject(fn()=>Producer::partition($a,array_replace($scope,['reserved_lots'=>[$l1=>1]])));
reject(fn()=>Producer::partition($a,array_replace_recursive($scope,['attributions'=>[$l1=>['root_enrollment_id'=>99]]])));
reject(fn()=>Producer::partition($a,array_replace_recursive($scope,['baseline'=>[43=>['idpag'=>21]]])));
$after=$scope;$after['terms']['destination_capacity']=[$f1=>1100,$f2=>900];
$body=['map'=>[$s1=>$f1,$s2=>$f2],'documents'=>['corrections'=>[
 $o1=>['rectification_invoice_uuid'=>$r1,'classification_event_uuid'=>u(14)],
 $o2=>['rectification_invoice_uuid'=>$r2,'classification_event_uuid'=>u(15)]]]];
$resolved=Producer::resolved($a,$after,$body);
ck($resolved['schema']===Handoff::APPROVAL&&$resolved['fiscal_resolved']===true&&$resolved['destinations']===[$l1=>$f1,$l2=>$f2]);
ck($resolved['scope_sha256']===Binding::digest($after));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['terms'=>['destination_capacity'=>[$f1=>1099]]]),$body));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['baseline'=>[43=>['before_cents'=>1]]]),$body));
reject(fn()=>Producer::resolved($a,array_replace_recursive($after,['terms'=>['destination_capacity'=>[u(88)=>1]]]),$body));
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
 $db=new class('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]) extends PDO{
  public function prepare(string $sql,array $opts=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$sql),$opts);}
 };
 $db->exec('CREATE TABLE sif_audit_event(ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,
 ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,
 ACTOR_ID TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)');
 $audit=['request_id'=>$request,'correlation_id'=>$request,'source_environment'=>'DEVELOPMENT','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>'actor'];
 $db->exec("CREATE TABLE factura(UUID_FACTURA TEXT,TIPUS_FACTURA TEXT,TOTAL TEXT);
 CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT);
 CREATE TABLE fact_rels(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INTEGER,RELATION_TYPE TEXT,VISIBLE_ALUMNE INTEGER)");
 $db->beginTransaction();
 $put=function($uuid,$id,$idpag,$line)use($db){
   $db->prepare("INSERT INTO factura VALUES (?,'F1','10.00')")->execute([$uuid]);
   $db->prepare("INSERT INTO factura_linia VALUES (?,?,'INSCRIPCIO',?,'10.00')")->execute([$line,$uuid,(string)$id]);
   $db->prepare("INSERT INTO fact_rels VALUES (?,?,'INSCRIPCIO',?,?,'ORIGIN',1)")->execute([$line,$uuid,(string)$id,$idpag]);
 };
 $put($o1,42,11,1);$put(u(88),45,22,2);
 Handoff::memberDocument($db,$o1,42,$shared['baseline'][42]);ck(true);
 Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[]);ck(true);
 $put($f1,43,22,3);
 $db->exec('CREATE TABLE usoc_financing_case(ID_INSC INTEGER,IDPAG INTEGER,UUID_STUDENT_INVOICE TEXT,UUID_ENTITY_INVOICE TEXT,STUDENT_AMOUNT TEXT)');
 $db->prepare("INSERT INTO usoc_financing_case VALUES (43,22,?,?,'10.00')")->execute([$f1,$f2]);
 $put($f2,43,22,10);
 $db->prepare("UPDATE fact_rels SET RELATION_TYPE='USOC_ENTITY',VISIBLE_ALUMNE=0 WHERE UUID_FACTURA=?")->execute([$f2]);
 Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]);ck(true);
 $db->prepare("UPDATE fact_rels SET VISIBLE_ALUMNE=1 WHERE UUID_FACTURA=?")->execute([$f2]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 $db->prepare("UPDATE fact_rels SET VISIBLE_ALUMNE=0 WHERE UUID_FACTURA=?")->execute([$f2]);
 $put(u(89),43,22,11);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 foreach(['fact_rels','factura_linia','factura'] as $table)$db->prepare("DELETE FROM $table WHERE UUID_FACTURA=?")->execute([u(89)]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f2]));
 $db->exec("UPDATE usoc_financing_case SET STUDENT_AMOUNT='9.99'");
 reject(fn()=>Handoff::assertDestinationSet($db,43,$usoc['baseline'][43],[$f1]));
 $db->exec("UPDATE usoc_financing_case SET STUDENT_AMOUNT='10.00'");
 foreach(['fact_rels','factura_linia','factura'] as $table)$db->prepare("DELETE FROM $table WHERE UUID_FACTURA=?")->execute([$f2]);

 Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[$f1]);ck(true);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[]));
 $db->prepare("INSERT INTO factura_linia VALUES (4,?,'INSCRIPCIO','44','5.00')")->execute([$o1]);
 reject(fn()=>Handoff::memberDocument($db,$o1,42,$shared['baseline'][42]));
 $db->prepare("UPDATE fact_rels SET SOURCE_TYPE='GRUP' WHERE UUID_FACTURA=?")->execute([u(88)]);
 reject(fn()=>Handoff::assertDestinationSet($db,43,$shared['baseline'][43],[$f1]));
 $db->rollBack();
 $db->beginTransaction();Producer::prepare($db,$a,['checkpoint'=>[],'partition'=>$p],$audit);$db->commit();
 $db->beginTransaction();$j=Producer::checkpoint($db,$a);ck(isset($j['FAC044_FISCAL_PREPARED']));
 Producer::assertReservation($db,$o1,$request);ck(true);reject(fn()=>Producer::assertReservation($db,$o1,u(19)));
 Producer::assertReservation($db,$o1,$request,true);ck(true);reject(fn()=>Producer::assertReservation($db,$o1,u(19),true));
 reject(fn()=>Producer::assertNoPreparation($db,$request));reject(fn()=>Producer::checkpoint($db,array_replace($a,['approval_ref'=>'other'])));
 Producer::prepare($db,$a,['checkpoint'=>$j,'partition'=>$p],$audit);
 ck((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===3);$db->rollBack();
}
echo "FAC044 native fiscal producer: $n assertions PASS\n";
