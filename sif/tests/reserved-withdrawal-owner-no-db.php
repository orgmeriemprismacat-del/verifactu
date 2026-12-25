<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\PendingRefundRuntimeOwner as Owner;
use Prisma\Sif\Service\ReservedWithdrawalApproval as Approval;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Binding;
use Prisma\Sif\Service\GroupedPaymentAccessIdentity as Group;
require dirname(__DIR__).'/src/autoload.php';
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected result');}
function reject(Closure $f):void {try {$f();} catch (DomainException|RuntimeException $e) {return;} throw new LogicException('Expected rejection');}
$id='11111111-1111-4111-8111-111111111111';$lot='22222222-2222-4222-8222-222222222222';
$display=['origin'=>'Baixa','enrollment_ids'=>[42],'resolution'=>'DECISION_PENDING'];
$row=['case_id'=>$id,'version'=>3,'state'=>'DECISION_REQUIRED','requested_cents'=>5000,'reserved_cents'=>5000,
    'authorized_cents'=>0,'confirmed_cents'=>0,'display_json'=>json_encode($display,JSON_THROW_ON_ERROR)];
$lots=[['enrollment_id'=>42,'lot_uuid'=>$lot,'reserved_cents'=>5000]];
$candidate=$display+['case_id'=>$id,'reference'=>'test','dni'=>'TEST','version'=>3,
    'state'=>'DECISION_REQUIRED','requested_cents'=>5000,'reserved_cents'=>5000,'authorized_cents'=>0,'confirmed_cents'=>0,
    'withdrawal_transfer_candidate'=>true];
check(Cases::canPreviewWithdrawalTransfer($candidate));
check(Cases::enrollmentSummary($candidate)['withdrawal_transfer_version']===3);
foreach (['withdrawal_transfer_candidate'=>false,'origin'=>'Anul·lació de curs','reserved_cents'=>4999,'authorized_cents'=>1,'version'=>0] as $k=>$v)
    check(!isset(Cases::enrollmentSummary(array_replace($candidate,[$k=>$v]))['withdrawal_transfer_version']));
check(Cases::directReservedScope($row,$lots,$id,3,42)['own']===[$lot=>5000]);
foreach (['reserved_cents'=>4999,'confirmed_cents'=>1,'authorized_cents'=>1,'state'=>'REVIEW','version'=>2] as $k=>$v)
    reject(fn()=>Cases::directReservedScope(array_replace($row,[$k=>$v]),$lots,$id,3,42));
foreach (['origin'=>'Anul·lació de curs','resolution'=>'CHANGE_PENDING','transferred_cents'=>1,'enrollment_ids'=>[43]] as $k=>$v)
    reject(fn()=>Cases::directReservedScope(array_replace($row,['display_json'=>json_encode(array_replace($display,[$k=>$v]))]),$lots,$id,3,42));
reject(fn()=>Cases::directReservedScope($row,[$lots[0],$lots[0]],$id,3,42));
$cmd=['action'=>'preview_reserved_withdrawal_transfer','case_id'=>$id,'version'=>3,'origin'=>42,'destination'=>43,'name'=>'Secretaria'];
check(Owner::withdrawalTransferCommand($cmd)[0]===true);
reject(fn()=>Owner::withdrawalTransferCommand($cmd+['amount'=>5000]));
reject(fn()=>Owner::withdrawalTransferCommand(array_replace($cmd,['destination'=>42])));
$scope=['case_id'=>$id,'actor_id'=>'actor','edition'=>null,'cancellation_event'=>null,'parts'=>[$lot=>5000]];
$hash=Binding::digest($scope);
$record=['schema'=>'FAC044_WITHDRAWAL_APPROVAL_V1','case_id'=>$id,'actor_id'=>'actor','scope_sha256'=>$hash,
    'approval_ref'=>'approval-1','fiscal_resolved'=>true,'requires_invoice_scope'=>false,
    'valid_from'=>'2026-12-25 10:00:00.000000','valid_until'=>'2026-12-25 11:00:00.000000'];
$proof=Approval::bind($record,$scope,'2026-12-25 10:30:00.000000');
Cases::assertReservedTransferApproval($scope,$proof);
reject(fn()=>Approval::bind($record,$scope,'2026-12-25 11:00:00.000000'));
reject(fn()=>Approval::bind($record,array_replace($scope,['parts'=>[$lot=>4000]]),'2026-12-25 10:30:00.000000'));
reject(fn()=>Approval::bind(array_replace($record,['requires_invoice_scope'=>true]),$scope,'2026-12-25 10:30:00.000000'));
$members=[['ID'=>42,'ACADEMIC_IDENTITY_REVISION'=>'1'],['ID'=>43,'ACADEMIC_IDENTITY_REVISION'=>'2']];
$base=str_repeat('a',64);
check(Group::revisionBoundHash($base,$members)===Group::revisionBoundHash($base,array_reverse($members)));
$changed=$members;$changed[1]['ACADEMIC_IDENTITY_REVISION']='3';
check(Group::revisionBoundHash($base,$members)!==Group::revisionBoundHash($base,$changed));
reject(fn()=>Group::revisionBoundHash($base,[$members[0],$members[0]]));
reject(fn()=>Group::revisionBoundHash($base,[['ID'=>42]]));
$move='33333333-3333-4333-8333-333333333333';$operation='44444444-4444-4444-8444-444444444444';
$baseline=[42=>['idpag'=>73,'before_cents'=>5000],43=>['idpag'=>74,'before_cents'=>0]];
$plan=\Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::plan('TRANSFER',
    [['movement_uuid'=>$move,'origin'=>42,'destination'=>43,'cents'=>5000]],$baseline);
$seal=['scope_sha256'=>$hash,'approval_ref'=>'approval-1'];
$reserved=\Prisma\Sif\Service\PendingRefundReservedTransferProof::allocation($id,3,42,43,$operation,[$lot=>5000],[$lot=>$lot],$baseline,$plan,true,$seal);
check($reserved['schema']==='FAC044_WITHDRAWAL_TRANSFER_V1' && \Prisma\Sif\Service\PendingRefundReservedTransferProof::decode($reserved)===$reserved);
reject(fn()=>\Prisma\Sif\Service\PendingRefundReservedTransferProof::decode(array_diff_key($reserved,['approval'=>true])));
reject(fn()=>\Prisma\Sif\Service\PendingRefundReservedTransferProof::decode(array_replace($reserved,['schema'=>'FAC044_COURSE_CANCELLATION_TRANSFER_V1'])));
$lot2='55555555-5555-4555-8555-555555555555';
check(Cases::withdrawalSelection([$lot2=>1000,$lot=>4000],[1300,500])===[$lot=>1300,$lot2=>500]);
check(Cases::withdrawalSelection([$lot=>5000],[1500])===[$lot=>1500]);
foreach ([[0],[5001],[-1],['1500'],[],[100,200]] as $bad) reject(fn()=>Cases::withdrawalSelection([$lot=>5000],$bad));
check(Owner::withdrawalTransferCommand($cmd+['selection'=>[1500]])[7]===[1500]);
foreach ([[0],[-1],['1500'],null] as $bad) reject(fn()=>Owner::withdrawalTransferCommand($cmd+['selection'=>$bad]));
$partialPlan=\Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection::plan('TRANSFER',
    [['movement_uuid'=>$move,'origin'=>42,'destination'=>43,'cents'=>1500]],$baseline);
$partial=\Prisma\Sif\Service\PendingRefundReservedTransferProof::allocation($id,3,42,43,$operation,[$lot=>1500],[$lot=>$lot],$baseline,$partialPlan,true,$seal,
    ['prior_transferred_cents'=>0,'before'=>[$lot=>5000],'after'=>[$lot=>3500]]);
check($partial['schema']==='FAC044_WITHDRAWAL_PARTIAL_TRANSFER_V1' && \Prisma\Sif\Service\PendingRefundReservedTransferProof::decode($partial)===$partial);
$bad=$partial;$bad['reservation']['after'][$lot]=3501;
reject(fn()=>\Prisma\Sif\Service\PendingRefundReservedTransferProof::decode($bad));
echo "PASS withdrawal scope, strict preview/confirm, independent approval binding and grouped identity revision (no DB)\n";
$remainingDisplay=['origin'=>'Baixa','resolution'=>'RETAINED','transferred_cents'=>1500,'destination_enrollment_id'=>43];
$remainingRow=['requested_cents'=>5000,'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>0,'state'=>'CANCELLED'];
$reason='Acord acreditat: agreement-1 · Justificació: conservar romanent';
$scope=Cases::retentionScope($id,5,'actor','retain',$reason,42,[$lot=>3500],[$lot=>0]);
$sealed=Cases::sealRetentionAllocation($scope,[]);
$decoded=Cases::decodeRetentionEvent($id,['version'=>6,'actor_id'=>'actor','action_name'=>'retain','reason'=>$reason,
    'allocation_json'=>json_encode($sealed,JSON_THROW_ON_ERROR)]);
Cases::assertTransferredRetention($remainingRow,$remainingDisplay,$decoded,$partial);
reject(fn()=>Cases::assertTransferredRetention(array_replace($remainingRow,['requested_cents'=>3500]),$remainingDisplay,$decoded,$partial));
reject(fn()=>Cases::assertTransferredRetention($remainingRow,array_replace($remainingDisplay,['resolution'=>'DECISION_PENDING']),$decoded,$partial));
reject(fn()=>Cases::assertTransferredRetention($remainingRow,$remainingDisplay,array_replace($decoded,['before'=>[$lot2=>3500]]),$partial));
reject(fn()=>Cases::assertTransferredRetention($remainingRow,$remainingDisplay,array_replace($decoded,['event_version'=>5]),$partial));
$split=Cases::splitDecisionEvidence([['enrollment_id'=>42,'lot_uuid'=>$lot,'reserved_cents'=>3500],
    ['enrollment_id'=>42,'lot_uuid'=>$lot2,'reserved_cents'=>0]],[1000,0],3500);
$splitScope=Cases::retentionScope($id,5,'actor','split',$reason,42,[$lot=>3500],[$lot=>1000]);
$splitSeal=Cases::sealRetentionAllocation($splitScope,$split);
check(Cases::splitReplaySelection($splitSeal)===[1000,0]);
$splitDec=Cases::decodeRetentionEvent($id,['version'=>6,'actor_id'=>'actor','action_name'=>'split',
    'reason'=>$reason.' · Retorn: 10.00 EUR · Conservat: 25.00 EUR','allocation_json'=>json_encode($splitSeal,JSON_THROW_ON_ERROR)]);
Cases::assertTransferredRetention(array_replace($remainingRow,['state'=>'AUTHORIZED','authorized_cents'=>1000,'reserved_cents'=>1000]),
    array_replace($remainingDisplay,['resolution'=>'PARTIAL_REFUND_AUTHORIZED']),$splitDec,$partial);
reject(fn()=>Cases::splitDecisionEvidence([['enrollment_id'=>42,'lot_uuid'=>$lot,'reserved_cents'=>3500],
    ['enrollment_id'=>42,'lot_uuid'=>$lot2,'reserved_cents'=>0]],[1000,1],3500));
check(Owner::canOfferRetention(array_replace($candidate,['decide'=>true,'transferred_cents'=>1500,'reserved_cents'=>3500,'transfer_projection_status'=>'ACKNOWLEDGED'])));
check(!Owner::canOfferRetention(array_replace($candidate,['decide'=>true,'transferred_cents'=>1500,'reserved_cents'=>3500,'transfer_projection_status'=>'PENDING'])));
echo "PASS retained remainder and split, zero exhausted lots, original total and ACK gate\n";
