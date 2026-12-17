<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalMassCancellationFundPlan as Plan;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalMassCancellationFundPlanTest
{
    private static function id(int $n):string
    {
        return sprintf('00000000-0000-4000-8000-%012d',$n);
    }

    private static function fixture():array
    {
        $a=self::id(1); $b=self::id(2); $c=self::id(3);
        $lots=[$a=>4000,$b=>3500,$c=>2500];
        $proof=[];
        foreach ($lots as $lot=>$n) {
            $proof[$lot]=['root_movement_uuid'=>$lot,'uuid_payment'=>self::id(10+count($proof)),
                'uuid_factura'=>self::id(20+count($proof)),'line_id'=>count($proof)+1,
                'root_enrollment_id'=>17,'remaining_cents'=>$n,'current_invoice_uuid'=>self::id(30)];
        }
        // An incoming transfer still belongs to the original payment/root.
        $proof[$c]['root_movement_uuid']=self::id(40);
        $proof[$c]['root_enrollment_id']=9;
        // Two separate lots may refer to a single physical payment.
        $proof[$b]['uuid_payment']=$proof[$a]['uuid_payment'];
        $source=['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>0,
            'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>$lots,
            'receipt_roots_by_lot'=>[],
            'receipt_attributions_by_lot'=>$proof];
        $source['receipt_roots_by_lot']=array_map(static fn(array $p):string=>$p['root_movement_uuid'],$proof);
        $view=['status'=>'CALCULATED','held_cents'=>10000,'protected_cents'=>0,
            'reserved_cents'=>0,'available_cents'=>10000,'available_by_lot'=>$lots];
        return [$source,$view,$lots];
    }

    public function testIdentityMatchesFac044AndSurvivesRetryEvent():void
    {
        $edition='CURS-123/2026-12-A';
        $expected='ANUL_CURS:'.hash('sha256',json_encode([$edition,17],JSON_THROW_ON_ERROR));
        Assert::same($expected,Plan::originKey($edition,17,self::id(99)));
        Assert::same($expected,Plan::originKey($edition,17,self::id(100)));
        Assert::same(false,$expected===Plan::originKey($edition,18,self::id(99)));
        Assert::same(false,$expected===Plan::originKey('CURS-123/2026-12-B',17,self::id(99)));
        foreach (['',str_repeat('x',161)] as $invalid) {
            $failed=false;
            try {Plan::originKey($invalid,17,self::id(99));} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testIntakeExactLotsAndPhysicalRoots():void
    {
        [$source,$view,$lots]=self::fixture();
        $p=Plan::intake('edition-5',17,self::id(99),$source,$view,array_reverse($lots,true));
        Assert::same('RESERVATION_PROPOSAL',$p['status']);
        Assert::same(10000,$p['reserve_cents']);
        Assert::same(17,$p['lots'][self::id(3)]['enrollment_id']);
        Assert::same(self::id(40),$p['receipt_attributions'][self::id(3)]['root_movement_uuid']);
        Assert::same($p['receipt_attributions'][self::id(1)]['uuid_payment'],
            $p['receipt_attributions'][self::id(2)]['uuid_payment']);
        Assert::same(false,$p['executable']);
        Assert::same(false,$p['monetary_effect']);
        Assert::same($p,Plan::intake('edition-5',17,self::id(99),$source,$view,$lots));
        Assert::same(false,Plan::originKey('edition-5',18,self::id(99))===$p['origin_key']);
    }

    public function testReviewOnMissingEvidenceOrExistingReservation():void
    {
        [$s,$v,$lots]=self::fixture();
        $a=self::id(1);
        foreach ([
            [['owner_verified'=>false]+$s,$v,$lots], // payer/third party not proven
            [['receipts_verified'=>false]+$s,$v,$lots], // legacy or shared attribution unknown
            [['web_cents'=>9999]+$s,$v,$lots],
            [['protected_cents'=>null]+$s,$v,$lots],
            [['receipt_attributions_by_lot'=>[]]+$s,$v,$lots],
            [$s,$v,[$a=>4000]], // incomplete attribution
            [$s,$v,[$a=>10000]], // exceeds lot even with same total
            [$s,['reserved_cents'=>1000,'available_cents'=>9000]+$v,$lots],
            [$s,['status'=>'REVIEW']+$v,$lots],
        ] as [$source,$view,$parts]) {
            $p=Plan::intake('edition-5',17,self::id(99),$source,$view,$parts);
            Assert::same('REVIEW',$p['status']);
            Assert::same(0,$p['reserve_cents']);
            Assert::same([],$p['lots']);
        }
    }

    public function testUnpaidInvoiceStillNeedsFiscalReview():void
    {
        $s=['ledger_cents'=>0,'web_cents'=>0,'protected_cents'=>0,'receipts_verified'=>true,
            'owner_verified'=>true,'eligible_lots'=>[],'receipt_roots_by_lot'=>[],
            'receipt_attributions_by_lot'=>[]];
        $v=['status'=>'CALCULATED','held_cents'=>0,'protected_cents'=>0,
            'reserved_cents'=>0,'available_cents'=>0,'available_by_lot'=>[]];
        $p=Plan::intake('edition-5',17,self::id(99),$s,$v,[]);
        Assert::same('NO_MONETARY_CASE',$p['status']);
        Assert::same('REVIEW_FISCAL_COVERAGE',$p['fiscal_status']);
        Assert::same(false,$p['monetary_effect']);
    }

    public function testReservationPartitionPreservesPendingAndForeignLots():void
    {
        $a=self::id(1);$b=self::id(2);$c=self::id(3);
        $gross=[$a=>4000,$b=>3500,$c=>2500];
        $held=[$a=>3500,$b=>3500,$c=>1500];
        $own=[$a=>3000,$b=>2500];
        $selected=[$a=>2000,$b=>1000];
        foreach (['TRANSFER','REFUND_PARTIAL'] as $action) {
            $p=Plan::reservationPartition($gross,$held,$own,$selected,$action,false);
            Assert::same($selected,$p['selected_by_lot']);
            Assert::same([$a=>1000,$b=>1500],$p['pending_by_lot']);
            Assert::same([$a=>500,$b=>1000,$c=>1500],$p['foreign_reserved_by_lot']);
            Assert::same([],$p['retention_proposed_by_lot']);
            Assert::same(3000,$p['selected_cents']);
            Assert::same(2500,$p['pending_cents']);
        }
        $p=Plan::reservationPartition($gross,$held,$own,$selected,'REFUND_PARTIAL',true);
        Assert::same([],$p['pending_by_lot']);
        Assert::same([$a=>1000,$b=>1500],$p['retention_proposed_by_lot']);
        Assert::same(2500,$p['retention_proposed_cents']);
        $p=Plan::reservationPartition($gross,$held,$own,[],'PENDING',false);
        Assert::same($own,$p['pending_by_lot']);
        $p=Plan::reservationPartition($gross,$held,$own,[],'KEEP',true);
        Assert::same($own,$p['retention_proposed_by_lot']);
        foreach ([
            [[$a=>3500], 'TRANSFER',false],
            [[$c=>1000], 'TRANSFER',false],
            [$selected,'REFUND_TOTAL',false],
            [$own,'REFUND_PARTIAL',false],
            [[], 'KEEP',false],
            [[], 'TRANSFER',false],
        ] as [$parts,$action,$agreed]) {
            $failed=false;
            try {Plan::reservationPartition($gross,$held,$own,$parts,$action,$agreed);}
            catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testTransferPostconditionDoesNotReleaseForeignOrUndecidedMoney():void
    {
        $a=self::id(1);$b=self::id(2);$c=self::id(3);
        $gross=[$a=>4000,$b=>3500,$c=>2500];
        $held=[$a=>3500,$b=>3500,$c=>1500];
        $own=[$a=>3000,$b=>2500];
        $selected=[$a=>2000,$b=>1000];
        $after=[$a=>2000,$b=>2500,$c=>2500];
        $heldAfter=[$a=>1500,$b=>2500,$c=>1500];
        $ownAfter=[$a=>1000,$b=>1500];
        Plan::assertTransferReservationPostcondition($gross,$held,$own,$selected,$after,$heldAfter,$ownAfter);
        Assert::same(true,true);
        foreach ([
            [$gross,$heldAfter,$ownAfter],
            [$after,[$a=>1000,$b=>2500,$c=>1500],$ownAfter],
            [$after,$heldAfter,[]],
            [$after,[$a=>1500,$b=>2500,$c=>1400],$ownAfter],
            [$after,$heldAfter,[$a=>1500,$b=>1000]],
        ] as [$g,$h,$o]) {
            $failed=false;
            try {Plan::assertTransferReservationPostcondition($gross,$held,$own,$selected,$g,$h,$o);}
            catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testReservedDecisionsNeverAuthorizeOrReleaseMoney():void
    {
        [$s,$v,$held]=self::fixture();
        $a=self::id(1); $b=self::id(2); $c=self::id(3); $event=self::id(99);
        $own=[$a=>4000,$b=>3500]; // another case owns the third lot
        $v=['reserved_cents'=>10000,'available_cents'=>0,
            'available_by_lot'=>[$a=>0,$b=>0,$c=>0]]+$v;
        $case=['case_id'=>self::id(50),'origin_key'=>hash('sha256',Plan::originKey('edition-5',17,$event),true),
            'enrollment_id'=>17,'version'=>2,'state'=>'DECISION_REQUIRED',
            'authorized_cents'=>0,'confirmed_cents'=>0,'requested_cents'=>7500,'reserved_cents'=>7500];
        foreach ([
            ['PENDING',[],null,false,'NO_EFFECT',0,7500],
            ['KEEP',[],null,true,'NO_EFFECT_KEEP_AGREED',0,7500],
            ['REFUND_TOTAL',$own,null,false,'UC028_REQUIRED',7500,0],
            ['REFUND_PARTIAL',[$a=>3000],null,true,'UC028_AND_EXPLICIT_RETAIN_REQUIRED',3000,4500],
            ['REFUND_PARTIAL',[$a=>3000],null,false,'REMAINDER_DECISION_PENDING',3000,4500],
            ['TRANSFER',[$b=>3500],18,false,'RESERVED_TRANSFER_HANDOFF_NOT_WIRED',3500,4000],
        ] as [$action,$parts,$dest,$agreed,$reason,$total,$remaining]) {
            $p=Plan::resolution('edition-5',17,$event,$case,2,$s,$v,$held,$own,$action,$parts,$dest,$agreed);
            Assert::same('REVIEW',$p['status']);
            Assert::same($reason,$p['reason']);
            Assert::same($total,$p['selected_cents']);
            Assert::same($remaining,$p['remaining_cents']);
            Assert::same(false,$p['executable']);
            Assert::same(false,$p['monetary_effect']);
        }
        foreach ([
            [$case,3,'TRANSFER',[$a=>1000],18,false],
            [$case,2,'TRANSFER',[$c=>1000],18,false],
            [$case,2,'TRANSFER',[$a=>1000],17,false],
            [$case,2,'KEEP',[],null,false],
            [$case,2,'REFUND_TOTAL',[$a=>1000],null,false],
            [['state'=>'AUTHORIZED']+$case,2,'TRANSFER',[$a=>1000],18,false],
            [['enrollment_id'=>18]+$case,2,'TRANSFER',[$a=>1000],18,false],
        ] as [$row,$version,$action,$parts,$dest,$agreed]) {
            $p=Plan::resolution('edition-5',17,$event,$row,$version,$s,$v,$held,$own,$action,$parts,$dest,$agreed);
            Assert::same('REVIEW',$p['status']);
            Assert::same(0,$p['selected_cents']);
            Assert::same([],$p['receipt_attributions']);
        }
    }
}
