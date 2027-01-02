<?php
declare(strict_types=1);
require_once __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\CourseChangeInvoiceReadEvidence;
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected UC071 discount evidence'); }
$key='invoice-fixture';
$line1=['ID'=>'10','UUID_FACTURA'=>$key,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'7',
    'CONCEPTE'=>'Curs','TOTAL'=>'200.00','DESC_IMPORT'=>'0.00','IMPORT_BASE'=>'200.00'];
$line2=['ID'=>'11','UUID_FACTURA'=>$key,'SOURCE_TYPE'=>null,'SOURCE_ID'=>null,
    'CONCEPTE'=>'Descompte','TOTAL'=>'-20.00','DESC_IMPORT'=>'20.00','IMPORT_BASE'=>'0.00'];
$relation=['UUID_FACTURA'=>$key,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'7','ID_FACTURA_LINIA'=>null];
$data=['ok'=>true,'read_only'=>true,'projection'=>'FULL','person'=>['anchor_enrollment_id'=>7],
    'invoices'=>[['invoice'=>['uuid_factura'=>$key,'tipus_factura'=>'F1','totals'=>['total'=>'180.00']],
        'lines'=>[$line1,$line2]]],'fact_rels'=>[$relation]];
function proven(array $data):array { return CourseChangeInvoiceReadEvidence::project($data,7)['invoices']; }
check(proven($data)===[['uuid_factura'=>$key,'line_ids'=>['11']]]);
foreach ([
    ['projection'=>'MINIMAL'],['read_only'=>false],['person'=>['anchor_enrollment_id'=>8]],
    ['fact_rels'=>[$relation,array_replace($relation,['SOURCE_ID'=>'8'])]],
    ['fact_rels'=>[$relation,array_replace($relation,['ID_FACTURA_LINIA'=>'12'])]],
    ['invoices'=>[$data['invoices'][0],$data['invoices'][0]]],
] as $patch) check(proven(array_replace($data,$patch))===[]);
foreach ([
    ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'8'],
    ['UUID_FACTURA'=>'other'],['ID'=>'10'],['TOTAL'=>'20.00'],
    ['DESC_IMPORT'=>'19.00'],['IMPORT_BASE'=>'1.00'],['CONCEPTE'=>'Despeses de gestió'],
] as $patch) {
    $other=$data;$other['invoices'][0]['lines'][1]=array_replace($line2,$patch);
    check(proven($other)===[]);
}
$other=$data;$other['invoices'][0]['invoice']['totals']['total']='181.00';check(proven($other)===[]);
$other=$data;$other['invoices'][0]['invoice']['tipus_factura']='R1';check(proven($other)===[]);
$other=$data;$other['invoices'][0]['lines'][]=array_replace($line1,['ID'=>'12']);check(proven($other)===[]);
echo "PASS canonical SIF discount scope and conservative incompatibilities (no DB)\n";

// UC004 pre-issued, genuinely unpaid originals may use exactly the
// existing UC071 original tuition discount grammar. No payment is inferred.
$handoff=\Prisma\Sif\Service\TransitionalCourseChangeFiscalHandoff::class;
$ordinary=$handoff::unfundedCourseLine([$line1],7,20000);
check($ordinary===['line_id'=>10,'cents'=>20000]); // existing seal unchanged
$discounted=$handoff::unfundedCourseLine([$line1,$line2],7,18000);
check($discounted['line_id']===10&&$discounted['cents']===18000
    &&preg_match('/^[a-f0-9]{64}$/D',$discounted['discount_lines_sha256'])===1);
$embedded=array_replace($line1,['TOTAL'=>'180.00','DESC_IMPORT'=>'20.00']);
$proof=$handoff::unfundedCourseLine([$embedded],7,18000);
check($proof['line_id']===10&&$proof['cents']===18000
    &&$proof['discount_lines_sha256']!==$discounted['discount_lines_sha256']);
$changed=$handoff::unfundedCourseLine([$line1,array_replace($line2,['CONCEPTE'=>'Descompte Alumne PrisMa'])],7,18000);
check($changed['discount_lines_sha256']!==$discounted['discount_lines_sha256']);
foreach ([
    [$line1,array_replace($line2,['SOURCE_ID'=>'8'])],
    [$line1,array_replace($line2,['TOTAL'=>'20.00'])],
    [$line1,array_replace($line2,['CONCEPTE'=>'Despeses de gestió'])],
    [$line1,array_replace($line2,['DESC_IMPORT'=>'19.00'])],
    [$line1,array_replace($line2,['IMPORT_BASE'=>'1.00'])],
    [array_replace($embedded,['IMPORT_BASE'=>'199.00'])],
    [$line1,array_replace($line1,['ID'=>'12'])],
] as $wrong) {
    $rejected=false;
    try {$handoff::unfundedCourseLine($wrong,7,18000);}catch(DomainException){$rejected=true;}
    check($rejected);
}
echo "PASS pre-issued original discount coverage, exact original anchor, immutable discount digest and exclusion of fees\n";
