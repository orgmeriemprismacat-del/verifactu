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
