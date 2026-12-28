<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/PendingRefundInbox.php';
$raw=['schema'=>'FAC044_INTRA_INTAKE_STATUS_V1','status'=>'COMPLETED','stage'=>'incorporation_result',
    'details_stage'=>'incorporation_result','updated_at'=>'2026-12-28T10:00:00+00:00',
    'details'=>['apply'=>true,'eligible'=>3,'incorporated'=>2,'existing'=>1,'review'=>0],
    'private_payload'=>'not exposed'];
$expected=['status'=>'COMPLETED','updated_at'=>$raw['updated_at'],'eligible'=>3,'incorporated'=>2,'existing'=>1,'review'=>0];
if (PendingRefundInbox::projectAutomaticIntakeStatus($raw)!==$expected) throw new LogicException('Status differs');
foreach ([
    array_replace($raw,['schema'=>'other']),
    array_replace($raw,['updated_at'=>'<script>']),
    array_replace($raw,['stage'=>'bootstrap']),
    array_replace($raw,['details'=>array_replace($raw['details'],['apply'=>false])]),
    array_replace($raw,['details'=>array_replace($raw['details'],['incorporated'=>4])]),
    array_replace($raw,['status'=>'REVIEW_REQUIRED']),
    array_replace($raw,['status'=>'EMPTY']),
] as $bad) if (PendingRefundInbox::projectAutomaticIntakeStatus($bad)!==null)
    throw new LogicException('Invalid status displayed');
$error=array_replace($raw,['status'=>'ERROR','error_code'=>'private details']);
if (PendingRefundInbox::projectAutomaticIntakeStatus($error)!==['status'=>'ERROR','updated_at'=>$raw['updated_at']])
    throw new LogicException('Unconfirmed outcomes must not expose successful counts');
echo "PASS FAC044 private intake status projection\n";
