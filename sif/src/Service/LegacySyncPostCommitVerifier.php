<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\VersionedLegacySummaryRepository;

/**
 * UC-047: verifies the WEB/legacy summary, not the underlying fiscal operation.
 * The caller is responsible for a successful, committed SIF operation first.
 * No invoice, charge, allocation, or fiscal table is written here.
 */
final class LegacySyncPostCommitVerifier
{
    public function __construct(private LegacySyncRepository $repository)
    {
    }

    public function sync(
        \PDO $legacyDb,
        array $relations,
        string $uuidFactura,
        string $numVisible,
        string $estatCobrament,
        ?array $version = null,
        ?\Closure $checkpoint = null
    ): array {
        foreach ([$uuidFactura, $numVisible, $estatCobrament] as $value) {
            if (trim($value) === '' || strlen($value) > 120 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                throw SifException::validation('UC-047 invalid postcommit summary identity');
            }
        }
        if ($legacyDb->inTransaction()) {
            throw SifException::conflict('UC-047 requires its own committed WEB transaction');
        }

        if (Cur010ProjectionScope::requested() && ($checkpoint === null || $version === null)) {
            throw SifException::conflict('CUR010 UC-047 requires committed scoped recovery');
        }
        $targets = $this->targets($relations);
        if ($targets === []) {
            throw SifException::conflict('UC-047 has no syncable legacy relations');
        }
        // PDO transactions do not make MyISAM tables transactional. A mixed
        // legacy storage engine could otherwise persist half of this batch.
        $this->assertTransactionalTables($legacyDb, $targets, $version !== null);
        if (!$legacyDb->beginTransaction()) {
            throw SifException::unavailable('UC-047 cannot begin WEB summary transaction');
        }

        try {
            // Verify gift links and enrollment identities inside the original WEB
            // transaction before any mutation (the checkpoint locks parent rows).
            $checkpoint?->__invoke();
            $outcomes = [];
            $expectedMarker = "\nSIF {$numVisible} {$estatCobrament} {$uuidFactura}";
            foreach ($targets as $target) {
                $type = $target['type'];
                $id = $target['id'];
                $before = $this->lockedRow($legacyDb, $type, $id);
                $wasSynced = str_contains((string) ($before['OBSERVACIONS'] ?? ''), $expectedMarker);
                $expectedLegacyInvoice = $target['legacy_invoice'];
                // Legacy NULL, 0 and empty mean no historical invoice/payment.
                // Reject corrupted values rather than treating them as missing.
                $previousInvoice = $type === 'INSCRIPCIO'
                    ? $this->relatedInvoice($before['FACTURA_RELACIONADA']) : null;
                if ($type === 'INSCRIPCIO' && $expectedLegacyInvoice !== null
                    && $previousInvoice !== $expectedLegacyInvoice) {
                    $wasSynced = false;
                }

                if ($type === 'INSCRIPCIO') {
                    if ($expectedLegacyInvoice !== null && $previousInvoice !== null
                        && $previousInvoice !== $expectedLegacyInvoice) {
                        throw SifException::conflict('UC-047 legacy invoice group conflicts with existing enrollment');
                    }
                    $this->repository->syncInscripcioSummary(
                        $legacyDb, $id, $expectedLegacyInvoice,
                        $uuidFactura, $numVisible, $estatCobrament
                    );
                } else {
                    $this->repository->syncGiftSummary(
                        $legacyDb, $id, $uuidFactura, $numVisible, $estatCobrament
                    );
                }

                // A successful execute() and rowCount() alone do not prove
                // an idempotent UPDATE materially reached the intended row.
                if ($version !== null) {
                    $structured = (new VersionedLegacySummaryRepository())->apply(
                        $legacyDb, $uuidFactura, $type, $id, $numVisible, $estatCobrament, $version
                    );
                    // The legacy note is historical once a structured revision exists.
                    $wasSynced = $structured === 'ALREADY_SYNCED'
                        && ($type !== 'INSCRIPCIO' || $expectedLegacyInvoice === null
                            || $previousInvoice === $expectedLegacyInvoice);
                    if ($structured === 'UPDATED') $wasSynced = false;
                }
                $after = $this->lockedRow($legacyDb, $type, $id);
                if ($version === null && !str_contains((string) ($after['OBSERVACIONS'] ?? ''), $expectedMarker)) {
                    // A different state for the same UUID needs a versioned
                    // projection policy; do not silently call it synchronized.
                    throw SifException::conflict('UC-047 legacy summary postcondition not met');
                }
                if ($type === 'INSCRIPCIO') {
                    $afterInvoice = $this->relatedInvoice($after['FACTURA_RELACIONADA']);
                    if ($expectedLegacyInvoice !== null && $afterInvoice !== $expectedLegacyInvoice) {
                        throw SifException::conflict('UC-047 legacy invoice group postcondition not met');
                    }
                }
                $outcomes[] = [
                    'source_type' => $type, 'source_id' => $id,
                    'result' => $wasSynced ? 'ALREADY_SYNCED' : 'UPDATED',
                ];
            }
            $checkpoint?->__invoke();
            if (!$legacyDb->commit()) {
                throw SifException::unavailable('UC-047 WEB summary commit failed');
            }
            $checkpoint?->__invoke();
            return $outcomes;
        } catch (\Throwable $error) {
            if ($legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $error;
        }
    }

    /** Legacy numeric reference: 0/NULL/empty mean no historical invoice. */
    private function relatedInvoice(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        if (!is_int($value) && !is_string($value)) {
            throw SifException::conflict('UC-047 malformed legacy invoice relation requires review');
        }
        $literal = (string) $value;
        if ($literal === '' || !ctype_digit($literal)) {
            throw SifException::conflict('UC-047 malformed legacy invoice relation requires review');
        }
        $decimal = ltrim($literal, '0');
        if ($decimal === '') return null;
        $max = (string) PHP_INT_MAX;
        if (strlen($decimal) > strlen($max)
            || (strlen($decimal) === strlen($max) && strcmp($decimal, $max) > 0)) {
            throw SifException::conflict('UC-047 legacy invoice relation outside integer range');
        }
        return (int) $decimal;
    }

    /** @param list<array{type:string,id:int,legacy_invoice:?int}> $targets */
    private function assertTransactionalTables(\PDO $db, array $targets, bool $versioned): void
    {
        $tables = [];
        foreach ($targets as $target) {
            $tables[$target['type'] === 'INSCRIPCIO' ? 'inscripcions' : 'regal'] = true;
        }
        if ($versioned) {
            $tables['sif_legacy_summary_state'] = true;
            $tables['sif_legacy_summary_history'] = true;
        }
        $names = array_keys($tables);
        sort($names, SORT_STRING);
        $query = $db->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        if ($query === false) {
            throw SifException::unavailable('UC-047 cannot inspect WEB storage engine');
        }
        foreach ($names as $name) {
            if (!$query->execute([$name])) {
                throw SifException::unavailable('UC-047 WEB storage engine inspection failed');
            }
            $engine = $query->fetchColumn();
            if (!is_string($engine) || strcasecmp(trim($engine), 'InnoDB') !== 0) {
                throw SifException::conflict('UC-047 requires transactional WEB summary tables');
            }
        }
    }

    /** @return array<string, mixed> */
    private function lockedRow(\PDO $db, string $type, int $id): array
    {
        $sql = $type === 'INSCRIPCIO'
            ? 'SELECT FACTURA_RELACIONADA, OBSERVACIONS FROM inscripcions WHERE ID = ? FOR UPDATE'
            : 'SELECT OBSERVACIONS FROM regal WHERE ID = ? FOR UPDATE';
        $query = $db->prepare($sql);
        if ($query === false || !$query->execute([$id])) {
            throw SifException::unavailable('UC-047 cannot read legacy summary row');
        }
        $row = $query->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('UC-047 legacy summary source row not found');
        }
        if (!array_key_exists('OBSERVACIONS', $row)
            || ($type === 'INSCRIPCIO' && !array_key_exists('FACTURA_RELACIONADA', $row))) {
            throw SifException::conflict('UC-047 legacy summary columns not available');
        }
        return $row;
    }

    /** @return list<array{type:string,id:int,legacy_invoice:?int}> */
    public function targets(array $relations): array
    {
        $targets = [];
        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                throw SifException::validation('UC-047 invalid legacy relation');
            }
            $type = strtoupper(trim((string) ($relation['source_type'] ?? '')));
            if ($type !== 'INSCRIPCIO' && $type !== 'REGAL') {
                continue;
            }
            $rawId = $relation['source_id'] ?? null;
            if ((!is_int($rawId) && !is_string($rawId))
                || !ctype_digit((string) $rawId)
                || strlen((string) $rawId) > 18
                || (int) $rawId <= 0) {
                throw SifException::validation('UC-047 invalid legacy source ID');
            }
            $id = (int) $rawId;
            $relatedInvoice = null;
            if ($type === 'INSCRIPCIO') {
                $rawInvoice = $relation['factura_relacionada'] ?? null;
                if ($rawInvoice !== null && $rawInvoice !== '' && $rawInvoice !== 0 && $rawInvoice !== '0') {
                    if ((!is_int($rawInvoice) && !is_string($rawInvoice))
                        || !ctype_digit((string) $rawInvoice)
                        || strlen((string) $rawInvoice) > 18
                        || (int) $rawInvoice <= 0) {
                        throw SifException::validation('UC-047 invalid legacy invoice group');
                    }
                    $relatedInvoice = (int) $rawInvoice;
                }
            }
            $key = $type . ':' . $id;
            if (isset($targets[$key])) {
                $previous = $targets[$key]['legacy_invoice'];
                if ($previous !== null && $relatedInvoice !== null && $previous !== $relatedInvoice) {
                    throw SifException::conflict('UC-047 conflicting duplicate source relation');
                }
                $targets[$key]['legacy_invoice'] ??= $relatedInvoice;
                continue;
            }
            $targets[$key] = [
                'type' => $type,
                'id' => $id,
                'legacy_invoice' => $relatedInvoice,
            ];
        }
        $targets = array_values($targets);
        usort($targets, static fn (array $a, array $b): int => [$a['type'], $a['id']] <=> [$b['type'], $b['id']]);
        return $targets;
    }
}
