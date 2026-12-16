<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Unit;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as P;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentPaymentProjectionTest
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';

    public function testAbsoluteTransferAndCanonicalReplay():void
    {
        $effects=[
            ['movement_uuid'=>self::A,'origin'=>1,'destination'=>2,'cents'=>4000],
            ['movement_uuid'=>self::B,'origin'=>1,'destination'=>2,'cents'=>6000],
        ];
        $base=[1=>['idpag'=>11,'before_cents'=>10000],2=>['idpag'=>12,'before_cents'=>3500]];
        $p=P::plan('TRANSFER',$effects,$base);
        Assert::same(0,$p['rows'][0]['after_cents']);
        Assert::same(13500,$p['rows'][1]['after_cents']);
        Assert::same($p,P::plan('TRANSFER',array_reverse($effects),array_reverse($base,true)));
        $reordered=array_reverse($p,true);
        $reordered['rows']=array_map(static fn(array $r):array=>array_reverse($r,true),$p['rows']);
        Assert::same($p,P::normalizeStored($reordered));
    }
    public function testRefundAndRecovery():void
    {
        $p=P::plan('REFUND',[['movement_uuid'=>self::A,'origin'=>1,'destination'=>null,'cents'=>3000]],
            [1=>['idpag'=>11,'before_cents'=>10000]],str_repeat('a',64));
        Assert::same(7000,$p['rows'][0]['after_cents']);
        Assert::same(str_repeat('a',64),P::normalizeStored($p)['refund_case_id']);
        Assert::same('APPLY',P::disposition(10000,10000,7000));
        Assert::same('ALREADY_APPLIED',P::disposition(7000,10000,7000));
        Assert::same('REVIEW',P::disposition(8000,10000,7000));
    }
    public function testRefundBaselineMustMatchOriginalCommittedProof():void
    {
        $original=[1=>['idpag'=>11,'before_cents'=>10000],2=>['idpag'=>12,'before_cents'=>5000]];
        Assert::same($original,P::requireOriginalRefundBaseline(array_reverse($original,true),$original));
        Assert::same($original,P::requireOriginalRefundBaseline([
            1=>['before_cents'=>10000,'idpag'=>11],2=>$original[2]],$original));
        foreach ([
            [],[1=>$original[1]],$original+[3=>['idpag'=>13,'before_cents'=>1]],
            [1=>['idpag'=>11,'before_cents'=>7000],2=>$original[2]],
            [1=>['idpag'=>13,'before_cents'=>10000],2=>$original[2]],
            [1=>['idpag'=>12,'before_cents'=>10000],2=>$original[2]],
            [1=>['idpag'=>11,'before_cents'=>'10000'],2=>$original[2]],
            [1=>['idpag'=>11,'before_cents'=>10000,'extra'=>true],2=>$original[2]],
        ] as $invalid) {
            $failed=false;
            try {P::requireOriginalRefundBaseline($invalid,$original);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testRegisteredRefundGapRequiresExactCanonicalIdentity():void
    {
        $case=str_repeat('a',64);
        $row=['CORRELATION_ID'=>$case,'PAYMENT_KEY'=>'UC028|REFUND|'.$case,
            'IDEMPOTENCY_KEY'=>'UC028|REFUND_EXIT|'.str_repeat('b',64),
            'UUID_MOVEMENT'=>self::A,'UUID_PAYMENT'=>self::B,'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'REFUND'];
        Assert::same($case,P::registeredRefundIdentity($row));
        foreach ([
            ['PAYMENT_KEY'=>'UC028|REFUND|'.str_repeat('c',64)],
            ['PAYMENT_KEY'=>null],['ESTAT'=>'PENDING'],['TIPUS_MOVIMENT'=>'CHARGE'],
            ['IDEMPOTENCY_KEY'=>'legacy'],['CORRELATION_ID'=>'invalid'],
            ['UUID_MOVEMENT'=>'invalid'],['UUID_PAYMENT'=>null],
        ] as $invalid) {
            $failed=false;
            try {P::registeredRefundIdentity($invalid+$row);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testCurrentRefundGapExceptionIsNotAnEnrollmentWideBypass():void
    {
        $case=str_repeat('a',64);
        $proof=['case_id'=>$case,'uuid_payment'=>self::B,'enrollments'=>[
            ['enrollment_id'=>17,'movement_uuids'=>[self::A]],
        ]];
        Assert::same(true,P::isCurrentVerifiedRefund($proof,$case,17,self::A,self::B));
        Assert::same(false,P::isCurrentVerifiedRefund(null,$case,17,self::A,self::B));
        Assert::same(false,P::isCurrentVerifiedRefund($proof,str_repeat('b',64),17,self::A,self::B));
        Assert::same(false,P::isCurrentVerifiedRefund($proof,$case,18,self::A,self::B));
        Assert::same(false,P::isCurrentVerifiedRefund($proof,$case,17,self::B,self::B));
        Assert::same(false,P::isCurrentVerifiedRefund($proof,$case,17,self::A,self::A));
        Assert::same(false,P::isCurrentVerifiedRefund(['case_id'=>$case],$case,17,self::A,self::B));
    }

    public function testRecoveryDispositionRequiresWholeScope():void
    {
        $p=P::plan('TRANSFER',[['movement_uuid'=>self::A,'origin'=>1,'destination'=>2,'cents'=>3000]],
            [1=>['idpag'=>11,'before_cents'=>5000],2=>['idpag'=>12,'before_cents'=>1000]]);
        Assert::same('APPLY',P::recoveryDisposition($p,[1=>5000,2=>1000]));
        Assert::same('ALREADY_APPLIED',P::recoveryDisposition($p,[2=>4000,1=>2000]));
        foreach ([
            [1=>2000,2=>1000],[1=>5000,2=>4000],[1=>4000,2=>1000],
            [1=>5000],[1=>5000,2=>1000,3=>0],[1=>'5000',2=>1000],
        ] as $current) {
            $failed=false;
            try {P::recoveryDisposition($p,$current);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testAmbiguityAndTamperingFailClosed():void
    {
        $e=['movement_uuid'=>self::A,'origin'=>1,'destination'=>2,'cents'=>100];
        $base=[1=>['idpag'=>11,'before_cents'=>100],2=>['idpag'=>12,'before_cents'=>0]];
        foreach ([
            ['TRANSFER',[$e,$e],$base],
            ['TRANSFER',[$e],[1=>$base[1]]],
            ['TRANSFER',[$e],array_replace($base,[1=>['idpag'=>11,'before_cents'=>99]])],
            ['TRANSFER',[$e],array_replace($base,[2=>['idpag'=>11,'before_cents'=>0]])],
            ['REFUND',[$e],$base],
        ] as $args) {
            $failed=false;
            try {P::plan(...$args);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
        $p=P::plan('TRANSFER',[$e],$base);$p['rows'][1]['after_cents']++;
        $failed=false;
        try {P::normalizeStored($p);} catch (\DomainException) {$failed=true;}
        Assert::same(true,$failed);
    }

    public function testSettledRefundRequiresExactMovementMembershipPerEnrollment():void
    {
        $case=str_repeat('a',64);
        $proof=['case_id'=>$case,'uuid_payment'=>'00000000-0000-4000-8000-000000000003',
            'pending_case_id'=>'00000000-0000-4000-8000-000000000004','currency'=>'EUR','refund_cents'=>6000,
            'enrollments'=>[
                ['enrollment_id'=>17,'refund_cents'=>3000,'movement_uuids'=>[self::A]],
                ['enrollment_id'=>18,'refund_cents'=>3000,'movement_uuids'=>[self::B]],
            ]];
        $a=['movement_uuid'=>self::A,'origin'=>17,'destination'=>null,'cents'=>3000];
        $b=['movement_uuid'=>self::B,'origin'=>18,'destination'=>null,'cents'=>3000];
        P::assertRefundEffectScope($proof,[$a,$b]);
        Assert::same(true,true);
        P::assertRefundEffectScope(['enrollments'=>array_reverse($proof['enrollments'])]+$proof,[$b,$a]);
        Assert::same(true,true);
        $duplicate=$proof['enrollments'];
        $duplicate[1]['movement_uuids']=[self::A];
        $duplicateEnrollment=$proof['enrollments'];
        $duplicateEnrollment[1]['enrollment_id']=17;
        foreach ([
            [$proof,[['origin'=>18]+$a,['origin'=>17]+$b]],
            [$proof,[$a,$a]],[$proof,[$a]],[$proof,[$a,$b,$b]],
            [$proof,[['cents'=>2999]+$a,['cents'=>3001]+$b]],
            [$proof,[['destination'=>18]+$a,$b]],
            [['enrollments'=>$duplicate]+$proof,[$a,$b]],
            [['enrollments'=>$duplicateEnrollment]+$proof,[$a,$b]],
            [['refund_cents'=>6001]+$proof,[$a,$b]],
            [['pending_case_id'=>null]+$proof,[$a,$b]],
            [['currency'=>'USD']+$proof,[$a,$b]],
            [['refund_cents'=>'6000']+$proof,[$a,$b]],
            [['uuid_payment'=>null]+$proof,[$a,$b]],
        ] as [$p,$effects]) {
            $failed=false;
            try {P::assertRefundEffectScope($p,$effects);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testAuditEnvelopeAndWholeCausalAck():void
    {
        $p=P::plan('TRANSFER',[['movement_uuid'=>self::A,'origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $make=static function(int $id,int $n,?string $cause=null) use ($p):array {
            return ['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',$n),
                'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$id,
                'CORRELATION_ID'=>$p['operation'],'ACTION'=>$cause===null?'FUND_PROJECTION_PREPARED':'FUND_PROJECTION_ACK',
                'RESULT'=>$cause===null?'PENDING':'APPLIED','CAUSATION_ID'=>$cause,
                'BEFORE_HASH'=>null,'AFTER_HASH'=>$p['sha256'],
                'CHANGESET_JSON'=>json_encode(array_reverse($p,true),JSON_THROW_ON_ERROR)];
        };
        $a=$make(17,10);$b=$make(18,11);
        $ackA=$make(17,12,$a['UUID_EVENT']);$ackB=$make(18,13,$b['UUID_EVENT']);
        $op=$p['operation'];
        Assert::same(null,P::decodeJournal($op,[]));
        Assert::same(false,P::decodeJournal($op,[$a,$b])['acknowledged']);
        Assert::same(true,P::decodeJournal($op,[$a,$b,$ackA,$ackB])['acknowledged']);
        Assert::same(P::decodeJournal($op,[$a,$b,$ackA,$ackB]),P::decodeJournal($op,[$b,$a,$ackB,$ackA]));
        foreach ([
            [$a],[$a,$b,$ackA],[$a,$ackA,$b,$ackB],
            [$a,$b,$ackA,$ackA],[$a,$b,$ackA,['UUID_EVENT'=>$a['UUID_EVENT']]+$ackB],
            [$a,$b,$ackA,['CAUSATION_ID'=>$a['UUID_EVENT']]+$ackB],
            [['UUID_EVENT'=>'invalid']+$a,$b],
            [['RESOURCE_TYPE'=>'OTHER']+$a,$b],
            [['RESOURCE_ID'=>'017']+$a,$b],
            [['CORRELATION_ID'=>str_repeat('f',64)]+$a,$b],
            [['BEFORE_HASH'=>str_repeat('f',64)]+$a,$b],
            [$a,$b,$ackA,['AFTER_HASH'=>str_repeat('f',64)]+$ackB],
            [$a,$b,$ackA,['RESULT'=>'PENDING']+$ackB],
            [$a,$b,$ackA,['CHANGESET_JSON'=>'null']+$ackB],
        ] as $invalid) {
            $failed=false;
            try {P::decodeJournal($op,$invalid);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testFenceRequiresCompleteAcknowledgedOperationNotLocalPair():void
    {
        $p=P::plan('TRANSFER',[['movement_uuid'=>self::A,'origin'=>17,'destination'=>18,'cents'=>3000]],
            [17=>['idpag'=>11,'before_cents'=>5000],18=>['idpag'=>12,'before_cents'=>1000]]);
        $make=static function(int $id,int $n,?string $cause=null) use ($p):array {
            return ['UUID_EVENT'=>sprintf('00000000-0000-4000-8000-%012d',$n),
                'RESOURCE_TYPE'=>'TRANSITIONAL_FUND_PROJECTION','RESOURCE_ID'=>(string)$id,
                'CORRELATION_ID'=>$p['operation'],'ACTION'=>$cause===null?'FUND_PROJECTION_PREPARED':'FUND_PROJECTION_ACK',
                'RESULT'=>$cause===null?'PENDING':'APPLIED','CAUSATION_ID'=>$cause,
                'BEFORE_HASH'=>null,'AFTER_HASH'=>$p['sha256'],
                'CHANGESET_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
        };
        $a=$make(17,10);$b=$make(18,11);
        $ackA=$make(17,12,$a['UUID_EVENT']);$ackB=$make(18,13,$b['UUID_EVENT']);
        $op=$p['operation'];$local=[17=>[$a['UUID_EVENT'],$ackA['UUID_EVENT']]];
        $complete=P::decodeJournal($op,[$a,$b,$ackA,$ackB]);
        P::assertAcknowledgedHistoryMembers($complete,$op,$local);
        Assert::same(true,true);
        P::assertAcknowledgedHistoryMembers($complete,$op,[18=>[$ackB['UUID_EVENT'],$b['UUID_EVENT']]]+$local);
        Assert::same(true,true);
        foreach ([
            [null,$op,$local],
            [P::decodeJournal($op,[$a,$b]),$op,$local],
            [$complete,str_repeat('f',64),$local],
            [$complete,$op,[]],
            [$complete,$op,[17=>[$a['UUID_EVENT']]]],
            [$complete,$op,[17=>[$a['UUID_EVENT'],$ackA['UUID_EVENT'],$ackA['UUID_EVENT']]]],
            [$complete,$op,[17=>[$a['UUID_EVENT'],$ackB['UUID_EVENT']]]],
            [$complete,$op,[19=>$local[17]]],
            [$complete,$op,[17=>[$a['UUID_EVENT'],$a['UUID_EVENT']]]],
        ] as [$state,$operation,$members]) {
            $failed=false;
            try {P::assertAcknowledgedHistoryMembers($state,$operation,$members);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
        foreach ([[$a,$ackA],[$a,$b,$ackA]] as $incomplete) {
            $failed=false;
            try {P::assertAcknowledgedHistoryMembers(P::decodeJournal($op,$incomplete),$op,$local);}
            catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }
}
