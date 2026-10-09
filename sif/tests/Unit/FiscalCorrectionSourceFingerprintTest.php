<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalCorrectionSourceFingerprintTest
{
    public function testIgnoresMutableLifecycleStates(): void
    {
        $service = new FiscalCorrectionSourceFingerprint();
        $invoice = $this->invoice();
        $record = $this->record();

        $first = $service->calculate($invoice, $record);

        $invoice['ESTAT_FACTURA'] = 'RECTIFIED';
        $invoice['ESTAT_AEAT'] = 'ACCEPTED';
        $record['ESTAT_AEAT'] = 'ACCEPTED';

        $second = $service->calculate($invoice, $record);

        Assert::same($first, $second);
    }

    public function testChangesWhenStableFiscalInvoiceDataChanges(): void
    {
        $service = new FiscalCorrectionSourceFingerprint();
        $invoice = $this->invoice();
        $record = $this->record();

        $first = $service->calculate($invoice, $record);
        $invoice['BILLING_NIF_CIF'] = 'B76543210';
        $second = $service->calculate($invoice, $record);

        if (hash_equals($first, $second)) {
            Assert::fail('Fiscal source fingerprint must change with stable invoice data');
        }
    }

    public function testChangesWhenImmutableFiscalPayloadChanges(): void
    {
        $service = new FiscalCorrectionSourceFingerprint();
        $invoice = $this->invoice();
        $record = $this->record();

        $first = $service->calculate($invoice, $record);
        $record['PAYLOAD_JSON'] = '{"aeat":{"type":"RegistroAlta","record":{"TipoFactura":"F2"}}}';
        $second = $service->calculate($invoice, $record);

        if (hash_equals($first, $second)) {
            Assert::fail('Fiscal source fingerprint must change with fiscal payload');
        }
    }

    public function testRejectsMissingFiscalRecordHash(): void
    {
        $record = $this->record();
        $record['HASH_FACT'] = '';

        Assert::throws(
            SifException::class,
            fn () => (new FiscalCorrectionSourceFingerprint())->calculate(
                $this->invoice(),
                $record
            ),
            409
        );
    }

    private function invoice(): array
    {
        return [
            'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
            'NUM_VISIBLE' => 'A2026/000001',
            'TIPUS_SERIE' => 'A',
            'ANY_FACT' => 2026,
            'NUM_SEQ' => 1,
            'TIPUS_FACTURA' => 'F1',
            'DATA_EMISSIO' => '2026-10-08 12:00:00',
            'DATA_OPERACIO' => '2026-10-08 12:00:00',
            'EMESA_ABANS_COBRAMENT' => 0,
            'E_FACT' => 0,
            'BILLING_NOM_RAO' => 'Client prova',
            'BILLING_NIF_CIF' => 'B12345678',
            'BILLING_ADRECA' => 'Carrer prova 1',
            'BILLING_CP' => '08001',
            'BILLING_POBLACIO' => 'Barcelona',
            'BILLING_PROVINCIA' => 'Barcelona',
            'BILLING_PAIS' => 'ES',
            'BILLING_EMAIL' => 'client@example.test',
            'IMPORT_BASE' => '100.00',
            'BASE_IMPOSABLE' => '100.00',
            'IVA_REGIM' => 'EXEMPT',
            'IVA_PCT' => '0.00',
            'IVA_IMPORT' => '0.00',
            'CAUSA_EXEMPCIO_NO_SUBJECTA' => 'E1',
            'TOTAL' => '100.00',
            'ESTAT_FACTURA' => 'ISSUED',
            'ESTAT_AEAT' => 'PENDING',
        ];
    }

    private function record(): array
    {
        return [
            'FISCAL_ORDER' => 1,
            'TIPUS_REGISTRE' => 'ALTA',
            'HASH_FACT' => str_repeat('a', 64),
            'PAYLOAD_JSON' => '{"aeat":{"type":"RegistroAlta","record":{"TipoFactura":"F1"}}}',
            'ESTAT_AEAT' => 'PENDING',
        ];
    }
}
