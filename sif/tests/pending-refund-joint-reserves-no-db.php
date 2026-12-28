<?php
declare(strict_types=1);

use Prisma\Sif\Service\RefundRegistrationReservationScope as Scope;
use Prisma\Sif\Service\RefundRegistrationPendingReservation as Reservation;
use Prisma\Sif\Service\RefundRegistrationEvidenceIntake as Intake;
use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';

$a='11111111-1111-4111-8111-111111111111';
$b='22222222-2222-4222-8222-222222222222';
$lot='33333333-3333-4333-8333-333333333333';
$root='44444444-4444-4444-8444-444444444444';
$pay='55555555-5555-4555-8555-555555555555';
$reg=str_repeat('a',64);
$p=['uuid_factura'=>$root,'source_enrollment_id'=>12,'amount'=>'8.00',
    'pending_refund_reservations'=>[
        ['case_id'=>$a,'lots'=>[['uuid_movement'=>$lot,'amount'=>'3.00']]],
        ['case_id'=>$b,'lots'=>[['uuid_movement'=>$lot,'amount'=>'5.00']]],
    ]];
$evidence=['allocations'=>[$p],'amount'=>'8.00'];
$scope=Scope::selectors([$p]);
$count=0;
function check(bool $ok):void {global $count;if(!$ok)throw new RuntimeException('Unexpected joint proof');++$count;}
function reject(callable $fn):void {global $count;try{$fn();}catch(SifException|DomainException){++$count;return;}throw new RuntimeException('Unsafe joint proof accepted');}
check($scope['cases']===[$a=>[12=>[$lot=>300]],$b=>[12=>[$lot=>500]]]);
check($scope['parts']===[$root.'|12'=>[$lot=>800]]);
check(Scope::caseIds('FAC044:'.$b,[$p])===[$a,$b]);
check(Scope::caseCents($evidence,$a)===300&&Scope::caseCents($evidence,$b)===500);
check(Intake::selectorSummary($evidence)['member_case_count']===2);
$case=['case_id'=>$reg,'state'=>'COMPLETED','input'=>['decision_ref'=>'FAC044:'.$a],'evidence'=>$evidence,
    'result'=>['uuid_payment'=>$pay],'reservation_proof'=>['case_id'=>$a,'version'=>3,'selection'=>[12=>[$lot=>800]],'cases'=>[
        $a=>['case_id'=>$a,'version'=>3,'selection'=>[12=>[$lot=>300]]],
        $b=>['case_id'=>$b,'version'=>6,'selection'=>[12=>[$lot=>500]]],
    ]]];
$proofs=Scope::proofs($case);
check($proofs[$a]['cents']===300&&$proofs[$b]['cents']===500);
$rows=[['case_id'=>$a,'uuid_payment'=>$pay,'cents'=>300,'version'=>4,'action_name'=>'COMPLETED'],
    ['case_id'=>$b,'uuid_payment'=>$pay,'cents'=>500,'version'=>7,'action_name'=>'PARTIAL']];
Scope::assertSettlements($rows,$proofs,$pay);check(true);
$plan=Projection::plan('REFUND',[['movement_uuid'=>$lot,'origin'=>12,'destination'=>null,'cents'=>800]],[12=>['idpag'=>20,'before_cents'=>1500]],$reg);
check(Cases::assertProjectionRecoveryBinding($a,$plan,$rows[0],$case)===$pay);
check(Cases::assertProjectionRecoveryBinding($b,$plan,$rows[1],$case)===$pay);
foreach ([[$rows[0]],[$rows[0],$rows[0]],[$rows[0],['cents'=>499]+$rows[1]],[$rows[0],['version'=>6]+$rows[1]],[$rows[0],['uuid_payment'=>$root]+$rows[1]]] as $bad)
    reject(fn()=>Scope::assertSettlements($bad,$proofs,$pay));
foreach ([
    ['amount'=>'8.01']+$p,
    ['pending_refund_reservations'=>[$p['pending_refund_reservations'][0],$p['pending_refund_reservations'][0]]]+$p,
    ['pending_refund_reservations'=>[['case_id'=>$a,'lots'=>[['uuid_movement'=>$lot,'amount'=>'8.00'],['uuid_movement'=>$lot,'amount'=>'0.00']]]]]+$p,
    ['uuid_credit'=>$pay]+$p,
    ['usoc_entity_account'=>true]+$p,
] as $bad)reject(fn()=>Scope::selectors([$bad]));
reject(fn()=>Scope::selectors([$p,['uuid_factura'=>$pay,'source_enrollment_id'=>13,'amount'=>'1.00']]));
reject(fn()=>Scope::caseIds('FAC044:'.$pay,[$p]));
$bad=$case;$bad['reservation_proof']['cases'][$b]['selection'][12][$lot]=499;
reject(fn()=>Scope::proofs($bad));
$bad=$case;unset($bad['reservation_proof']['cases'][$b]);reject(fn()=>Scope::proofs($bad));
$reservation=['caps'=>[12=>[$lot=>800]],'cases'=>$case['reservation_proof']['cases'],'part_caps'=>$scope['parts']];
$source=['lineage'=>[$root.'|12'=>['selection'=>[['amount'=>'8.00','uuid_source_movement'=>$lot]]]]];
check(Reservation::assertSelection($reservation,['parts'=>[$p]],$source)===[12=>[$lot=>800]]);
$source['lineage'][$root.'|12']['selection'][0]['uuid_source_movement']=$pay;
reject(fn()=>Reservation::assertSelection($reservation,['parts'=>[$p]],$source));
echo "PASS joint signed reserves: $count checks\n";
