<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{RecordFactory, ResponseParser, XmlCodec};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordTransitionValidator;
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert};

final class SubsanationContractTest
{
    public function testEveryModeBuildsValidXmlWithoutChangingTheInvoiceIdentity(): void
    {
        $factory = new RecordFactory();
        $original = AeatFixtures::snapshot();
        $before = $original;
        foreach (['SUBSANACION' => 'N', 'RECHAZO_PREVIO' => 'S',
            'SIN_REGISTRO_PREVIO' => 'X', 'SUBSANACION_RECHAZADA' => 'S'] as $kind => $flag) {
            $corrected = $factory->correct($original, $original['record'], $original, $kind,
                new \DateTimeImmutable('2026-10-26T12:00:00+01:00'));
            Assert::same($factory->identity($original), $factory->identity($corrected));
            Assert::same('S', $corrected['record']['Subsanacion']);
            Assert::same($flag, $corrected['record']['RechazoPrevio']);
            Assert::same($original['record']['Huella'],
                $corrected['record']['Encadenamiento']['RegistroAnterior']['Huella']);
            Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($corrected));
            Assert::same('ACCEPTED', (new ResponseParser())->parse(
                AeatFixtures::response($corrected), $corrected)['status']);
        }
        Assert::same($before, $original);
    }

    public function testCorrectedFieldsCannotReplaceAnyInvoiceIdentityField(): void
    {
        $original = AeatFixtures::snapshot();
        foreach (['IDEmisorFactura', 'NumSerieFactura', 'FechaExpedicionFactura'] as $field) {
            $fields = $original['record'];
            $fields['IDFactura'][$field] = 'DIFFERENT';
            Assert::throws(\InvalidArgumentException::class,
                fn () => (new RecordFactory())->correct($original, $fields, $original,
                    'SUBSANACION', new \DateTimeImmutable()));
        }
    }

    public function testSubsanationStatesMatchTheCanonicalFourModeTable(): void
    {
        $validator = new FiscalRecordTransitionValidator();
        foreach (['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'] as $kind) {
            foreach (['PENDING', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'] as $state) {
                $previous = ['TIPUS_REGISTRE' => 'SUBSANACIO', 'ESTAT_AEAT' => $state,
                    'QUEUE_STATUS' => $state === 'PENDING' ? 'PENDING' : 'SENT',
                    'QUEUE_ATTEMPTS' => $state === 'PENDING' ? 0 : 1];
                $payload = ['record_type' => 'SUBSANACIO', 'aeat_original' => ['type' => 'RegistroAlta'],
                    'subsanation_kind' => $kind];
                $allowed = match ($kind) {
                    'SUBSANACION' => in_array($state, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'], true),
                    'SIN_REGISTRO_PREVIO' => $state === 'PENDING',
                    default => $state === 'REJECTED',
                };
                $check = fn () => $validator->validate(['ESTAT_FACTURA' => 'ISSUED'], $previous, $payload);
                if ($allowed) {
                    $check();
                } else {
                    Assert::throws(SifException::class, $check, 409);
                }
            }
        }
    }

    public function testUncertainQueueOrAnyPriorAttemptBlocksMissingRecordMode(): void
    {
        $validator = new FiscalRecordTransitionValidator();
        $base = ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'PENDING',
            'QUEUE_STATUS' => 'PENDING', 'QUEUE_ATTEMPTS' => 0];
        $payload = ['record_type' => 'SUBSANACIO', 'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO'];
        foreach ([['QUEUE_STATUS' => 'REVIEW'], ['QUEUE_STATUS' => 'PROCESSING'],
            ['QUEUE_STATUS' => null], ['QUEUE_ATTEMPTS' => 1], ['QUEUE_ATTEMPTS' => null]] as $changes) {
            Assert::throws(SifException::class, fn () => $validator->validate(
                ['ESTAT_FACTURA' => 'ISSUED'], array_replace($base, $changes), $payload), 409);
        }
        Assert::throws(SifException::class,
            fn () => $validator->validate(['ESTAT_FACTURA' => 'CANCELLED'], $base, $payload), 409);
    }
}
