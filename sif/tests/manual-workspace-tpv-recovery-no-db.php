<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/ManualLinkedSettlementPolicy.php';
require __DIR__.'/../src/Service/ManualWorkspaceTpvRecovery.php';
use Prisma\Sif\Service\ManualWorkspaceTpvRecovery as Tpv;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('assertion failed');}
function reject(callable $f):void{try{$f();}catch(\Prisma\Sif\Exception\SifException|DomainException $e){return;}throw new RuntimeException('expected rejection');}
$scope=['kind'=>'CURS','idpag'=>15,'member_ids'=>[5],'net'=>'95.00','paid'=>'0.00'];
$order='1234AB';$hash=str_repeat('a',64);
$i=['DS_ORDER'=>$order,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'5','IDPAG'=>15,'CURRENCY'=>'EUR','TERMINAL'=>'1','STATUS'=>'PENDING',
    'UUID_INTENT'=>'12345678-1234-4234-8234-123456789abc','EXPECTED_AMOUNT'=>'95.00',
    'SNAPSHOT_JSON'=>json_encode(['inscription'=>['ID'=>5],'payment'=>['idpag'=>15,'amount'=>'95.00']])];
$n=['ID'=>2,'DS_ORDER'=>$order,'IDPAG'=>15,'STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000','TERMINAL'=>'1','CURRENCY_CODE'=>'978'];
$s=['DS_ORDER'=>$order,'STATUS'=>'CAPTURED','PAYLOAD_HASH'=>$hash,'IMPORT'=>'95.00','RESPONSE_CODE'=>'0000'];
check(Tpv::evidence($scope,$i,$n,$s,$order)['notification_id']===2);
foreach(['SIGNATURE_VALID'=>0,'IDPAG'=>16,'IMPORT'=>'96.00','TERMINAL'=>'2','STATUS'=>'DENIED','DS_ORDER'=>'1234ab'] as $key=>$bad){
    $x=$n;$x[$key]=$bad;reject(fn()=>Tpv::evidence($scope,$i,$x,$s,$order));
}
$x=$s;$x['PAYLOAD_HASH']=str_repeat('b',64);reject(fn()=>Tpv::evidence($scope,$i,$n,$x,$order));
$x=$i;$x['STATUS']='CANCELLED';reject(fn()=>Tpv::evidence($scope,$x,$n,$s,$order));
foreach(['PACK','GRUP'] as $kind){
    $scope['kind']=$kind;$scope['member_ids']=[5,6];
    $i['SOURCE_TYPE']=$kind;$i['SNAPSHOT_JSON']=json_encode(['items'=>[['inscription'=>['ID'=>6,'IDPAG'=>15]],['inscription'=>['ID'=>5,'IDPAG'=>15]]],
        'payment'=>['idpag'=>15,'amount'=>'95.00']]);
    check(Tpv::evidence($scope,$i,$n,$s,$order)['member_ids']===[5,6]);
    $x=$scope;$x['member_ids']=[5];reject(fn()=>Tpv::evidence($x,$i,$n,$s,$order));
}
check(Tpv::TERMINAL_RELEASED===false);
echo "manual TPV signed evidence scope: PASS\n";
