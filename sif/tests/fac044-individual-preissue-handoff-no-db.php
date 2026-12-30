<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\PendingRefundDirectRequest;
use Prisma\Sif\Service\Fac044OriginalTpvReturn as Scope;
use Prisma\Sif\Service\EnrollmentCancellationApprovalProducer as Producer;

// Isolated SQL probes: exercise the real guards and display reader, never
// connect to DEV, issue a document, reserve money or send a notification.
final class Al012HandoffPdo extends PDO
{
    public bool $active=true;
    public mixed $occupied=false;
    public array $queries=[];
    public array $student=['NOM'=>'Example','COGNOMS'=>'Student','DNI'=>'TEST','ANY'=>'2026','CURS'=>'T',
        'MES'=>'12','Grup'=>'A','CORREU'=>'test@example.invalid'];
    public array $course=['TITOL'=>'Example course','DATAI'=>'2026-12-01'];
    public array $receipt=['METODE'=>'TRANSFERENCIA','DATA_MOVIMENT'=>'2026-12-01','IMPORT'=>'180.00'];
    public function __construct() {}
    public function inTransaction():bool {return $this->active;}
    public function getAttribute(int $attribute):mixed {
        if($attribute===PDO::ATTR_ERRMODE)return PDO::ERRMODE_EXCEPTION;
        throw new LogicException('Unexpected attribute');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return new Al012HandoffStmt($this,$query);}
    public function answer(string $sql,array $args):array
    {
        $this->queries[]=[$sql,$args];
        if($sql==='SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE') {
            if($args!==[hash('sha256',PendingRefundDirectRequest::originKey(42,'a0000000-0000-4000-8000-000000000001'),true)])
                throw new LogicException('Wrong immutable direct refund origin');
            return $this->occupied===false?[]:[['case_id'=>$this->occupied]];
        }
        if(str_starts_with($sql,'SELECT NOM,COGNOMS,DNI,'))return [$this->student];
        if(str_starts_with($sql,'SELECT c.NOM_CURS AS TITOL,'))return [$this->course];
        if($sql==='SELECT * FROM factura WHERE UUID_FACTURA = ?')return [['TIPUS_FACTURA'=>'F1']];
        if(str_starts_with($sql,'SELECT METODE,DATA_MOVIMENT,IMPORT FROM payment_transaction'))return [$this->receipt];
        throw new LogicException('Unexpected SQL: '.$sql);
    }
}
final class Al012HandoffStmt extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Al012HandoffPdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {$this->rows=$this->db->answer($this->sql,$params??[]);return true;}
    public function fetchColumn(int $column=0):mixed {return $this->rows===[]?false:array_values($this->rows[0])[$column];}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {return $this->rows[0]??false;}
}
$count=0;
function check(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('Handoff check '.$count);++$count;}
function denied(callable $fn,?string $reason=null):void {
    try{$fn();}catch(DomainException $e){check($reason===null||$e->getMessage()===$reason);return;}
    throw new RuntimeException('Unsafe preflight accepted');
}
$payment='a0000000-0000-4000-8000-000000000001';
$invoice='a0000000-0000-4000-8000-000000000002';
$lot='a0000000-0000-4000-8000-000000000003';
$scope=['schema'=>Scope::BANK_SCHEMA,'uuid_payment'=>$payment,'ds_order'=>null,
    'enrollment_id'=>42,'uuid_factura'=>$invoice,'line_id'=>1,'lots'=>[$lot],'confirmed_charge_cents'=>18000];
$source=['eligible_lots'=>[$lot=>18000],'receipts_verified'=>true,'owner_verified'=>false,
    'receipt_attributions_by_lot'=>[$lot=>['uuid_payment'=>$payment,'root_movement_uuid'=>$lot,
        'root_enrollment_id'=>42,'remaining_cents'=>18000]]];
$db=new Al012HandoffPdo();
$queue=new PendingRefundCases($db);
$queue->assertIndividualCancellationReceiptAvailable(42,$source,$scope);
check(count($db->queries)===1);
// A terminal direct case still occupies the origin even without active lots.
$db->occupied='a0000000-0000-4000-8000-000000000004';
denied(fn()=>$queue->assertIndividualCancellationReceiptAvailable(42,$source,$scope),
    'Existing FAC044 receipt case requires review');
check(count($db->queries)===2);
$db->occupied=false;
foreach([
    [43,$source,$scope],
    [42,array_replace($source,['receipts_verified'=>false]),$scope],
    [42,array_replace($source,['eligible_lots'=>[]]),$scope],
    [42,array_replace($source,['eligible_lots'=>[$lot=>18001]]),$scope],
    [42,$source,array_replace($scope,['schema'=>Scope::SELECTED_BANK])],
] as [$id,$raw,$sc])denied(fn()=>$queue->assertIndividualCancellationReceiptAvailable($id,$raw,$sc));
check(count($db->queries)===2);
$db->active=false;
denied(fn()=>$queue->assertIndividualCancellationReceiptAvailable(42,$source,$scope));
check(count($db->queries)===2);

$sif=new Al012HandoffPdo();$web=new Al012HandoffPdo();
$draft=['source'=>['enrollment_id'=>42],'intent'=>['reason'=>'Baixa','mail'=>[
    'student_hash'=>hash('sha256',json_encode(['Example','Student','test@example.invalid','A'],JSON_THROW_ON_ERROR)),
    'course'=>$web->course]]];
$snapshot=['invoices'=>[['num_visible'=>'TEST-01','uuid_factura'=>$invoice,'total'=>'180.00']]];
$packet=['direct_receipt_scope'=>$scope,'candidate_receipt_scopes'=>[$lot=>[
    'uuid_payment'=>$payment,'confirmed_charge_cents'=>18000,'receipt_reference'=>'REF-TEST']]];
$display=Producer::display($sif,$web,$draft,$snapshot,$packet);
check($display['student']==='Example Student'&&$display['course']==='Example course'
    &&$display['invoices'][0]['cents']===18000&&$display['charges'][0]['cents']===18000);
$web->student['NOM']='Changed';
denied(fn()=>Producer::display($sif,$web,$draft,$snapshot,$packet));
$web->student['NOM']='Example';$web->student['DNI']='';
denied(fn()=>Producer::display($sif,$web,$draft,$snapshot,$packet));
$web->student['DNI']='TEST';$web->course['TITOL']='Changed';
denied(fn()=>Producer::display($sif,$web,$draft,$snapshot,$packet));
$web->course['TITOL']='Example course';$sif->receipt['IMPORT']='179.99';
denied(fn()=>Producer::display($sif,$web,$draft,$snapshot,$packet));
$sif->receipt['IMPORT']='180.00';
denied(fn()=>Producer::display($sif,$web,$draft,['invoices'=>[array_replace($snapshot['invoices'][0],['num_visible'=>''])]],$packet));

// Both checks are part of the actual inspect closure, which runs before
// proposal and is repeated just before confirm. Recovery of a committed
// document continues through the existing canonical reconciliation branch.
$service=file_get_contents(dirname(__DIR__).'/src/Service/Fac044IndividualCancellationRectification.php');
$pos=static fn(string $s)=>strpos($service,$s);
check($pos('if($rel!==[]){')<$pos('->assertIndividualCancellationReceiptAvailable(')
    &&$pos('->assertIndividualCancellationReceiptAvailable(')<$pos('$plan=$inspect()')
    &&$pos('EnrollmentCancellationApprovalProducer::display(')<$pos('$plan=$inspect()')
    &&$pos('$plan=$inspect()')<$pos('$runtime->propose(')
    &&$pos('self::need($inspect()===$plan)')<$pos('$runtime->confirm('));
echo "PASS $count AL012 pre-issue FAC044 receipt and display checks (no effects)\n";
