<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Service\NovicePromotionDecisionReconciler;
use Prisma\Sif\Service\NovicePromotionEnrollmentStager;
use Prisma\Sif\Service\NovicePromotionLegacyStatus;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Tests\Support\Assert;

final class NovicePromotionLegacyStatusTest
{
    public function testAcceptsOnlyCanonicalIntegerOrPdoStringStatuses(): void
    {
        foreach ([0, 1, 2, '0', '1', '2'] as $raw) {
            Assert::same((int) $raw, NovicePromotionLegacyStatus::fromDatabase($raw));
        }
    }

    public function testRejectsCoercionsAndUnknownStates(): void
    {
        foreach ([null, false, true, 0.0, 1.0, 2.0, '', ' ', ' 0', '1 ', '00', '01',
            '0.0', '1.9', '2.2', '0e1', '1e0', '1bogus', '2suffix', '-0', '-1', '3',
            'false', [], ['0']] as $raw) {
            Assert::throws(SifException::class, static fn (): int =>
                NovicePromotionLegacyStatus::fromDatabase($raw), 409);
        }
    }

    public function testEnrollmentStagerFailsClosedBeforeAnySifWrite(): void
    {
        $service = new NovicePromotionEnrollmentStager(new UuidGenerator());
        foreach ([null, false, '0e5', '00', 'garbage', 1, '1', 2, '2'] as $raw) {
            $legacy = new Uc111LegacyStatusPdoStub([self::enrollmentRow($raw)]);
            $sif = new Uc111LegacyStatusPdoStub();
            Assert::throws(SifException::class, static fn (): array =>
                $service->stage($sif, $legacy, 10, 'student:stable:10', []), 409);
            Assert::same(false, $sif->transactionStarted);
        }
    }

    public function testEnrollmentStagerAcceptsCanonicalPendingBeforeSnapshotCheck(): void
    {
        $service = new NovicePromotionEnrollmentStager(new UuidGenerator());
        foreach ([0, '0'] as $raw) {
            $legacy = new Uc111LegacyStatusPdoStub([self::enrollmentRow($raw)]);
            $sif = new Uc111LegacyStatusPdoStub();
            // Invalid price: reach its own 422 gate without starting any transaction.
            Assert::throws(SifException::class, static fn (): array =>
                $service->stage($sif, $legacy, 10, 'student:stable:10', []), 422);
            Assert::same(false, $sif->transactionStarted);
        }
    }

    public function testProjectorRollsBackCorruptLegacyDecision(): void
    {
        $projector = new NovicePromotionSecretaryDecisionProjector(new UuidGenerator());
        $operation = [
            'UUID_OPERATION' => 'operation-10', 'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '10',
            'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM',
            'STATUS' => 'PENDING_VALIDATION', 'CREATED_AT' => '2026-10-16 10:00:00',
        ];
        foreach ([null, false, '1bad', '2.2', '01', '1e0', 'bad'] as $raw) {
            $sif = new Uc111LegacyStatusPdoStub([], $operation);
            $legacy = new Uc111LegacyStatusPdoStub([self::enrollmentRow($raw)]);
            Assert::throws(SifException::class, static fn (): array =>
                $projector->projectDecision($sif, $legacy, 'operation-10', 'secretary:10'), 409);
            Assert::same(true, $sif->transactionStarted);
            Assert::same(true, $sif->transactionRolledBack);
        }
    }

    public function testReconcilerRejectsCorruptLegacyDecisionWithoutProjecting(): void
    {
        $projector = new NovicePromotionSecretaryDecisionProjector(new UuidGenerator());
        $reconciler = new NovicePromotionDecisionReconciler($projector);
        $read = new \ReflectionMethod(NovicePromotionDecisionReconciler::class, 'legacyStatus');
        foreach ([0, 1, 2, '0', '1', '2'] as $raw) {
            $db = new Uc111LegacyStatusPdoStub([['VALIDAT' => $raw]]);
            Assert::same((int) $raw, $read->invoke($reconciler, $db, 10));
        }
        foreach ([null, false, '1partial', '2.9', '01', '0e0', 3] as $raw) {
            $db = new Uc111LegacyStatusPdoStub([['VALIDAT' => $raw]]);
            Assert::throws(SifException::class, static fn (): int =>
                $read->invoke($reconciler, $db, 10), 409);
        }
    }

    public function testSecretaryJournalRejectsMalformedLegacyStatusBeforeParticipantLookup(): void
    {
        $journal = new NoviceSecretaryDecisionJournalRepository(
            new UuidGenerator(), new NoviceSecretaryDecisionJournalPolicy()
        );
        $read = new \ReflectionMethod(NoviceSecretaryDecisionJournalRepository::class, 'matchingLegacyStatus');
        foreach ([null, false, '1partial', '2.9', '01', '0e0'] as $raw) {
            $sif = new Uc111LegacyStatusPdoStub();
            $legacy = new Uc111LegacyStatusPdoStub([['VALIDAT' => $raw, 'DNI' => '12345678Z']]);
            Assert::throws(SifException::class, static fn (): int =>
                $read->invoke($journal, $sif, $legacy, [
                    'ID_INSC' => 10, 'UUID_OPERATION' => 'operation-10',
                ]), 409);
            Assert::same(false, $sif->transactionStarted);
        }
    }

    private static function enrollmentRow(mixed $status): array
    {
        return [
            'ID' => 10, 'CURS' => 'JASOM', 'DNI' => '12345678Z',
            'NOM' => 'Test', 'COGNOMS' => 'Person', 'A_PAGAR' => '90.00',
            'ANY' => 2026, 'MES' => '10', 'VALIDAT' => $status,
        ];
    }
}

/** PDO fixtures never establish a connection and fail on unrecognised SQL. */
final class Uc111LegacyStatusPdoStub extends \PDO
{
    public bool $transactionStarted = false;
    public bool $transactionRolledBack = false;
    private bool $transactionActive = false;

    public function __construct(private array $legacyRows = [], private array $operation = [])
    {
    }

    public function inTransaction(): bool
    {
        return $this->transactionActive;
    }

    public function beginTransaction(): bool
    {
        $this->transactionStarted = true;
        $this->transactionActive = true;
        return true;
    }

    public function rollBack(): bool
    {
        $this->transactionRolledBack = true;
        $this->transactionActive = false;
        return true;
    }

    public function commit(): bool
    {
        $this->transactionActive = false;
        return true;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (str_contains($query, 'FROM commercial_operation WHERE UUID_OPERATION')) {
            return new Uc111LegacyStatusStatementStub($this->operation === [] ? [] : [$this->operation]);
        }
        if (str_contains($query, 'FROM inscripcions') || str_contains($query, 'FROM recent_titulat')
            || str_contains($query, 'JOIN recent_titulat')) {
            return new Uc111LegacyStatusStatementStub($this->legacyRows);
        }
        throw new \RuntimeException('Unexpected SQL in offline UC-111 legacy-status fixture.');
    }
}

final class Uc111LegacyStatusStatementStub extends \PDOStatement
{
    public function __construct(private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === \PDO::FETCH_COLUMN) {
            return array_map(static fn (array $row): mixed => array_values($row)[0], $this->rows);
        }
        return $this->rows;
    }
}
