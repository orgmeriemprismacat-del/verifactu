<?php
declare(strict_types=1);
// No live DB/transport. Exercise the same selected-document projector and scope boundary.
require_once dirname(__DIR__).'/app/IntranetPayerFiscalContext.php';
require_once dirname(__DIR__).'/app/SifInternalApiClient.php';
function check(bool $value,string $message):void { if (!$value) throw new LogicException($message); }
function denied(Closure $f):void {
    try { $f(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected denial');
}
$uuid='10000000-0000-4000-8000-000000000001';
$rect='10000000-0000-4000-8000-000000000002';
$foreign='10000000-0000-4000-8000-000000000003';
$make=static function(string $uuid,int $id,bool $r,bool $old):array {
    return ['ok'=>true,'invoice'=>['uuid_factura'=>$uuid,'num_visible'=>$r?'R-1':'F-1',
        'data_emissio'=>'2026-12-27','estat_factura'=>$old?'RECTIFIED':'ISSUED','estat_cobrament'=>'PENDING',
        'is_rectificative'=>$r,'is_rectified_original'=>$old,'is_historical'=>false,
        'billing'=>['nif'=>'PRIVATE-DO-NOT-EXPOSE']],
        'relations'=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$id]],
        'lines'=>[],'resolved_relations'=>[],'documents'=>[]];
};
$response=['ok'=>true,'read_only'=>true,'projection'=>'FULL','coverage'=>'SELECTED_DOCUMENTS',
    'person'=>['anchor_enrollment_id'=>8,'enrollment_ids'=>[8]],
    'enrollments'=>[['ID'=>8,'DNI'=>'FIXTURE']],
    'invoices'=>[$make($uuid,8,false,true),$make($rect,8,true,false),$make($foreign,9,false,false)]];
$out=IntranetPayerFiscalContext::project($response,8,'FIXTURE');
check(count($out)===2,'Exact selected enrollment');
check($out[0]['rectified_original']===true&&$out[1]['rectificative']===true,'Fiscal classifications');
check($out[0]['before_payment']===null,'Selected-document response may omit before payment');
check(!isset($out[0]['billing'])&&!isset($out[0]['pdf_ids'])&&$out[0]['pending']===null,'No private data or inferred debt');
denied(fn()=>IntranetPayerFiscalContext::project(['coverage'=>'OTHER']+$response,8,'FIXTURE'));
$missing=$response;
unset($missing['invoices'][0]['invoice']['is_rectificative']);
denied(fn()=>IntranetPayerFiscalContext::project($missing,8,'FIXTURE'));
$wrongType=$response;
$wrongType['invoices'][1]['invoice']['is_historical']='false';
denied(fn()=>IntranetPayerFiscalContext::project($wrongType,8,'FIXTURE'));

denied(fn()=>IntranetPayerFiscalContext::project($response,8,'OTHER'));
denied(fn()=>IntranetPayerFiscalContext::project(['invoices'=>[$response['invoices'][0],$response['invoices'][0]]]+$response,8,'FIXTURE'));

$reflection=new ReflectionClass(SifInternalApiClient::class);
$transport=$reflection->newInstanceWithoutConstructor();
$reflection->getProperty('devScope')->setValue($transport,'PAYER');
$guard=$reflection->getMethod('assertScopedRequest');
$path='/api/payment-access/current-invitation.php';
$guard->invoke($transport,'https://pay-dev.prisma.cat'.$path,$path,['action'=>'READ_LINK']);
denied(fn()=>$guard->invoke($transport,'https://pay-dev.prisma.cat'.$path,$path,['action'=>'SET']));
denied(fn()=>$guard->invoke($transport,'https://pay.example.org'.$path,$path,['action'=>'READ_LINK']));
denied(fn()=>$guard->invoke($transport,'https://pay-dev.prisma.cat/api/factures/query.php','/api/factures/query.php',['action'=>'search']));
echo "PASS selected fiscal context and strict PAYER transport\n";
