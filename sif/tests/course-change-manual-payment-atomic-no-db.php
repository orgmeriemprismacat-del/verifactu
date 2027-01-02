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
    $candidate=static fn(array $rows)=>["SELECT e.TARGET_ENROLLMENT_ID,e.STATUS,e.ECONOMIC_ACTION,e.FISCAL_ACTION",
        [$invoice,$invoice,$invoice,$invoice,'$.fiscal_documents.replacements."'.$invoice.'"',$invoice],$rows];
    $db=new CourseAtomicPdo([$candidate([])]);
    same(200,Evidence::nativeAtomicPaid($db,$invoice,$payload,200,1000));
    same(1,count($db->queries)); // unrelated invoice stays on ordinary path
    $manual=['TARGET_ENROLLMENT_ID'=>12,'STATUS'=>'COMPLETED','ECONOMIC_ACTION'=>'TRANSITIONAL_FUNDS','FISCAL_ACTION'=>'NONE'];
    $native=array_replace($manual,['FISCAL_ACTION'=>'RECTIFY_AND_REISSUE']);
    $zero=array_replace($manual,['ECONOMIC_ACTION'=>'COLLECT_DIFFERENCE']);
    foreach([$manual,$native,$zero] as $route){
        foreach(['ECONOMIC_PENDING','ACADEMIC_PENDING','COMMUNICATION_PENDING'] as $status){
            $db=new CourseAtomicPdo([$candidate([array_replace($route,['STATUS'=>$status])])]);
            refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
            same(1,count($db->queries)); // no read of missing or incomplete money
        }
        foreach(['inscription_id'=>13,'method'=>'TRANSFER','source_channel'=>'INTRANET','movement_type'=>'COMPENSATION','idpag'=>0] as $field=>$bad){
            $db=new CourseAtomicPdo([$candidate([$route])]);
            refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,array_replace($payload,[$field=>$bad]),0,1000));
        }
    }
    // A native exact UUID and a second linked manual event are ambiguous:
    // a first successful candidate must not hide another fiscal owner.
    foreach([[$native,$manual],[$native,$native],[$manual,$zero]] as $ambiguous){
        $db=new CourseAtomicPdo([$candidate($ambiguous)]);
        refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    }
    // A committed but unexecuted fiscal transfer cannot become a normal
    // checkout, cannot project only the new IDPAG, and cannot be collected.
    $missing=[["MOVEMENT_TYPE='INTERNAL_TRANSFER'",[12],[]],
        ["ECONOMIC_ACTION='COLLECT_DIFFERENCE'",[12],[]],
        ["FISCAL_ACTION='RECTIFY_AND_REISSUE'",[12],[['UUID_EVENT'=>$invoice]]]];
    $ordinary=$missing;$ordinary[2][2]=[];
    $db=new CourseAtomicPdo($ordinary);
    same(null,Evidence::forCollection($db,12,1012));
    foreach([$manual,$native] as $route){
        $db=new CourseAtomicPdo($missing);
        refuses(static fn()=>Evidence::locked($db,12,1012));
        $db=new CourseAtomicPdo($missing);
        refuses(static fn()=>Evidence::forCollection($db,12,1012));
        $db=new CourseAtomicPdo([...$missing,...$missing]);
        refuses(static fn()=>Evidence::forProjection($db,12,1012));
        $db=new CourseAtomicPdo([$candidate([$route]),...$missing]);
        refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    }
    $db=new CourseAtomicPdo($ordinary);
    same(null,Evidence::forProjection($db,12,1012));
    // No false transfer: a zero claim uses the same prior F1.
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
    // Native final repository validates its entire sealed portfolio rather
    // than only the invoice currently being iterated.
    $other='00000000-0000-4000-8000-000000000002';
    $extra='00000000-0000-4000-8000-000000000003';
    $sealed=['destination'=>12,'idpag'=>1012,'invoice_uuid'=>null,
        'native_invoice_coverage'=>[$invoice=>5000,$other=>3000],
        'native_transferred_by_invoice'=>[$invoice=>3000,$other=>1000]];
    $two=$payload;$two['allocations'][]=['allocation_type'=>'INSTALLMENT_PAYMENT','uuid_factura'=>$other];
    same(3000,Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$two,0,5000));
    same(1500,Evidence::nativeAtomicPaidFromProof($sealed,$other,$two,500,3000));
    same(5000,Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$payload,2000,5000));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$payload,2001,5000));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$payload,0,4999));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$other,$payload,0,3000));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$extra,$payload,0,1000));
    $bad=$two;$bad['allocations'][1]['uuid_factura']=$extra;
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$bad,0,5000));
    $bad=$two;$bad['allocations'][1]['uuid_factura']=$invoice;
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$bad,0,5000));
    $bad=$two;$bad['allocations'][1]['allocation_type']='INVOICE_PAYMENT';
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$bad,0,5000));
    $bad=$two;$bad['idpag']=1013;
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($sealed,$invoice,$bad,0,5000));
    $partial=array_replace($sealed,['invoice_uuid'=>$invoice,'partial_multi_fee'=>true,
        'native_invoice_coverage'=>[$invoice=>6500],'native_transferred_by_invoice'=>[$invoice=>5000]]);
    same(5000,Evidence::nativeAtomicPaidFromProof($partial,$invoice,$payload,0,6500));
    same(6500,Evidence::nativeAtomicPaidFromProof($partial,$invoice,$payload,1500,6500));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($partial,$invoice,$two,0,6500));
    refuses(static fn()=>Evidence::nativeAtomicPaidFromProof($partial,$invoice,$payload,1501,6500));
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV=0');
    $db=new CourseAtomicPdo([$candidate([$manual])]);
    refuses(static fn()=>Evidence::nativeAtomicPaid($db,$invoice,$payload,0,1000));
    $db=new CourseAtomicPdo($missing);
    refuses(static fn()=>Evidence::forCollection($db,12,1012));
    $db=new CourseAtomicPdo($missing);
    refuses(static fn()=>Evidence::forProjection($db,12,1012));
    $db=new CourseAtomicPdo($ordinary);
    same(null,Evidence::forCollection($db,12,1012));
    putenv('SIF_ENV=production');
    $db=new CourseAtomicPdo([]);
    same(200,Evidence::nativeAtomicPaid($db,$invoice,$payload,200,1000));
    same(null,Evidence::forCollection($db,12,1012));
    same(null,Evidence::forProjection($db,12,1012));
    same(0,count($db->queries));
    echo "PASS UC071 fiscal collection atomic candidates, native portfolio, owner, missing transfer, disabled gate and ordinary paths\n";
}finally{
    putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
    putenv($flag===false?'SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV':'SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV='.$flag);
}
