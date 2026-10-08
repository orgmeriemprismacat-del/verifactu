<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceLegacyCoverageRepository;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

final class HistoricalInvoiceCandidatePreflightService
{
    public function __construct(
        private HistoricalInvoicePayloadBuilder $payloadBuilder,
        private HistoricalInvoiceMigrationPreflight $migrationPreflight = new HistoricalInvoiceMigrationPreflight(),
        private HistoricalInvoiceLegacyCoverageRepository $legacyCoverage = new HistoricalInvoiceLegacyCoverageRepository(),
        private InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage = new InvoiceBeforePaymentCoverageRepository(),
        private ?HistoricalInvoiceMigrationRepository $historicalInvoices = null
    ) {
        $this->historicalInvoices ??= new HistoricalInvoiceMigrationRepository(
            new UuidGenerator()
        );
    }

    public function check(\PDO $db, array $input): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException(
                'Historical candidate preflight requires control of its rollback-only transaction'
            );
        }

        $payload = $this->payloadBuilder->build($input);
        $db->beginTransaction();

        try {
            $this->migrationPreflight->assertSafe($db, $payload);
            $existing = $this->historicalInvoices
                ->assertExistingIdempotencyPayloadMatches($db, $payload);
            $mode = $this->assertLegacyIdentity($db, $payload, $existing);
            $this->assertBeforePaymentCoverage($db, $payload, $existing);
            $db->rollBack();

            return [
                'ok' => true,
                'read_only' => true,
                'legacy_id' => (int) $payload['legacy_id'],
                'num_visible' => (string) $payload['num_visible'],
                'idempotency_key_hash' => hash('sha256', (string) $payload['idempotency_key']),
                'mode' => $mode,
                'source_comparison' => $this->sourceComparison($payload),
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function sourceComparison(array $payload): array
    {
        $billing = is_array($payload['billing'] ?? null) ? $payload['billing'] : [];
        $totals = is_array($payload['totals'] ?? null) ? $payload['totals'] : [];

        return [
            'num_visible' => (string) ($payload['num_visible'] ?? ''),
            'issue_date' => substr((string) ($payload['issue_date'] ?? ''), 0, 10),
            'payment_date' => $this->dateOrNull($payload['payment_date'] ?? null),
            'billing_nif_fingerprint' => $this->fingerprint(
                strtoupper(trim((string) ($billing['nif'] ?? '')))
            ),
            'billing_name_fingerprint' => $this->fingerprint(
                trim((string) ($billing['name'] ?? ''))
            ),
            'billing_address_fingerprint' => $this->fingerprint(
                trim((string) ($billing['address'] ?? ''))
            ),
            'billing_cp_fingerprint' => $this->fingerprint(
                trim((string) ($billing['cp'] ?? ''))
            ),
            'billing_city_fingerprint' => $this->fingerprint(
                trim((string) ($billing['city'] ?? ''))
            ),
            'total' => number_format((float) ($totals['total'] ?? 0), 2, '.', ''),
            'factura_relacionada' => $this->historicalRelatedInvoice(
                $payload['relations'] ?? []
            ),
            'legacy_e_fact' => (int) ($payload['legacy_e_fact'] ?? 0),
        ];
    }

    private function historicalRelatedInvoice(array $relations): ?int
    {
        foreach ($relations as $relation) {
            if (!is_array($relation)
                || strtoupper(trim((string) ($relation['source_type'] ?? '')))
                    !== 'HISTORIC_WEB_FACTURES'
            ) {
                continue;
            }

            $value = $relation['factura_relacionada'] ?? null;
            return is_int($value) && $value > 0 ? $value : null;
        }

        return null;
    }

    private function fingerprint(string $value): ?string
    {
        return $value === '' ? null : hash('sha256', $value);
    }

    private function dateOrNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        return $value === '' ? null : substr($value, 0, 19);
    }

    private function assertLegacyIdentity(
        \PDO $db,
        array $payload,
        ?array $existing
    ): string
    {
        $legacyId = (int) ($payload['legacy_id'] ?? 0);
        $claim = $this->legacyCoverage->findClaim($db, $legacyId);
        if ($claim === null) {
            return $existing === null ? 'CREATE' : 'REUSE_REPAIR_LEGACY_CLAIM';
        }

        if ((string) ($claim['IDEMPOTENCY_KEY'] ?? '') !== (string) $payload['idempotency_key']) {
            throw SifException::conflict(
                'Historical candidate legacy origin is already claimed by another idempotency key'
            );
        }

        $existingUuid = is_array($existing)
            ? (string) ($existing['UUID_FACTURA'] ?? '')
            : '';
        if ($existingUuid === ''
            || $existingUuid !== (string) ($claim['UUID_FACTURA'] ?? '')
        ) {
            throw SifException::conflict(
                'Historical candidate legacy claim does not match the idempotent invoice'
            );
        }

        return 'REUSE';
    }

    private function assertBeforePaymentCoverage(
        \PDO $db,
        array $payload,
        ?array $existing
    ): void
    {
        if ((int) ($payload['legacy_e_fact'] ?? 0) !== 1) {
            return;
        }

        $expectedOrigins = $this->inscriptionOriginIds($payload['relations'] ?? []);
        if ($expectedOrigins === []) {
            throw SifException::validation(
                'Historical E_FACT candidate requires at least one INSCRIPCIO/ORIGIN relation'
            );
        }

        $claims = $this->beforePaymentCoverage->findClaims(
            $db,
            $payload['relations'] ?? []
        );

        if ($claims === []) {
            return;
        }

        if (count($claims) !== count($expectedOrigins)) {
            throw SifException::conflict(
                'Historical E_FACT candidate before-payment coverage is incomplete'
            );
        }

        $expectedUuid = is_array($existing)
            ? (string) ($existing['UUID_FACTURA'] ?? '')
            : '';
        $claimedOrigins = [];

        foreach ($claims as $claim) {
            $claimedOrigins[] = (int) ($claim['SOURCE_ID'] ?? 0);

            if ($expectedUuid === ''
                || (string) ($claim['UUID_FACTURA'] ?? '') !== $expectedUuid
                || (string) ($claim['IDEMPOTENCY_KEY'] ?? '') !== (string) $payload['idempotency_key']
            ) {
                throw SifException::conflict(
                    'Historical E_FACT candidate origin is owned by another invoice'
                );
            }
        }

        sort($claimedOrigins);
        sort($expectedOrigins);
        if ($claimedOrigins !== $expectedOrigins) {
            throw SifException::conflict(
                'Historical E_FACT candidate coverage does not match inscription origins'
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
                throw SifException::validation(
                    'Historical E_FACT candidate requires a positive INSCRIPCIO source_id'
                );
            }
            $ids[$sourceId] = true;
        }

        $result = array_map('intval', array_keys($ids));
        sort($result);

        return $result;
    }
}
