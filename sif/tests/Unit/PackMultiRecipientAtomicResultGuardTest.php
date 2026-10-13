<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackMultiRecipientAtomicResultGuard;
use Prisma\Sif\Service\PackMultiRecipientReceiptPartitionPlanner;
use Prisma\Sif\Tests\Support\Assert;

final class PackMultiRecipientAtomicResultGuardTest
{
    private const OP = '11111111-1111-4111-8111-111111111111';
    private const OLD_F1 = '22222222-2222-4222-8222-222222222222';
    private const NEW_A = '33333333-3333-4333-8333-333333333333';
    private const NEW_B = '44444444-4444-4444-8444-444444444444';

    private function scenario(): array
    {
        $rows = [
            ['id_insc' => 703, 'uuid_line' => 'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:B12345678', 'invoice_uuid' => null,
                'invoice_state' => 'NOT_ISSUED', 'issue_order' => null,
                'pending_amount' => '0.30', 'coverage_status' => 'LOCKED_RECONCILED'],
            ['id_insc' => 701, 'uuid_line' => 'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:12345678Z', 'invoice_uuid' => self::OLD_F1,
                'invoice_state' => 'ISSUED_F1_UNRECTIFIED', 'issue_order' => 18,
                'pending_amount' => '0.10', 'coverage_status' => 'LOCKED_RECONCILED'],
            ['id_insc' => 702, 'uuid_line' => 'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'recipient_key' => 'NIF:12345678Z', 'invoice_uuid' => null,
                'invoice_state' => 'NOT_ISSUED', 'issue_order' => null,
                'pending_amount' => '0.30', 'coverage_status' => 'LOCKED_RECONCILED'],
        ];
        $plan = PackMultiRecipientReceiptPartitionPlanner::plan(
            self::OP, 940, '123456789012', '0.70', $rows
        );
        $new = [];
        foreach ($plan['new_invoice_partitions'] as $index => $part) {
            $new[] = [
                'invoice_idempotency_key' => $part['invoice_idempotency_key'],
                'uuid_factura' => $index === 0 ? self::NEW_A : self::NEW_B,
                'recipient_key' => $part['recipient_key'],
                'amount' => $part['amount'],
                'invoice_status' => 'ISSUED_F1_UNRECTIFIED',
            ];
        }
        $allocations = [['uuid_factura' => self::OLD_F1, 'amount' => '0.10']];
        foreach ($new as $part) {
            $allocations[] = ['uuid_factura' => $part['uuid_factura'], 'amount' => $part['amount']];
        }
        $payment = [
            'ds_order' => '123456789012', 'idpag' => 940,
            'movement_type' => 'CHARGE', 'status' => 'CONFIRMED',
            'source_channel' => 'REDSYS', 'amount' => '0.70',
            'invoice_allocations' => $allocations,
        ];
        $lots = [];
        foreach ($plan['enrollment_allocations'] as $attribution) {
            $recipient = $attribution['recipient_key'];
            $uuid = $attribution['invoice_uuid'] ?? null;
            if ($uuid === null) {
                foreach ($new as $part) {
                    if ($part['recipient_key'] === $recipient) {
                        $uuid = $part['uuid_factura'];
                        break;
                    }
                }
            }
            $lots[] = [
                'id_insc' => $attribution['id_insc'],
                'uuid_line' => $attribution['uuid_line'],
                'uuid_factura' => $uuid, 'amount' => $attribution['amount'],
                'movement_type' => 'EXTERNAL_ALLOCATION',
                'verified_source' => 'SIF_IMMUTABLE_ORIGIN',
            ];
        }
        return [$plan, $new, $payment, $lots];
    }

    public function testOneChargeAndAllF1AndEnrollmentLotsMatch(): void
    {
        [$plan, $new, $payment, $lots] = $this->scenario();
        PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $payment, $lots);
        Assert::same(3, count($payment['invoice_allocations']));
        Assert::same(3, count($lots));
    }

    public function testMissingSecondF1Aborts(): void
    {
        [$p, $n, $payment, $lots] = $this->scenario();
        array_pop($n);
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
    }

    public function testWrongReceiptAndInvoiceAmountsAbort(): void
    {
        [$p, $n, $payment, $lots] = $this->scenario();
        $payment['amount'] = '0.71';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
        [$p, $n, $payment, $lots] = $this->scenario();
        $payment['invoice_allocations'][1]['amount'] = '0.29';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
    }

    public function testDuplicateInvoiceOrFundLotAborts(): void
    {
        [$p, $n, $payment, $lots] = $this->scenario();
        $payment['invoice_allocations'][] = $payment['invoice_allocations'][0];
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
        [$p, $n, $payment, $lots] = $this->scenario();
        $lots[] = $lots[0];
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
    }

    public function testUnverifiedOwnerAndMissingLotAbort(): void
    {
        [$p, $n, $payment, $lots] = $this->scenario();
        $lots[0]['verified_source'] = 'UNTRUSTED_BROWSER';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
        [$p, $n, $payment, $lots] = $this->scenario();
        array_pop($lots);
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches($p, $n, $payment, $lots), 409);
    }
}
