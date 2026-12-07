<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Participates in the caller-owned WEB transaction, including legacy row locks. */
final class VersionedLegacySummaryRepository
{
    public function apply(\PDO $db, string $invoice, string $type, int $id,
        string $number, string $state, array $version): string
    {
        if (!$db->inTransaction()) throw SifException::conflict('Versioned WEB summary requires an owned transaction');
        if (!is_int($version['revision'] ?? null) || $version['revision'] < 1
            || !is_string($version['snapshot_hash'] ?? null)
            || !hash_equals(LegacySummaryRevisionRepository::hash($number, $state), $version['snapshot_hash'])
            || preg_match('/^[a-f0-9]{64}$/D', (string) ($version['projection_key'] ?? '')) !== 1) {
            throw SifException::validation('Invalid UC-047 version identity');
        }
        $current = $this->read($db, $invoice, $type, $id);
        if ($current === null) {
            // A newly linked source can start at the invoice's current
            // revision, but a deleted state row must not silently restart
            // while immutable history for the same invoice/source remains.
            $historyVersion = $this->query($db,
                'SELECT VERSION_NO FROM sif_legacy_summary_history
                 WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? LIMIT 1',
                [$invoice, $type, $id])->fetchColumn();
            if ($historyVersion !== false) {
                throw SifException::conflict('UC-047 WEB state missing with prior immutable history');
            }
        }
        if ($current !== null) {
            // An advancing version must not silently skip a missing/corrupt
            // previous history row. Read and prove the currently applied
            // revision before inserting the next immutable history record.
            $previousRaw = $current['VERSION_NO'] ?? null;
            $previousNumber = $current['NUM_VISIBLE'] ?? null;
            $previousState = $current['ESTAT_COBRAMENT'] ?? null;
            $previousHash = $current['SNAPSHOT_HASH'] ?? null;
            $previousKey = $current['PROJECTION_KEY'] ?? null;
            if ((!is_int($previousRaw) && !is_string($previousRaw))
                || !ctype_digit((string) $previousRaw)
                || strlen((string) $previousRaw) > 18 || (int) $previousRaw < 1
                || !is_string($previousNumber) || $previousNumber === ''
                || strlen($previousNumber) > 120
                || !in_array($previousState,
                    ['PENDING', 'PARTIAL', 'PAID', 'OVERPAID', 'REFUNDED', 'PARTIALLY_REFUNDED'], true)
                || !is_string($previousHash)
                || !hash_equals(LegacySummaryRevisionRepository::hash($previousNumber, $previousState), $previousHash)
                || !is_string($previousKey) || preg_match('/^[a-f0-9]{64}$/D', $previousKey) !== 1) {
                throw SifException::conflict('UC-047 previous WEB state is corrupt');
            }
            $previous = (int) $previousRaw;
            if ($previous > $version['revision']) throw SifException::conflict('UC-047 stale WEB revision refused');
            $this->assertHistory($db, $invoice, $type, $id, $previousNumber, $previousState,
                ['revision' => $previous, 'snapshot_hash' => $previousHash, 'projection_key' => $previousKey]);
            if ($previous === $version['revision']) {
                // A distinct retry key for the same observed state remains idempotent.
                // The persisted key, however, must match its immutable history.
                $this->assertRow($current, $number, $state,
                    ['revision' => $previous, 'snapshot_hash' => $previousHash, 'projection_key' => $previousKey]);
                return 'ALREADY_SYNCED';
            }
        }
        $params = [$invoice, $type, $id, $version['revision'], $number, $state,
            $version['snapshot_hash'], $version['projection_key']];
        $this->query($db, 'INSERT INTO sif_legacy_summary_history
            (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $params);
        if ($current === null) {
            $this->query($db, 'INSERT INTO sif_legacy_summary_state
                (UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $params);
        } else {
            $this->query($db, 'UPDATE sif_legacy_summary_state SET VERSION_NO = ?, NUM_VISIBLE = ?, ESTAT_COBRAMENT = ?,
                SNAPSHOT_HASH = ?, PROJECTION_KEY = ?, UPDATED_AT = CURRENT_TIMESTAMP(6)
                WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? AND VERSION_NO < ?',
                [$version['revision'], $number, $state, $version['snapshot_hash'], $version['projection_key'],
                    $invoice, $type, $id, $version['revision']]);
        }
        $after = $this->read($db, $invoice, $type, $id);
        if ($after === null) throw SifException::conflict('UC-047 structured WEB summary disappeared');
        $this->assertRow($after, $number, $state, $version);
        $this->assertHistory($db, $invoice, $type, $id, $number, $state, $version);
        return 'UPDATED';
    }

    private function read(\PDO $db, string $invoice, string $type, int $id): ?array
    {
        $row = $this->query($db, 'SELECT VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY
            FROM sif_legacy_summary_state WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? FOR UPDATE',
            [$invoice, $type, $id])->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertHistory(\PDO $db, string $invoice, string $type, int $id,
        string $number, string $state, array $version): void
    {
        $row = $this->query($db, 'SELECT VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY
            FROM sif_legacy_summary_history WHERE UUID_FACTURA = ? AND SOURCE_TYPE = ? AND SOURCE_ID = ? AND VERSION_NO = ?',
            [$invoice, $type, $id, $version['revision']])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) throw SifException::conflict('UC-047 immutable WEB history is missing');
        $this->assertRow($row, $number, $state, $version);
    }

    private function assertRow(array $row, string $number, string $state, array $version): void
    {
        if ((string) ($row['VERSION_NO'] ?? '') !== (string) $version['revision']
            || ($row['NUM_VISIBLE'] ?? null) !== $number || ($row['ESTAT_COBRAMENT'] ?? null) !== $state
            || ($row['SNAPSHOT_HASH'] ?? null) !== $version['snapshot_hash']
            || !is_string($row['PROJECTION_KEY'] ?? null)
            || !hash_equals((string) $version['projection_key'], $row['PROJECTION_KEY'])) {
            throw SifException::conflict('UC-047 WEB version postcondition failed');
        }
    }

    private function query(\PDO $db, string $sql, array $params): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) throw SifException::unavailable('Versioned WEB summary unavailable');
        return $stmt;
    }
}
