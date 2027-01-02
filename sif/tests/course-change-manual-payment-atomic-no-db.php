<?php
declare(strict_types=1);
// No database connection, payments or production configuration changes.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence as Evidence;
final class CourseAtomicStatement extends PDOStatement {
    public function __construct(private array $rows,private array $expected){}
    public function execute(?array $params=null):bool {
        if($params!==$this->expected)throw new RuntimeException('Unexpected selection parameters');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
final class CourseAtomicPdo extends PDO {
    public array $queries=[];
    public function __construct(private array $replies){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->queries[]=$query;
        if($this->replies===[])throw new RuntimeException('Unexpected read');
        [$needle,$params,$rows]=array_shift($this->replies);
        if(!str_contains($query,$needle))throw new RuntimeException('Unexpected query');
        return new CourseAtomicStatement($rows,$params);
    }
    public function inTransaction():bool {return true;}
    public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
}
function same(mixed $expect,mixed $actual):void {
    if($expect!==$actual)throw new RuntimeException('Unexpected atomic result');
}
function refuses(callable $fn):void {
    try{$fn();}catch(DomainException){return;}
    throw new RuntimeException('Unqualified atomic payment accepted');
}
$env=getenv('SIF_ENV');$flag=getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV');
try{
    putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV=1');
    $invoice='00000000-0000-4000-8000-000000000001';
    $payload=['inscription_id'=>12,'idpag'=>1012,'movement_type'=>'CHARGE','method'=>'REDSYS',
        'source_channel'=>'REDSYS','ds_order'=>'FIXTURE','allocations'=>[['allocation_type'=>'INSTALLMENT_PAYMENT','uuid_factura'=>$invoice]]];
    $native=["fiscal_documents.replacement_invoice_uuid",[$invoice,'$.fiscal_documents.replacements."'.$invoice.'"'],[]];
    $manual=static fn(array $rows)=>["$.manual_fiscal_resolution",[$invoice,$invoice,$invoice,$invoice],$rows];
    $db=new CourseAtomicPdo([$native,$manual([])]);
    same(200,Evidence::nativeAtomicPaid($db,$invoice,$payload,200,1000));
    same(2,count($db->queries)); // unrelated invoice stays on ordinary path
    foreach(['ECONOMIC_PENDING','ACADEMIC_PENDING','COMMUNICATION_PENDING'] as $status){
        $db=new CourseAtomicPdo([$native,$manual([['TARGET_ENROLLMENT_ID'=>12,'STATUS'=>$status]])]);
        refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
        same(2,count($db->queries)); // no read of missing or incomplete money
    }
    $ready=['TARGET_ENROLLMENT_ID'=>12,'STATUS'=>'COMPLETED','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS'];
    $db=new CourseAtomicPdo([$native,$manual([$ready,$ready])]);
    refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    foreach(['inscription_id'=>13,'method'=>'TRANSFER','source_channel'=>'INTRANET','movement_type'=>'COMPENSATION','idpag'=>0] as $field=>$bad){
        $db=new CourseAtomicPdo([$native,$manual([$ready])]);
        refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,array_replace($payload,[$field=>$bad]),0,1000));
    }
    // Even a completed manual event must have an actual incoming transfer.
    // The existing PAY preflight may not silently treat that as a zero receipt.
    $missing=[["MOVEMENT_TYPE='INTERNAL_TRANSFER'",[12],[]],
        ["ECONOMIC_ACTION='COLLECT_DIFFERENCE'",[12],[]],["$.manual_fiscal_resolution",[12],[['UUID_EVENT'=>$invoice]]]];
    $db=new CourseAtomicPdo($missing);
    refuses(static fn()=>Evidence::locked($db,12,1012));
    $db=new CourseAtomicPdo([$native,$manual([$ready]),...$missing]);
    refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    // Exact zero-money fiscal event is also selected before new payment.
    // No false transfer; a completed zero claim uses the same prior F1.
    foreach(['ACADEMIC_PENDING','COMMUNICATION_PENDING'] as $status){
        $zero=['TARGET_ENROLLMENT_ID'=>12,'STATUS'=>$status,'ECONOMIC_ACTION'=>'COLLECT_DIFFERENCE'];
        $db=new CourseAtomicPdo([$native,$manual([$zero])]);
        refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,8000));
    }
    $zeroProof=['zero_fiscal'=>true,'already_paid_cents'=>0,'destination'=>12,'idpag'=>1012,
        'invoice_uuid'=>$invoice,'course_only_collection'=>['price'=>8000,'total'=>8000,'course_line_id'=>88]];
    same(0,Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$payload,0,8000));
    same(3000,Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$payload,3000,8000));
    same(8000,Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$payload,8000,8000));
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$payload,8001,8000));
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$payload,0,7999));
    foreach(['idpag'=>1007,'inscription_id'=>7,'method'=>'TRANSFER'] as $field=>$bad)
        refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,array_replace($payload,[$field=>$bad]),0,8000));
    $bad=$payload;$bad['allocations'][0]['allocation_type']='INVOICE_PAYMENT';
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($zeroProof,$invoice,$bad,0,8000));
    $bad=$zeroProof;$bad['already_paid_cents']=1;
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($bad,$invoice,$payload,0,8000));
    $bad=$zeroProof;unset($bad['course_only_collection']);
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($bad,$invoice,$payload,0,8000));
    $feeProof=$zeroProof;unset($feeProof['course_only_collection']);
    $feeProof['fee_collection']=['price'=>8000,'fee'=>1500,'total'=>9500,'course_line_id'=>88,'fee_line_id'=>89];
    same(0,Evidence::zeroAtomicPaidFromProof($feeProof,$invoice,$payload,0,9500));
    same(9500,Evidence::zeroAtomicPaidFromProof($feeProof,$invoice,$payload,9500,9500));
    refuses(static fn()=>Evidence::zeroAtomicPaidFromProof($feeProof,$invoice,$payload,0,8000));
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV=0');
    $db=new CourseAtomicPdo([$native,$manual([$ready])]);
    refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    putenv('SIF_ENV=production');
    $db=new CourseAtomicPdo([]);
    same(200,Evidence::nativeAtomicPaid($db,$invoice,$payload,200,1000));
    same(0,count($db->queries));
    echo "PASS UC071 manual collection atomic selection, owner, completion and missing evidence fail closed\n";
}finally{
    putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
    putenv($flag===false?'SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV':'SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV='.$flag);
}
