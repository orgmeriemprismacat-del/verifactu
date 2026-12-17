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
        if (!TransitionalLegacyFamilyProjectionBoundary::enabled()) {
            return $this->syncLocked($sifDb, $legacyDb, $sync, null);
        }
        if ($sifDb === $legacyDb || $sifDb->inTransaction() || $legacyDb->inTransaction()
            || $sifDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $legacyDb->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('Shared receipt projection requires fresh owned sessions');
        }
        $operation = strtolower(trim((string) ($sync['uuid_operation'] ?? '')));
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $operation)) {
            throw SifException::validation('Invalid shared operation identity');
        }
        // Discover the whole commercial family, not the selected recipients.
        // This is only lock scope; all proof is read again inside the fence.
        $ids = $this->discoverFamily($sifDb, $operation);
        return (new TransitionalLegacyFamilyProjectionBoundary())->run($sifDb, $legacyDb, $ids,
            function (bool $fenced) use ($sifDb, $legacyDb, $sync, $ids): array {
                if (!$fenced) throw SifException::conflict('Shared receipt transitional fence unavailable');
                return $this->syncLocked($sifDb, $legacyDb, $sync, $ids);
            });
    }

    private function discoverFamily(\PDO $sif, string $operation): array
    {
        $q = $sif->prepare('SELECT SNAPSHOT_JSON FROM commercial_operation_line
            WHERE UUID_OPERATION = ? ORDER BY ORDRE LIMIT 201');
        if (!$q || !$q->execute([$operation])) throw SifException::conflict('Shared commercial family unavailable');
        $ids = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $snapshot = json_decode((string) ($row['SNAPSHOT_JSON'] ?? ''), true);
            $id = is_array($snapshot) ? $this->canonicalPositiveId($snapshot['source_id'] ?? null) : null;
            if ($id === null || $id > 2147483647 || isset($ids[$id])
                || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw SifException::conflict('Invalid shared commercial family');
            }
            $ids[$id] = $id;
        }
        if ($ids === [] || count($ids) > 200) throw SifException::conflict('Invalid bounded shared commercial family');
        ksort($ids, SORT_NUMERIC);
        return array_values($ids);
    }

    private function syncLocked(\PDO $sifDb, \PDO $legacyDb, array $sync, ?array $lockedIds): array
    {
        $uuidOperation = strtolower(trim((string) ($sync['uuid_operation'] ?? '')));
        $dsOrder = trim((string) ($sync['ds_order'] ?? ''));
        $type = (string) ($sync['source_type'] ?? '');
        $idpag = $this->canonicalPositiveId($sync['idpag'] ?? null);
        if ($idpag === null) {
            throw SifException::validation('Invalid shared legacy IDPAG');
        }
        $movementDate = trim((string) ($sync['movement_date'] ?? ''));
        if (!in_array($type, ['PACK','GRUP'], true) || $idpag <= 0 || $dsOrder === ''
            || $movementDate === '' || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation)) {
            throw SifException::validation('Invalid shared legacy reconciliation identity');
        }
        $selectedIds = null;
        $scopedPayment = null;
        if (array_key_exists('recipient_scoped_protocol', $sync)) {
            if ($sync['recipient_scoped_protocol'] !== RecipientScopedReceiptContract::PROTOCOL) {
                throw SifException::conflict('Unknown recipient legacy projection protocol');
            }
            $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
            if (!is_array($intent)) throw SifException::conflict('Recipient legacy projection lost its frozen intent');
            $receipt = RecipientScopedReceiptContract::fromIntent($intent);
            if ($receipt['uuid_operation'] !== $uuidOperation || $receipt['source_type'] !== $type
                || $receipt['idpag'] !== $idpag
                || ($sync['selected_inscription_ids'] ?? null) !== $receipt['selected_inscription_ids']) {
                throw SifException::conflict('Recipient legacy projection differs from the selected frozen receipt');
            }
            $requestStmt = $sifDb->prepare(
                'SELECT STATUS, UUID_PAYMENT, SNAPSHOT_SHA256 FROM shared_recipient_payment_request WHERE REQUEST_KEY = ?'
            );
            $requestStmt->execute([$receipt['request_key']]);
            $request = $requestStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($request) || $request['STATUS'] !== 'SETTLED'
                || !is_string($request['UUID_PAYMENT'])
                || !hash_equals($receipt['snapshot_sha256'], (string) $request['SNAPSHOT_SHA256'])) {
                throw SifException::conflict('Recipient legacy projection has no committed scoped settlement');
            }
            $selectedIds = $receipt['selected_inscription_ids'];
            $scopedPayment = $request['UUID_PAYMENT'];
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
        if ($scopedPayment !== null && $uuidPayment !== $scopedPayment) {
            throw SifException::conflict('Recipient legacy projection has a different original CHARGE');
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
            $id = is_array($snapshot)
                ? $this->canonicalPositiveId($snapshot['source_id'] ?? null) : null;
            $cap = $this->cents($row['NET_AMOUNT']);
            if ($id === null || isset($targets[$id]) || $cap <= 0
                || ($snapshot['source_type'] ?? null) !== 'INSCRIPCIO') {
                throw SifException::conflict('Shared projection has ambiguous enrollment lines');
            }
            $targets[$id] = ['cap' => $cap, 'paid' => 0];
            $contract += $cap;
        }
        if ($targets === [] || $contract !== $this->cents($operation['NET_AMOUNT'])) {
            throw SifException::conflict('Shared projection commercial sum differs from its obligation');
        }
        if ($lockedIds !== null) {
            if (!$sifDb->inTransaction()) throw SifException::conflict('Shared receipt fence lost');
            (new TransitionalLegacyFamilyProjectionBoundary())->assertExactIds(array_keys($targets), $lockedIds);
        }
        // Reconcile ALL invoice allocations for this commercial obligation
        // against ALL original owner-verified enrollment fund lots. Merely
        // summing the lots is unsafe: a confirmed CHARGE may have no lots, or
        // one partial lot, and would otherwise understate the WEB projection.
        $invoiceAssignments = $sifDb->prepare(
            "SELECT pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT AS AMOUNT,
                    pt.IMPORT AS RECEIPT_AMOUNT, pt.ESTAT AS PAYMENT_STATUS,
                    pt.TIPUS_MOVIMENT AS PAYMENT_TYPE,
                    (SELECT COALESCE(SUM(pa2.IMPORT_ASSIGNAT), 0)
                     FROM payment_allocation pa2
                     WHERE pa2.UUID_PAYMENT = pa.UUID_PAYMENT) AS GLOBAL_ALLOCATED
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA IN (
                SELECT DISTINCT fl.UUID_FACTURA
                FROM commercial_operation_line col
                JOIN operation_line_invoice_link l ON l.UUID_LINE = col.UUID_LINE
                JOIN factura_linia fl ON fl.ID = l.FACTURA_LINE_ID
                WHERE col.UUID_OPERATION = ?
             )
             ORDER BY pa.UUID_PAYMENT, pa.UUID_FACTURA, pa.ID"
        );
        $invoiceAssignments->execute([$uuidOperation]);
        $allocations = [];
        foreach ($invoiceAssignments->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $allocations[] = [
                'uuid_payment' => (string) $row['UUID_PAYMENT'],
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                'amount' => (string) $row['AMOUNT'],
                'receipt_amount' => (string) $row['RECEIPT_AMOUNT'],
                'global_allocated' => (string) $row['GLOBAL_ALLOCATED'],
                'status' => (string) $row['PAYMENT_STATUS'],
                'movement_type' => (string) $row['PAYMENT_TYPE'],
            ];
        }
        $lotStmt = $sifDb->prepare(
            'SELECT fm.UUID_PAYMENT, fm.UUID_FACTURA, fm.ID_FACTURA_LINIA,
                    fm.ID_INSC_DESTI, fm.IMPORT, fm.MOVEMENT_TYPE,
                    own.UUID_MOVEMENT AS OWNER_EVIDENCE,
                    own.SOURCE_TYPE AS OWNER_SOURCE_TYPE,
                    fl.SOURCE_TYPE AS FISCAL_SOURCE_TYPE,
                    fl.SOURCE_ID AS FISCAL_SOURCE_ID,
                    col.UUID_OPERATION AS LINE_OPERATION, l.LINK_TYPE
             FROM enrollment_fund_movement fm
             LEFT JOIN shared_receipt_fund_ownership own
               ON own.UUID_MOVEMENT = fm.UUID_MOVEMENT
              AND own.UUID_PAYMENT = fm.UUID_PAYMENT
             LEFT JOIN factura_linia fl
               ON fl.ID = fm.ID_FACTURA_LINIA
              AND fl.UUID_FACTURA = fm.UUID_FACTURA
             LEFT JOIN operation_line_invoice_link l ON l.FACTURA_LINE_ID = fl.ID
             LEFT JOIN commercial_operation_line col ON col.UUID_LINE = l.UUID_LINE
             WHERE fm.UUID_OPERATION = ?
             ORDER BY fm.ID'
        );
        $lotStmt->execute([$uuidOperation]);
        $lots = [];
        foreach ($lotStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $lots[] = [
                'uuid_payment' => (string) $row['UUID_PAYMENT'],
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                // Preserve SQL source types through the fiscal guard.
                // Casting here would hide e.g. "701suffix" or "0701".
                'invoice_line_id' => $row['ID_FACTURA_LINIA'] ?? null,
                'id_insc' => $row['ID_INSC_DESTI'] ?? null,
                'amount' => (string) $row['IMPORT'],
                'movement_type' => (string) $row['MOVEMENT_TYPE'],
                'owner_evidence' => (string) ($row['OWNER_EVIDENCE'] ?? ''),
                'owner_source_type' => (string) ($row['OWNER_SOURCE_TYPE'] ?? ''),
                'fiscal_source_type' => (string) ($row['FISCAL_SOURCE_TYPE'] ?? ''),
                'fiscal_source_id' => $row['FISCAL_SOURCE_ID'] ?? null,
                'line_operation' => (string) ($row['LINE_OPERATION'] ?? ''),
                'link_type' => (string) ($row['LINK_TYPE'] ?? ''),
            ];
        }
        $verified = (new SharedReceiptLegacyLedgerPolicy())->verify(
            $uuidOperation, $uuidPayment, $type, $allocations, $lots, $targets
        );
        foreach ($verified['paid_by_enrollment'] as $idInsc => $paid) {
            $targets[$idInsc]['paid'] = $paid;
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

        if ($lockedIds !== null) {
            $boundary = new TransitionalLegacyFamilyProjectionBoundary();
            ksort($targets, SORT_NUMERIC);
            foreach ($targets as $id => $target) {
                $boundary->assertEnrollmentLedger($sifDb, $id, $target['paid']);
            }
        }

        // Reconcile the entire immutable fiscal family before narrowing the WEB
        // projection to the precisely authorized UC-088 recipient scope.
        if ($selectedIds !== null) {
            $selectedTargets = [];
            foreach ($selectedIds as $id) {
                if (!isset($targets[$id])) {
                    throw SifException::conflict('Selected legacy enrollment left its commercial family');
                }
                $selectedTargets[$id] = $targets[$id];
            }
            $targets = $selectedTargets;
        }

        ksort($targets, SORT_NUMERIC);
        $owns = !$legacyDb->inTransaction();
        if ($lockedIds !== null && !$owns) throw SifException::conflict('Shared receipt WEB ownership lost');
        if ($owns) {
            $begun = $legacyDb->beginTransaction();
            if ($lockedIds !== null && (!$begun || !$legacyDb->inTransaction())) {
                throw SifException::conflict('Shared receipt WEB transaction unavailable');
            }
        }
        try {
            if ($lockedIds !== null) {
                (new TransitionalLegacyFamilyProjectionBoundary())->assertLockedFamily(
                    $legacyDb, $idpag, $type === 'GRUP' ? 'G' : 'P', $lockedIds
                );
            }
            $fullyPaid = true;
            foreach ($targets as $id => $target) {
                $stmt = $legacyDb->prepare(
                    'SELECT ID, IDPAG, TIPUS_INSC, A_PAGAR, PAGAMENT
                     FROM inscripcions WHERE ID = ? FOR UPDATE'
                );
                $stmt->execute([$id]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($row)
                    || $this->canonicalPositiveId($row['IDPAG'] ?? null) !== $idpag
                    || (string) $row['TIPUS_INSC'] !== ($type === 'GRUP' ? 'G' : 'P')
                    || $this->cents((string) $row['A_PAGAR']) !== $target['cap']
                    || $this->cents((string) $row['PAGAMENT']) > $target['paid']) {
                    throw SifException::conflict('Legacy enrollment differs from confirmed SIF fund target');
                }
                if ($target['paid'] !== $target['cap']) {
                    $fullyPaid = false;
                }
                // WEB inscripcions.`DATA PAG` is nullable DATETIME, not VARCHAR.
                // Comparing it with an empty string causes MySQL 1525;
                // retain the original date, or fill it on full settlement.
                $update = $legacyDb->prepare(
                    "UPDATE inscripcions SET PAGAMENT = ?,
                       `DATA PAG` = CASE WHEN ? >= A_PAGAR
                            THEN COALESCE(`DATA PAG`, ?)
                            ELSE `DATA PAG` END,
                       `INSC CURS` = CASE WHEN ? >= A_PAGAR AND `INSC CURS` = 'M'
                            THEN '1' ELSE `INSC CURS` END
                     WHERE ID = ?"
                );
                $updated = $update->execute([
                    $this->money($target['paid']),
                    $this->money($target['paid']), $movementDate,
                    $this->money($target['paid']), $id,
                ]);
                if ($lockedIds !== null) {
                    if (!$updated || $update->rowCount() > 1) throw SifException::conflict('Shared receipt WEB update failed');
                    $stmt->execute([$id]);
                    $actual = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if (!is_array($actual) || $this->canonicalPositiveId($actual['ID'] ?? null) !== $id
                        || $this->canonicalPositiveId($actual['IDPAG'] ?? null) !== $idpag
                        || (string) $actual['TIPUS_INSC'] !== ($type === 'GRUP' ? 'G' : 'P')
                        || $this->cents((string) $actual['A_PAGAR']) !== $target['cap']
                        || $this->cents((string) $actual['PAGAMENT']) !== $target['paid']) {
                        throw SifException::conflict('Shared receipt WEB monetary postcondition failed');
                    }
                }
            }
            if ($owns) {
                if ($lockedIds !== null && !$sifDb->inTransaction()) throw SifException::conflict('Shared receipt SIF fence lost before WEB commit');
                $committed = $legacyDb->commit();
                if ($lockedIds !== null && (!$committed || $legacyDb->inTransaction())) {
                    throw SifException::conflict('Shared receipt WEB commit uncertain');
                }
            }
        } catch (\Throwable $e) {
            if ($owns && $legacyDb->inTransaction()) {
                $legacyDb->rollBack();
            }
            throw $e;
        }
        return [
            'ok' => true, 'inscription_count' => count($targets), 'fully_paid' => $fullyPaid,
            'projection_scope' => $selectedIds === null ? 'COMMERCIAL_FAMILY' : 'SELECTED_ENROLLMENTS',
        ];
    }

    /**
     * Fiscal and legacy commercial identifiers must not accept numeric aliases
     * (e.g. "1500junk", "01500", exponent notation or overflow) before
     * they can select a bank charge or receive confirmed SIF funds.
     */
    private function canonicalPositiveId(mixed $raw): ?int
    {
        if ((!is_int($raw) && !is_string($raw))
            || preg_match('/^[1-9][0-9]*$/D', (string) $raw) !== 1
            || filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return null;
        }
        return (int) $raw;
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
