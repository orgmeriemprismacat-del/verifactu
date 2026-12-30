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

// A fiscal preview identifies only the V3 part of an aggregate. With
// a previous PAY release the split may be absent, never inferred.
$amounts=[43=>1001,44=>2002];
$fiscal=['fiscal_by_origin'=>[43=>0,44=>2002],'fiscal_invoice_count'=>1];
checkProjection(IntranetEnrollmentWalletReader::multiFiscalBreakdown([], $amounts,2)===[]);
checkProjection(IntranetEnrollmentWalletReader::multiFiscalBreakdown($fiscal,$amounts,2)===$fiscal);
$all=['fiscal_by_origin'=>$amounts,'fiscal_invoice_count'=>2];
checkProjection(IntranetEnrollmentWalletReader::multiFiscalBreakdown($all,$amounts,2)===$all);
$jointFiscal=$all+['fiscal_joint_original_count'=>1];
checkProjection(IntranetEnrollmentWalletReader::multiFiscalBreakdown($jointFiscal,$amounts,2)===$jointFiscal);
foreach([
    ['fiscal_joint_original_count'=>1],
    $all+['fiscal_joint_original_count'=>2],
    $all+['fiscal_joint_original_count'=>'1'],
    $fiscal+['fiscal_joint_original_count'=>1],
    ['fiscal_by_origin'=>[43=>0,44=>2002]],
    ['fiscal_invoice_count'=>1],
    array_replace($fiscal,['fiscal_by_origin'=>[43=>0,44=>2001]]),
    array_replace($fiscal,['fiscal_by_origin'=>[43=>0,44=>'2002']]),
    array_replace($fiscal,['fiscal_by_origin'=>[43=>0,99=>2002]]),
    array_replace($fiscal,['fiscal_by_origin'=>[43=>0,44=>0]]),
    array_replace($fiscal,['fiscal_invoice_count'=>0]),
    array_replace($fiscal,['fiscal_invoice_count'=>2]),
    array_replace($all,['fiscal_invoice_count'=>1]),
] as $bad){
    try{
        IntranetEnrollmentWalletReader::multiFiscalBreakdown($bad,$amounts,2);
        throw new LogicException('Invalid fiscal breakdown accepted');
    }catch(RuntimeException $e){checkProjection($e->getCode()===409);}
}
echo "OK mixed fiscal preview split, exact amount and dedicated document counts, fail closed
";


// New metadata may only describe existing V2 coverage.
$shared=['shared_fiscal_original_count'=>1];
checkProjection(IntranetEnrollmentWalletReader::multiSharedOriginals([], 'READY_FOR_REVIEW',2,2,2)===[]);
checkProjection(IntranetEnrollmentWalletReader::multiSharedOriginals($shared,'READY_FOR_REVIEW',2,2,2)===$shared);
$joint=$shared+['joint_fiscal_original_count'=>1];
checkProjection(IntranetEnrollmentWalletReader::multiSharedOriginals($joint,'READY_FOR_REVIEW',2,2,2)===$joint);
foreach([
    [['joint_fiscal_original_count'=>1],'READY_FOR_REVIEW',2,2,2],
    [$shared+['joint_fiscal_original_count'=>2],'READY_FOR_REVIEW',2,2,2],
    [$shared+['joint_fiscal_original_count'=>'1'],'READY_FOR_REVIEW',2,2,2],
    [$joint,'FISCAL_REVIEW',2,2,2],
    [$shared,'FISCAL_REVIEW',2,2,2],[$shared,'READY_FOR_REVIEW',1,2,2],
    [$shared,'READY_FOR_REVIEW',2,1,2],[$shared,'READY_FOR_REVIEW',2,2,1],
    [['shared_fiscal_original_count'=>0],'READY_FOR_REVIEW',2,2,2],
    [['shared_fiscal_original_count'=>'1'],'READY_FOR_REVIEW',2,2,2],
    [['shared_fiscal_original_count'=>2],'READY_FOR_REVIEW',2,2,2],
] as $args){
    try{IntranetEnrollmentWalletReader::multiSharedOriginals(...$args);throw new LogicException('Invalid shared coverage accepted');}
    catch(RuntimeException $e){checkProjection($e->getCode()===409);}
}
echo "OK shared V2 coverage only for a valid monetary review\n";

// REGAL: resume only the durable academic stage, never its original
// confirmation. The native Moodle and PAY callbacks are isolated here.
$gift=['action'=>'confirm_gift_course_change','selected'=>['id'=>42,'dni'=>'TEST'],
    'edition'=>['2027','03','TEST'],'request_id'=>$uuid,'review_token'=>str_repeat('a',64),'academic_plan'=>[]];
$stage=['ok'=>true,'status'=>'MOODLE_PENDING','request_id'=>$uuid,'destination'=>43,
    'monetary_effect'=>false,'fiscal_effect'=>false,'scope_hash'=>str_repeat('b',64)];
foreach(['stage_hash','source_user_hash','source_snapshot_hash','academic_plan_hash'] as $k)$stage[$k]=str_repeat('c',64);
$giftAck=array_replace($stage,['status'=>'ACKNOWLEDGED']);
foreach([$gift,array_diff_key(array_replace($gift,['action'=>'recover_gift_course_change']),['review_token'=>true,'academic_plan'=>true])] as $command){
    $finishCalls=$recoverCalls=0;
    $finish=static function(array $proof)use(&$finishCalls,$stage):void {
        checkProjection($proof===$stage);$finishCalls++;
    };
    $recover=static function(array $query)use(&$recoverCalls,$command,$giftAck):array{
        checkProjection($query===array_diff_key(array_replace($command,['action'=>'recover_gift_course_change']),['review_token'=>true,'academic_plan'=>true]));
        $recoverCalls++;
        return $giftAck;
    };
    checkProjection(IntranetEnrollmentWalletReader::continueGiftCourse($command,$stage,$finish,$recover)===$giftAck);
    checkProjection($finishCalls===1&&$recoverCalls===1);
    checkProjection(IntranetEnrollmentWalletReader::continueGiftCourse($command,$giftAck,$finish,$recover)===$giftAck);
    checkProjection(IntranetEnrollmentWalletReader::continueGiftCourse($command,$stage,
        static fn()=>throw new RuntimeException('Moodle unavailable',503),$recover)===$stage);
    checkProjection($finishCalls===1&&$recoverCalls===1);
    checkProjection(IntranetEnrollmentWalletReader::continueGiftCourse($command,$stage,$finish,
        static fn()=>throw new RuntimeException('PAY timeout',503))===$stage);
    foreach([$stage,[],array_replace($giftAck,['request_id'=>'different']),array_replace($giftAck,['destination'=>44]),
             array_replace($giftAck,['scope_hash'=>str_repeat('e',64)]),array_replace($giftAck,['monetary_effect'=>true])] as $bad){
        checkProjection(IntranetEnrollmentWalletReader::continueGiftCourse($command,$stage,$finish,static fn()=>$bad)===$stage);
    }
    foreach([array_replace($stage,['destination'=>42]),array_replace($stage,['stage_hash'=>'bad']),
          array_replace($stage,['request_id'=>'different']),array_replace($stage,['fiscal_effect'=>true])] as $bad){
        try {
            IntranetEnrollmentWalletReader::continueGiftCourse($command,$bad,
                static fn()=>throw new LogicException('Invalid receipt used'),$recover);
            throw new LogicException('Invalid receipt accepted');
        }catch(RuntimeException $e){checkProjection($e->getCode()===409);}
    }
}
foreach(['preview_gift_course_change','draft_gift_course_change'] as $action){
    try{
        IntranetEnrollmentWalletReader::continueGiftCourse(array_replace($gift,['action'=>$action]),$stage,
            static fn()=>throw new LogicException('Read action executed Moodle'),static fn()=>$giftAck);
        throw new LogicException('Read action accepted pending stage');
    }catch(RuntimeException $e){checkProjection($e->getCode()===409);}
}
echo "OK REGAL durable Moodle continuation, exact scope and destination, no replay of confirmation\n";
