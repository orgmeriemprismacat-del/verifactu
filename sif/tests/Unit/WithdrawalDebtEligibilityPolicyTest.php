<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\WithdrawalDebtEligibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class WithdrawalDebtEligibilityPolicyTest
{
    private const INVOICE = '11111111-1111-4111-8111-111111111111';

    private function base(): array
    {
        return [
            'enrollment' => ['ID' => 501, 'IDPAG' => 950, 'ANY' => 2026,
                'MES' => '10', 'CURS' => 'ABC',
                'DATA_BAIXA' => '2026-10-12 10:00:00'],
            'invoices' => [[
                'UUID_FACTURA' => self::INVOICE,
                'TIPUS_SERIE' => 'A', 'TIPUS_FACTURA' => 'F1',
                'ESTAT_FACTURA' => 'ISSUED', 'HAS_RECTIFICATION' => 0,
                'TOTAL' => '180.00',
            ]],
            'lines' => [
                ['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '501',
                 'TOTAL' => '200.00', 'IMPORT_BASE' => '200.00', 'DESC_IMPORT' => '0.00'],
                ['SOURCE_TYPE' => null, 'SOURCE_ID' => null,
                 'TOTAL' => '-20.00', 'IMPORT_BASE' => '0.00', 'DESC_IMPORT' => '20.00'],
            ],
            'allocations' => [[
                'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
                'UUID_FACTURA' => self::INVOICE, 'IMPORT_ASSIGNAT' => '80.00',
                'PAYMENT_IMPORT' => '80.00', 'ESTAT' => 'CONFIRMED',
                'TIPUS_MOVIMENT' => 'CHARGE',
            ]],
            'movements' => [[
                'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
                'UUID_FACTURA' => self::INVOICE,
                'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
                'ID_INSC_ORIGEN' => null, 'ID_INSC_DESTI' => 501,
                'IMPORT' => '80.00',
            ]],
        ];
    }

    private function eligibility(array $data, bool $block = true, bool $credit = false,
        bool $unresolved = false): array
    {
        return (new WithdrawalDebtEligibilityPolicy())->evaluate(
            $data['enrollment'], $data['invoices'], $data['lines'],
            $data['allocations'], $data['movements'], $block, $credit, $unresolved
        );
    }

    public function testOriginalWithdrawalHasExactUnpaidCentsAfterRealCharge(): void
    {
        $result = $this->eligibility($this->base());
        Assert::same('100.00', $result['amount']);
        Assert::same(10000, $result['pending_cents']);
        Assert::same(self::INVOICE, $result['uuid_factura']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $result['fingerprint']);
    }

    public function testMissingOriginalPaymentLinkBlockDeniesNewAuthorization(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->eligibility($this->base(), false), 409);
    }

    public function testNoOriginalWithdrawalDateDeniesAuthorization(): void
    {
        $data = $this->base();
        $data['enrollment']['DATA_BAIXA'] = null;
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
    }

    public function testFullyPaidOriginalInvoiceCannotBeChargedAgain(): void
    {
        $data = $this->base();
        $data['allocations'][0]['IMPORT_ASSIGNAT'] = '180.00';
        $data['allocations'][0]['PAYMENT_IMPORT'] = '180.00';
        $data['movements'][0]['IMPORT'] = '180.00';
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
    }

    public function testRefundTransferAndCompensationAlwaysNeedReconciliation(): void
    {
        foreach (['REFUND_EXIT','INTERNAL_TRANSFER','COMPENSATION_ALLOCATION','REVERSAL'] as $type) {
            $data = $this->base();
            $data['movements'][0]['MOVEMENT_TYPE'] = $type;
            Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
        }
    }

    public function testRectifiedAndSharedInvoicesAreNotAutomaticallyPayable(): void
    {
        $rectified = $this->base();
        $rectified['invoices'][0]['HAS_RECTIFICATION'] = 1;
        Assert::throws(SifException::class, fn () => $this->eligibility($rectified), 409);
        $group = $this->base();
        $group['lines'][0]['SOURCE_ID'] = '502';
        Assert::throws(SifException::class, fn () => $this->eligibility($group), 409);
    }

    public function testIncompleteAllocationOrMissingOriginalFundLotFailsClosed(): void
    {
        $data = $this->base();
        $data['movements'] = [];
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
        $data = $this->base();
        $data['allocations'][0]['PAYMENT_IMPORT'] = '100.00';
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
    }

    public function testCreditOrUnresolvedIntentNeedsReviewBeforeNewPayment(): void
    {
        Assert::throws(SifException::class, fn () =>
            $this->eligibility($this->base(), true, true), 409);
        Assert::throws(SifException::class, fn () =>
            $this->eligibility($this->base(), true, false, true), 409);
    }

    public function testProductInlineDiscountIsRejectedBeforeBankAuthorization(): void
    {
        $data = $this->base();
        $data['lines'][0]['DESC_IMPORT'] = '10.00';
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
    }

    public function testDiscountWithNonzeroBaseIsRejectedBeforeBankAuthorization(): void
    {
        $data = $this->base();
        $data['lines'][1]['IMPORT_BASE'] = '5.00';
        Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
    }

    public function testOutstandingWithoutPriorChargeCanBePreparedButNotPaid(): void
    {
        $data = $this->base();
        $data['allocations'] = [];
        $data['movements'] = [];
        Assert::same('180.00', $this->eligibility($data)['amount']);
    }

    public function testChangingCourseOrWithdrawalRecordInvalidatesPreviewFingerprint(): void
    {
        $data = $this->base();
        $original = $this->eligibility($data)['fingerprint'];
        $data['enrollment']['CURS'] = 'XYZ';
        Assert::notSame($original, $this->eligibility($data)['fingerprint']);
        $data = $this->base();
        $data['enrollment']['DATA_BAIXA'] = '2026-10-13 10:00:00';
        Assert::notSame($original, $this->eligibility($data)['fingerprint']);
    }

    public function testSubcentAndFloatLikeMonetaryValuesCannotSlipThrough(): void
    {
        foreach (['1.001','1e3','200','180,00'] as $amount) {
            $data = $this->base();
            $data['invoices'][0]['TOTAL'] = $amount;
            Assert::throws(SifException::class, fn () => $this->eligibility($data), 409);
        }
    }
}
