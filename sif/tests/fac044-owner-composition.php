<?php
declare(strict_types=1);
// Isolated cross-branch composition test. Receipt/allocations, snapshot
// dependency and PDO are explicit doubles; no reservation or payment write.
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
 final class EnrollmentFundMovementRepository {
  public function __construct(\Prisma\Sif\Domain\UuidGenerator $generator) {}
  public function findExternalAllocationsForPayment(\PDO $db,string $payment,bool $lock=false):array {
   if(!$lock||!$db->inTransaction())throw new \LogicException('Unbound lots');
   return $GLOBALS['receipt_rows'][$payment]??[];
  }
 }
}
namespace Prisma\Sif\Service {
 final class TransitionalEnrollmentFundSnapshot {}
 final class LateDiscountVerifiedReceiptPayerReader {
  public function inspect(\PDO $db,string $payment,int $id,bool $owner=false):array {
   if(!$owner||!$db->inTransaction())throw new \LogicException('Unbound read');
   $GLOBALS['reads']++;
   if (!isset($GLOBALS['receipt_read'][$payment]))throw new \DomainException('Missing certificate');
   return $GLOBALS['receipt_read'][$payment];
  }
 }
 final class TransitionalCourseTerms {
  public static function cents(string $value):int {
   if(!preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$value,$m))throw new \InvalidArgumentException('Invalid amount');
   return (int)$m[1]*100+(int)$m[2];
  }
 }
}
namespace {
 use Prisma\Sif\Service\PendingRefundCases as Cases;
 use Prisma\Sif\Exception\SifException;
 // The service and journal are loaded from #2179. Before branch integration,
 // pass the original #2182 adapter and #2181 cases PHP files as CLI arguments.
 require dirname(__DIR__).'/src/autoload.php';
 $shared=\Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence::class;
 if(!class_exists($shared)&&isset($argv[1]))require $argv[1];
 if(!class_exists(Cases::class)&&isset($argv[2]))require $argv[2];
 if(!class_exists($shared)||!class_exists(Cases::class))throw new LogicException('Original #2182 and #2181 dependencies required');
 final class FakePdo extends PDO {
  public bool $active=true;
  public int $mode=PDO::ERRMODE_EXCEPTION;
  public string $database='sif_dev',$driver='mysql';
  public array $rows=[];
  public int $queries=0;
  public function __construct(){}
  public function inTransaction():bool{return $this->active;}
  public function getAttribute(int $attribute):mixed{return $attribute===PDO::ATTR_DRIVER_NAME?$this->driver:$this->mode;}
  public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
   if($query!=='SELECT DATABASE()')throw new LogicException('Unexpected metadata query');
   ++$this->queries;return new FakeStmt($this,$query);
  }
  public function prepare(string $query,array $options=[]):PDOStatement|false{
   ++$this->queries;return new FakeStmt($this,$query);
  }
 }
 final class FakeStmt extends PDOStatement {
  private array $rows=[];
  public function __construct(private FakePdo $db,private string $query){}
  public function execute(?array $params=null):bool {
   if(str_contains($this->query,'WHERE ID=?'))$this->rows=isset($this->db->rows[$params[0]])?[$this->db->rows[$params[0]]]:[];
   elseif(str_contains($this->query,'WHERE IDPAG=?'))$this->rows=array_values(array_filter($this->db->rows,static fn($r)=>(int)$r['IDPAG']===$params[0]));
   else throw new LogicException('Unexpected SQL');
   return true;
  }
  public function fetchColumn(int $column=0):mixed{return $this->db->database;}
  public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $mode===PDO::FETCH_COLUMN?array_column($this->rows,'ID'):$this->rows;}
 }
 putenv('SIF_ENV=development');
 $sif=new FakePdo();$web=new FakePdo();$web->database='web_dev';
 $web->rows=[42=>['ID'=>'42','IDPAG'=>'27','TIPUS_INSC'=>'I','PAGAMENT'=>'100.00','A_PAGAR'=>'100.00','INSC CURS'=>'X']];
 $lots=['11111111-1111-1111-1111-111111111111','22222222-2222-2222-2222-222222222222'];
 $payments=['33333333-3333-3333-3333-333333333333','44444444-4444-4444-4444-444444444444'];
 $invoices=['55555555-5555-5555-5555-555555555555','66666666-6666-6666-6666-666666666666'];
 $roots=[];$GLOBALS['reads']=0;$GLOBALS['receipt_rows']=[];$GLOBALS['receipt_read']=[];
 foreach($lots as $i=>$lot){
  $amount=$i===0?6000:4000;$payment=$payments[$i];$invoice=$invoices[$i];
  $roots[$lot]=['root_movement_uuid'=>$lot,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,'line_id'=>5,'root_enrollment_id'=>42,'remaining_cents'=>$amount];
  $GLOBALS['receipt_read'][$payment]=['uuid_payment'=>$payment,'payer_party_key'=>'different-payer','economic_owner'=>['owner_key'=>str_repeat($i===0?'a':'b',64),'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting:'.$i,'original_idpag'=>27,'root_enrollment_id'=>42,'confirmed_charge_cents'=>$amount,'receipt_reference'=>'RDS12345'.$i,'uuid_operation'=>$invoice,'certificate_fingerprint'=>str_repeat('c',64),'coverage_fingerprint'=>str_repeat('d',64)]];
  $GLOBALS['receipt_rows'][$payment]=[['UUID_MOVEMENT'=>$lot,'UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>'5','ID_INSC_DESTI'=>'42','CURRENCY'=>'EUR','IMPORT'=>$i===0?'60.00':'40.00']];
 }
 $cases=new Cases($sif);$calls=0;$approved=[$payments[0]=>true,$payments[1]=>true];
 $protection=static fn($db,$legacy,$r)=>['approved'=>true,'basis'=>'VERIFIED_RETENTION_DECISION','evidence_ref'=>'retention:42','protected_cents'=>0]+$r;
 $approval=static function($db,$legacy,$p)use(&$calls,&$approved):bool{++$calls;return ($approved[$p['uuid_payment']]??false)===true;};
 $count=0;$ok=static function(bool $b)use(&$count):void{if(!$b)throw new RuntimeException('Assertion '.($count+1));++$count;};
 $deny=static function(callable $f)use($ok):void{try{$f();}catch(LogicException|DomainException|SifException $e){$ok(true);return;}throw new RuntimeException('Unsafe scope accepted');};
 $e=$cases->receiptCommercialEvidence($web,$protection,$approval);
 $ok($sif->queries===0&&$web->queries===0&&$calls===0&&$GLOBALS['reads']===0);
 $v=$e($sif,42,$roots);$ok($v===['web_cents'=>10000,'protected_cents'=>0,'verified_lots'=>array_fill_keys($lots,true),'verified_destination_enrollment_id'=>null]);
 $ok($calls===2&&$GLOBALS['reads']===2);
 $approved[$payments[1]]=false;
 $v=$e($sif,42,$roots);$ok($v['verified_lots']===[$lots[0]=>true,$lots[1]=>false]);
 $ok($v['web_cents']===10000&&$v['protected_cents']===0);
 $approved[$payments[1]]=true;
 $saved=$GLOBALS['receipt_read'][$payments[1]];unset($GLOBALS['receipt_read'][$payments[1]]);
 $v=$e($sif,42,$roots);$ok($v['verified_lots']===[$lots[0]=>true,$lots[1]=>false]);
 $GLOBALS['receipt_read'][$payments[1]]=$saved;
 $before=$calls;$reads=$GLOBALS['reads'];$q=$web->queries;
 $deny(fn()=>$e($sif,42,$roots,43));$ok($before===$calls&&$reads===$GLOBALS['reads']&&$q===$web->queries);
 $deny(fn()=>$e(new FakePdo(),42,$roots));$deny(fn()=>$e($sif,0,$roots));
 $web->active=false;$deny(fn()=>$e($sif,42,$roots));$web->active=true;
 $sif->active=false;$deny(fn()=>$e($sif,42,$roots));$sif->active=true;
 $web->database='gestio';$deny(fn()=>$e($sif,42,$roots));$web->database='web_dev';
 $sif->database='factures';$deny(fn()=>$e($sif,42,$roots));$sif->database='sif_dev';
 $web->driver='sqlite';$deny(fn()=>$e($sif,42,$roots));$web->driver='mysql';
 $bad=$cases->receiptCommercialEvidence($web,static function($db,$legacy){$legacy->active=false;return [];},$approval);
 $deny(fn()=>$bad($sif,42,$roots));$web->active=true;
 $bad=$cases->receiptCommercialEvidence($web,$protection,static function($db,$legacy){$db->database='factures';return true;});
 $deny(fn()=>$bad($sif,42,$roots));$sif->database='sif_dev';
 $unknown=$cases->receiptCommercialEvidence($web,static fn()=>[],$approval);
 $v=$unknown($sif,42,$roots);$ok($v['protected_cents']===null&&$v['verified_lots']===array_fill_keys($lots,true));
 $roots[$lots[1]]['root_enrollment_id']=43;
 $v=$e($sif,42,$roots);$ok($v['verified_lots']===[$lots[0]=>true,$lots[1]=>false]);
 $roots[$lots[1]]['root_enrollment_id']=42;
 $web->rows[43]=['ID'=>'43','IDPAG'=>'27']+$web->rows[42];$deny(fn()=>$e($sif,42,$roots));unset($web->rows[43]);
 putenv('SIF_ENV=production');$deny(fn()=>$e($sif,42,$roots));putenv('SIF_ENV=development');
 $ok($e($sif,42,$roots)['verified_lots']===array_fill_keys($lots,true));
 echo "Cross-branch receipt-only composition: $count assertions PASS\n";
}
