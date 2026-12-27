<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualMixedHistoricalReceiptAssignment as Bank;
use Prisma\Sif\Service\RedsysOrdinaryInvoiceReceiptAssignment as Card;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;
use Prisma\Sif\Tests\Support\Assert;

final class MixedHistoricalReceiptAssignmentTest
{
    private const P='11111111-1111-4111-8111-111111111111';
    private const S='22222222-2222-4222-8222-222222222222';
    private const A='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const B='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const U='33333333-3333-4333-8333-333333333333';
    private const V='44444444-4444-4444-8444-444444444444';
    private const W='55555555-5555-4555-8555-555555555555';

    private function root(string $uuid,string $payment,int $id,string $amount,?string $invoice,?int $line):array
    {return ['UUID_MOVEMENT'=>$uuid,'UUID_PAYMENT'=>$payment,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_DESTI'=>$id,'IMPORT'=>$amount,
        'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>$line,'CURRENCY'=>'EUR','UUID_CREDIT'=>null,'REVERSES_UUID_MOVEMENT'=>null,'ID_INSC_ORIGEN'=>null,
        'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null];}
    private function alloc(string $payment,string $invoice,string $amount):array
    {return ['UUID_PAYMENT'=>$payment,'UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>$amount,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'];}
    private function bank():array
    {
        return [self::P,
            [self::P=>['IDPAG'=>null,'TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'100.00'],self::S=>['IDPAG'=>5,'TIPUS_MOVIMENT'=>'CHARGE','IMPORT'=>'10.00']],
            [$this->root(self::U,self::P,1,'60.00',self::A,11),$this->root(self::V,self::P,2,'40.00',null,null),$this->root(self::W,self::S,2,'10.00',self::B,22)],
            [self::P=>[$this->alloc(self::P,self::A,'60.00')],self::S=>[$this->alloc(self::S,self::B,'10.00')]],
            [1=>'60.00',2=>'50.00'],[11=>['uuid_factura'=>self::A,'id_insc'=>1,'net_cents'=>6000],22=>['uuid_factura'=>self::B,'id_insc'=>2,'net_cents'=>5000]],
            [self::A=>['net_cents'=>6000,'issue_order'=>1,'recipient'=>['nif'=>'TEST']],self::B=>['net_cents'=>5000,'issue_order'=>2,'recipient'=>['nif'=>'TEST']]]];
    }
    private function card():array
    {
        return ['uuid_factura'=>self::A,'pending_cents'=>10000,'members'=>[
            ['id_insc'=>1,'idpag'=>5,'line_id'=>11,'pending_cents'=>6000],
            ['id_insc'=>2,'idpag'=>6,'line_id'=>11,'pending_cents'=>4000]]];
    }
    private function rejects(callable $fn):void
    {try{$fn();}catch(SifException $e){Assert::same(409,$e->getCode());return;}throw new \RuntimeException('Expected conflict');}

    public function testMixedBankRestoresOnlyMissingFiscalAssignment():void
    {
        $p=Bank::plan(...$this->bank());
        Assert::same([['uuid_factura'=>self::B,'amount_cents'=>4000,'allocation_type'=>'INVOICE_PAYMENT']],$p['plan']['append']);
        Assert::same([['uuid_movement'=>self::V,'id_insc'=>2,'amount'=>'40.00','uuid_factura'=>self::B,'invoice_line_id'=>22]],$p['bindings']);
    }
    public function testMixedBankCanRecoverLinkWithoutDuplicatingCompleteAllocation():void
    {
        $a=$this->bank();$a[3][self::P][]=$this->alloc(self::P,self::B,'40.00');
        $p=Bank::plan(...$a);
        Assert::same([],$p['plan']['append']);Assert::same(1,count($p['bindings']));
    }
    public function testMixedBankNeverSpendsSiblingOrCrossesFiscalRecipient():void
    {
        $a=$this->bank();$a[6][self::B]['recipient']=['nif'=>'OTHER'];$this->rejects(fn()=>Bank::plan(...$a));
        $a=$this->bank();$a[3][self::S]=[];$this->rejects(fn()=>Bank::plan(...$a));
        $a=$this->bank();$a[4][2]='40.00';$this->rejects(fn()=>Bank::plan(...$a));
        $a=$this->bank();$a[3][self::P][]=$this->alloc(self::P,self::B,'41.00');$this->rejects(fn()=>Bank::plan(...$a));
    }
    public function testMixedBankRequiresCompletePhysicalFundsAndInvoiceCapacity():void
    {
        $a=$this->bank();$a[2][1]['IMPORT']='39.00';$a[4][2]='49.00';$this->rejects(fn()=>Bank::plan(...$a));
        $a=$this->bank();$a[5][22]['net_cents']=4900;$a[6][self::B]['net_cents']=4900;$this->rejects(fn()=>Bank::plan(...$a));
    }
    public function testMixedBankReviewHasNoSpendableRemainderEvenWhenLinksMissing():void
    {
        $scope=['kind'=>'CURS','net'=>'60.00','paid'=>'60.00','idpag'=>5];
        $r=Money::decide(['mode'=>'EXISTING','reference'=>'test'],$scope,['state'=>'REVIEW'],
            ['total'=>'100.00','assigned'=>'100.00','available'=>'0.00','mixed_purchase_receipt'=>true,'unlinked_lots_amount'=>'40.00']);
        Assert::same('EXISTING_PARTIAL_REVIEW',$r['action']);Assert::same(false,$r['can_register_payment']);Assert::same(false,$r['can_issue_invoice']);
    }
    public function testSignedTpvCreatesOnlyMissingMembersAndNeverASecondCharge():void
    {
        $scope=$this->card();$r=Card::plan($scope,[],[]);
        Assert::same(true,$r['append_allocation']);Assert::same(2,count($r['missing_roots']));
        $u=$this->root(self::U,self::P,1,'60.00',self::A,11);
        $r=Card::plan($scope,[],[$u]);
        Assert::same([1=>self::U],$r['existing_roots']);Assert::same([['id_insc'=>2,'line_id'=>11,'amount'=>'40.00']],$r['missing_roots']);
        $alloc=$this->alloc(self::P,self::A,'100.00');unset($alloc['UUID_PAYMENT']);
        $r=Card::plan($scope,[$alloc],[$u,$this->root(self::V,self::P,2,'40.00',self::A,11)]);
        Assert::same(false,$r['append_allocation']);Assert::same([],$r['missing_roots']);
    }
    public function testSignedTpvRejectsPartialFiscalRowForeignRootOrDuplicate():void
    {
        $scope=$this->card();$alloc=$this->alloc(self::P,self::A,'60.00');unset($alloc['UUID_PAYMENT']);
        $this->rejects(fn()=>Card::plan($scope,[$alloc],[]));
        $this->rejects(fn()=>Card::plan($scope,[],[$this->root(self::U,self::P,1,'60.00',self::B,11)]));
        $u=$this->root(self::U,self::P,1,'60.00',self::A,11);
        $this->rejects(fn()=>Card::plan($scope,[],[$u,$u]));
        $scope['partial_coverage']=true;$this->rejects(fn()=>Card::plan($scope,[],[]));
    }
}
