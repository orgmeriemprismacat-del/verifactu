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
        Assert::same([1=>[self::U]],$r['existing_roots']);Assert::same([['id_insc'=>2,'line_id'=>11,'amount'=>'40.00']],$r['missing_roots']);
        $alloc=$this->alloc(self::P,self::A,'100.00');unset($alloc['UUID_PAYMENT']);
        $r=Card::plan($scope,[$alloc],[$u,$this->root(self::V,self::P,2,'40.00',self::A,11)]);
        Assert::same(false,$r['append_allocation']);Assert::same([],$r['missing_roots']);
    }
    public function testSignedTpvCompletesPartialFiscalRowAndRejectsForeignRootOrDuplicate():void
    {
        $scope=$this->card();$alloc=$this->alloc(self::P,self::A,'60.00');unset($alloc['UUID_PAYMENT']);
        $result=Card::plan($scope,[$alloc],[]);Assert::same(4000,$result['allocation_delta_cents']);
        $this->rejects(fn()=>Card::plan($scope,[],[$this->root(self::U,self::P,1,'60.00',self::B,11)]));
        $u=$this->root(self::U,self::P,1,'60.00',self::A,11);
        $this->rejects(fn()=>Card::plan($scope,[],[$u,$u]));
        $scope['partial_coverage']=true;$this->rejects(fn()=>Card::plan($scope,[],[]));
    }
    public function testSignedTpvPartialFiscalAndPhysicalDeltasAreIndependent():void
    {
        $scope=$this->card();
        $a=$this->alloc(self::P,self::A,'35.00')+['ID'=>11];
        $b=$this->alloc(self::P,self::A,'15.00')+['ID'=>12];
        $u=$this->root(self::U,self::P,1,'30.00',self::A,11);
        $v=$this->root(self::V,self::P,2,'10.00',self::A,11);
        $r=Card::plan($scope,[$a,$b],[$u,$v]);
        Assert::same(5000,$r['allocation_delta_cents']);
        Assert::same([['id'=>'11','cents'=>3500],['id'=>'12','cents'=>1500]],$r['allocation_rows']);
        Assert::same([1=>3000,2=>1000],$r['funded_cents']);
        Assert::same([['id_insc'=>1,'line_id'=>11,'amount'=>'30.00'],['id_insc'=>2,'line_id'=>11,'amount'=>'30.00']],$r['missing_roots']);
        $r=Card::plan($scope,[$a,$b,$this->alloc(self::P,self::A,'50.00')+['ID'=>13]],[$u,$v,
            $this->root(self::W,self::P,1,'30.00',self::A,11),
            $this->root(self::S,self::P,2,'30.00',self::A,11)]);
        Assert::same(0,$r['allocation_delta_cents']);Assert::same([],$r['missing_roots']);
        Assert::same([1=>6000,2=>4000],$r['funded_cents']);Assert::same(4,count($r['root_details']));
    }
    public function testSignedTpvRejectsOverCapacityForeignAllocationAndWrongLine():void
    {
        $scope=$this->card();
        $a=$this->alloc(self::P,self::A,'70.00')+['ID'=>11];
        $this->rejects(fn()=>Card::plan($scope,[$a,$this->alloc(self::P,self::A,'31.00')+['ID'=>12]],[]));
        $this->rejects(fn()=>Card::plan($scope,[$a,$this->alloc(self::P,self::B,'30.00')+['ID'=>12]],[]));
        $this->rejects(fn()=>Card::plan($scope,[$a,$a],[]));
        $this->rejects(fn()=>Card::plan($scope,[],[$this->root(self::U,self::P,1,'30.00',self::A,11),
            $this->root(self::V,self::P,1,'30.01',self::A,11)]));
        $this->rejects(fn()=>Card::plan($scope,[],[$this->root(self::U,self::P,1,'30.00',self::A,12)]));
        $this->rejects(fn()=>Card::plan($scope,[],[$this->root(self::U,self::P,1,'0.00',self::A,11)]));
    }
    public function testSignedTpvFoldUsesPhysicalRowIdentitiesAndExactCents():void
    {
        $a=$this->alloc(self::P,self::A,'35.00')+['ALLOCATION_ID'=>11,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','PAYMENT_ALLOCATION_COUNT'=>2];
        $b=array_replace($a,['IMPORT_ASSIGNAT'=>'65.00','ALLOCATION_ID'=>12]);
        $proof=['uuid_payment'=>self::P,'allocations'=>[['id'=>'11','cents'=>3500],['id'=>'12','cents'=>6500]]];
        $r=Card::foldVerified([$a,$b],$proof);
        Assert::same('100.00',$r['IMPORT_ASSIGNAT']);Assert::same(1,$r['PAYMENT_ALLOCATION_COUNT']);
        $this->rejects(fn()=>Card::foldVerified([$a,$a],$proof));
        $this->rejects(fn()=>Card::foldVerified([$a,array_replace($b,['IMPORT_ASSIGNAT'=>'64.99'])],$proof));
        $this->rejects(fn()=>Card::foldVerified([$a,array_replace($b,['TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT'])],$proof));
    }
    public function testCorrectedOriginalCapacityChecksFullSignedReceiptNotFiscalDelta():void
    {
        $this->withNativeFixture(function(MixedTpvReceiptPdo $db):void{
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::duringVerifiedSettlement($db,self::A,$db->order,function()use($db){
                $members=[1=>['ID'=>11,'TOTAL'=>'70.00','ORIGINAL_TOTAL'=>'80.00'],2=>['ID'=>11,'TOTAL'=>'50.00','ORIGINAL_TOTAL'=>'60.00']];
                $prior=[1=>1000,2=>1000];
                $payload=['movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'REDSYS','idpag'=>null,'ds_order'=>$db->order,
                    'allocations'=>[['uuid_factura'=>self::A,'amount'=>'100.00','allocation_type'=>'INVOICE_PAYMENT']],
                    'enrollment_allocations'=>array_map(static fn($r)=>['inscription_id'=>$r['id_insc']]+$r,
                        \Prisma\Sif\Service\RedsysInvoiceCollectionHandler::plan($db->scope))];
                \Prisma\Sif\Service\GroupedUc004Coverage::assertCorrectedCharge($payload,self::A,$members,$prior,10000);
                $this->rejects(fn()=>\Prisma\Sif\Service\GroupedUc004Coverage::assertCorrectedCharge($payload,self::A,$members,$prior,5000));
                $this->rejects(fn()=>\Prisma\Sif\Service\GroupedUc004Coverage::assertCorrectedCharge($payload,self::A,$members,[1=>1001,2=>1000],10000));
                return [];
            });
        });
    }

    private function withNativeFixture(callable $run):void
    {
        $env=['SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
            'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
            'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1'];
        $previous=[];foreach($env as $key=>$value){$previous[$key]=getenv($key);putenv($key.'='.$value);}
        try{
            $db=new MixedTpvReceiptPdo($this->card(),self::P,self::S);
            $db->allocations=[$this->alloc(self::P,self::A,'50.00')+['ID'=>11]];
            $db->roots=[$this->root(self::U,self::P,1,'30.00',self::A,11)+['ORDRE'=>1]];
            $run($db);
        }finally{foreach($previous as $key=>$value)putenv($value===false?$key:$key.'='.$value);}
    }

    public function testNativeOwnerRetainsRowsAndVerifiesJournalBeforeAndAfterSettle():void
    {
        $this->withNativeFixture(function(MixedTpvReceiptPdo $db):void{
            $scope=$db->scope;
            $this->rejects(fn()=>\Prisma\Sif\Service\InvoicePaymentReservationGuard::assertAvailable($db,self::A));
            $this->rejects(fn()=>\Prisma\Sif\Service\InvoicePaymentReservationGuard::assertEnrollmentAvailable($db,1));
            $run=\Prisma\Sif\Service\InvoicePaymentReservationGuard::duringVerifiedSettlement($db,self::A,$db->order,function()use($db,$scope){
                \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertAvailable($db,self::A,$db->order);
                \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertEnrollmentAvailable($db,1);
                $owner=Card::discover($db,$scope,$db->intent,$db->note,$db->link,$db->payload());
                $command=$owner->command($db);
                Assert::same(5000,$command['state']['allocation_delta_cents']);
                Assert::same(['id_insc'=>1,'line_id'=>11,'amount'=>'30.00'],$command['state']['missing_roots'][0]);
                $first=$command['state']['missing_roots'][0];
                $key=$owner->rootKey($db,$first);
                Assert::same(true,str_contains($key,'|R:'));
                Assert::same(false,$key=== $owner->rootKey($db,$command['state']['missing_roots'][1]));
                Assert::same(true,$owner->permitsAdditionalRoot($db,['id_insc'=>1,'invoice_line_id'=>11,'amount'=>'30.00',
                    'uuid_payment'=>self::P,'uuid_factura'=>self::A,'currency'=>'EUR','uuid_operation'=>null,'idempotency_key'=>$key]));
                $this->rejects(fn()=>$owner->rootKey($db,array_replace($first,['amount'=>'31.00'])));
                Assert::same('10.00',$owner->baseline($db,1,1000,['PAGAMENT'=>'40.00'])['PAGAMENT']);
                $this->rejects(fn()=>$owner->baseline($db,1,1000,['PAGAMENT'=>'45.00']));
                // Test fixture stands in for precisely the rows added by the SQL writer.
                $db->allocations[]=$this->alloc(self::P,self::A,'50.00')+['ID'=>12];
                $db->roots[]=$this->root(self::V,self::P,1,'30.00',self::A,11)+['ORDRE'=>2];
                $db->roots[]=$this->root(self::W,self::P,2,'40.00',self::A,11)+['ORDRE'=>3];
                $owner->journal($db);
                $proof=Card::verifiedSplit($db,self::P,self::A);
                Assert::same('PARTIAL_TPV_ASSIGNMENT_V2',$proof['schema']);
                Assert::same([['id'=>'11','cents'=>5000]],$proof['retained']['allocations']);
                Assert::same(3,count($proof['roots']));
                return [];
            });
            $this->rejects(fn()=>Card::verifiedSplit($db,self::P,self::A)); // outside writer, still PENDING
            $db->link['STATE']='SETTLED';$db->link['UUID_PAYMENT']=self::P;
            $this->rejects(fn()=>Card::verifiedSplit($db,self::P,self::A));
            $db->settleEvent=true;
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertAvailable($db,self::A);
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::assertEnrollmentAvailable($db,1);
            $rows=array_map(static fn($a)=>$a+['ALLOCATION_ID'=>$a['ID'],'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','PAYMENT_ALLOCATION_COUNT'=>2],$db->allocations);
            $fold=Card::canonicalAllocations($db,self::A,$rows,false);
            Assert::same(1,count($fold));Assert::same('100.00',$fold[0]['IMPORT_ASSIGNAT']);
            $members=[1=>['ID'=>11,'TOTAL'=>'60.00'],2=>['ID'=>11,'TOTAL'=>'40.00']];
            Assert::same([1=>6000,2=>4000],\Prisma\Sif\Service\GroupedUc004Coverage::reconcilePaid($members,$fold,$db->roots));
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::duringVerifiedSettlement($db,self::A,$db->order,function()use($db,$scope){
                $replay=Card::discover($db,$scope,$db->intent,$db->note,$db->link,$db->payload());
                Assert::same(self::P,$replay->uuid($db));$this->rejects(fn()=>$replay->command($db));return [];
            });
            $db->allocations[1]['ID']=99; // same totals, different fiscal identity
            $this->rejects(fn()=>Card::verifiedSplit($db,self::P,self::A));
        });
    }

    public function testNativeOwnerRejectsChangedRowsAndUnverifiedSettlement():void
    {
        $this->withNativeFixture(function(MixedTpvReceiptPdo $db):void{
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::duringVerifiedSettlement($db,self::A,$db->order,function()use($db){
                $owner=Card::discover($db,$db->scope,$db->intent,$db->note,$db->link,$db->payload());
                $db->allocations[0]['IMPORT_ASSIGNAT']='49.00';
                $this->rejects(fn()=>$owner->command($db));
                $db->allocations[0]['IMPORT_ASSIGNAT']='50.00';
                $db->allocations[]=$this->alloc(self::P,self::A,'50.00')+['ID'=>12];
                $db->roots[0]['IMPORT']='60.00'; // wrong: mutates original lot
                $db->roots[]=$this->root(self::V,self::P,2,'40.00',self::A,11);
                $this->rejects(fn()=>$owner->journal($db));
                return [];
            });
            Assert::same([], $db->events);
            $this->rejects(fn()=>Card::canonicalAllocations($db,self::A,[
                $this->alloc(self::P,self::A,'50.00'),$this->alloc(self::P,self::A,'50.00')]));
        });
    }

    public function testNativeV1WholeReceiptReplayRemainsCompatible():void
    {
        $this->withNativeFixture(function(MixedTpvReceiptPdo $db):void{
            $db->allocations=[$this->alloc(self::P,self::A,'100.00')+['ID'=>11]];
            $db->roots=[$this->root(self::U,self::P,1,'60.00',self::A,11),$this->root(self::V,self::P,2,'40.00',self::A,11)];
            \Prisma\Sif\Service\InvoicePaymentReservationGuard::duringVerifiedSettlement($db,self::A,$db->order,function()use($db){
                $owner=Card::discover($db,$db->scope,$db->intent,$db->note,$db->link,$db->payload());
                $proof=$owner->proof(null,true);
                Assert::same([1=>self::U,2=>self::V],$proof['roots']);
                $db->events=[['AFTER_HASH'=>(new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($proof),
                    'CHANGESET_JSON'=>json_encode($proof,JSON_THROW_ON_ERROR)]];
                $db->link['STATE']='SETTLED';$db->link['UUID_PAYMENT']=self::P;
                Assert::same(self::P,Card::discover($db,$db->scope,$db->intent,$db->note,$db->link,$db->payload())->uuid($db));
                Assert::same(null,Card::verifiedSplit($db,self::P,self::A));
                return [];
            });
        });
    }
}

/** Deterministic isolated SQL fixture; unknown statements fail the test.
 * No connection, actual payment, runtime secret or fiscal API is used. */
final class MixedTpvReceiptPdo extends \PDO
{
    public array $allocations=[],$roots=[],$events=[];
    public array $receipt,$intent,$note,$link,$signed;
    public string $order='123456789012';
    public bool $settleEvent=false;

    public function __construct(public array $scope,string $payment,string $intent)
    {
        $hash=str_repeat('a',64);$noteHash=str_repeat('b',64);
        $this->receipt=['UUID_PAYMENT'=>$payment,'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','SOURCE_CHANNEL'=>'REDSYS',
            'DS_ORDER'=>$this->order,'PROVIDER_REF'=>$this->order,'IDPAG'=>null,'IMPORT'=>'100.00','DATA_MOVIMENT'=>'2026-12-27 12:00:00','PAYLOAD_HASH'=>$hash];
        $this->intent=['UUID_INTENT'=>$intent,'SOURCE_TYPE'=>'INVOICE_COLLECTION','SOURCE_ID'=>$scope['uuid_factura'],'DS_ORDER'=>$this->order,
            'IDPAG'=>null,'CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'100.00','STATUS'=>'PENDING','TERMINAL'=>'1',
            'SNAPSHOT_JSON'=>json_encode(['invoice_collection'=>$scope,'link_version'=>1,'public_id'=>'test'],JSON_THROW_ON_ERROR)];
        $this->link=['STATE'=>'PENDING','UUID_PAYMENT'=>null,'UUID_FACTURA'=>$scope['uuid_factura'],'DS_ORDER'=>$this->order,'VERSION_NO'=>1,
            'PUBLIC_ID'=>'test','SCOPE_JSON'=>json_encode($scope,JSON_THROW_ON_ERROR)];
        $this->note=['STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'IDPAG'=>null,'IMPORT'=>'100.00','PAYLOAD_HASH'=>$noteHash,
            'TERMINAL'=>'1','CURRENCY_CODE'=>'978','RESPONSE_CODE'=>'0000'];
        $this->signed=['PAYLOAD_HASH'=>$noteHash,'IMPORT'=>'100.00','STATUS'=>'CAPTURED','RESPONSE_CODE'=>'0000'];
    }

    public function payload():array{return ['ds_order'=>$this->order,'provider_ref'=>$this->order,'amount'=>'100.00','movement_date'=>'2026-12-27 12:00:00'];}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):\PDOStatement|false{return new MixedTpvReceiptStmt($this,$query);}

    public function queryRows(string $sql,array $args):array
    {
        if(str_starts_with($sql,'INSERT INTO sif_audit_event')){
            $this->events[]=['REQUEST_ID'=>$args[1],'CORRELATION_ID'=>$args[2],'ACTION'=>$args[4],'RESULT'=>$args[5],
                'RESOURCE_TYPE'=>$args[6],'RESOURCE_ID'=>$args[7],'SOURCE_ENVIRONMENT'=>$args[8],'SOURCE_CHANNEL'=>$args[9],
                'ACTOR_TYPE'=>$args[10],'ACTOR_ID'=>$args[11],'AFTER_HASH'=>$args[15],'CHANGESET_JSON'=>$args[16]];
            return [];
        }
        if(str_contains($sql,'FROM sif_audit_event'))return $this->events;
        if(str_contains($sql,'IS_USED_LOCK'))return [['OWNED'=>1]];
        if(str_contains($sql,'FROM redsys_payment_intent i')&&str_contains($sql,'REVOKED_INTENT'))return [['STATUS'=>'PENDING','REVOKED_INTENT'=>null]];
        if(str_contains($sql,'FROM redsys_payment_intent'))return [$this->intent];
        if(str_contains($sql,'FROM redsys_signed_callback_evidence'))return [$this->signed];
        if(str_contains($sql,'FROM redsys_notifications'))return [$this->note];
        if(str_contains($sql,'FROM invoice_payment_link_event'))return $this->settleEvent?[['UUID_FACTURA'=>$this->scope['uuid_factura']]]:[];
        if(str_contains($sql,'FROM invoice_payment_link'))return [$this->link];
        if(str_contains($sql,'FROM factura WHERE'))return [['UUID_FACTURA'=>$this->scope['uuid_factura']]];
        if(str_contains($sql,'FROM payment_external_receipt_claim c')||str_contains($sql,'FROM payment_transaction'))return [$this->receipt];
        if(str_contains($sql,'FROM payment_external_receipt_claim'))return [
            ['RECEIPT_KEY'=>'DS_ORDER|'.$this->order,'UUID_PAYMENT'=>$this->receipt['UUID_PAYMENT']],
            ['RECEIPT_KEY'=>'PROVIDER_REF|'.$this->order,'UUID_PAYMENT'=>$this->receipt['UUID_PAYMENT']]];
        if(str_contains($sql,'FROM pending_refund_case')||str_contains($sql,'FROM credit_balance')
            ||str_contains($sql,'FROM enrollment_fund_movement_provenance')||str_contains($sql,'WHERE REVERSES_UUID_MOVEMENT=')
            ||str_contains($sql,'FROM information_schema.TABLES')||str_contains($sql,'FROM pending_refund_lot'))return [];
        if(str_contains($sql,'FROM payment_allocation'))return $this->allocations;
        if(str_contains($sql,'FROM enrollment_fund_movement'))return $this->roots;
        throw new \RuntimeException('Unexpected native receipt fixture query: '.$sql);
    }
}
final class MixedTpvReceiptStmt extends \PDOStatement
{
    private array $rows=[];
    public function __construct(private MixedTpvReceiptPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{$this->rows=$this->db->queryRows($this->sql,$params??[]);return true;}
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
    public function closeCursor():bool{return true;}
}
