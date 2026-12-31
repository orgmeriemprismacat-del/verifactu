<?php
declare(strict_types=1);
use Prisma\Sif\Service\Fac044UsocEntityTransfer as Transfer;
require dirname(__DIR__).'/src/autoload.php';

$request='11111111-1111-4111-8111-111111111111';
$command=['action'=>'preview_usoc_entity_transfer','selected'=>['id'=>42,'dni'=>'TEST'],'origin'=>43,'request_id'=>$request];
$confirm=array_replace($command,['action'=>'confirm_usoc_entity_transfer','review_token'=>str_repeat('a',64)]);
foreach([$command,$confirm,array_replace($command,['action'=>'recover_usoc_entity_transfer'])] as $valid){
    if(Transfer::parse($valid)!==[$request,43,42,'TEST'])throw new RuntimeException('Unexpected USOC command');
}
foreach([['origin'=>42],['origin'=>0],['origin'=>'43'],['action'=>'confirm_usoc_entity_transfer'],
    ['request_id'=>''],['amount_cents'=>500],['payment'=>'foreign'],['review_token'=>'fake'],['actor_id'=>'other'],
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
