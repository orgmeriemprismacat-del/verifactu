<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordTransitionValidator;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;

final class AeatCorrectionPolicyTest
{
    public function testSubsanationSeparatesRejectedFromMissingRemoteRecord(): void
    {
        $factory = new RecordFactory();
        $original = $this->officialSnapshot($factory);
        $fields = $original['record'];
        $fields['DescripcionOperacion'] = 'Operacio corregida';

        $normal = $factory->correct(
            $original,
            $fields,
            $original,
            'SUBSANACION',
            new \DateTimeImmutable('2026-10-04T18:00:01+02:00')
        );
        $rejected = $factory->correct(
            $original,
            $fields,
            $original,
            'RECHAZO_PREVIO',
            new \DateTimeImmutable('2026-10-04T18:00:02+02:00')
        );
        $missing = $factory->correct(
            $original,
            $fields,
            $original,
            'SIN_REGISTRO_PREVIO',
            new \DateTimeImmutable('2026-10-04T18:00:03+02:00')
        );
        $rejectedSubsanation = $factory->correct(
            $original,
            $fields,
            $original,
            'SUBSANACION_RECHAZADA',
            new \DateTimeImmutable('2026-10-04T18:00:04+02:00')
        );

        Assert::same('S', $normal['record']['Subsanacion']);
        Assert::same('N', $normal['record']['RechazoPrevio']);
        Assert::same('S', $rejected['record']['RechazoPrevio']);
        Assert::same('X', $missing['record']['RechazoPrevio']);
        Assert::same('S', $rejectedSubsanation['record']['RechazoPrevio']);
    }

    public function testTransitionPolicyRequiresKnownRemoteStateBeforeCorrection(): void
    {
        $validator = new FiscalRecordTransitionValidator();
        $invoice = ['ESTAT_FACTURA' => 'ISSUED'];
        $base = [
            'TIPUS_REGISTRE' => 'ALTA',
            'ESTAT_AEAT' => 'PENDING',
            'QUEUE_STATUS' => 'PENDING',
            'QUEUE_ATTEMPTS' => 0,
        ];

        $validator->validate($invoice, $base, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
        ]);

        $review = $base;
        $review['QUEUE_STATUS'] = 'REVIEW';
        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $review, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
        ]), 409);

        $attempted = $base;
        $attempted['QUEUE_ATTEMPTS'] = 1;
        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $attempted, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
        ]), 409);

        $rejected = $base;
        $rejected['ESTAT_AEAT'] = 'REJECTED';
        $rejected['QUEUE_STATUS'] = 'SENT';
        $rejected['QUEUE_ATTEMPTS'] = 1;
        $validator->validate($invoice, $rejected, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'RECHAZO_PREVIO',
        ]);

        $acceptedWithErrors = $rejected;
        $acceptedWithErrors['ESTAT_AEAT'] = 'ACCEPTED_WITH_ERRORS';
        $validator->validate($invoice, $acceptedWithErrors, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SUBSANACION',
        ]);

        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $rejected, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SUBSANACION',
        ]), 409);
    }

    public function testF3IsAnExplicitFunctionalExclusion(): void
    {
        $payload = Fixtures::invoicePayload([
            'type' => 'F3',
            'series' => 'A',
            'idempotency_key' => 'TEST|F3|OUT-OF-SCOPE',
        ]);

        $exception = Assert::throws(
            SifException::class,
            fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::stringContainsString('F3', $exception->getMessage());
        Assert::stringContainsString('outside', $exception->getMessage());
    }

    private function officialSnapshot(RecordFactory $factory): array
    {
        return $factory->freeze(
            'RegistroAlta',
            [
                'ObligadoEmision' => [
                    'NombreRazon' => 'Associacio PrisMa',
                    'NIF' => 'G17881988',
                ],
            ],
            [
                'IDFactura' => [
                    'IDEmisorFactura' => 'G17881988',
                    'NumSerieFactura' => 'A2026/000001',
                    'FechaExpedicionFactura' => '04-10-2026',
                ],
                'NombreRazonEmisor' => 'Associacio PrisMa',
                'TipoFactura' => 'F1',
                'DescripcionOperacion' => 'Curs formatiu',
                'Destinatarios' => [
                    'IDDestinatario' => [[
                        'NombreRazon' => 'Client Exemple',
                        'NIF' => '12345678Z',
                    ]],
                ],
                'Desglose' => [
                    'DetalleDesglose' => [[
                        'Impuesto' => '01',
                        'ClaveRegimen' => '01',
                        'OperacionExenta' => 'E1',
                        'BaseImponibleOimporteNoSujeto' => '120.00',
                    ]],
                ],
                'CuotaTotal' => '0.00',
                'ImporteTotal' => '120.00',
                'SistemaInformatico' => [
                    'NombreRazon' => 'Associacio PrisMa',
                    'NIF' => 'G17881988',
                    'NombreSistemaInformatico' => 'SIF PrisMa',
                    'IdSistemaInformatico' => '01',
                    'Version' => '1.0.0-test',
                    'NumeroInstalacion' => 'TEST-01',
                    'TipoUsoPosibleSoloVerifactu' => 'S',
                    'TipoUsoPosibleMultiOT' => 'N',
                    'IndicadorMultiplesOT' => 'N',
                ],
            ],
            null,
            new \DateTimeImmutable('2026-10-04T18:00:00+02:00')
        );
    }
}
