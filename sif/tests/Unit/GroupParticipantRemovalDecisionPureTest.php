<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupParticipantRemovalDecisionService;
use Prisma\Sif\Tests\Support\Assert;

final class GroupParticipantRemovalDecisionPureTest
{
    private function preview(): array {
        return [
            'uuid_factura' => 'aaaaaaaa-1111-2222-3333-bbbbbbbbbbbb',
            'participant' => ['id_insc'=>751,'billed'=>'120.00','funds_attributed'=>'120.00'],
            'group' => ['participants_after'=>3],
            'decision' => ['fund_scope_ambiguous'=>false],
        ];
    }
    private function decision(): array {
        return [
            'repricing_policy'=>'KEEP_EXISTING_MEMBER_PRICES',
            'fiscal_action'=>'RECTIFY_PARTICIPANT_ONLY',
            'rectification_amount'=>'-120.00',
            'refund_amount'=>'120.00',
            'refund_reference'=>'REF-TEST-751',
            'refund_movement_date'=>'2026-10-13 12:00:00',
            'credit_amount'=>'0.00',
            'non_refundable_amount'=>'0.00'
        ];
    }
    public function testPlanContainsRectificationRefundThenAcademicStep(): void {
        $plan=(new GroupParticipantRemovalDecisionService())->plan($this->preview(),$this->decision());
        Assert::same('CANONICAL_CANCELLATION',$plan['execution_mode']);
        Assert::same(['RECTIFICATION','REFUND','ACADEMIC_REMOVAL'],array_column($plan['actions'],'type'));
        Assert::same('REQUIRES_REAL_EXECUTION',$plan['actions'][1]['status']);
        Assert::same('PLANNED_AFTER_ECONOMIC_FISCAL',$plan['actions'][2]['status']);
        Assert::same('120.00',$plan['amounts']['refund']);
    }
    public function testAmbiguousProvenanceHasNoActions(): void {
        $preview=$this->preview();
        $preview['decision']['fund_scope_ambiguous']=true;
        $preview['decision']['fund_scope_reason']='INTERNAL_TRANSFER_WITHOUT_INVOICE_PROVENANCE';
        $plan=(new GroupParticipantRemovalDecisionService())->plan($preview,$this->decision());
        Assert::same(false,$plan['executable']);
        Assert::same('FUND_SCOPE_RECONCILIATION_REQUIRED',$plan['reason']);
        Assert::same([],$plan['actions']);
    }
    public function testRejectsFloatsAndSubcentAmounts(): void {
        foreach([120.00,120,'120.001','1e2',null] as $amount) {
            $p=$this->preview();$p['participant']['billed']=$amount;
            Assert::throws(SifException::class,fn()=>(new GroupParticipantRemovalDecisionService())->plan($p,$this->decision()),422);
        }
    }
    public function testCannotRefundMoreThanAttributed(): void {
        $decision=$this->decision();$decision['refund_amount']='120.01';
        Assert::throws(SifException::class,fn()=>(new GroupParticipantRemovalDecisionService())->plan($this->preview(),$decision),409);
    }
    public function testRejectsMalformedParticipantIdentity(): void {
        $preview=$this->preview();$preview['participant']['id_insc']='751bad';
        Assert::throws(SifException::class,fn()=>(new GroupParticipantRemovalDecisionService())->plan($preview,$this->decision()),422);
    }
}
