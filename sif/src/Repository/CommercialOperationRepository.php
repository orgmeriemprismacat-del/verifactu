<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class CommercialOperationRepository
{
    public function findByIdempotencyKey(\PDO $db, string $idempotencyKey, bool $forUpdate = false): ?array
    {
        return $this->findOne(
            $db,
            'SELECT * FROM commercial_operation WHERE IDEMPOTENCY_KEY = ?',
            [$idempotencyKey],
            $forUpdate
        );
    }

    public function findByUuid(\PDO $db, string $uuidOperation, bool $forUpdate = false): ?array
    {
        return $this->findOne(
            $db,
            'SELECT * FROM commercial_operation WHERE UUID_OPERATION = ?',
            [$uuidOperation],
            $forUpdate
        );
    }

    /**
     * Locks the complete commercial source scope before fiscal numbering.
     *
     * Multiple commercial_operation rows may legitimately exist for the same
     * source during its lifecycle, so the schema intentionally has an index
     * rather than a UNIQUE constraint. Invoice issuance must nevertheless
     * serialize that scope and reject a second fiscal coverage.
     */
    public function findBySource(
        \PDO $db,
        string $sourceType,
        string $sourceId,
        bool $forUpdate = false
    ): array {
        $sql = 'SELECT * FROM commercial_operation
                WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?
                ORDER BY UUID_OPERATION';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return CommercialPdoBoundary::all(
            CommercialPdoBoundary::run($db, $sql, [$sourceType, $sourceId])
        );
    }


    public function findByIntentUuid(\PDO $db, string $uuidIntent, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM commercial_operation WHERE UUID_INTENT = ? LIMIT 2';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $rows = CommercialPdoBoundary::all(
            CommercialPdoBoundary::run($db, $sql, [$uuidIntent])
        );
        if ($rows === []) {
            return null;
        }
        if (count($rows) > 1) {
            throw SifException::conflict('Redsys intent is linked to multiple commercial operations');
        }

        return $rows[0];
    }

    public function insert(\PDO $db, array $operation): array
    {
        CommercialPdoBoundary::run(
            $db,
            'INSERT INTO commercial_operation (
                UUID_OPERATION, IDEMPOTENCY_KEY, OPERATION_TYPE, SOURCE_CHANNEL,
                SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION,
                CLASSIFICATION, CLASSIFICATION_REASON, STATUS, CURRENCY,
                GROSS_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT,
                PRICE_SNAPSHOT_JSON, CAPACITY_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON,
                EXPIRES_AT, CREATED_BY
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
            $operation['uuid_operation'],
            $operation['idempotency_key'],
            $operation['operation_type'],
            $operation['source_channel'],
            $operation['source_type'],
            $operation['source_id'],
            $operation['product_type'],
            $operation['product_code'],
            $operation['product_edition'],
            $operation['classification'],
            $operation['classification_reason'],
            $operation['status'],
            $operation['currency'],
            $operation['gross_amount'],
            $operation['discount_amount'],
            $operation['net_amount'],
            $operation['price_snapshot_json'],
            $operation['capacity_snapshot_json'],
            $operation['tax_snapshot_json'],
            $operation['expires_at'],
            $operation['created_by'],
        ]);

        return [
            'uuid_operation' => $operation['uuid_operation'],
            'idempotency_key' => $operation['idempotency_key'],
            'status' => $operation['status'],
            'idempotency_reused' => false,
        ];
    }

    public function linkIntent(
        \PDO $db,
        string $uuidOperation,
        string $uuidIntent,
        ?string $expectedCurrentIntent = null
    ): void {
        $operation = $this->findByUuid($db, $uuidOperation, true);
        if ($operation === null) {
            throw SifException::notFound('Commercial operation not found');
        }

        $current = $this->nullableString($operation['UUID_INTENT'] ?? null);
        if ($current === $uuidIntent) {
            return;
        }
        if ($current !== $expectedCurrentIntent) {
            throw SifException::conflict('Commercial operation intent link changed concurrently');
        }

        $sql = 'UPDATE commercial_operation
             SET UUID_INTENT = ?
             WHERE UUID_OPERATION = ?
               AND ' . ($expectedCurrentIntent === null ? 'UUID_INTENT IS NULL' : 'UUID_INTENT = ?');
        $params = [$uuidIntent, $uuidOperation];
        if ($expectedCurrentIntent !== null) {
            $params[] = $expectedCurrentIntent;
        }
        $stmt = CommercialPdoBoundary::run($db, $sql, $params);

        if (CommercialPdoBoundary::affected($stmt) !== 1) {
            throw SifException::conflict('Commercial operation intent link could not be updated');
        }
    }


    public function linkInvoice(
        \PDO $db,
        string $uuidOperation,
        string $uuidFactura
    ): void {
        $operation = $this->findByUuid($db, $uuidOperation, true);
        if ($operation === null) {
            throw SifException::notFound('Commercial operation not found');
        }

        $current = $this->nullableString($operation['UUID_FACTURA'] ?? null);
        if ($current === $uuidFactura) {
            return;
        }
        if ($current !== null) {
            throw SifException::conflict('Commercial operation is already linked to another invoice');
        }

        $stmt = CommercialPdoBoundary::run(
            $db,
            'UPDATE commercial_operation
             SET UUID_FACTURA = ?
             WHERE UUID_OPERATION = ?
               AND UUID_FACTURA IS NULL',
            [$uuidFactura, $uuidOperation]
        );

        if (CommercialPdoBoundary::affected($stmt) !== 1) {
            $latest = $this->findByUuid($db, $uuidOperation, true);
            if ($latest !== null
                && $this->nullableString($latest['UUID_FACTURA'] ?? null) === $uuidFactura
            ) {
                return;
            }

            throw SifException::conflict('Commercial operation invoice link could not be updated');
        }
    }

    /**
     * Legacy projection: the FIRST invoice stays on commercial_operation.
     * Later fractional invoices belong to commercial_course_invoice_coverage
     * and must not overwrite the first invoice's immutable pointer.
     */
    public function linkFirstInvoiceIfAbsent(
        \PDO $db,
        string $uuidOperation,
        string $uuidFactura
    ): void {
        $operation = $this->findByUuid($db, $uuidOperation, true);
        if ($operation === null) {
            throw SifException::notFound('Commercial operation not found');
        }
        if ($this->nullableString($operation['UUID_FACTURA'] ?? null) !== null) {
            return;
        }
        $this->linkInvoice($db, $uuidOperation, $uuidFactura);
    }

    /**
     * UUID_FACTURA remains the primary historic invoice pointer, never an
     * exclusive one-invoice limit. Additional fiscal documents are linked
     * through operation_line_invoice_link, after the invoice graph is issued.
     */
    public function linkOrVerifyFiscalInvoice(
        \PDO $db,
        string $uuidOperation,
        string $uuidFactura
    ): void {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Commercial invoice linkage needs a transaction');
        }
        $operation = $this->findByUuid($db, $uuidOperation, true);
        if ($operation === null) {
            throw SifException::notFound('Commercial operation not found');
        }

        $stmt = CommercialPdoBoundary::run(
            $db,
            'SELECT COUNT(*)
             FROM operation_line_invoice_link l
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
             WHERE col.UUID_OPERATION = ?
               AND fl.UUID_FACTURA = ?
               AND l.LINK_TYPE = ?',
            [$uuidOperation, $uuidFactura, 'MATERIALISED_AS']
        );
        if (CommercialPdoBoundary::count($stmt) < 1) {
            throw SifException::conflict(
                'Fiscal invoice does not materialize this commercial operation'
            );
        }

        $primary = $this->nullableString($operation['UUID_FACTURA'] ?? null);
        if ($primary === null) {
            $this->linkInvoice($db, $uuidOperation, $uuidFactura);
        }
        // For the second and subsequent invoices, preserve the primary UUID
        // and use the checked immutable fiscal line links above.
    }

    public function updateStatus(\PDO $db, string $uuidOperation, string $status): void
    {
        $stmt = CommercialPdoBoundary::run(
            $db,
            'UPDATE commercial_operation
             SET STATUS = ?, UPDATED_AT = CURRENT_TIMESTAMP
             WHERE UUID_OPERATION = ?',
            [$status, $uuidOperation]
        );

        $affected = CommercialPdoBoundary::affected($stmt);
        if ($affected > 1) {
            throw new \RuntimeException('Commercial operation status update affected multiple rows');
        }

        if ($affected !== 1) {
            $current = $this->findByUuid($db, $uuidOperation, true);
            if ($current !== null && (string) $current['STATUS'] === $status) {
                return;
            }

            throw SifException::conflict('Commercial operation status could not be updated');
        }
    }

    private function findOne(\PDO $db, string $sql, array $params, bool $forUpdate): ?array
    {
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return CommercialPdoBoundary::one(
            CommercialPdoBoundary::run($db, $sql, $params)
        );
    }

    private function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}

/**
 * Deployment note: this internal companion is co-located with its main
 * commercial repository. The PAY release manifest already includes this file;
 * no separate helper path or modification of the manifest owned by another PR
 * is necessary. Related repositories require_once this canonical source.
 */
/**
 * Fail-closed PDO boundary for UC-020 commercial state and its shared ledgers.
 * Never interpret a failed SQL statement as an absent row or successful write.
 * This class does not change SQL, transactions, locks, or business decisions.
 */
final class CommercialPdoBoundary
{
    public static function run(\PDO $db, string $sql, array $parameters): \PDOStatement
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || $statement->execute($parameters) !== true) {
                throw SifException::unavailable('Commercial persistence unavailable');
            }
            return $statement;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Commercial persistence unavailable');
        }
    }

    public static function one(\PDOStatement $statement): ?array
    {
        try {
            $row = $statement->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                self::assertNoSqlError($statement);
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('Commercial result unavailable');
            }
            return $row;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Commercial result unavailable');
        }
    }

    public static function all(\PDOStatement $statement): array
    {
        try {
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Commercial result unavailable');
            }
            return $rows;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Commercial result unavailable');
        }
    }

    public static function count(\PDOStatement $statement): int
    {
        try {
            $value = $statement->fetchColumn();
            if ((!is_string($value) && !is_int($value))
                || preg_match('/^(?:0|[1-9][0-9]*)$/D', (string) $value) !== 1
                || strlen((string) $value) > strlen((string) PHP_INT_MAX)
                || (strlen((string) $value) === strlen((string) PHP_INT_MAX)
                    && strcmp((string) $value, (string) PHP_INT_MAX) > 0)) {
                throw SifException::unavailable('Commercial count unavailable');
            }
            return (int) $value;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Commercial count unavailable');
        }
    }

    public static function affected(\PDOStatement $statement): int
    {
        try {
            $count = $statement->rowCount();
            if (!is_int($count) || $count < 0) {
                throw SifException::unavailable('Commercial mutation result unavailable');
            }
            return $count;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Commercial mutation result unavailable');
        }
    }

    private static function assertNoSqlError(\PDOStatement $statement): void
    {
        $state = $statement->errorCode();
        if (!in_array($state, ['00000', '02000'], true)) {
            throw SifException::unavailable('Commercial result unavailable');
        }
    }
}
