<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\NovicePromotionUsocPostcommit;
use Prisma\Sif\Service\RedsysUsocInvoiceService;
use Prisma\Sif\Service\UsocEntityPaymentService;

/** The real handlers, postcommit consumer and invoice-link service execute. */
final class UsocPostcommitDb extends PDO
{
    public bool $tx=false; public bool $failReads=false; public int $reads=0; public int $commits=0;
    public int $rollbacks=0; public int $writes=0;
    public function __construct(){}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->tx=false;++$this->commits;return true;}
    public function rollBack():bool{$this->tx=false;++$this->rollbacks;return true;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        if(!str_starts_with(trim($sql),'SELECT ')){$this->writes++;throw new RuntimeException('Unexpected write');}
        ++$this->reads;
        if($this->failReads)throw new PDOException('Synthetic source outage');
        return new UsocPostcommitStmt(preg_replace('/\s+/',' ',trim($sql)));
    }
}
final class UsocPostcommitStmt extends PDOStatement
{
    private array $rows=[];
    public function __construct(private string $sql){}
    public function execute(?array $params=null):bool
    {
        if(str_contains($this->sql,'FROM fact_rels'))$this->rows=[['ID'=>1]];
        elseif(str_contains($this->sql,'FROM commercial_operation'))$this->rows=[];
        else throw new RuntimeException('Unexpected query');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
}
$checks=0;
function usocPostOk(bool $ok,string $what):void{global $checks;if(!$ok)throw new RuntimeException('FAIL '.$what);++$checks;}
function postcommitHandler(string $class,NovicePromotionUsocPostcommit $consumer):object
{
    // Fiscal work has already committed. Invoke its actual narrow handoff
    // boundary without constructing an invoice issuer or a payment provider.
    $reflection=new ReflectionClass($class);$handler=$reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('novicePostcommit')->setValue($handler,$consumer);return $handler;
}
$consumer=NovicePromotionUsocPostcommit::fromConfig([]);
$case=['ID_INSC'=>712,'IDPAG'=>500,'UUID_STUDENT_INVOICE'=>'77777777-7777-4777-8777-777777777777'];
$committed=['uuid_factura'=>$case['UUID_STUDENT_INVOICE'],'uuid_payment'=>'66666666-6666-4666-8666-666666666666',
    'idempotency_reused'=>false,'usoc_case'=>$case];
foreach([[RedsysUsocInvoiceService::class,'afterCommittedStudentInvoice',[]],
    [UsocEntityPaymentService::class,'afterCommittedEntityPayment',['reconciliation_pending'=>false]]] as [$class,$method,$extra]){
    $handler=postcommitHandler($class,$consumer);$entry=(new ReflectionClass($class))->getMethod($method);
    $receipt=$committed+$extra;$db=new UsocPostcommitDb();
    $result=$entry->invoke($handler,$db,$receipt);
    foreach($receipt as $field=>$value)usocPostOk($result[$field]===$value,$class.' preserves committed '.$field);
    usocPostOk($result['novice_promotion_sync']==='NOT_STAGED'&&$result['novice_promotion_pending']===false,$class.' real consumer reaches no novice case');
    usocPostOk($db->reads===2&&$db->commits===1&&$db->writes===0&&!$db->inTransaction(),$class.' actual link executes after commit, no new cash');
    $db->failReads=true;$failed=$entry->invoke($handler,$db,$receipt);
    foreach($receipt as $field=>$value)usocPostOk($failed[$field]===$value,$class.' failure retains committed '.$field);
    usocPostOk($failed['novice_promotion_sync']==='RECOVERY_REQUIRED'&&$failed['novice_promotion_pending']===true,$class.' failure is diagnosed separately');
    usocPostOk($failed['novice_promotion_recovery']['retry_payment']===false
        &&$failed['novice_promotion_recovery']['payment_created']===false
        &&$failed['novice_promotion_recovery']['smtp_attempted']===false,$class.' failure never requests repeat charge or SMTP');
    usocPostOk($db->rollbacks===1&&$db->writes===0&&!$db->inTransaction(),$class.' only independent promotion read transaction rolls back');
    $db->failReads=false;$replay=$entry->invoke($handler,$db,$receipt);
    usocPostOk($replay['novice_promotion_sync']==='NOT_STAGED'&&$db->writes===0,$class.' replay recovers without financial mutation');
}
$db=new UsocPostcommitDb();$db->tx=true;$before=$db->rollbacks;
$blocked=$consumer->afterCommit($db,$case);
usocPostOk($blocked['novice_promotion_sync']==='RECOVERY_REQUIRED'&&$db->reads===0&&$db->inTransaction()
    &&$db->rollbacks===$before,'never enters or rolls back another fiscal transaction');
$entity=postcommitHandler(UsocEntityPaymentService::class,$consumer);
$method=(new ReflectionClass($entity))->getMethod('afterCommittedEntityPayment');$db=new UsocPostcommitDb();
$unreconciled=$committed+['reconciliation_pending'=>true];
usocPostOk($method->invoke($entity,$db,$unreconciled)===$unreconciled&&$db->reads===0,'unreconciled entity payment cannot trigger a grant');

// Verify every canonical constructor opts in, while a read-only API action
// remains outside the new postcommit call. This complements invocation above.
$base=dirname(__DIR__);
foreach(['scripts/process-redsys-usoc.php','scripts/process-redsys-callback-queue.php',
    'scripts/process-usoc-entity-payment.php','public/api/usoc/manage.php'] as $path){
    usocPostOk(str_contains(file_get_contents($base.'/'.$path),'novicePostcommit: \\Prisma\\Sif\\Service\\NovicePromotionUsocPostcommit::fromConfig($config)'),$path.' canonical producer wired');
}
usocPostOk(str_contains(file_get_contents($base.'/scripts/reconcile-usoc-case.php'),'NovicePromotionUsocPostcommit::fromConfig($config)->afterCommit($db,$case)'), 'existing reconciliation CLI recovers without payment registration');
usocPostOk(str_contains(file_get_contents($base.'/public/api/usoc/manage.php'),"if (\$action === 'reconcile') {"),'read-only API action does not grant');
echo "UC111 USOC actual postcommit boundaries: $checks PASS / 0 FAIL (synthetic PDO, no real invoices, payments or SMTP).\n";
