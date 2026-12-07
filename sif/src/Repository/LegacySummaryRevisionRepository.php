<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Allocates observed-state revisions while the caller holds the invoice session lock. */
final class LegacySummaryRevisionRepository
{
    public static function hash(string $number, string $state): string
    {
        return hash('sha256', json_encode([$number, $state], JSON_THROW_ON_ERROR));
    }

    public function capture(\PDO $db, string $invoice, string $number, string $state): array
    {
        if ($db->inTransaction()) throw SifException::conflict('UC-047 revision requires postcommit ownership');
        if (!$db->beginTransaction()) throw SifException::unavailable('UC-047 revision begin failed');
        try {
            $this->query($db, 'INSERT INTO sif_legacy_summary_revision (UUID_FACTURA, VERSION_NO, SNAPSHOT_HASH)
                VALUES (?, 0, ?) ON DUPLICATE KEY UPDATE UUID_FACTURA = UUID_FACTURA', [$invoice, '']);
            $row = $this->query($db, 'SELECT VERSION_NO, SNAPSHOT_HASH FROM sif_legacy_summary_revision
                WHERE UUID_FACTURA = ? FOR UPDATE', [$invoice])->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row) || !ctype_digit((string) ($row['VERSION_NO'] ?? ''))
                || strlen((string) $row['VERSION_NO']) > 18) {
                throw SifException::conflict('Corrupt UC-047 revision cursor');
            }
            $version = (int) $row['VERSION_NO'];
            $cursorHash = $row['SNAPSHOT_HASH'] ?? null;
            if (!is_string($cursorHash) || ($version === 0
                ? rtrim($cursorHash, ' ') !== '' : preg_match('/^[a-f0-9]{64}$/D', $cursorHash) !== 1)) {
                throw SifException::conflict('UC-047 revision cursor hash is corrupt');
            }
            $hash = self::hash($number, $state);
            if ($version === 0 || !hash_equals($cursorHash, $hash)) {
                if ($version >= 999999999999999999) throw SifException::conflict('UC-047 revision limit reached');
                $version++;
            }
            $this->query($db, 'UPDATE sif_legacy_summary_revision SET VERSION_NO = ?, SNAPSHOT_HASH = ?,
                LAST_CHECKED_AT = CURRENT_TIMESTAMP(6) WHERE UUID_FACTURA = ?', [$version, $hash, $invoice]);
            // execute() can succeed with zero matching or changed rows. Prove
            // the cursor is stored before COMMIT; callers must never project a
            // revision that SIF has not actually persisted.
            $persisted = $this->query($db, 'SELECT VERSION_NO, SNAPSHOT_HASH FROM sif_legacy_summary_revision
                WHERE UUID_FACTURA = ? FOR UPDATE', [$invoice])->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($persisted) || (string) ($persisted['VERSION_NO'] ?? '') !== (string) $version
                || !is_string($persisted['SNAPSHOT_HASH'] ?? null)
                || !hash_equals($hash, $persisted['SNAPSHOT_HASH'])) {
                throw SifException::conflict('UC-047 revision cursor postcondition failed');
            }
            if (!$db->commit()) throw SifException::unavailable('UC-047 revision commit failed');
            return ['revision' => $version, 'snapshot_hash' => $hash];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function query(\PDO $db, string $sql, array $params): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($params)) throw SifException::unavailable('UC-047 revision store unavailable');
        return $stmt;
    }
}
