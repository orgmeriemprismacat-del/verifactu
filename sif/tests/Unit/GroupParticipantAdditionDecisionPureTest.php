<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupParticipantAdditionDecisionService;
use Prisma\Sif\Tests\Support\Assert;
final class GroupParticipantAdditionDecisionPureTest {
    private function preview(): array {
        return ['idpag'=>940,'candidate'=>['id_insc'=>751,'total'=>'120.00','concept'=>'Alta participant'],'group'=>['participants_after'=>4]];
    }
    private function decision(): array {
        return ['repricing_policy'=>'KEEP_EXISTING_MEMBER_PRICES','fiscal_action'=>'SUPPLEMENTAL_INVOICE_PARTICIPANT','operation_reference'=>'TEST-751'];
    }
    public function testPlanNeverRegistersCharge(): void {
        $p=(new GroupParticipantAdditionDecisionService())->plan($this->preview(),$this->decision());
        Assert::same(['SUPPLEMENTAL_INVOICE','ACADEMIC_ADDITION'],array_column($p['actions'],'type'));
        Assert::same('120.00',$p['amounts']['candidate_total']);
        Assert::same(false,$p['payment']['charge_created']);
    }
    public function testReviewBlocksActions(): void {
        $d=$this->decision();$d['fiscal_action']='REVIEW_REQUIRED';
        $p=(new GroupParticipantAdditionDecisionService())->plan($this->preview(),$d);
        Assert::same(false,$p['executable']);Assert::same([],$p['actions']);
    }
    public function testRejectsNonDecimalAndExtraPrecision(): void {
        foreach([120.0,120,'120.001','1e2',[],null] as $v){
            $p=$this->preview();$p['candidate']['total']=$v;
            Assert::throws(SifException::class,fn()=>(new GroupParticipantAdditionDecisionService())->plan($p,$this->decision()),422);
        }
    }
    public function testRejectsInvalidEnrollmentAndPaymentId(): void {
        $p=$this->preview();$p['candidate']['id_insc']='751invalid';
        Assert::throws(SifException::class,fn()=>(new GroupParticipantAdditionDecisionService())->plan($p,$this->decision()),422);
        $p=$this->preview();$p['idpag']='940invalid';
        Assert::throws(SifException::class,fn()=>(new GroupParticipantAdditionDecisionService())->plan($p,$this->decision()),422);
    }
}
