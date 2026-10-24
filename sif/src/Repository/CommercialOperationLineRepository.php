<?php

namespace Prisma\Sif\Repository;

// The shared PDO guard is co-located in the commercial repository already
// included by the canonical PAY release manifest.
require_once __DIR__ . '/CommercialOperationRepository.php';

final class CommercialOperationLineRepository
{
    public function findByOperationAndOrder(
        \PDO $db,
        string $uuidOperation,
        int $order,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM commercial_operation_line
                WHERE UUID_OPERATION = ? AND ORDRE = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $rows = CommercialPdoBoundary::all(
            CommercialPdoBoundary::run($db, $sql, [$uuidOperation, $order])
        );
        if (count($rows) > 1) {
            throw new \RuntimeException('Commercial operation has duplicate line order');
        }

        return $rows[0] ?? null;
    }

    public function insert(\PDO $db, array $line): void
    {
        CommercialPdoBoundary::run(
            $db,
            'INSERT INTO commercial_operation_line (
                UUID_LINE, UUID_OPERATION, PARENT_UUID_LINE, LINE_TYPE, ORDRE,
                PRODUCT_TYPE, PRODUCT_CODE, PRODUCT_EDITION, PARTICIPANT_PARTY_KEY,
                DESCRIPTION, QUANTITY, UNIT_PRICE, GROSS_AMOUNT, DISCOUNT_AMOUNT,
                NET_AMOUNT, TAX_REGIME, TAX_RATE, TAX_AMOUNT,
                EXEMPTION_OR_NON_SUBJECT_REASON, PRICE_RULE_VERSION, SNAPSHOT_JSON, STATUS
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
            $line['uuid_line'],
            $line['uuid_operation'],
            $line['parent_uuid_line'],
            $line['line_type'],
            $line['order'],
            $line['product_type'],
            $line['product_code'],
            $line['product_edition'],
            $line['participant_party_key'],
            $line['description'],
            $line['quantity'],
            $line['unit_price'],
            $line['gross_amount'],
            $line['discount_amount'],
            $line['net_amount'],
            $line['tax_regime'],
            $line['tax_rate'],
            $line['tax_amount'],
            $line['exemption_reason'],
            $line['price_rule_version'],
            $line['snapshot_json'],
            $line['status'],
        ]);
    }
}
