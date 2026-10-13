<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php';
require_once __DIR__ . '/../src/Service/CourseReceiptCoveragePlanner.php';
use Prisma\Sif\Service\CourseReceiptCoveragePlanner;
use Prisma\Sif\Exception\SifException;
final class CoverageUnionPdo extends PDO {
    public function __construct(public array $rows, public array $lines, public string $paid) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return new CoverageUnionStatement(
            str_contains($query, 'FROM factura_linia') ? $this->lines : $this->rows,
            $this->paid
        );
    }
}
final class CoverageUnionStatement extends PDOStatement {
    public function __construct(private array $rows, private string $paid) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return $this->paid; }
}
$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$row = ['UUID_FACTURA'=>$uuid,'NUM_VISIBLE'=>'A2026/1','TOTAL'=>'100.00',
'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED',
'ISSUE_ORDER'=>1,'HAS_RECTIFICATION'=>0,'HAS_OTHER_RELATIONS'=>0];
$lines = [['TOTAL'=>'100.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12']];
$planner = new CourseReceiptCoveragePlanner();
$count=0;
$assert=function(bool $ok,string $label)use(&$count):void{
if(!$ok)throw new RuntimeException($label); echo "PASS ".$label.PHP_EOL; ++$count;
};
$plan=$planner->selectReceiptPlan(new CoverageUnionPdo([$row],$lines,'0.00'),12,700,'ORDER001',10000,10000,0);
$assert($plan['new_invoice_amount']===null && $plan['invoice_allocations']===[['uuid_factura'=>$uuid,'amount'=>'100.00']], 'shared planner collects original F1 in full');
$plan=$planner->selectReceiptPlan(new CoverageUnionPdo([$row],$lines,'30.00'),12,700,'ORDER002',7000,10000,3000);
$assert($plan['new_invoice_amount']===null && $plan['invoice_allocations'][0]['amount']==='70.00', 'shared planner collects remaining fraction on same F1');
$discountLines=[['TOTAL'=>'120.00','DESC_IMPORT'=>'0.00','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'12'],['TOTAL'=>'-20.00','DESC_IMPORT'=>'20.00','SOURCE_TYPE'=>'','SOURCE_ID'=>'']];
$plan=$planner->selectReceiptPlan(new CoverageUnionPdo([$row],$discountLines,'0.00'),12,700,'ORDER003',10000,10000,0);
$assert($plan['new_invoice_amount']===null, 'explicit discount rows preserve net coverage');
foreach(['HAS_OTHER_RELATIONS','HAS_RECTIFICATION'] as $field){
$bad=$row;$bad[$field]=1;$caught=false;
try{$planner->selectReceiptPlan(new CoverageUnionPdo([$bad],$lines,'0.00'),12,700,'ORDER004',10000,10000,0);}catch(SifException){$caught=true;}
$assert($caught,$field.' blocks ordinary course route');
}
$badLines=$lines;$badLines[0]['TOTAL']='100.001';$caught=false;
try{$planner->selectReceiptPlan(new CoverageUnionPdo([$row],$badLines,'0.00'),12,700,'ORDER005',10000,10000,0);}catch(SifException){$caught=true;}
$assert($caught,'planner rejects subcent fiscal line');
$caught=false;
try{$planner->selectReceiptPlan(new CoverageUnionPdo([$row],$lines,'30.00'),12,700,'ORDER006',8000,10000,3000);}catch(SifException){$caught=true;}
$assert($caught,'requested receipt cannot exceed remaining balance');
$plan=$planner->selectReceiptPlan(new CoverageUnionPdo([],$lines,'0.00'),12,700,'ORDER007',5000,10000,0);
$assert($plan['new_invoice_amount']==='50.00','ordinary uncovered receipt retains invoice-only-for-receipt policy');
echo "PASS ".$count." shared course planner fixtures (no database)".PHP_EOL;
