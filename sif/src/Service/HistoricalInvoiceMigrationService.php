<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceLegacyCoverageRepository;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Repository\HistoricalInvoiceRectificationLinkRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

final class HistoricalInvoiceMigrationService
{
    private HistoricalInvoiceMigrationPreflight $preflight;
    private HistoricalInvoiceLegacyCoverageRepository $legacyCoverage;
    private InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage;
    private OperationalEventRepository $operationalEvents;
    private SifAuditEventRepository $auditEvents;
    private HistoricalInvoiceRectificationLinkRepository $rectificationLinks;
    private HistoricalInvoiceLegacyCoveragePreflight $coverageReadiness;

    public function __construct(
        private TransactionRunner $transactions,
        private HistoricalInvoicePayloadBuilder $payloadBuilder,
        private HistoricalInvoiceMigrationRepository $historicalInvoices,
        ?HistoricalInvoiceMigrationPreflight $preflight = null,
        ?InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage = null,
        ?OperationalEventRepository $operationalEvents = null,
        ?SifAuditEventRepository $auditEvents = null,
        ?HistoricalInvoiceLegacyCoverageRepository $legacyCoverage = null,
        ?HistoricalInvoiceRectificationLinkRepository $rectificationLinks = null,
        ?HistoricalInvoiceLegacyCoveragePreflight $coverageReadiness = null,
        private ?HistoricalInvoiceFiniteArchivePermit $finiteArchivePermit = null
    ) {
        $this->preflight = $preflight ?? new HistoricalInvoiceMigrationPreflight();
        $this->legacyCoverage = $legacyCoverage ?? new HistoricalInvoiceLegacyCoverageRepository();
        $this->rectificationLinks = $rectificationLinks ?? new HistoricalInvoiceRectificationLinkRepository();
        $this->coverageReadiness = $coverageReadiness ?? new HistoricalInvoiceLegacyCoveragePreflight();
        $this->beforePaymentCoverage = $beforePaymentCoverage
            ?? new InvoiceBeforePaymentCoverageRepository();
        $this->operationalEvents = $operationalEvents ?? new OperationalEventRepository(new UuidGenerator());
        $this->auditEvents = $auditEvents ?? new SifAuditEventRepository(new UuidGenerator());
    }

    public function importHistoricalInvoice(array $input): array
    {
        $payload = $this->payloadBuilder->build($input);
        // Custody of the bytes is a separate existing UC-011 workflow. A
        // historical invoice may have no archived original, but cannot
        // falsely claim ARCHIVED using only caller-supplied metadata.
        if (isset($payload['document'])) {
            throw \Prisma\Sif\Exception\SifException::validation(
                'Historical document metadata requires separate verified custody after invoice import'
            );
        }
        $payload['legacy_id'] = $this->assertLegacySourceBinding($payload);
        if (($payload['series'] ?? null) === 'R') {
            HistoricalRectificationEvidence::assertPrepared(
                $payload['rectification'] ?? null, $payload['legacy_id']
            );
        } elseif (isset($payload['rectification'])) {
            throw \Prisma\Sif\Exception\SifException::validation(
                'Ordinary historical invoice cannot contain rectification metadata'
            );
        }

        // Explicit constructor capability only: caller payload flags cannot select
        // the finite documentary contract or weaken the ordinary UC004 path.
        $finiteArchive = $this->finiteArchivePermit !== null;
        if ($finiteArchive) {
            $this->finiteArchivePermit->assertAllows(
                $payload,
                $this->historicalInvoices->historicalMaterial($payload)
            );
        }

        return $this->transactions->run(function (\PDO $db) use ($payload, $finiteArchive): array {
            // Enforce schema+canonical ledger/backfill for all entrypoints,
            // including process-historical-invoice-migration.php. The offline
            // preview may run without this gate, but a write must never do so.
            $coverage = $this->coverageReadiness->inspect($db);
            if (!HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($coverage)) {
                throw \Prisma\Sif\Exception\SifException::unavailable(
                    'Historical legacy coverage schema, ledger or backfill is not reconciled'
                );
            }
            $this->preflight->assertSafe($db, $payload);
            $result = $this->historicalInvoices->importHistoricalInvoice($db, $payload);
            $this->reconcileLegacyIdentity($db, $payload, $result);
            // Failure linking the original R rolls back its new invoice and audit.
            $this->rectificationLinks->reconcile($db, $payload, $result);
            if (!$finiteArchive) {
                $this->reconcileBeforePaymentCoverage($db, $payload, $result);
            }

            return $this->appendAudit($db, $payload, $result);
        });
    }

    /**
     * A durable legacy claim is meaningful only when the imported invoice also
     * contains exactly one matching HISTORIC_WEB_FACTURES/HISTORIC_LINK relation.
     * Validate before the transaction to reject inconsistent payloads on reuse.
     */
    private function assertLegacySourceBinding(array $payload): int
    {
        // The historical builder already accepts three top-level aliases.
        // Preserve that contract, but reject contradictory aliases.
        $ids = [];
        foreach (['legacy_id', 'source_id', 'id_factura_web'] as $alias) {
            if (!array_key_exists($alias, $payload)
                || $payload[$alias] === null || $payload[$alias] === ''
            ) {
                continue;
            }

            $value = $payload[$alias];
            if (is_string($value) && ctype_digit($value)) {
                $trimmed = ltrim($value, '0');
                $value = $trimmed !== '' ? (int) $trimmed : 0;
                if ($trimmed !== (string) $value) {
                    $value = 0;
                }
            }
            if (!is_int($value) || $value <= 0 || $value > 2147483647) {
                throw \Prisma\Sif\Exception\SifException::validation(
                    'Historical invoice requires a positive legacy invoice ID'
                );
            }
            $ids[$value] = true;
        }

        if (count($ids) !== 1) {
            throw \Prisma\Sif\Exception\SifException::validation(
                'Historical invoice requires one consistent legacy invoice ID'
            );
        }
        $legacyId = (int) array_key_first($ids);

        $matches = 0;
        foreach ($payload['relations'] ?? [] as $relation) {
            if (strtoupper(trim((string) ($relation['source_type'] ?? '')))
                !== 'HISTORIC_WEB_FACTURES'
            ) {
                continue;
            }
            $matches++;
            if ((int) ($relation['source_id'] ?? 0) !== $legacyId
                || strtoupper(trim((string) ($relation['relation_type'] ?? '')))
                    !== 'HISTORIC_LINK'
            ) {
                throw \Prisma\Sif\Exception\SifException::validation(
                    'Historical invoice legacy ID does not match the historical source relation'
                );
            }
        }
        if ($matches !== 1) {
            throw \Prisma\Sif\Exception\SifException::validation(
                'Historical invoice requires exactly one historical source relation'
            );
        }

        // A material invoice line that claims HISTORIC_WEB_FACTURES must
        // identify this same source document, not a different legacy ID.
        // Do not guess or modify course/enrollment/other origin types.
        foreach ($payload['lines'] ?? [] as $index => $line) {
            if (!is_array($line)
                || strtoupper(trim((string) ($line['source_type'] ?? ''))) !== 'HISTORIC_WEB_FACTURES'
            ) {
                continue;
            }
            $lineOrigin = $line['source_id'] ?? null;
            $matchesSourceId = (is_int($lineOrigin) && $lineOrigin === $legacyId)
                || (is_string($lineOrigin) && ctype_digit($lineOrigin)
                    && ltrim($lineOrigin, '0') === (string) $legacyId);
            if (!$matchesSourceId) {
                throw \Prisma\Sif\Exception\SifException::validation(
                    'Historical invoice line source ID does not match document origin'
                );
            }
        }

        return $legacyId;
    }

    private function reconcileLegacyIdentity(
        \PDO $db,
        array $payload,
        array $result
    ): void {
        $legacyInvoiceId = (int) $payload['legacy_id'];

        $claim = $this->legacyCoverage->findClaim($db, $legacyInvoiceId);
        if ($claim === null) {
            try {
                $this->legacyCoverage->claim(
                    $db,
                    $legacyInvoiceId,
                    (string) $result['uuid_factura'],
                    (string) $payload['idempotency_key']
                );
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw \Prisma\Sif\Exception\SifException::conflict(
                        'Historical legacy invoice origin is already claimed by another SIF invoice'
                    );
                }
                throw $exception;
            }
            return;
        }

        if ((string) ($claim['UUID_FACTURA'] ?? '') !== (string) $result['uuid_factura']
            || (string) ($claim['IDEMPOTENCY_KEY'] ?? '') !== (string) $payload['idempotency_key']
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Historical legacy invoice origin is owned by another SIF invoice'
            );
        }
    }

    private function reconcileBeforePaymentCoverage(
        \PDO $db,
        array $payload,
        array $result
    ): void {
        if ((int) ($payload['emesa_abans_cobrament'] ?? 0) !== 1) {
            return;
        }

        $expectedOrigins = $this->inscriptionOriginIds($payload['relations'] ?? []);
        if ($expectedOrigins === []) {
            throw \Prisma\Sif\Exception\SifException::validation(
                'Historical invoice issued before payment requires at least one INSCRIPCIO/ORIGIN relation'
            );
        }

        $claims = $this->beforePaymentCoverage->findClaims(
            $db,
            $payload['relations'] ?? []
        );

        if ($claims === []) {
            try {
                $this->beforePaymentCoverage->claim(
                    $db,
                    $payload['relations'] ?? [],
                    (string) $result['uuid_factura'],
                    (string) $payload['idempotency_key']
                );
            } catch (\PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    throw \Prisma\Sif\Exception\SifException::conflict(
                        'Historical invoice before-payment origin is already claimed by another invoice'
                    );
                }
                throw $exception;
            }

            return;
        }

        if (count($claims) !== count($expectedOrigins)) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Historical invoice before-payment coverage is incomplete'
            );
        }

        $claimedOrigins = [];
        foreach ($claims as $claim) {
            $sourceId = (int) ($claim['SOURCE_ID'] ?? 0);
            $claimedOrigins[] = $sourceId;

            if ((string) ($claim['UUID_FACTURA'] ?? '') !== (string) $result['uuid_factura']
                || (string) ($claim['IDEMPOTENCY_KEY'] ?? '') !== (string) $payload['idempotency_key']
            ) {
                throw \Prisma\Sif\Exception\SifException::conflict(
                    'Historical invoice before-payment origin is owned by another invoice'
                );
            }
        }

        sort($claimedOrigins);
        sort($expectedOrigins);
        if ($claimedOrigins !== $expectedOrigins) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Historical invoice before-payment coverage does not match inscription origins'
            );
        }
    }

    private function inscriptionOriginIds(array $relations): array
    {
        $ids = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO'
                || strtoupper(trim((string) ($relation['relation_type'] ?? ''))) !== 'ORIGIN'
            ) {
                continue;
            }

            $sourceId = $relation['source_id'] ?? null;
            if (is_string($sourceId) && ctype_digit($sourceId)) {
                $sourceId = (int) $sourceId;
            }
            if (!is_int($sourceId) || $sourceId <= 0) {
                throw \Prisma\Sif\Exception\SifException::validation(
                    'Historical invoice before-payment origin requires a positive INSCRIPCIO source_id'
                );
            }

            $ids[$sourceId] = true;
        }

        $result = array_map('intval', array_keys($ids));
        sort($result);

        return $result;
    }

    private function appendAudit(\PDO $db, array $payload, array $result): array
    {
        $reused = (bool) ($result['idempotency_reused'] ?? false);
        $requestId = $this->contextId($payload['request_id'] ?? null, (string) $payload['idempotency_key']);
        $correlationId = $this->contextId($payload['correlation_id'] ?? null, $requestId);
        $actorType = strtoupper(trim((string) ($payload['actor_type'] ?? 'PROCESS')));
        if (!in_array($actorType, ['HUMAN', 'SYSTEM', 'PROCESS'], true)) {
            $actorType = 'PROCESS';
        }

        $occurredAt = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
            ->format('Y-m-d H:i:s.u');
        $firstRelation = $payload['relations'][0] ?? [];
        $sourceId = $firstRelation['source_id'] ?? null;
        $reasonCode = $reused
            ? 'HISTORICAL_INVOICE_REUSED'
            : 'HISTORICAL_INVOICE_IMPORTED';

        $afterSnapshot = [
            'uuid_factura' => (string) $result['uuid_factura'],
            'num_visible' => (string) $result['num_visible'],
            'invoice_status' => 'HISTORICAL',
            'aeat_status' => 'NO_VERIFACTU',
            'idempotency_reused' => $reused,
        ];

        if ($this->finiteArchivePermit !== null) {
            $afterSnapshot['archive_contract'] = $this->finiteArchivePermit->auditBinding();
        }

        $this->operationalEvents->append($db, [
            'operation_type' => 'HISTORICAL_INVOICE_IMPORT',
            'source_type' => (string) ($payload['source_type'] ?? 'HISTORIC_WEB_FACTURES'),
            'source_id' => $sourceId === null ? null : (string) $sourceId,
            'uuid_factura' => (string) $result['uuid_factura'],
            'uuid_payment' => null,
            'fiscal_impact' => 'HISTORICAL_NO_VERIFACTU',
            'economic_impact' => 'NONE',
            'status' => 'COMPLETED',
            'reason_code' => $reasonCode,
            'before_snapshot' => null,
            'after_snapshot' => $afterSnapshot,
            'actor_type' => $actorType,
            'actor_id' => $this->nullableContextString($payload['actor_id'] ?? $payload['created_by'] ?? null, 120),
            'actor_role' => $this->nullableContextString($payload['actor_role'] ?? null, 80),
            'source_channel' => 'MIGRACIO',
            'correlation_id' => $correlationId,
            'occurred_at' => $occurredAt,
        ]);

        $afterJson = json_encode(
            $afterSnapshot,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $this->auditEvents->append($db, [
            'request_id' => $requestId,
            'correlation_id' => $correlationId,
            'action' => 'IMPORT_HISTORICAL_INVOICE',
            'result' => $reused ? 'REUSED' : 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => (string) $result['uuid_factura'],
            'source_environment' => $this->sourceEnvironment(),
            'source_channel' => 'MIGRACIO',
            'actor_type' => $actorType,
            'actor_id' => $this->nullableContextString($payload['actor_id'] ?? $payload['created_by'] ?? null, 120),
            'actor_role' => $this->nullableContextString($payload['actor_role'] ?? null, 80),
            'reason_code' => $reasonCode,
            'before_hash' => null,
            'after_hash' => hash('sha256', $afterJson),
            'changeset' => [
                'idempotency_key' => (string) $payload['idempotency_key'],
                'num_visible' => (string) $payload['num_visible'],
                'idempotency_reused' => $reused,
                'aeat_status' => 'NO_VERIFACTU',
            ] + ($this->finiteArchivePermit === null ? [] : [
                'archive_contract' => $this->finiteArchivePermit->auditBinding(),
            ]),
            'occurred_at' => $occurredAt,
        ]);

        $result['correlation_id'] = $correlationId;

        return $result;
    }

    private function contextId(mixed $value, string $fallback): string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            $value = $fallback;
        }

        return mb_substr($value, 0, 120, 'UTF-8');
    }

    private function nullableContextString(mixed $value, int $maxLength): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    private function sourceEnvironment(): string
    {
        return match (strtoupper(trim((string) (getenv('SIF_ENV') ?: 'DEVELOPMENT')))) {
            'PROD', 'PRODUCTION' => 'PRODUCTION',
            'PREPROD', 'PREPRODUCTION' => 'PREPRODUCTION',
            'TEST', 'TESTING' => 'TEST',
            'MIGRATION' => 'MIGRATION',
            default => 'DEVELOPMENT',
        };
    }
}
