<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Post-commit WEB/legacy projection of an already confirmed PACK/GRUP
 * receipt. The SIF database is immutable source of money, not legacy rows.
 *
 * Must be retried on failure by the callback worker. Projected totals are
 * absolute and idempotent; no second CHARGE or invoice is ever generated.
 */
final class SharedReceiptLegacyProjectionService
{
    public function sync(\PDO $sifDb, \PDO $legacyDb, array $sync): array
    {
        $uuidOperation = strtolower(trim((string) ($sync['uuid_operation'] ?? '')));
        $dsOrder = trim((string) ($sync['ds_order'] ?? ''));
        $type = (string) ($sync['source_type'] ?? '');
        $idpag = (int) ($sync['idpag'] ?? 0);
        $movementDate = trim((string) ($sync['movement_date'] ?? ''));
        if (!in_array($type, ['PACK','GRUP'], true) || $idpag <= 0 || $dsOrder === ''
            || $movementDate === '' || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation)) {
            throw SifException::validation('Invalid shared legacy reconciliation identity');
        }
        $payment = $sifDb->prepare(
            "SELECT UUID_PAYMENT FROM payment_transaction
             WHERE DS_ORDER = ? AND IDPAG = ? AND TIPUS_MOVIMENT = 'CHARGE'
                   AND ESTAT = 'CONFIRMED'"
        );
        $payment->execute([$dsOrder, $idpag]);
        $uuidPayment = $payment->fetchColumn();
        if (!is_string($uuidPayment) || $uuidPayment === '' || $payment->fetchColumn() !== false) {
            throw SifException::conflict('Shared legacy projection requires exactly one confirmed charge');
        }
        $operationStmt = $sifDb->prepare(
            'SELECT SOURCE_TYPE, SOURCE_ID, NET_AMOUNT FROM commercial_operation
             WHERE UUID_OPERATION = ?'
        );
        $operationStmt->execute([$uuidOperation]);
        $operation = $operationStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($operation)
            || ($type === 'GRUP' && (
                (string) $operation['SOURCE_TYPE'] !== 'GRUP_INVOICE'
                || (string) $operation['SOURCE_ID'] !== 'IDPAG:' . $idpag
            ))
            || ($type === 'PACK' && (
                (string) $operation['SOURCE_TYPE'] !== 'PACK_PAYMENT'
                || !str_starts_with((string) $operation['SOURCE_ID'], 'IDPAG:' . $idpag . '|PACK:')
            ))) {
            throw SifException::conflict('Shared projection references another SIF commercial obligation');
        }
        $lineStmt = $sifDb->prepare(
            'SELECT SNAPSHOT_JSON, NET_AMOUNT FROM commercial_operation_line
             WHERE UUID_OPERATION = ? ORDER BY ORDRE'
        );
        $lineStmt->execute([$uuidOperation]);
        $targets = [];
        $contract = 0;
        foreach ($lineStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true);
            $id = is_array($snapshot) ? (int) ($snapshot['source_id'] ?? 0) : 0;
            $cap = $this->cents($row['NET_AMOUNT']);
            if ($id <= 0 || isset($targets[$id]) || $cap <= 0
                || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw SifException::conflict('Shared projection has ambiguous enrollment lines');
            }
            $targets[$id] = ['cap' => $cap, 'paid' => 0];
            $contract += $cap;
        }
        if ($targets === [] || $contract !== $this->cents($operation['NET_AMOUNT'])) {
            throw SifException::conflict('Shared projection commercial sum differs from its obligation');
        }
        $lots = $sifDb->prepare(
            'SELECT fm.ID_INSC_DESTI, fm.IMPORT, fm.MOVEMENT_TYPE,
                    pt.UUID_PAYMENT, pt.IMPORT AS RECEIPT_AMOUNT, pt.ESTAT, pt.TIPUS_MOVIMENT
             FROM enrollment_fund_movement fm
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = fm.UUID_PAYMENT
             WHERE fm.UUID_OPERATION = ? ORDER BY fm.ID'
        );
        $lots->execute([$uuidOperation]);
        $seenPayments = [];
        $charged = 0;
        foreach ($lots->fetchAll(\PDO::FETCH_ASSOC) as $lot) {
            $id = (int) $lot['ID_INSC_DESTI'];
            $payUuid = (string) $lot['UUID_PAYMENT'];
            $value = $this->cents($lot['IMPORT']);
            if (!isset($targets[$id]) || $value <= 0
                || (string) $lot['MOVEMENT_TYPE'] !== 'EXTERNAL_ALLOCATION'
                || (string) $lot['ESTAT'] !== 'CONFIRMED'
                || (string) $lot['TIPUS_MOVIMENT'] !== 'CHARGE') {
                throw SifException::conflict('Shared projected money contains unsupported adjustment');
            }
            $targets[$id]['paid'] += $value;
            if ($targets[$id]['paid'] > $targets[$id]['cap']) {
                throw SifException::conflict('SIF projected enrollment is overpaid');
            }
            $seenPayments[$payUuid] = true;
            $charged += $value;
        }
        if (!isset($seenPayments[$uuidPayment]) || $charged <= 0) {
            throw SifException::conflict('Shared confirmed charge is missing from its fund lineage');
        }
        // Refund/compensation means a different approved projection is required.
        $adjustments = $sifDb->prepare(
            "SELECT COUNT(*) FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID IN (
                SELECT ID FROM factura_linia WHERE UUID_FACTURA = pa.UUID_FACTURA
             )
             JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             WHERE col.UUID_OPERATION = ?
               AND (pt.TIPUS_MOVIMENT <> 'CHARGE' OR pt.ESTAT <> 'CONFIRMED')"
        );
        $adjustments->execute([$uuidOperation]);
        if ((int) $adjustments->fetchColumn() > 0) {
            throw SifException::conflict('Shared legacy projection has unsupported historical adjustments');
        }

        ksort($targets, SORT_NUMERIC);
        $owns = !$legacyDb->inTransaction();
        if ($owns) {
            $legacyDb->beginTransaction();
        }
        try {
            $fullyPaid = true;
            foreach ($targets as $id => $target) {
                $stmt = $legacyDb->prepare(
                    'SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT
                     FROM inscripcions WHERE ID = ? FOR UPDATE'
                );
                $stmt->execute([$id]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($row) || (int) $row['IDPAG'] !== $idpag
                    || (string) $row['TIPUS_INSC'] !== ($type === 'GRUP' ? 'G' : 'P')
                    || $this->cents((string) $row['A_PAGAR']) !== $target['cap']
                    || $this->cents((string) $row['PAGAMENT']) > $target['paid']) {
                    throw SifException::conflict('Legacy enrollment differs from confirmed SIF fund target');
                }
                if ($target['paid'] !== $target['cap']) {
                    $fullyPaid = false;
                }
                $legacyDb->prepare(
                    "UPDATE inscripcions SET PAGAMENT = ?,
                       \`DATA PAG\` = CASE WHEN ? >= A_PAGAR
                            THEN COALESCE(NULLIF(\`DATA PAG\`, ''), ?)
                            ELSE \`DATA PAG\` END,
                       \`INSC CURS\` = CASE WHEN ? >= A_PAGAR AND \`INSC CURS\` = 'M'
                            THEN '1' ELSE \`INSC CURS\` END
                     WHERE ID = ?"
                )->execute([
                    $this->money($target['paid']),
                    $this->money($target['paid']), $movementDate,
                    $this->money($target['paid']), $id,
                ]);
            }
            if ($owns) {
                $legacyDb->commit();
            }
        } catch (\Throwable $e) {
            if ($owns && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
        return ['ok' => true, 'inscription_count' => count($targets), 'fully_paid' => $fullyPaid];
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $raw)) {
            throw SifException::validation('Shared projection requires exact decimal money');
        }
        [$whole, $part] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($part, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
