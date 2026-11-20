<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder;
use Prisma\Sif\Exception\SifException;

class ManualWorkspaceNoDbPdo extends PDO
{
    public function __construct(){}
}
function assertBoundary(bool $value,string $label):void
{
    if(!$value)throw new RuntimeException('FAIL '.$label);
}
function blocked(callable $call,string $label):void
{
    try {$call();}
    catch(SifException $e){
        assertBoundary(in_array($e->getCode(),[409,422],true),$label.' code');
        return;
    }
    throw new RuntimeException('FAIL not blocked '.$label);
}
$command='11111111-1111-4111-8111-111111111111';
$draft=[
    'billing'=>['name'=>'Escola prova','nif'=>'B12345678'],
    'contact'=>['name'=>'Responsable','email'=>'test@example.org'],
    'entity_id'=>123,
    'operation'=>['kind'=>'CURS','reference'=>'IDPAG-17'],
    'lines'=>[],
    'receipt'=>['mode'=>'BANK_DECLARED','bank'=>'BBVA',
        'reference'=>'BANK-001','date'=>'2026-11-15','amount'=>'20.00'],
    'send_preference'=>'ASK_AFTER_READY'
];
$builder=new ManualWorkspaceIndependentInvoiceBuilder();
$db=new ManualWorkspaceNoDbPdo();
blocked(static fn()=> $builder->build($db,$draft,$command),'reject CURS generic F1');
foreach(['PACK','GRUP'] as $family){
    $data=$draft;$data['operation']['kind']=$family;
    blocked(static fn()=> $builder->build($db,$data,$command),'reject '.$family.' generic F1');
}
$data=$draft;$data['operation']['kind']='INDEPENDENT';
$data['operation']['reference']='';
blocked(static fn()=> $builder->build($db,$data,$command),'reject independent invoice without reason');
$data['operation']['reference']='Motiu verificat';
$data['receipt']['mode']='NONE';
blocked(static fn()=> $builder->build($db,$data,$command),'no unpaid invoice via paid issuer');
$data['receipt']['mode']='SIF_EXISTING';
blocked(static fn()=> $builder->build($db,$data,$command),'no double payment');
$data['receipt']['mode']='BANK_DECLARED';
$data['receipt']['bank']='TPV';
blocked(static fn()=> $builder->build($db,$data,$command),'no fake TPV payment');
echo "Manual workspace SIF source isolation: PASS\n";
