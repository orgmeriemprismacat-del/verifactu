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
    private const UUID_PAYMENT = '55555555-5555-4555-8555-555555555555';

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
        $allocations = [['uuid_payment' => self::UUID_PAYMENT,
            'uuid_factura' => self::OLD_F1, 'amount' => '0.10']];
        foreach ($new as $part) {
            $allocations[] = [
                'uuid_payment' => self::UUID_PAYMENT,
                'uuid_factura' => $part['uuid_factura'], 'amount' => $part['amount'],
            ];
        }
        $payment = [
            'uuid_payment' => self::UUID_PAYMENT,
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
                'uuid_payment' => self::UUID_PAYMENT,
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

    public function testAllInvoiceAllocationsMustBelongToTheSameImmutableCharge(): void
    {
        [$plan, $new, $payment, $lots] = $this->scenario();
        PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $payment, $lots);
        Assert::same(self::UUID_PAYMENT, $payment['invoice_allocations'][0]['uuid_payment']);

        // Same DS_ORDER, IDPAG, amount and invoice totals do NOT authorize
        // treating an allocation made by another real payment as this CHARGE.
        $foreign = $payment;
        $foreign['invoice_allocations'][1]['uuid_payment'] =
            '66666666-6666-4666-8666-666666666666';
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $foreign, $lots), 409);

        $missing = $payment;
        unset($missing['invoice_allocations'][1]['uuid_payment']);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $missing, $lots), 422);

        $missingPayment = $payment;
        unset($missingPayment['uuid_payment']);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $plan, $new, $missingPayment, $lots), 422);

        $badPayment = $payment;
        $badPayment['uuid_payment'] = 'not-an-immutable-uuid';
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $badPayment, $lots), 422);

        $foreignLot = $lots;
        $foreignLot[1]['uuid_payment'] = '77777777-7777-4777-8777-777777777777';
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $payment, $foreignLot), 409);

        $missingLot = $lots;
        unset($missingLot[1]['uuid_payment']);
        Assert::throws(SifException::class, fn () =>
            PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $payment, $missingLot), 422);

        $lowercased = $payment;
        $lowercased['uuid_payment'] = strtoupper(self::UUID_PAYMENT);
        PackMultiRecipientAtomicResultGuard::assertMatches($plan, $new, $lowercased, $lots);
    }

    public function testChargeIdentityAndMultiplicityCannotBeCoerced(): void
    {
        [$plan, $invoices, $payment, $lots] = $this->scenario();
        foreach ([true, '1', 1.0, '01', 2, 0, null] as $invalid) {
            $changed = $plan;
            $changed['required_charge_count'] = $invalid;
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientAtomicResultGuard::assertMatches(
                    $changed, $invoices, $payment, $lots
                ), 422);
        }
        foreach (['940junk', '0940', 940.0, true, false,
            ['940'], null, '9223372036854775808'] as $invalid) {
            $changed = $payment;
            $changed['idpag'] = $invalid;
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientAtomicResultGuard::assertMatches(
                    $plan, $invoices, $changed, $lots
                ), 409);
        }
        // A PDO fetch may return a canonical decimal text IDPAG; this is
        // never treated as an alias for "0940" or a binary floating value.
        $asText = $payment;
        $asText['idpag'] = '940';
        PackMultiRecipientAtomicResultGuard::assertMatches(
            $plan, $invoices, $asText, $lots
        );

        $invalidCurrency = $plan;
        $invalidCurrency['currency'] = 'USD';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $invalidCurrency, $invoices, $payment, $lots
            ), 422);
        $invalidOperation = $plan;
        $invalidOperation['uuid_operation'] = ['forged'];
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $invalidOperation, $invoices, $payment, $lots
            ), 422);
        $foreignOperation = $plan;
        $foreignOperation['uuid_operation'] = '99999999-9999-4999-8999-999999999999';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $foreignOperation, $invoices, $payment, $lots
            ), 422);
        $invalidOrder = $plan;
        $invalidOrder['ds_order'] = '123456789012junk';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $invalidOrder, $invoices, $payment, $lots
            ), 422);
    }

    public function testZeroCentFiscalPartitionsAndFundsCannotPass(): void
    {
        [$plan, $invoices, $payment, $lots] = $this->scenario();
        $prior = $plan;
        $prior['existing_invoice_allocations'][0]['amount'] = '0.00';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $prior, $invoices, $payment, $lots
            ), 422);

        $newPart = $plan;
        $newPart['new_invoice_partitions'][0]['amount'] = '0.00';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $newPart, $invoices, $payment, $lots
            ), 422);

        $realAllocation = $payment;
        $realAllocation['invoice_allocations'][0]['amount'] = '0.00';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $plan, $invoices, $realAllocation, $lots
            ), 409);

        $plannedLot = $plan;
        $plannedLot['enrollment_allocations'][0]['amount'] = '0.00';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $plannedLot, $invoices, $payment, $lots
            ), 422);

        $realLot = $lots;
        $realLot[0]['amount'] = '0.00';
        Assert::throws(SifException::class, fn() =>
            PackMultiRecipientAtomicResultGuard::assertMatches(
                $plan, $invoices, $payment, $realLot
            ), 409);
    }

    public function testLotUuidAndNewF1IdempotencyKeyCannotBeForged(): void
    {
        [$plan, $invoices, $payment, $lots] = $this->scenario();
        foreach (['SIF|PACK|MULTI|junk', 'SIF|PACK|MULTI|'
            . str_repeat('G', 64), 'SIF|PACK|MULTI|' . str_repeat('a', 64),
            '', true, ['SIF']] as $badKey) {
            $bad = $plan;
            $bad['new_invoice_partitions'][0]['invoice_idempotency_key'] = $badKey;
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientAtomicResultGuard::assertMatches(
                    $bad, $invoices, $payment, $lots
                ), 422);
        }
        foreach ([null, ['x'], 'not-a-uuid'] as $uuid) {
            $badPlan = $plan;
            $badPlan['enrollment_allocations'][0]['uuid_line'] = $uuid;
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientAtomicResultGuard::assertMatches(
                    $badPlan, $invoices, $payment, $lots
                ), 422);
            $badActual = $lots;
            $badActual[0]['uuid_line'] = $uuid;
            Assert::throws(SifException::class, fn() =>
                PackMultiRecipientAtomicResultGuard::assertMatches(
                    $plan, $invoices, $payment, $badActual
                ), 422);
        }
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
