<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{RecordFactory, ResponseParser, XmlCodec};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalRecordPayloadBuilder, FiscalRecordTransitionValidator};
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert};

/** UC-075 policy and local XML/XSD only; no PDO, HTTP or fiscal writes. */
final class FiscalRecordCancellationTest
{
    public function testRejectedAltaRequiresExplicitRejectionIncludingDefaultMode(): void
    {
        foreach ([[], ['cancellation_mode' => 'NORMAL']] as $input) {
            $this->reject($this->previous('REJECTED', 'SENT', 1), $input);
        }
    }

    public function testKnownAcceptedStatesStillAllowOrdinaryCancellation(): void
    {
        foreach (['ACCEPTED', 'ACCEPTED_WITH_ERRORS'] as $state) {
            $this->validate($this->previous($state, 'SENT', 1), ['cancellation_mode' => 'NORMAL']);
        }
    }

    public function testRejectedRecordAllowsExplicitRejectionModeOnly(): void
    {
        $this->validate($this->previous('REJECTED', 'SENT', 1), ['cancellation_mode' => 'RECHAZO_PREVIO']);
        foreach (['PENDING', 'ACCEPTED', 'ACCEPTED_WITH_ERRORS'] as $state) {
            $this->reject($this->previous($state, 'SENT', 1), ['cancellation_mode' => 'RECHAZO_PREVIO']);
        }
    }

    public function testNoPreviousRecordRequiresUnattemptedPendingQueue(): void
    {
        $input = ['cancellation_mode' => 'SIN_REGISTRO_PREVIO'];
        $this->validate($this->previous('PENDING', 'PENDING', 0), $input);
        foreach ([['PENDING', 'PENDING', 1], ['REJECTED', 'SENT', 1],
            ['PENDING', null, null], ['PENDING', 'RETRY', 0]] as [$state, $queue, $attempts]) {
            $this->reject($this->previous($state, $queue, $attempts), $input);
        }
    }

    public function testUnresolvedDeliveryBlocksEveryCancellationMode(): void
    {
        foreach (['REVIEW', 'PROCESSING'] as $queue) {
            foreach (['NORMAL', 'RECHAZO_PREVIO', 'SIN_REGISTRO_PREVIO'] as $mode) {
                $this->reject($this->previous('REJECTED', $queue, 1), ['cancellation_mode' => $mode]);
            }
        }
    }

    public function testOnlyRejectedCancellationCanHaveNewRejectionRecord(): void
    {
        $previous = $this->previous('ACCEPTED', 'SENT', 1);
        $previous['TIPUS_REGISTRE'] = 'ANULACIO';
        $this->reject($previous, ['cancellation_mode' => 'NORMAL']);
        $previous['ESTAT_AEAT'] = 'REJECTED';
        $this->reject($previous, ['cancellation_mode' => 'NORMAL']);
        // Low-level transition only: the separate UC-074 origin guard must
        // also support this recovery before the approved route is complete.
        $this->validate($previous, ['cancellation_mode' => 'RECHAZO_PREVIO']);
    }

    public function testCancellationModesAndResponseCorrelationSurvivePersistedJson(): void
    {
        $original = AeatFixtures::snapshot();
        foreach (['NORMAL' => ['N', 'N'], 'RECHAZO_PREVIO' => ['N', 'S'],
            'SIN_REGISTRO_PREVIO' => ['S', 'N']] as $mode => [$missing, $rejected]) {
            $cancel = (new RecordFactory())->cancel($original, $original, $mode,
                new \DateTimeImmutable('2026-10-26T12:00:00+01:00'));
            $cancel = json_decode(json_encode($cancel, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            Assert::same('RegistroAnulacion', $cancel['type']);
            Assert::same($missing, $cancel['record']['SinRegistroPrevio']);
            Assert::same($rejected, $cancel['record']['RechazoPrevio']);
            Assert::same((new RecordFactory())->identity($original), (new RecordFactory())->identity($cancel));
            $xml = (new XmlCodec())->request($cancel);
            Assert::same($xml, (new XmlCodec())->request($cancel));
            foreach (['Correcto' => 'ACCEPTED', 'AceptadoConErrores' => 'ACCEPTED_WITH_ERRORS',
                'Incorrecto' => 'REJECTED'] as $state => $expected) {
                Assert::same($expected, (new ResponseParser())->parse(
                    AeatFixtures::response($cancel, $state), $cancel)['status']);
            }
            Assert::throws(\RuntimeException::class, fn () => (new ResponseParser())->parse(
                AeatFixtures::response($original), $cancel));
        }
    }

    public function testCancellationHashUsesAnuladaIdentityAndGlobalPreviousHash(): void
    {
        $original = AeatFixtures::snapshot();
        $cancel = (new RecordFactory())->cancel($original, $original, 'NORMAL',
            new \DateTimeImmutable('2026-10-26T12:00:00+01:00'));
        $vector = 'IDEmisorFacturaAnulada=89890001K&NumSerieFacturaAnulada=12345678/G33'
            . '&FechaExpedicionFacturaAnulada=01-01-2024&Huella=' . $original['record']['Huella']
            . '&FechaHoraHusoGenRegistro=2026-10-26T12:00:00+01:00';
        Assert::same(strtoupper(hash('sha256', $vector)), $cancel['record']['Huella']);
    }

    private function previous(string $state, ?string $queue, ?int $attempts): array
    {
        return ['ID' => 1, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
            'HASH_FACT' => str_repeat('a', 64), 'ESTAT_AEAT' => $state,
            'QUEUE_STATUS' => $queue, 'QUEUE_ATTEMPTS' => $attempts,
            'PAYLOAD_JSON' => json_encode(['aeat' => AeatFixtures::snapshot()], JSON_THROW_ON_ERROR)];
    }

    private function validate(array $previous, array $input): void
    {
        $invoice = ['UUID_FACTURA' => '00000000-0000-4000-8000-000000000075',
            'NUM_VISIBLE' => '12345678/G33', 'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => $previous['ESTAT_AEAT']];
        $payload = (new FiscalRecordPayloadBuilder())->cancellation($invoice, $previous,
            $input + ['reason' => 'SYNTHETIC_TEST_ONLY']);
        (new FiscalRecordTransitionValidator())->validate($invoice, $previous, $payload);
    }

    private function reject(array $previous, array $input): void
    {
        Assert::throws(SifException::class, fn () => $this->validate($previous, $input), 409);
    }
}
