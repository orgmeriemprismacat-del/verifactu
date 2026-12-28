<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptLegacyLedgerPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class SharedReceiptLegacyLedgerPolicyTest
{
    private const OP = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const PAY = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';

    private function input(): array
    {
        $allocations = [
            [
                'uuid_payment' => self::PAY, 'uuid_factura' => self::A,
                'amount' => '30.00', 'receipt_amount' => '50.00',
                'global_allocated' => '50.00',
                'status' => 'CONFIRMED', 'movement_type' => 'CHARGE',
            ],
            [
                'uuid_payment' => self::PAY, 'uuid_factura' => self::B,
                'amount' => '20.00', 'receipt_amount' => '50.00',
                'global_allocated' => '50.00',
                'status' => 'CONFIRMED', 'movement_type' => 'CHARGE',
            ],
        ];
        $lots = [
            [
                'uuid_payment' => self::PAY, 'uuid_factura' => self::A,
                'invoice_line_id' => 91, 'id_insc' => 501,
                'amount' => '30.00', 'movement_type' => 'EXTERNAL_ALLOCATION',
                'owner_evidence' => 'verified-movement-A',
                'owner_source_type' => 'GRUP',
                'fiscal_source_type' => 'INSCRIPCIO', 'fiscal_source_id' => 501,
                'line_operation' => self::OP, 'link_type' => 'MATERIALISED_AS',
            ],
            [
                'uuid_payment' => self::PAY, 'uuid_factura' => self::B,
                'invoice_line_id' => 92, 'id_insc' => 502,
                'amount' => '20.00', 'movement_type' => 'EXTERNAL_ALLOCATION',
                'owner_evidence' => 'verified-movement-B',
                'owner_source_type' => 'GRUP',
                'fiscal_source_type' => 'INSCRIPCIO', 'fiscal_source_id' => 502,
                'line_operation' => self::OP, 'link_type' => 'MATERIALISED_AS',
            ],
        ];
        return [$allocations, $lots, [
            501 => ['cap' => 12000, 'paid' => 0],
            502 => ['cap' => 8000, 'paid' => 0],
        ]];
    }

    public function testOneChargeTwoInvoicesAndTwoOwnersReconcilesExactly(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $result = (new SharedReceiptLegacyLedgerPolicy())->verify(
            self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
        );
        Assert::same(3000, $result['paid_by_enrollment'][501]);
        Assert::same(2000, $result['paid_by_enrollment'][502]);
        Assert::same(1, $result['payment_count']);
        Assert::same(2, $result['lot_count']);
    }

    public function testVerifiedTransferAdjustsMemberNetButNotOriginalReceipt(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $policy=new SharedReceiptLegacyLedgerPolicy();
        $result=$policy->verify(self::OP,self::PAY,'GRUP',$allocations,$lots,$enrollments,[],[],[501=>-700,502=>700]);
        Assert::same([501=>2300,502=>2700],$result['paid_by_enrollment']);
        Assert::same(1,$result['payment_count']);
        Assert::same(2,$result['lot_count']);
        foreach([[501=>-3001],[502=>6001],[999=>100]] as $bad){
            try{$policy->verify(self::OP,self::PAY,'GRUP',$allocations,$lots,$enrollments,[],[],$bad);}
            catch(SifException){continue;}
            Assert::fail('Unproven or out-of-cap net transfer accepted');
        }
    }

    public function testLegacyWriterInvokesFullLedgerCheckBeforeTouchingWeb(): void
    {
        $path = dirname(__DIR__, 2) . '/src/Service/SharedReceiptLegacyProjectionService.php';
        $source = file_get_contents($path);
        if (!is_string($source)) {
            Assert::fail('Cannot read the shared postcommit legacy projection source');
        }
        $guard = strpos($source, 'SharedReceiptLegacyLedgerPolicy())->verify(');
        $write = strpos($source, 'UPDATE inscripcions SET PAGAMENT = ?');
        Assert::same(true, $guard !== false && $write !== false && $guard < $write);
    }

    public function testDuplicateOriginalLotForOneEnrollmentIsRejected(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[0]['amount'] = '15.00';
        $lots[] = $lots[0];
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testMissingSecondInvoiceLotCannotProjectOnlyFirstThirtyEuros(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        array_pop($lots);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testPartialLotCannotProjectAnUnderpaidEnrollment(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[1]['amount'] = '19.99';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testOwnerProofForWrongCommercialSourceFailsClosed(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[1]['owner_source_type'] = 'PACK';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testMissingOriginalOwnerEvidenceFailsClosed(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[0]['owner_evidence'] = '';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testForeignFiscalLineAndWrongInscriptionCannotBeProjected(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[1]['line_operation'] = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
        [$allocations, $lots, $enrollments] = $this->input();
        $lots[1]['fiscal_source_id'] = 501;
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testCrossObligationAllocationIsNotSilentlyIncluded(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        foreach ($allocations as &$allocation) {
            $allocation['receipt_amount'] = '60.00';
            $allocation['global_allocated'] = '60.00';
        }
        unset($allocation);
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }

    public function testForeignReplayIdentityAndUnconfirmedPaymentFailClosed(): void
    {
        [$allocations, $lots, $enrollments] = $this->input();
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, 'dddddddd-dddd-4ddd-8ddd-dddddddddddd', 'GRUP',
                $allocations, $lots, $enrollments
            ), 409
        );
        $allocations[0]['status'] = 'PENDING';
        Assert::throws(SifException::class, fn () =>
            (new SharedReceiptLegacyLedgerPolicy())->verify(
                self::OP, self::PAY, 'GRUP', $allocations, $lots, $enrollments
            ), 409
        );
    }
}
