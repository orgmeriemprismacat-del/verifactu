<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC088: collect the complete existing SIF history before planning another
 * recipient-scoped receipt. Internal, read-only, caller-owned transaction.
 * No recipient entitlement, bank-signature verification or payment permission
 * is inferred from these rows. Consumers must validate those independently.
 */
final class PackRecipientLockedHistoryRepository
{
    public function lockHistory(PDO $db, string $operation, int $idpag): array
    {
        if (!$db->inTransaction() || $idpag <= 0
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $operation) !== 1) {
            throw SifException::conflict('UC088 history requires canonical scope and caller transaction');
        }
        // Match the operation-first locking protocol of the first-receipt
        // reader. Never start/commit/rollback a transaction owned by a caller.
        $operations = $this->read($db,
            'SELECT UUID_OPERATION, SOURCE_TYPE, SOURCE_ID, CLASSIFICATION,
                    CURRENCY, NET_AMOUNT, STATUS, UUID_FACTURA, UUID_PAYMENT, UUID_INTENT
               FROM commercial_operation WHERE UUID_OPERATION = ?', [$operation], 1);
        $op = $operations[0] ?? null;
        if ($op === null || $op['UUID_OPERATION'] !== $operation
            || $op['SOURCE_TYPE'] !== 'PACK_PAYMENT' || $op['CLASSIFICATION'] !== 'BILLABLE'
            || $op['CURRENCY'] !== 'EUR'
            || preg_match('/^IDPAG:' . $idpag . '\|PACK:[1-9][0-9]*$/D', $op['SOURCE_ID']) !== 1) {
            throw SifException::conflict('UC088 history operation differs from requested PACK');
        }
        $lines = $this->read($db,
            'SELECT UUID_LINE, ORDRE, LINE_TYPE, NET_AMOUNT, GROSS_AMOUNT,
                    DISCOUNT_AMOUNT, PARTICIPANT_PARTY_KEY, TAX_REGIME,
                    EXEMPTION_OR_NON_SUBJECT_REASON, SNAPSHOT_JSON, STATUS
               FROM commercial_operation_line WHERE UUID_OPERATION = ? ORDER BY ORDRE',
            [$operation], 500);
        if (count($lines) < 2) {
            throw SifException::conflict('UC088 complete commercial PACK family is missing');
        }
        $ids = [];
        $lineIds = [];
        foreach ($lines as $index => $line) {
            try {
                $source = json_decode($line['SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('UC088 immutable enrollment source is malformed');
            }
            $id = is_array($source) ? ($source['source_id'] ?? null) : null;
            if (!is_int($id) || $id <= 0 || ($source['source_type'] ?? null) !== 'INSCRIPCIO'
                || isset($ids[$id]) || isset($lineIds[$line['UUID_LINE']])
                || (string) $line['ORDRE'] !== (string) ($index + 1)) {
                throw SifException::conflict('UC088 enrollment membership is incomplete or ambiguous');
            }
            $ids[$id] = true;
            $lineIds[$line['UUID_LINE']] = true;
        }
        $parties = $this->read($db,
            'SELECT UUID_OPERATION, PARTY_KEY, PARTY_ROLE, NIF_CIF, NOM_RAO, EMAIL, SNAPSHOT_JSON
               FROM commercial_operation_party WHERE UUID_OPERATION = ?
               ORDER BY PARTY_KEY, PARTY_ROLE', [$operation], 1000);
        $links = $this->read($db,
            'SELECT l.UUID_LINE, l.FACTURA_LINE_ID, l.LINK_TYPE, l.LINKED_AMOUNT,
                    f.UUID_FACTURA
               FROM operation_line_invoice_link l
               JOIN commercial_operation_line c ON c.UUID_LINE = l.UUID_LINE
               LEFT JOIN factura_linia f ON f.ID = l.FACTURA_LINE_ID
              WHERE c.UUID_OPERATION = ? ORDER BY l.UUID_LINE, l.FACTURA_LINE_ID',
            [$operation], 2000);
        $relations = $this->read($db,
            'SELECT UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, IDPAG
               FROM fact_rels WHERE IDPAG = ? OR
                    (SOURCE_TYPE = \'INSCRIPCIO\' AND SOURCE_ID IN (' . $this->slots($ids) . '))
              ORDER BY ID', [$idpag, ...array_keys($ids)], 4000);
        $fiscalOrigins = $this->read($db,
            "SELECT ID, UUID_FACTURA, SOURCE_ID FROM factura_linia
              WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID IN (" . $this->slots($ids) . ') ORDER BY ID',
            array_keys($ids), 4000);
        $invoices = [];
        foreach ($fiscalOrigins as $origin) $this->invoiceId($invoices, $origin['UUID_FACTURA']);
        foreach ($links as $link) {
            $this->invoiceId($invoices, $link['UUID_FACTURA']); // LEFT JOIN must not hide an orphan.
        }
        foreach ($relations as $relation) {
            $this->invoiceId($invoices, $relation['UUID_FACTURA']);
        }
        if ($op['UUID_FACTURA'] !== null && $op['UUID_FACTURA'] !== '') {
            $this->invoiceId($invoices, $op['UUID_FACTURA']);
        }
        $invoiceRows = $invoiceLines = $rectifications = [];
        if ($invoices !== []) {
            $slots = $this->slots($invoices);
            $invoiceRows = $this->read($db,
                'SELECT UUID_FACTURA, TIPUS_FACTURA, ESTAT_FACTURA, BILLING_NIF_CIF, TOTAL
                   FROM factura WHERE UUID_FACTURA IN (' . $slots . ') ORDER BY UUID_FACTURA',
                array_keys($invoices), 2000);
            if (count($invoiceRows) !== count($invoices)) {
                throw SifException::conflict('UC088 fiscal invoice referenced by history is missing');
            }
            $invoiceLines = $this->read($db,
                'SELECT ID, UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, TOTAL, DESC_IMPORT
                   FROM factura_linia WHERE UUID_FACTURA IN (' . $slots . ') ORDER BY ID',
                array_keys($invoices), 4000);
            $rectifications = $this->read($db,
                'SELECT UUID_FACTURA_RECTIFICADA, UUID_FACTURA_RECTIFICATIVA
                   FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (' . $slots . ')
                      OR UUID_FACTURA_RECTIFICATIVA IN (' . $slots . ')
                  ORDER BY UUID_FACTURA_RECTIFICADA, UUID_FACTURA_RECTIFICATIVA',
                [...array_keys($invoices), ...array_keys($invoices)], 2000);
        }
        // Include money arriving from OUTSIDE this IDPAG but allocated to its
        // invoices. Filtering exclusively on pt.IDPAG would hide that history.
        $invoiceClause = $invoices === [] ? '' : ' OR UUID_PAYMENT IN
            (SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA IN (' . $this->slots($invoices) . '))';
        $payments = $this->read($db,
            'SELECT UUID_PAYMENT, IDPAG, DS_ORDER, TIPUS_MOVIMENT, METODE, ESTAT, IMPORT
               FROM payment_transaction WHERE IDPAG = ?' . $invoiceClause . ' ORDER BY UUID_PAYMENT',
            [$idpag, ...array_keys($invoices)], 2000);
        $paymentIds = [];
        foreach ($payments as $payment) {
            if ((string) $payment['IDPAG'] !== (string) $idpag) {
                throw SifException::conflict('UC088 invoice has payment outside the commercial IDPAG');
            }
            $paymentIds[$payment['UUID_PAYMENT']] = true;
        }
        $allocationClauses = $allocationParameters = [];
        foreach (['UUID_FACTURA' => $invoices, 'UUID_PAYMENT' => $paymentIds] as $column => $keys) {
            if ($keys !== []) {
                $allocationClauses[] = $column . ' IN (' . $this->slots($keys) . ')';
                array_push($allocationParameters, ...array_keys($keys));
            }
        }
        $allocations = $allocationClauses === [] ? [] : $this->read($db,
            'SELECT UUID_PAYMENT, UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO
               FROM payment_allocation WHERE ' . implode(' OR ', $allocationClauses) . ' ORDER BY ID',
            $allocationParameters, 4000);
        foreach ($allocations as $allocation) {
            if (!isset($invoices[$allocation['UUID_FACTURA']], $paymentIds[$allocation['UUID_PAYMENT']])) {
                throw SifException::conflict('UC088 payment escapes the complete fiscal operation family');
            }
        }
        // Do not filter by status: PENDING/failed/refund/unknown rows are
        // evidence for the consumer to reject/review, never absence of money.
        $orders = [];
        foreach ($payments as $payment) {
            if (is_string($payment['DS_ORDER']) && $payment['DS_ORDER'] !== '') $orders[$payment['DS_ORDER']] = true;
        }
        $orderClause = $orders === [] ? '' : ' OR DS_ORDER IN (' . $this->slots($orders) . ')';
        $intents = $this->read($db,
            'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                    EXPECTED_AMOUNT, STATUS, SNAPSHOT_JSON
               FROM redsys_payment_intent WHERE IDPAG = ?' . $orderClause . ' ORDER BY UUID_INTENT',
            [$idpag, ...array_keys($orders)], 2000);
        foreach ($intents as $intent) {
            if ((string) $intent['IDPAG'] !== (string) $idpag) {
                throw SifException::conflict('UC088 bank intent belongs to another IDPAG');
            }
            $orders[$intent['DS_ORDER']] = true;
        }
        $orderClause = $orders === [] ? '' : ' OR DS_ORDER IN (' . $this->slots($orders) . ')';
        $notifications = $this->read($db,
            'SELECT DS_ORDER, IDPAG, IMPORT, STATUS, SIGNATURE_VALID, RESPONSE_CODE
               FROM redsys_notifications WHERE IDPAG = ?' . $orderClause . ' ORDER BY DS_ORDER',
            [$idpag, ...array_keys($orders)], 2000);
        foreach ($notifications as $notification) {
            if ((string) $notification['IDPAG'] !== (string) $idpag) {
                throw SifException::conflict('UC088 bank notification belongs to another IDPAG');
            }
        }
        return [
            'source' => 'SIF_LOCKED_HISTORY_READ_ONLY', 'idpag' => $idpag,
            'operation' => $op, 'lines' => $lines, 'parties' => $parties,
            'links' => $links, 'fiscal_origins' => $fiscalOrigins, 'relations' => $relations, 'invoices' => $invoiceRows,
            'invoice_lines' => $invoiceLines, 'rectifications' => $rectifications,
            'payments' => $payments, 'allocations' => $allocations,
            'intents' => $intents, 'notifications' => $notifications,
            'can_create_intent' => false, 'requires_checkout_confirmation' => true,
        ];
    }

    private function invoiceId(array &$ids, mixed $uuid): void
    {
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::conflict('UC088 fiscal link has no canonical invoice identity');
        }
        $ids[$uuid] = true;
        if (count($ids) > 2000) throw SifException::conflict('UC088 fiscal history exceeds supported scope');
    }

    private function slots(array $keys): string
    {
        return implode(',', array_fill(0, count($keys), '?'));
    }

    private function read(PDO $db, string $sql, array $parameters, int $limit): array
    {
        $statement = $db->prepare($sql . ' LIMIT ' . ($limit + 1) . ' FOR UPDATE');
        if ($statement === false || !$statement->execute($parameters)) {
            throw SifException::unavailable('UC088 SIF history read unavailable');
        }
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > $limit) throw SifException::conflict('UC088 complete history exceeds supported scope');
        return $rows;
    }
}
