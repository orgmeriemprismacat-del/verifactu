<?php
declare(strict_types=1);

use Prisma\Sif\Service\StudentWalletDirectTransfer as Direct;
use Prisma\Sif\Service\StudentWalletMultiOriginTransfer as Multi;
require dirname(__DIR__,2).'/sif/src/autoload.php';
require dirname(__DIR__).'/app/IntranetEnrollmentWalletReader.php';

function checkProjection(bool $valid):void
{
    if (!$valid) throw new LogicException('Unexpected WEB projection');
}

$uuid='10000000-0000-4000-8000-000000000001';
$base=['selected'=>['id'=>42,'dni'=>'TEST'],'request_id'=>$uuid,'review_token'=>str_repeat('a',64)];
$pending=['ok'=>true,'status'=>'PROJECTION_PENDING','request_id'=>$uuid];
$ack=array_replace($pending,['status'=>'ACKNOWLEDGED']);
$direct=$base+['action'=>'confirm_wallet_transfer','direction'=>'OUT','counterpart'=>43,'amount_cents'=>500];
$batch=$base+['action'=>'confirm_wallet_multi_origin','origins'=>[['id'=>44,'dni'=>'TEST'],['id'=>43,'dni'=>'TEST']]];
foreach ([$direct,array_replace($direct,['direction'=>'IN']),$batch] as $cmd) {
    $multi=isset($cmd['origins']);
    $calls=0;
    $recover=static function(array $query)use(&$calls,$cmd,$multi,$ack):array{
        $calls++;
        checkProjection(!isset($query['review_token'])&&!isset($query['amount_cents']));
        checkProjection($query['selected']===$cmd['selected']&&$query['request_id']===$cmd['request_id']);
        if($multi){
            checkProjection(Multi::command($query)[0]==='recover_wallet_multi_origin'&&$query['origins']===$cmd['origins']);
        }else{
            checkProjection(Direct::command($query)[0]==='recover_wallet_transfer'&&$query['direction']===$cmd['direction']
                &&$query['counterpart']===$cmd['counterpart']);
        }
        return $ack;
    };
    checkProjection(IntranetEnrollmentWalletReader::projectConfirmedTransfer($cmd,$pending,$recover)===$ack&&$calls===1);
    foreach ([$ack,['ok'=>false]+$pending,['status'=>'FISCAL_READY']+$pending,['status'=>'FISCAL_PENDING']+$pending,
        ['request_id'=>'different']+$pending] as $other)
        checkProjection(IntranetEnrollmentWalletReader::projectConfirmedTransfer($cmd,$other,$recover)===$other);
    foreach (['preview_wallet_transfer','recover_wallet_transfer','recover_wallet_multi_origin','draft_wallet_transfer'] as $action)
        checkProjection(IntranetEnrollmentWalletReader::projectConfirmedTransfer(['action'=>$action]+$cmd,$pending,$recover)===$pending);
    checkProjection($calls===1);
    foreach ([$pending,[],['ok'=>false]+$ack,['request_id'=>'different']+$ack] as $other)
        checkProjection(IntranetEnrollmentWalletReader::projectConfirmedTransfer($cmd,$pending,static fn()=>$other)===$pending);
    checkProjection(IntranetEnrollmentWalletReader::projectConfirmedTransfer($cmd,$pending,static fn()=>throw new RuntimeException('timeout',503))===$pending);
}
echo "OK WEB projection for confirmed IN/OUT/multi only, exact reference and ACK, no retries\n";
