<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordTransitionValidator;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Tests\Support\AeatFixtures;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;

final class AeatCorrectionPolicyTest
{
    public function testSubsanationSeparatesRejectedFromMissingRemoteRecord(): void
    {
        $factory = new RecordFactory();
        $original = AeatFixtures::snapshot();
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

        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $base, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
        ]), 409);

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
        $rejected['QUEUE_STATUS'] = 'DEAD_LETTER';
        $rejected['QUEUE_ATTEMPTS'] = 1;
        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $rejected, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'RECHAZO_PREVIO',
        ]), 409);

        $acceptedWithErrors = $rejected;
        $acceptedWithErrors['ESTAT_AEAT'] = 'ACCEPTED_WITH_ERRORS';
        $acceptedWithErrors['QUEUE_STATUS'] = 'SENT';
        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $acceptedWithErrors, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SUBSANACION',
        ]), 409);

        Assert::throws(SifException::class, fn () => $validator->validate($invoice, $rejected, [
            'record_type' => 'SUBSANACIO',
            'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SUBSANACION',
        ]), 409);

        // UC075's cancellation contract is intentionally independent. An
        // unattempted cancellation remains covered by its existing policy.
        $validator->validate($invoice, $base, [
            'record_type' => 'ANULACIO', 'aeat_original' => ['type' => 'RegistroAlta'],
            'cancellation_mode' => 'SIN_REGISTRO_PREVIO',
        ]);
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

}
