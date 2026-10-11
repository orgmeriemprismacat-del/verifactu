<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCoveredInvoicePaymentContract;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysCoveredInvoicePaymentContractTest
{
    private const ORDER = '12345678ABCD';
    private const INVOICE = '11111111-1111-4111-8111-111111111111';

    private function snapshot(): array
    {
        return ['inscription' => ['ID' => 700, 'IDPAG' => 710, 'A_PAGAR' => '100.00'],
            'payment' => ['amount' => '25.00']];
    }

    private function invoicePayload(): array
    {
        return ['payment' => [
            'ds_order' => self::ORDER,
            'amount' => '25.00',
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'movement_date' => '2026-10-11 12:00:00',
            'provider_ref' => self::ORDER,
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:'.self::ORDER,
            'idpag' => 710,
        ]];
    }

    public function testAcceptsPartialChargeAgainstExistingFullValueInvoice(): void
    {
        $result = (new RedsysCoveredInvoicePaymentContract())->build(
            $this->invoicePayload(), self::INVOICE, self::ORDER, $this->snapshot());
        Assert::same('25.00', $result['amount']);
        Assert::same('PAYMENT|REDSYS|ORDER:'.self::ORDER, $result['idempotency_key']);
        Assert::same(self::ORDER, $result['provider_ref']);
        Assert::same(self::ORDER, $result['ds_order']);
        Assert::same(710, $result['idpag']);
        Assert::same('CHARGE', $result['movement_type']);
        Assert::same('REDSYS', $result['source_channel']);
        Assert::same(self::INVOICE, $result['allocations'][0]['uuid_factura']);
        Assert::same('25.00', $result['allocations'][0]['amount']);
    }

    public function testRejectsOtherOrderOrOtherProviderReference(): void
    {
        $builder = new RedsysCoveredInvoicePaymentContract();
        $payload = $this->invoicePayload();
        $payload['payment']['ds_order'] = '12345678ABCE';
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 409);
        $payload = $this->invoicePayload();
        $payload['payment']['provider_ref'] = '12345678ABCE';
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 409);
    }

    public function testRejectsKeyMismatchAndWrongIdpag(): void
    {
        $builder = new RedsysCoveredInvoicePaymentContract();
        $payload = $this->invoicePayload();
        $payload['payment']['idempotency_key'] = 'NEW-RANDOM-KEY';
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 409);
        $payload = $this->invoicePayload();
        $payload['payment']['idpag'] = 711;
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 409);
    }

    public function testRejectsWrongMovementMethodOrChannel(): void
    {
        $builder = new RedsysCoveredInvoicePaymentContract();
        foreach (['movement_type'=>'REFUND', 'method'=>'MANUAL', 'source_channel'=>'INTRANET'] as $field=>$bad) {
            $payload = $this->invoicePayload();
            $payload['payment'][$field] = $bad;
            Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 409);
        }
    }

    public function testRejectsSnapshotMismatchAndMissingMovementDate(): void
    {
        $builder = new RedsysCoveredInvoicePaymentContract();
        $snapshot = $this->snapshot();
        $snapshot['payment']['amount'] = '30.00';
        Assert::throws(SifException::class, fn()=> $builder->build($this->invoicePayload(), self::INVOICE, self::ORDER, $snapshot), 409);
        $payload = $this->invoicePayload();
        unset($payload['payment']['movement_date']);
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 422);
    }

    public function testRejectsSubCentInputsWithoutSilentRounding(): void
    {
        $builder = new RedsysCoveredInvoicePaymentContract();
        $payload = $this->invoicePayload();
        $payload['payment']['amount'] = '25.001';
        Assert::throws(SifException::class, fn()=> $builder->build($payload, self::INVOICE, self::ORDER, $this->snapshot()), 422);
    }
}
