<?php
declare(strict_types=1);
use Prisma\Sif\Service\Fac044UsocEntityTransfer as Transfer;
require dirname(__DIR__).'/src/autoload.php';

$request='11111111-1111-4111-8111-111111111111';
$command=['action'=>'preview_usoc_entity_transfer','selected'=>['id'=>42,'dni'=>'TEST'],'origin'=>43,'request_id'=>$request];
$confirm=array_replace($command,['action'=>'confirm_usoc_entity_transfer','review_token'=>str_repeat('a',64)]);
foreach([$command,$confirm,$command+['amount_cents'=>1],$confirm+['amount_cents'=>500],array_replace($command,['action'=>'recover_usoc_entity_transfer'])] as $valid){
    if(Transfer::parse($valid)!==[$request,43,42,'TEST'])throw new RuntimeException('Unexpected USOC command');
}
foreach([['origin'=>42],['origin'=>0],['origin'=>'43'],['action'=>'confirm_usoc_entity_transfer'],
    ['request_id'=>''],['amount_cents'=>0],['amount_cents'=>null],['amount_cents'=>-5],['amount_cents'=>'500'],
    ['amount_cents'=>1000000000000],['action'=>'recover_usoc_entity_transfer','amount_cents'=>500],['payment'=>'foreign'],['review_token'=>'fake'],['actor_id'=>'other'],
    ['action'=>'confirm_usoc_entity_transfer','review_token'=>str_repeat('a',63)]] as $invalid){
    try{Transfer::parse(array_replace($command,$invalid));}catch(DomainException){continue;}
    throw new RuntimeException('Unexpected USOC input accepted');
}
echo "USOC entity command contract PASS\n";

$scope=['request'=>$request,'from'=>43,'to'=>42,'cents'=>5000,'actor'=>'operator'];
$body=$scope+['payment'=>'22222222-2222-4222-8222-222222222222','approval_sha256'=>str_repeat('a',64),'approval_ref'=>'signed'];
$token=\Prisma\Sif\Service\TransitionalCourseChangeEventBinding::digest($scope);
if(Transfer::originalToken(array_reverse($body,true))!==$token)throw new RuntimeException('Replay digest changed');
foreach(['actor'=>'another','cents'=>4999,'to'=>44,'from'=>45] as $key=>$value){
    if(Transfer::originalToken(array_replace($body,[$key=>$value]))===$token)throw new RuntimeException('Scope mismatch accepted');
}
echo "USOC replay scope PASS\n";

$edge=static fn(string $source,string $target,string $payment,array $funding):array=>
    compact('source','target','payment','funding')+['cents'=>array_sum($funding)];
$edges=[
    $edge('A','C','a1',['first'=>2000]),
    $edge('A','C','a2',['first'=>1000]),
    $edge('B','C','b1',['second'=>2000]),
    $edge('C','D','c1',['first'=>3000,'second'=>500]),
    $edge('A','E','a3',['first'=>500]),
];
$totals=['A'=>5000,'B'=>3000,'C'=>5000,'D'=>4000,'E'=>500];
$roots=['A'=>['first'=>5000],'B'=>['second'=>3000]];
$graph=Transfer::reconcileGraph(array_reverse($edges),$totals,$roots,['D'=>['first'=>1000]]);
if(array_column($graph,'remaining')!==[1500,1000,1500,2500,500]
    ||array_sum(array_column($graph,'remaining'))!==7000
    ||Transfer::slices(['second'=>500,'first'=>2000],2100,['first'=>1600,'second'=>500])!==['first'=>1600,'second'=>500])
    throw new RuntimeException('Partial or chained reconciliation differs');
$legacy=[['source'=>'A','target'=>'B','payment'=>'old','charge'=>'first','cents'=>100]];
if(Transfer::reconcileGraph($legacy,['A'=>100,'B'=>100],['A'=>['first'=>100]],[])['B']['remaining']!==100)
    throw new RuntimeException('Existing full receipt lost');
$reject=static function(callable $run):void{
    try{$run();}catch(DomainException){return;}
    throw new RuntimeException('Unsafe USOC operation accepted');
};
$reject(fn()=>Transfer::slices(['first'=>2],3));
foreach([['C'=>['first'=>1]],['D'=>['second'=>501]],['D'=>['foreign'=>1]],['D'=>['first'=>3001]]] as $returns)
    $reject(fn()=>Transfer::reconcileGraph($edges,$totals,$roots,$returns));
foreach([
    $edge('A','D','a4',['first'=>501]),
    $edge('B','D','a1',['second'=>1]),
    $edge('B','D','b2',['first'=>1]),
    $edge('D','A','d1',['first'=>1]),
] as $extra)$reject(fn()=>Transfer::reconcileGraph([...$edges,$extra],$totals,$roots,[]));
$reject(fn()=>Transfer::reconcileGraph([$edge('X','Y','x',['first'=>1]),$edge('Y','X','y',['first'=>1])],
    ['X'=>1,'Y'=>1],[],[]));
$reject(fn()=>Transfer::reconcileGraph($edges,array_replace($totals,['C'=>5001]),$roots,[]));
$reject(fn()=>Transfer::reconcileGraph($edges,array_replace($totals,['A'=>3499]),$roots,[]));
echo "USOC per-charge conservation, partial, multi-origin, chaining and returns PASS\n";

$split=Transfer::reconcileGraph([$edge('A','B','split',['one'=>60,'two'=>20])],
    ['A'=>100,'B'=>80],['A'=>['one'=>60,'two'=>40]],[]);
if($split['A']['remaining']!==20||$split['B']['funding']['two']!==20)throw new RuntimeException('Split payment lost');

$parts=[$request=>15,$body['payment']=>25];
foreach([$command,$confirm] as $input)Transfer::parse($input+['funding'=>$parts,'amount_cents'=>40]);
$reject(fn()=>Transfer::parse($command+['funding'=>$parts,'amount_cents'=>39]));
$reject(fn()=>Transfer::parse($command+['funding'=>['unknown'=>40],'amount_cents'=>40]));
$reject(fn()=>Transfer::slices($parts,20));
$reject(fn()=>Transfer::slices($parts,20,[$request=>20]));
$reject(fn()=>Transfer::slices($parts,20,['foreign'=>20]));
if(Transfer::slices($parts,40)!==$parts||Transfer::slices([$request=>25],10)!==[$request=>10])
    throw new RuntimeException('Unexpected unambiguous selection');
echo "USOC explicit allocation PASS\n";

$reject(fn()=>Transfer::parse(array_replace($command,['action'=>'history_usoc_entity_transfer'])));
$receipt=Transfer::receipt($body+['approval_ref'=>'private','funding'=>['private'=>5000]]);
if($receipt!==['origin'=>43,'destination'=>42,'request_id'=>$request,'payment'=>$body['payment'],'amount_cents'=>5000])
    throw new RuntimeException('Unexpected history disclosure');
echo "USOC receipt projection PASS\n";

$combinedCtx=['account'=>['enrollment_id'=>43,'invoice_uuid'=>'source','invoice_hash'=>str_repeat('b',64),'available_cents'=>7000],
    'case'=>['case_id'=>'case','version'=>2],'fiscal'=>['uuid'=>'rectification']];
$jointKey=static fn(array $ctx,string $actor,int $target,array $funding,int $amount)=>
    Transfer::combinedKey($request,$actor,43,$target,99,str_repeat('a',64),$ctx,$funding,$amount);
$lots=['first'=>5000,'second'=>2000];
$key=$jointKey($combinedCtx,'operator',42,$lots,7000);
if($jointKey($combinedCtx,'operator',42,array_reverse($lots,true),7000)!==$key)throw new RuntimeException('Lot order changed proposal');
$changed=$combinedCtx;$changed['case']['version']++;
foreach([[$changed,'operator',42,$lots],[$combinedCtx,'another',42,$lots],[$combinedCtx,'operator',44,$lots],
    [$combinedCtx,'operator',42,['first'=>4000,'second'=>3000]]] as $args){
    $args[]=7000;
    if($jointKey(...$args)===$key)throw new RuntimeException('Combined scope not pinned');
}
foreach([6000,7001] as $n){
    try{$jointKey($combinedCtx,'operator',42,$lots,$n);}catch(DomainException){continue;}
    throw new RuntimeException('Ambiguous or oversized USOC tranche');
}
echo "USOC combined source, actor, lots, amount, version and destination PASS\n";

$available=['first'=>5000,'second'=>4000];
$manual=['first'=>4000,'second'=>3000];
if(Transfer::combinedParts($available,7000,null)!==null
    ||Transfer::combinedParts($available,9000,null)!==$available
    ||Transfer::combinedParts($available,7000,array_reverse($manual,true))!==$manual
    ||Transfer::combinedParts($available,7000,['second'=>1])!==['second'=>1])
    throw new RuntimeException('Unexpected combined funding selection');
foreach([[],['first'=>5001],['first'=>4001,'second'=>3000],['unknown'=>15],['first'=>0],['second'=>-1],['first'=>'1']] as $invalid)
    $reject(fn()=>Transfer::combinedParts($available,7000,$invalid));
$combinedCtx['account']['available_cents']=9000;
$bind=static fn(array $parts)=>Transfer::combinedKey($request,'operator',43,42,99,str_repeat('a',64),$combinedCtx,$available,7000,$parts);
if($bind($manual)===$bind(['first'=>3000,'second'=>4000])||$bind($manual)!==$bind(array_reverse($manual,true)))
    throw new RuntimeException('Changed split accepted for same total');
$wire=['action'=>'preview_wallet_transfer','direction'=>'IN','request_id'=>$request,'selected'=>['id'=>42,'dni'=>'TEST'],
    'counterpart'=>43,'usoc_funding'=>[$request=>4000,$body['payment']=>3000]];
$parseSplit=static fn(array $cmd)=>\Prisma\Sif\Service\StudentWalletDirectTransfer::command($cmd);
$parseSplit($wire);
$parseSplit(['action'=>'confirm_wallet_transfer','review_token'=>str_repeat('a',64)]+$wire);
foreach([['direction'=>'OUT'],['action'=>'recover_wallet_transfer'],['usoc_funding'=>[]],['usoc_funding'=>['foreign'=>1]],
    ['usoc_funding'=>[$request=>-1]],['usoc_funding'=>[$request=>'1']]] as $bad)$reject(fn()=>$parseSplit($bad+$wire));
echo "USOC combined manual funding and command restrictions PASS\n";

require_once dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentWalletReader.php';
$pending=['origin'=>43,'destination'=>42,'request_id'=>$request,'student_cents'=>3000,'entity_cents'=>7000,'phase'=>'INVOICE_PENDING'];
$project=static fn(array $rows,array $posted=[])=>IntranetEnrollmentWalletReader::pendingUsoc($rows,42,$posted);
foreach(['INVOICE_PENDING','TRANSFER_PENDING','PROJECTION_PENDING'] as $phase){
    $item=['phase'=>$phase]+$pending;
    if($project([$item+['nif'=>'private','token'=>'private']])!==[$item])throw new RuntimeException('Pending receipt projection');
}
foreach([[[$pending],[$request=>true]],[[$pending,$pending],[]],[[['origin'=>42]+$pending],[]],
    [[['destination'=>45]+$pending],[]],[[['phase'=>'APPLIED']+$pending],[]],[[['entity_cents'=>0]+$pending],[]]] as $args){
    try{$project(...$args);}catch(RuntimeException $e){if($e->getCode()===409)continue;throw $e;}
    throw new RuntimeException('Invalid pending receipt accepted');
}
if(!method_exists(\Prisma\Sif\Service\Fac044UsocStudentTransfer::class,'completion'))throw new RuntimeException('Missing student receipt owner');
echo "USOC pending projection and duplicate prevention PASS\n";
