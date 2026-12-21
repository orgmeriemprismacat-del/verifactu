<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot as Snapshot;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentFundSnapshotTest
{
    public function testCurrentInvoiceScopeIsNotTheOriginalReceiptInvoice():void
    {
        $a='00000000-0000-4000-8000-000000000001';
        $b='00000000-0000-4000-8000-000000000002';
        $c='00000000-0000-4000-8000-000000000003';
        $charge=['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_FACTURA'=>$a];
        $first=['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','SOURCE_UUID_FACTURA'=>$a,'DESTINATION_UUID_FACTURA'=>$b];
        $second=['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','SOURCE_UUID_FACTURA'=>$b,'DESTINATION_UUID_FACTURA'=>$c];
        $unscoped=['MOVEMENT_TYPE'=>'INTERNAL_TRANSFER'];
        Assert::same($a,Snapshot::currentInvoiceScope($charge));
        Assert::same($b,Snapshot::currentInvoiceScope($first));
        Assert::same($c,Snapshot::currentInvoiceScope($second));
        Assert::same(null,Snapshot::currentInvoiceScope($unscoped));
        Snapshot::assertScopedParent($first,$charge);
        Snapshot::assertScopedParent($second,$first);
        Snapshot::assertScopedParent($unscoped,$first);
        foreach ([
            [$second,$charge],[$second,$unscoped],
            [['SOURCE_UUID_FACTURA'=>$a]+$unscoped,$charge],
            [['DESTINATION_UUID_FACTURA'=>$b]+$unscoped,$charge],
            [['SOURCE_UUID_FACTURA'=>'invalid']+$first,$charge],
            [$first,['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_FACTURA'=>'invalid']],
            [$charge,$first],
        ] as [$consumer,$parent]) {
            $failed=false;
            try {Snapshot::assertScopedParent($consumer,$parent);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testDocumentNetIsNotEffectiveFiscalCoverageOrMoney():void
    {
        $line=['ID'=>'15','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'21','TOTAL'=>'75.50'];
        $ok=Snapshot::documentLineDiagnostic($line,21);
        Assert::same('DIRECT_DOCUMENT_NET',$ok['document_line_status']);
        Assert::same(7550,$ok['document_line_net_cents']);
        Assert::same(15,$ok['document_line_id']);
        Assert::same('REVIEW_FISCAL_COVERAGE',$ok['effective_fiscal_coverage_status']);
        foreach ([null,['SOURCE_ID'=>22]+$line,['SOURCE_TYPE'=>'PACK']+$line,
            ['TOTAL'=>'0.00']+$line,['TOTAL'=>'invalid']+$line,['ID'=>'015']+$line,
            ['ID'=>false]+$line] as $invalid) {
            $r=Snapshot::documentLineDiagnostic($invalid,21);
            Assert::same('REVIEW_DOCUMENT_LINE',$r['document_line_status']);
            Assert::same(null,$r['document_line_net_cents']);
            Assert::same('REVIEW_FISCAL_COVERAGE',$r['effective_fiscal_coverage_status']);
        }
    }

    public function testInvoiceReceiptDiagnosticNeverInfersMoneyFromInvoice():void
    {
        $class=\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::class;
        foreach ([
            [false,true,false,false,'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'],
            [true,true,false,false,'REVIEW_HISTORICAL_NO_CONFIRMED_CHARGE'],
            [true,false,false,false,'REVIEW_HISTORICAL_NO_CONFIRMED_CHARGE'],
            [false,false,false,false,'REVIEW_NO_CONFIRMED_CHARGE'],
            [true,false,true,false,'REVIEW_RECEIPT_ATTRIBUTION'],
            [false,true,true,false,'REVIEW_RECEIPT_ATTRIBUTION'],
            [true,false,true,true,'ATTRIBUTED_CHARGE'],
            [false,true,true,true,'ATTRIBUTED_CHARGE'],
        ] as [$historic,$before,$charge,$attributed,$expected]) {
            \Prisma\Sif\Tests\Support\Assert::same($expected,
                $class::invoiceReceiptStatus($historic,$before,$charge,$attributed));
        }
        $failed=false;
        try {$class::invoiceReceiptStatus(false,true,false,true);} catch (\DomainException) {$failed=true;}
        \Prisma\Sif\Tests\Support\Assert::same(true,$failed);
    }

    public function testSeparateConfirmedFractionsAndPartialConsumption(): void
    {
        $credits=['A'=>6000,'B'=>6000];
        $debits=['T'=>2500,'R'=>1000];
        $links=[
            ['source'=>'A','debit'=>'T','cents'=>2500],
            ['source'=>'B','debit'=>'R','cents'=>1000],
        ];
        Assert::same(['A'=>3500,'B'=>5000],Snapshot::residualLots($credits,$debits,$links,8500));
    }

    public function testOneDebitAcrossMultipleReceipts(): void
    {
        Assert::same(['B'=>4000],Snapshot::residualLots(
            ['A'=>6000,'B'=>6000],['T'=>8000],[
                ['source'=>'A','debit'=>'T','cents'=>6000],
                ['source'=>'B','debit'=>'T','cents'=>2000],
            ],4000
        ));
    }

    public function testNoReceiptsEvenIfInvoiceWasIssued(): void
    {
        Assert::same([],Snapshot::residualLots([],[],[],0));
    }

    public function testOwnershipProofMustCoverEachLotAndExactDestination(): void
    {
        $lots=['A'=>1000,'B'=>2000];
        $proof=['verified_lots'=>['A'=>true,'B'=>true],'verified_destination_enrollment_id'=>17];
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$proof,17));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$proof,18));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,['verified_lots'=>['A'=>true]],null));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,['verified_lots'=>['A'=>true,'B'=>1]],null));
    }

    public function testOwnershipSnapshotDoesNotInferConsentOrAcceptIncompleteEvidence(): void
    {
        $lots=['A'=>1000,'B'=>2000];
        $proof=['verified_lots'=>['A'=>true,'B'=>true],'verified_destination_enrollment_id'=>17];
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$proof,17));
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$proof+['consent_verified'=>false],17));
        foreach ([
            ['verified_lots'=>['A'=>true,'B'=>false]],
            ['verified_lots'=>['A'=>true]],
            ['verified_lots'=>['A'=>true,'B'=>'true']],
            ['verified_lots'=>['A'=>true,'C'=>true]],
            ['verified_lots'=>null],
            ['verified_destination_enrollment_id'=>null],
            ['verified_destination_enrollment_id'=>'17'],
            ['verified_destination_enrollment_id'=>18],
        ] as $change) {
            Assert::same(false,Snapshot::ownerEvidenceMatches(
                $lots,array_replace($proof,$change)+['consent_verified'=>true],17
            ));
        }
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,['consent_verified'=>true],17));
    }

    public function testReceiptRootRequiresExactCompleteAncestry(): void
    {
        $root=['root_movement_uuid'=>'00000000-0000-4000-8000-000000000001',
            'uuid_payment'=>'physical-payment-A','root_enrollment_id'=>17];
        $first=Snapshot::singleReceiptRoot(6000,[['cents'=>6000,'root'=>$root]]);
        $second=Snapshot::singleReceiptRoot(3000,[['cents'=>1000,'root'=>$first],['cents'=>2000,'root'=>$first]]);
        Assert::same($root,$second);
        $other=$root;
        $other['root_movement_uuid']='00000000-0000-4000-8000-000000000002';
        foreach ([
            [],
            [['cents'=>2999,'root'=>$root]],
            [['cents'=>3001,'root'=>$root]],
            [['cents'=>3000,'root'=>[]]],
            [['cents'=>1000,'root'=>$root],['cents'=>2000,'root'=>$other]],
            [['cents'=>0,'root'=>$root],['cents'=>3000,'root'=>$root]],
        ] as $edges) {
            $failed=false;
            try { Snapshot::singleReceiptRoot(3000,$edges); }
            catch (\DomainException) { $failed=true; }
            Assert::same(true,$failed);
        }
    }

    public function testInconsistentProvenanceNeverMakesFundsAvailable(): void
    {
        $cases=[
            [['A'=>6000],['T'=>2000],[],4000],
            [['A'=>6000],['T'=>2000],[['source'=>'B','debit'=>'T','cents'=>2000]],4000],
            [['A'=>6000],[],[['source'=>'A','debit'=>'R','cents'=>2000]],4000],
            [['A'=>6000],['T'=>7000],[['source'=>'A','debit'=>'T','cents'=>7000]],0],
            [['A'=>6000],['T'=>2000],[['source'=>'A','debit'=>'T','cents'=>1000],
                ['source'=>'A','debit'=>'T','cents'=>1000]],4000],
            [['A'=>6000],[],[],5999],
            [['A'=>-1],[],[],0],
            [['A'=>PHP_INT_MAX,'B'=>1],[],[],PHP_INT_MAX],
        ];
        foreach ($cases as [$credits,$debits,$links,$ledger]) {
            $failed=false;
            try {
                Snapshot::residualLots($credits,$debits,$links,$ledger);
            } catch (\DomainException) {
                $failed=true;
            }
            Assert::same(true,$failed);
        }
    }

    public function testMonetaryCategoriesSeparateRefundsFromOtherExits():void
    {
        $ids=array_map(static fn(int $i):string=>sprintf('00000000-0000-4000-8000-%012d',$i),range(1,6));
        [$a,$b,$c,$d,$e,$f]=$ids;
        $credits=[$a=>10000,$b=>2000];$debits=[$c=>1500,$d=>3000,$e=>1000,$f=>500];
        $types=[$a=>'EXTERNAL_ALLOCATION',$b=>'INTERNAL_TRANSFER',$c=>'INTERNAL_TRANSFER',
            $d=>'REFUND_EXIT',$e=>'CREDIT_CREATE',$f=>'NON_RETURN_EXIT'];
        $r=Snapshot::movementDiagnostic($credits,$debits,$types,6000);
        Assert::same(10000,$r['direct_allocation_cents']);
        Assert::same(2000,$r['incoming_transfer_cents']);
        Assert::same(1500,$r['outgoing_transfer_cents']);
        Assert::same(3000,$r['registered_refund_exit_cents']);
        Assert::same(1000,$r['credit_create_exit_cents']);
        Assert::same(500,$r['non_return_exit_cents']);
        Assert::same(6000,$r['ledger_residual_cents']);
        Assert::same(null,$r['external_refund_confirmed_cents']);
        Assert::same(null,$r['effective_fiscal_coverage_cents']);
        Assert::same(false,$r['executable']);
        Assert::same(0,Snapshot::movementDiagnostic([],[],[],0)['registered_refund_exit_cents']);
        Assert::same(null,Snapshot::movementDiagnostic([],[],[],0)['external_refund_confirmed_cents']);
        foreach ([
            [$credits,$debits,$types,6001],
            [$credits,$debits,[$d=>'INTERNAL_TRANSFER']+array_diff_key($types,[$f=>true]),6000],
            [$credits,$debits,[$a=>'REFUND_EXIT']+$types,6000],
            [$credits,$debits,[$d=>'EXTERNAL_ALLOCATION']+$types,6000],
            [$credits,$debits,[$d=>'COMPENSATION_ALLOCATION']+$types,6000],
            [$credits,$debits,$types+['extra'=>'REFUND_EXIT'],6000],
            [$credits,[$a=>10000]+$debits,$types,0],
            [[$a=>PHP_INT_MAX,$b=>1],[],[$a=>'EXTERNAL_ALLOCATION',$b=>'INTERNAL_TRANSFER'],0],
        ] as [$cr,$dr,$t,$ledger]) {
            $failed=false;
            try {Snapshot::movementDiagnostic($cr,$dr,$t,$ledger);} catch (\DomainException) {$failed=true;}
            Assert::same(true,$failed);
        }
    }

    public function testExplicitOwnershipPolicyCannotBeInferredFromProof():void
    {
        $lots=['A'=>100];
        $proof=['verified_lots'=>['A'=>true],'verified_destination_enrollment_id'=>17];
        $authorization=$proof+['course_change_authorization'=>[
            'operation'=>'COURSE_CHANGE','uuid_event'=>'00000000-0000-4000-8000-000000000001',
            'uuid_operation'=>'00000000-0000-4000-8000-000000000002',
            'authorization_ref'=>'uc071:approval','source_enrollment_id'=>16,'source_idpag'=>160,
            'destination_enrollment_id'=>17,'destination_idpag'=>170]];
        $review=$proof+['ownership_review_only'=>true];
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$proof,17));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$proof,17,'COURSE_CHANGE'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$proof,17,'COURSE_CHANGE_REVIEW'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$authorization,17));
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$authorization,17,'COURSE_CHANGE'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$authorization,18,'COURSE_CHANGE'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$authorization,17,'COURSE_CHANGE_REVIEW'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$review,17));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$review,17,'COURSE_CHANGE'));
        Assert::same(true,Snapshot::ownerEvidenceMatches($lots,$review,17,'COURSE_CHANGE_REVIEW'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$review,17,'unknown'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$authorization+$review,17,'COURSE_CHANGE'));
        Assert::same(false,Snapshot::ownerEvidenceMatches($lots,$authorization+$review,17,'COURSE_CHANGE_REVIEW'));
    }
}
