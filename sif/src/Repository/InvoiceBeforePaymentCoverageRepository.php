<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class InvoiceBeforePaymentCoverageRepository
{
    public function claim(
        \PDO $db,
        array $relations,
        string $uuidFactura,
        string $idempotencyKey
    ): void {
        $origins = $this->inscriptionOrigins($relations);

        $stmt = $db->prepare(
            'INSERT INTO invoice_before_payment_coverage (
                SOURCE_TYPE, SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
            ) VALUES (?, ?, ?, ?)'
        );

        if (!$stmt instanceof \PDOStatement) {
            throw SifException::unavailable('UC004 coverage claim could not be prepared');
        }

        foreach ($origins as $sourceId) {
            if ($stmt->execute([
                'INSCRIPCIO',
                $sourceId,
                $uuidFactura,
                $idempotencyKey,
            ]) !== true) {
                // The fiscal caller owns the enclosing transaction; never
                // silently commit an invoice without its origin claim.
                throw SifException::unavailable('UC004 coverage claim could not be persisted');
            }
        }
    }

    public function findClaims(\PDO $db, array $relations, bool $forUpdate = false): array
    {
        $origins = $this->inscriptionOrigins($relations);
        $placeholders = implode(',', array_fill(0, count($origins), '?'));

        try {
            $stmt = $db->prepare(
                'SELECT SOURCE_ID, UUID_FACTURA, IDEMPOTENCY_KEY
                 FROM invoice_before_payment_coverage
                 WHERE SOURCE_TYPE = ?
                   AND SOURCE_ID IN (' . $placeholders . ')
                 ORDER BY SOURCE_ID' . ($forUpdate ? ' FOR UPDATE' : '')
            );
            if (!$stmt instanceof \PDOStatement) {
                throw SifException::unavailable('UC004 coverage lookup could not be prepared');
            }
            if ($stmt->execute(array_merge(['INSCRIPCIO'], $origins)) !== true) {
                throw SifException::unavailable('UC004 coverage lookup could not be executed');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                // A failed SELECT is not evidence that no fiscal claim exists.
                throw SifException::unavailable('UC004 coverage lookup returned no usable result');
            }
        } catch (\PDOException $error) {
            // A thrown SQL read error means coverage is UNKNOWN, never empty.
            // Do not catch PDO exceptions in claim(): the issuer must still
            // detect UNIQUE conflicts and apply its transactional 409 policy.
            throw new SifException('UC004 coverage lookup failed',503,$error);
        }

        return $rows;
    }

    private function inscriptionOrigins(array $relations): array
    {
        $origins = [];
        $seen = [];

        foreach ($relations as $relation) {
            if (!is_array($relation)) {
                continue;
            }

            if (strtoupper(trim((string) ($relation['source_type'] ?? ''))) !== 'INSCRIPCIO') {
                continue;
            }

            if (strtoupper(trim((string) ($relation['relation_type'] ?? 'ORIGIN'))) !== 'ORIGIN') {
                continue;
            }

            $sourceId = $this->positiveSourceId($relation['source_id'] ?? null);
            if (isset($seen[$sourceId])) {
                throw SifException::validation(
                    "Invoice before payment coverage has duplicate INSCRIPCIO source_id {$sourceId}"
                );
            }

            $seen[$sourceId] = true;
            $origins[] = $sourceId;
        }

        if ($origins === []) {
            throw SifException::validation(
                'Invoice before payment coverage requires at least one INSCRIPCIO/ORIGIN relation'
            );
        }

        return $origins;
    }

    private function positiveSourceId(mixed $sourceId): int
    {
        // Claims must bind exactly the requested INSCRIPCIO. In particular,
        // casting an overflowed or scientific string may alias another ID.
        if (!is_int($sourceId) && !is_string($sourceId)) {
            throw SifException::validation(
                'Invoice before payment coverage requires a positive INSCRIPCIO source_id'
            );
        }

        $raw = (string) $sourceId;
        if ($raw === '' || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            throw SifException::validation(
                'Invoice before payment coverage requires a positive INSCRIPCIO source_id'
            );
        }

        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === '' || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)
        ) {
            throw SifException::validation(
                'Invoice before payment coverage requires a positive INSCRIPCIO source_id'
            );
        }

        return (int) $digits;
    }
}
