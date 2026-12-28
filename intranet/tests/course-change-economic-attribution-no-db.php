<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeEconomicEvidence.php';
require_once __DIR__.'/../app/IntranetCourseChangeTerms.php';
require_once __DIR__.'/../app/SifInternalApiClient.php';

function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected UC071 evidence'); }
function project(array $data):array { return IntranetCourseChangeEconomicEvidence::project($data,7,'FIXTURE'); }
$key='invoice-fixture';
$line1=['ID'=>'10','UUID_FACTURA'=>$key,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'7','CONCEPTE'=>'Curs','TOTAL'=>'100.00'];
$line2=['ID'=>'11','UUID_FACTURA'=>$key,'SOURCE_TYPE'=>'DESCOMPTE','SOURCE_ID'=>null,'CONCEPTE'=>'Descompte','TOTAL'=>'-15.00'];
$relation=['UUID_FACTURA'=>$key,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'7','ID_FACTURA_LINIA'=>'11'];
$data=['ok'=>true,'read_only'=>true,'projection'=>'FULL','person'=>['anchor_enrollment_id'=>7],
    'enrollments'=>[['ID'=>7,'DNI'=>'FIXTURE']],
    'invoices'=>[['invoice'=>['uuid_factura'=>$key,'num_visible'=>'FIXTURE','tipus_factura'=>'F1','is_historical'=>false,
        'emesa_abans_cobrament'=>0,'totals'=>['total'=>'85.00']],'lines'=>[$line1,$line2],
        'documents'=>[['ID'=>'3','UUID_FACTURA'=>$key,'ESTAT'=>'READY','TIPUS'=>'PDF']]]],
    'fact_rels'=>[$relation],'invoice_rectifications'=>[],'payments'=>[],'payment_allocations'=>[]];
$doc=project($data)['rows'][0];
check($doc['exclusive']===true&&count($doc['lines'])===2&&$doc['lines'][1]['amount']==='-15.00'&&$doc['pdf']===[3]);
$documentOnly=$data;$documentOnly['fact_rels'][0]['ID_FACTURA_LINIA']=null;
$doc=project($documentOnly)['rows'][0];
check(!$doc['exclusive']&&count($doc['lines'])===1&&$doc['pdf']===[]);
$conflict=$data;$conflict['fact_rels'][]=array_replace($relation,['SOURCE_ID'=>'8']);
$doc=project($conflict)['rows'][0];
check(!$doc['exclusive']&&count($doc['lines'])===1&&$doc['pdf']===[]);
$conflict=$data;$conflict['invoices'][0]['lines'][1]['SOURCE_TYPE']='INSCRIPCIO';
$conflict['invoices'][0]['lines'][1]['SOURCE_ID']='8';
check(count(project($conflict)['rows'][0]['lines'])===1);
$wrongTotal=$data;$wrongTotal['invoices'][0]['invoice']['totals']['total']='84.00';
check(!project($wrongTotal)['rows'][0]['exclusive']&&project($wrongTotal)['rows'][0]['pdf']===[]);
$wrongInvoice=$data;$wrongInvoice['invoices'][0]['lines'][1]['UUID_FACTURA']='other';
check(project($wrongInvoice)['status']==='REVIEW');
$duplicate=$data;$duplicate['invoices'][0]['lines'][1]['ID']='10';
check(project($duplicate)['status']==='REVIEW');
$foreign=$data;$foreign['fact_rels'][]=array_replace($relation,['SOURCE_ID'=>'8','ID_FACTURA_LINIA'=>null]);
check(!project($foreign)['rows'][0]['exclusive']&&project($foreign)['rows'][0]['pdf']===[]);

// Signed SIF proof of the canonical unlinked discount (gross 200, net 180).
$canonical=$data;
$canonical['invoices'][0]['invoice']['totals']['total']='180.00';
$canonical['invoices'][0]['lines'][0]['TOTAL']='200.00';
$canonical['invoices'][0]['lines'][1]=array_replace($line2,['SOURCE_TYPE'=>null,'TOTAL'=>'-20.00']);
$canonical['fact_rels']=[array_replace($relation,['ID_FACTURA_LINIA'=>null])];
check(!project($canonical)['rows'][0]['exclusive']);
$canonical['uc071_line_scope']=['schema'=>'UC071_COURSE_ONLY_DISCOUNT_LINES_V1','id_insc'=>7,
    'invoices'=>[['uuid_factura'=>$key,'line_ids'=>['11']]]];
$doc=project($canonical)['rows'][0];
check($doc['exclusive']&&$doc['total']==='180.00'&&$doc['lines'][1]['amount']==='-20.00'&&$doc['pdf']===[3]);
foreach ([
    ['id_insc'=>8],['schema'=>'OTHER'],
    ['invoices'=>[['uuid_factura'=>'other','line_ids'=>['11']]]],
    ['invoices'=>[['uuid_factura'=>$key,'line_ids'=>['10']]]],
    ['invoices'=>[['uuid_factura'=>$key,'line_ids'=>['11','12']]]],
    ['invoices'=>[['uuid_factura'=>$key,'line_ids'=>['11','11']]]],
] as $patch) {
    $invalid=$canonical;$invalid['uc071_line_scope']=array_replace($canonical['uc071_line_scope'],$patch);
    $doc=project($invalid)['rows'][0];
    check(!$doc['exclusive']&&$doc['pdf']===[]&&count($doc['lines'])===1);
}
$invalid=$canonical;$invalid['fact_rels'][]=array_replace($relation,['SOURCE_ID'=>'8']);
check(!project($invalid)['rows'][0]['exclusive']&&count(project($invalid)['rows'][0]['lines'])===1);
$invalid=$canonical;$invalid['invoices'][0]['lines'][1]['TOTAL']='20.00';
check(!project($invalid)['rows'][0]['exclusive']&&count(project($invalid)['rows'][0]['lines'])===1);
$invalid=$canonical;$invalid['invoices'][0]['lines'][1]['SOURCE_ID']='8';
check(!project($invalid)['rows'][0]['exclusive']&&count(project($invalid)['rows'][0]['lines'])===1);
$invalid=$canonical;$invalid['invoices'][0]['invoice']['totals']['total']='181.00';
check(!project($invalid)['rows'][0]['exclusive']&&project($invalid)['rows'][0]['pdf']===[]);
// Compatibility helper must no longer confuse 6–50 records with an outage.
$history='<ol>'.str_repeat('<li>Preu &amp; recordatori</li>',50).'</ol>';
check(count(IntranetCourseChangeTerms::items($history))===50);
check(IntranetCourseChangeTerms::items($history)[0]==='Preu & recordatori');
check(IntranetCourseChangeTerms::items(str_replace('</ol>','<li>51</li></ol>',$history))===null);

$methods=['TPV'=>'NO_MATCH','Transferència'=>'NO_MATCH','Manual'=>'NO_MATCH','Compensació'=>'NO_MATCH'];
$r=['ok'=>true,'coverage'=>'UC071_ATTRIBUTED_AND_VERIFIED_LEGACY','id_insc'=>7,'methods'=>$methods];
$projected=SifInternalApiClient::courseChangePaymentMethodProjection($r,7);
check(IntranetCourseChangeTerms::status($projected)==='NO_MATCH');
$projected['TPV']='MATCH';check(IntranetCourseChangeTerms::status($projected)==='MATCH');
$projected['Manual']='UNAVAILABLE';check(IntranetCourseChangeTerms::status($projected)==='UNAVAILABLE');
$projected['Compensació']='REVIEW';check(IntranetCourseChangeTerms::status($projected)==='REVIEW');
foreach ([
    array_replace($r,['id_insc'=>8]),array_replace($r,['coverage'=>'OTHER']),
    array_replace($r,['methods'=>['TPV'=>'NO_MATCH']]),
    array_replace($r,['methods'=>array_replace($methods,['TPV'=>'UNKNOWN'])]),
    array_replace($r,['methods'=>$methods+['Other'=>'NO_MATCH']]),
] as $invalid) {
    $rejected=false;
    try { SifInternalApiClient::courseChangePaymentMethodProjection($invalid,7); }
    catch (RuntimeException $error) { $rejected=$error->getCode()===503; }
    check($rejected);
}
echo "PASS UC071 scope, per-line ownership and exact total, per-method completeness (no DB)\n";
