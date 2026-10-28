<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{RecordFactory, ResponseParser, XmlCodec};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalRecordTransitionValidator, FiscalSubsanationAeatState};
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

    public function testSubsanationModesDependOnProvedRemotePresenceAndTheLatestTerminal(): void
    {
        $validator = new FiscalRecordTransitionValidator();
        // Explicit protocol cases, independent of the selector implementation.
        foreach ([
            ['ALTA', 'ACCEPTED', 'EXISTS', ['SUBSANACION']],
            ['ALTA', 'ACCEPTED_WITH_ERRORS', 'EXISTS', ['SUBSANACION']],
            ['SUBSANACIO', 'ACCEPTED', 'EXISTS', ['SUBSANACION']],
            ['ALTA', 'REJECTED', 'ABSENT', ['SIN_REGISTRO_PREVIO']],
            ['SUBSANACIO', 'REJECTED', 'ABSENT', ['SIN_REGISTRO_PREVIO']],
            ['SUBSANACIO', 'REJECTED', 'EXISTS', ['SUBSANACION_RECHAZADA', 'RECHAZO_PREVIO']],
            ['ALTA', 'REJECTED', 'EXISTS', []],
            ['ALTA', 'PENDING', 'ABSENT', []],
        ] as [$type, $state, $presence, $allowed]) {
            foreach (['SUBSANACION', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO', 'SUBSANACION_RECHAZADA'] as $kind) {
                $previous = ['ID' => 1, 'FISCAL_ORDER' => 1, 'HASH_FACT' => str_repeat('a', 64),
                    'TIPUS_REGISTRE' => $type, 'ESTAT_AEAT' => $state,
                    'QUEUE_STATUS' => match ($state) {'REJECTED' => 'DEAD_LETTER', 'PENDING' => 'PENDING', default => 'SENT'},
                    'QUEUE_ATTEMPTS' => $state === 'PENDING' ? 0 : 1];
                $payload = ['record_type' => 'SUBSANACIO', 'aeat_original' => ['type' => 'RegistroAlta'],
                    'subsanation_kind' => $kind, 'subsanation_state' => [
                        'protocol_version' => FiscalSubsanationAeatState::PROTOCOL_VERSION,
                        'remote_presence' => $presence, 'history_sha256' => str_repeat('b', 64),
                        'recommended_kind' => $allowed[0] ?? 'SIN_REGISTRO_PREVIO', 'allowed_kinds' => $allowed,
                        'latest_terminal' => [
                            'record_id' => 1, 'fiscal_order' => 1, 'record_hash' => $previous['HASH_FACT'],
                            'status' => $state, 'record_type' => $type,
                            'queue_status' => $previous['QUEUE_STATUS'], 'queue_attempts' => $previous['QUEUE_ATTEMPTS'],
                            'attempt_no' => $previous['QUEUE_ATTEMPTS'], 'duplicate' => false,
                        ],
                    ]];
                $check = fn () => $validator->validate(['ESTAT_FACTURA' => 'ISSUED'], $previous, $payload);
                if (in_array($kind, $allowed, true)) {
                    $check();
                } else {
                    Assert::throws(SifException::class, $check, 409);
                }
            }
        }
    }

    public function testPendingOrUncertainStateCannotBeSubstitutedForAuthoritativeProof(): void
    {
        $validator = new FiscalRecordTransitionValidator();
        $base = ['TIPUS_REGISTRE' => 'ALTA', 'ESTAT_AEAT' => 'PENDING',
            'QUEUE_STATUS' => 'PENDING', 'QUEUE_ATTEMPTS' => 0];
        $payload = ['record_type' => 'SUBSANACIO', 'aeat_original' => ['type' => 'RegistroAlta'],
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO'];
        foreach ([[], ['QUEUE_STATUS' => 'REVIEW'], ['QUEUE_STATUS' => 'PROCESSING'],
            ['QUEUE_STATUS' => null], ['QUEUE_ATTEMPTS' => 1], ['QUEUE_ATTEMPTS' => null]] as $changes) {
            Assert::throws(SifException::class, fn () => $validator->validate(
                ['ESTAT_FACTURA' => 'ISSUED'], array_replace($base, $changes), $payload), 409);
        }
        Assert::throws(SifException::class,
            fn () => $validator->validate(['ESTAT_FACTURA' => 'CANCELLED'], $base, $payload), 409);
    }
}
