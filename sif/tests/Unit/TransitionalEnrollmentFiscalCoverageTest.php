<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentFiscalCoverage as Coverage;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentFiscalCoverageTest
{
    private const A='00000000-0000-4000-8000-000000000001';
    private const B='00000000-0000-4000-8000-000000000002';
    private const C='00000000-0000-4000-8000-000000000003';

    private static function doc(string $uuid,string $type,string $state,string $total,int $id):array
    {
        return ['UUID_FACTURA'=>$uuid,'TIPUS_FACTURA'=>$type,'ESTAT_FACTURA'=>$state,
            'SOURCE_CHANNEL'=>'INTRANET','EMESA_ABANS_COBRAMENT'=>0,'TOTAL'=>$total,
            'lines'=>[['ID'=>$id,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>21,'TOTAL'=>$total]]];
    }

    private static function link(string $parent,string $child,string $mode):array
    {
        return ['UUID_FACTURA_RECTIFICADA'=>$parent,'UUID_FACTURA_RECTIFICATIVA'=>$child,'MODE_RECTIFICACIO'=>$mode];
    }

    private static function receipt(?int $cents=null):array
    {
        return ['uuid_factura'=>self::A,'status'=>$cents===null?'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE':'ATTRIBUTED_CHARGE',
            'attributed_charge_cents'=>$cents];
    }

    public function testDifferenceArithmeticDoesNotBecomeFiscalAuthorizationOrMoney():void
    {
        $a=self::doc(self::A,'F1','RECTIFIED','100.00',1);
        $b=self::doc(self::B,'R1','ISSUED','-30.00',2);
        $links=[self::link(self::A,self::B,'I')];
        $r=Coverage::diagnose(21,[$b,$a],$links,[self::receipt(10000)]);
        Assert::same('REVIEW_FISCAL_COVERAGE',$r['status']);
        Assert::same(false,$r['executable']);
        Assert::same(null,$r['effective_fiscal_coverage_cents']);
        Assert::same('DIRECT_DIFFERENCE_ARITHMETIC_ONLY',$r['families'][0]['status']);
        Assert::same(7000,$r['families'][0]['document_arithmetic_cents']);
        Assert::same(null,$r['families'][0]['effective_fiscal_coverage_cents']);
        Assert::same(10000,$r['documents'][self::A]['attributed_original_charge_cents']);
        Assert::same(-3000,$r['documents'][self::B]['whole_document_cents']);
        Assert::same(null,$r['documents'][self::B]['attributed_original_charge_cents']);
        $b=self::doc(self::B,'R1','ISSUED','-100.00',2);
        Assert::same(0,Coverage::diagnose(21,[$a,$b],$links,[self::receipt(10000)])['families'][0]['document_arithmetic_cents']);
        $a=self::doc(self::A,'F1','ISSUED','100.00',1);
        $a['EMESA_ABANS_COBRAMENT']=1;
        $r=Coverage::diagnose(21,[$a],[],[self::receipt()]);
        Assert::same('DOCUMENT_ONLY',$r['families'][0]['status']);
        Assert::same(10000,$r['families'][0]['document_arithmetic_cents']);
        Assert::same(true,$r['documents'][self::A]['issued_before_payment']);
        Assert::same(null,$r['documents'][self::A]['attributed_original_charge_cents']);
    }

    public function testComplexOrSharedFamiliesStayInReview():void
    {
        $a=self::doc(self::A,'F1','RECTIFIED','100.00',1);
        $b=self::doc(self::B,'R1','ISSUED','-30.00',2);
        $c=self::doc(self::C,'R1','ISSUED','-10.00',3);
        $shared=$b;$shared['lines'][]=['ID'=>4,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>22,'TOTAL'=>'-10.00'];
        $shared['TOTAL']='-40.00';
        $historic=$a;$historic['SOURCE_CHANNEL']='MIGRACIO';
        foreach ([
            [[$a,$b],[self::link(self::A,self::B,'S')]],
            [[$a,$shared],[self::link(self::A,self::B,'I')]],
            [[$a,$b,$c],[self::link(self::A,self::B,'I'),self::link(self::B,self::C,'I')]],
            [[$a,$b,$c],[self::link(self::A,self::B,'I'),self::link(self::C,self::B,'I')]],
            [[$historic,$b],[self::link(self::A,self::B,'I')]],
            [[$a],[ ]],
            [[$a,$b],[self::link(self::A,self::B,'UNKNOWN')]],
            [[$a,$b],[self::link(self::A,self::B,'I'),self::link(self::B,self::A,'I')]],
            [[$a,self::doc(self::B,'R1','ISSUED','-101.00',2)],[self::link(self::A,self::B,'I')]],
        ] as [$docs,$links]) {
            $r=Coverage::diagnose(21,$docs,$links,[self::receipt()]);
            Assert::same('REVIEW_RECTIFICATION_STRUCTURE',$r['families'][0]['status']);
            Assert::same(null,$r['families'][0]['document_arithmetic_cents']);
            Assert::same(false,$r['executable']);
        }
        $r=Coverage::diagnose(21,[$a,$shared],[self::link(self::A,self::B,'I')],[self::receipt()]);
        Assert::same('PARTIAL_DIRECT_LINES',$r['documents'][self::B]['line_status']);
        Assert::same(-3000,$r['documents'][self::B]['direct_signed_line_cents']);
        Assert::same(null,$r['documents'][self::B]['whole_document_cents']);
    }

    public function testRejectIncompleteDuplicateOrUnrelatedInventory():void
    {
        $a=self::doc(self::A,'F1','RECTIFIED','100.00',1);
        $b=self::doc(self::B,'R1','ISSUED','-30.00',2);
        $link=self::link(self::A,self::B,'I');
        foreach ([
            [[$a],[$link],[self::receipt()]],
            [[$a,$b],[$link,$link],[self::receipt()]],
            [[$a,$a],[],[self::receipt()]],
            [[$a,$b],[],[self::receipt()]],
            [[$a,$b],[$link],[self::receipt(),self::receipt()]],
        ] as [$docs,$links,$receipts]) {
            $failed=false;
            try {Coverage::diagnose(21,$docs,$links,$receipts);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testSeparateInstallmentsAndExplicitDiscountsRemainDocumentary():void
    {
        $a=self::doc(self::A,'F1','RECTIFIED','75.50',1);
        $a['lines'][0]['TOTAL']='100.00';
        $a['lines'][]=['ID'=>4,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>21,'TOTAL'=>'-24.50'];
        $b=self::doc(self::B,'R1','ISSUED','-25.50',2);
        $c=self::doc(self::C,'F1','ISSUED','40.00',3);
        $cReceipt=['uuid_factura'=>self::C,'status'=>'ATTRIBUTED_CHARGE','attributed_charge_cents'=>4000];
        $links=[self::link(self::A,self::B,'I')];
        $r=Coverage::diagnose(21,[$c,$b,$a],$links,[$cReceipt,self::receipt(7550)]);
        Assert::same(2,count($r['families']));
        Assert::same(5000,$r['families'][0]['document_arithmetic_cents']);
        Assert::same(4000,$r['families'][1]['document_arithmetic_cents']);
        Assert::same(7550,$r['documents'][self::A]['whole_document_cents']);
        Assert::same(null,$r['effective_fiscal_coverage_cents']);
        Assert::same($r,Coverage::diagnose(21,[$a,$b,$c],$links,[self::receipt(7550),$cReceipt]));
        $bad=$a;$bad['TOTAL']='75.49';
        $r=Coverage::diagnose(21,[$bad,$b],$links,[self::receipt()]);
        Assert::same('REVIEW_DOCUMENT_TOTAL_MISMATCH',$r['documents'][self::A]['line_status']);
        Assert::same(null,$r['families'][0]['document_arithmetic_cents']);
        $r=Coverage::diagnose(21,[],[],[]);
        Assert::same([],$r['families']);
        Assert::same(null,$r['effective_fiscal_coverage_cents']);
        foreach ([
            ['uuid_factura'=>self::A,'status'=>'ATTRIBUTED_CHARGE','attributed_charge_cents'=>null],
            ['uuid_factura'=>self::A,'status'=>'REVIEW_RECEIPT_ATTRIBUTION','attributed_charge_cents'=>7550],
        ] as $receipt) {
            $failed=false;
            try {Coverage::diagnose(21,[$a,$b],$links,[$receipt]);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }
}
