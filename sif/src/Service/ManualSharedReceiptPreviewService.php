<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Read-only preparation for a shared manual receipt.
 * Every value here is advisory: registerInEnrollmentOrder re-locks fiscal
 * coverage and determines real attribution when the payment is posted.
 */
final class ManualSharedReceiptPreviewService
{
    public function preview(\PDO $db, string $invoiceUuid): array
    {
        $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ((!in_array($env, ['dev', 'development', 'test', 'testing', 'preproduction'], true)&&!ManualLinkedRuntime::active())
            || ($database !== (getenv('SIF_ENV') === 'production'&&ManualLinkedRuntime::active()?'factures':(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'))
                && preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $database) !== 1)) {
            throw SifException::conflict('Shared receipt preview is restricted to DEV/TEST');
        }
        $invoiceUuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $invoiceUuid) !== 1) {
            throw SifException::validation('Enter a valid issued SIF invoice UUID');
        }

        // Resolve one unique operation from SIF's own line links; the browser
        // cannot choose a fiscal operation by editing a hidden HTML field.
        $stmt = $db->prepare(
            "SELECT DISTINCT co.UUID_OPERATION, co.SOURCE_TYPE, co.SOURCE_ID, co.PRODUCT_TYPE
             FROM commercial_operation co
             JOIN commercial_operation_line col ON col.UUID_OPERATION = co.UUID_OPERATION
             JOIN operation_line_invoice_link oil ON oil.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = oil.FACTURA_LINE_ID
             WHERE fl.UUID_FACTURA = ? AND co.PRODUCT_TYPE IN ('PACK', 'GRUP')
             LIMIT 2"
        );
        $stmt->execute([$invoiceUuid]);
        $operations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($operations) !== 1) {
            throw SifException::conflict('Invoice does not resolve to one unique PACK/GRUP operation');
        }
        $operation = $operations[0];
        $source = (string) $operation['PRODUCT_TYPE'];
        $operationUuid = strtolower((string) $operation['UUID_OPERATION']);
        $expectedSource = $source === 'GRUP' ? 'GRUP_INVOICE' : 'PACK_PAYMENT';
        $sourceId = (string) $operation['SOURCE_ID'];
        $pattern = $source === 'GRUP' ? '/^IDPAG:([1-9][0-9]*)$/D'
            : '/^IDPAG:([1-9][0-9]*)\\|PACK:.+$/D';
        if ((string) $operation['SOURCE_TYPE'] !== $expectedSource
            || preg_match($pattern, $sourceId, $matches) !== 1
            || (int) $matches[1] <= 0) {
            throw SifException::conflict('Shared invoice has inconsistent commercial origin');
        }

        $lines = $db->prepare(
            "SELECT f.UUID_FACTURA, f.NUM_VISIBLE, f.ESTAT_FACTURA,
                    f.TIPUS_FACTURA, f.TIPUS_SERIE, f.TOTAL,
                    fl.ID AS LINE_ID, fl.SOURCE_TYPE AS LINE_SOURCE_TYPE,
                    fl.SOURCE_ID AS ID_INSC, oil.LINKED_AMOUNT
             FROM commercial_operation_line col
             JOIN operation_line_invoice_link oil ON oil.UUID_LINE = col.UUID_LINE
             JOIN factura_linia fl ON fl.ID = oil.FACTURA_LINE_ID
             JOIN factura f ON f.UUID_FACTURA = fl.UUID_FACTURA
             WHERE col.UUID_OPERATION = ?
             ORDER BY CAST(fl.SOURCE_ID AS UNSIGNED), fl.ID, f.UUID_FACTURA"
        );
        $lines->execute([$operationUuid]);
        $rows = $lines->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === [] || count($rows) > 100) {
            throw SifException::conflict('Shared invoice scope is missing or too large for the preview');
        }

        $invoiceMap = [];
        $allLines = [];
        $lineCoverage = [];
        foreach ($rows as $row) {
            $uuid = strtolower((string) $row['UUID_FACTURA']);
            $idInsc = (string) $row['ID_INSC'];
            $idLine = (int) $row['LINE_ID'];
            if (preg_match('/^[0-9]+$/D', $idInsc) !== 1
                || (int) $idInsc <= 0 || $idLine <= 0
                || (string) $row['LINE_SOURCE_TYPE'] !== 'INSCRIPCIO'
                || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1) {
                throw SifException::conflict('Shared invoice contains an invalid enrollment source');
            }
            $key = $uuid . '|' . $idLine;
            if (isset($allLines[$key])) {
                throw SifException::conflict('Repeated fiscal line in shared invoice preview');
            }
            $allLines[$key] = true;
            $net = $this->cents((string) $row['LINKED_AMOUNT']);
            if ($net <= 0) {
                throw SifException::conflict('Invalid shared linked net fiscal amount');
            }
            $lineCoverage[$key] = [
                'uuid_factura' => $uuid,
                'invoice_line_id' => $idLine,
                'id_insc' => (int) $idInsc,
                'linked_net_cents' => $net,
                'paid_cents' => 0,
            ];
            if (!isset($invoiceMap[$uuid])) {
                if ((string) $row['ESTAT_FACTURA'] !== 'ISSUED'
                    || (string) $row['TIPUS_FACTURA'] !== 'F1'
                    || (string) $row['TIPUS_SERIE'] === 'R') {
                    throw SifException::conflict('Shared receipt includes a non-original issued invoice');
                }
                $invoiceMap[$uuid] = [
                    'uuid_factura' => $uuid,
                    'num_visible' => (string) $row['NUM_VISIBLE'],
                    'total' => (string) $row['TOTAL'],
                    'first_id_insc' => (int) $idInsc,
                    'linked_net_cents' => 0,
                ];
            }
            $invoiceMap[$uuid]['first_id_insc'] = min($invoiceMap[$uuid]['first_id_insc'], (int) $idInsc);
            $invoiceMap[$uuid]['linked_net_cents'] += $net;
        }
        if (count($invoiceMap) > 50 || !isset($invoiceMap[$invoiceUuid])) {
            throw SifException::conflict('Shared preview invoice scope is incomplete');
        }
        $payments = $db->prepare(
            'SELECT pt.ESTAT, pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
             FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA = ?'
        );
        // Original fund lots are the only reliable attribution per enrollment.
        // Invoice totals alone cannot determine interleaved PACK/GRUP order.
        // Preview is read-only and deliberately rejects incomplete historical
        // lots or any transfer/refund/compensation requiring fiscal-family review.
        $fundSource=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
        $sliceColumns=$fundSource==='enrollment_fund_movement_fiscal_attribution'
            ?'fm.FISCAL_SLICE_ID, fm.ORIGINAL_AMOUNT,'
            :'NULL AS FISCAL_SLICE_ID, NULL AS ORIGINAL_AMOUNT,';
        $fundStmt = $db->prepare(
            "SELECT fm.UUID_MOVEMENT, fm.ID_FACTURA_LINIA, fm.ID_INSC_DESTI,
                    fm.IMPORT, fm.MOVEMENT_TYPE, pt.ESTAT, pt.TIPUS_MOVIMENT, fm.UUID_PAYMENT, " . $sliceColumns . "
                    own.UUID_MOVEMENT AS OWNERSHIP_MOVEMENT
             FROM " . $fundSource . " fm
             LEFT JOIN payment_transaction pt ON pt.UUID_PAYMENT = fm.UUID_PAYMENT
             LEFT JOIN shared_receipt_fund_ownership own
               ON own.UUID_MOVEMENT = fm.UUID_MOVEMENT
              AND own.UUID_PAYMENT = fm.UUID_PAYMENT
             WHERE fm.UUID_FACTURA = ?
             ORDER BY fm.ID"
        );
        $invoices = [];
        $seenMovements = [];
        $originalLots = [];
        foreach ($invoiceMap as $entry) {
            $total = $this->cents($entry['total']);
            if ($entry['linked_net_cents'] !== $total) {
                throw SifException::conflict('Commercial linked net does not match original invoice total');
            }
            $payments->execute([$entry['uuid_factura']]);
            $paid = 0;
            foreach ($payments->fetchAll(\PDO::FETCH_ASSOC) as $payment) {
                if ((string) $payment['ESTAT'] !== 'CONFIRMED'
                    || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE') {
                    throw SifException::conflict('Invoice has economic movements requiring manual review');
                }
                $paid += $this->cents((string) $payment['IMPORT_ASSIGNAT']);
            }
            if ($paid > $total) {
                throw SifException::conflict('Confirmed receipts exceed original invoice net');
            }
            $fundStmt->execute([$entry['uuid_factura']]);
            $fundPaid = 0;
            foreach ($fundStmt->fetchAll(\PDO::FETCH_ASSOC) as $lot) {
                $movement = (string) ($lot['UUID_MOVEMENT'] ?? '');
                $lineId = (int) ($lot['ID_FACTURA_LINIA'] ?? 0);
                $inscriptionId = (int) ($lot['ID_INSC_DESTI'] ?? 0);
                $key = $entry['uuid_factura'] . '|' . $lineId;
                $slice=$lot['FISCAL_SLICE_ID']??null;
                $identity=$slice??$movement;
                if ($movement === '' || isset($seenMovements[$identity])
                    || !isset($lineCoverage[$key])
                    || $lineCoverage[$key]['id_insc'] !== $inscriptionId
                    || (string) ($lot['MOVEMENT_TYPE'] ?? '') !== 'EXTERNAL_ALLOCATION'
                    || (string) ($lot['ESTAT'] ?? '') !== 'CONFIRMED'
                    || (string) ($lot['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
                    || (string) ($lot['OWNERSHIP_MOVEMENT'] ?? '') !== $movement) {
                    throw SifException::conflict(
                        'Original funds cannot be attributed to enrollment in shared preview'
                    );
                }
                $seenMovements[$identity] = true;
                $lotAmount = $this->cents((string) $lot['IMPORT']);
                if ($lotAmount <= 0) {
                    throw SifException::conflict('Invalid original fund lot amount');
                }
                $original=$slice===null?$lotAmount:$this->cents((string)($lot['ORIGINAL_AMOUNT']??''));
                $signature=[$inscriptionId,$lot['UUID_PAYMENT']??null,$original,$slice!==null];
                if(($slice!==null&&($slice!==$movement.':'.$lineId||$lotAmount>$original))
                    ||(isset($originalLots[$movement])&&($slice===null||$originalLots[$movement]['signature']!==$signature)))
                    throw SifException::conflict('Invalid shared historical fiscal fragment');
                $originalLots[$movement]=['signature'=>$signature,'sum'=>($originalLots[$movement]['sum']??0)+$lotAmount];
                $lineCoverage[$key]['paid_cents'] += $lotAmount;
                if ($lineCoverage[$key]['paid_cents'] > $lineCoverage[$key]['linked_net_cents']) {
                    throw SifException::conflict('Original fund lot exceeds fiscal line net');
                }
                $fundPaid += $lotAmount;
            }
            if ($fundPaid !== $paid) {
                throw SifException::conflict(
                    'Original enrollment fund lots do not match invoice payment allocations'
                );
            }
            $pending = $total - $paid;
            if ($pending > 0) {
                $invoices[] = [
                    'uuid_factura' => $entry['uuid_factura'],
                    'num_visible' => $entry['num_visible'],
                    'first_id_insc' => $entry['first_id_insc'],
                    'total' => $this->money($total),
                    'paid' => $this->money($paid),
                    'outstanding' => $this->money($pending),
                ];
            }
        }
        foreach($originalLots as $lot)if($lot['sum']!==$lot['signature'][2])
            throw SifException::conflict('Shared historical fragments do not conserve original funds');
        if ($invoices === []) {
            throw SifException::conflict('Shared operation has no pending issued invoices');
        }
        usort($invoices, static fn (array $a, array $b): int =>
            ($a['first_id_insc'] <=> $b['first_id_insc'])
            ?: strcmp($a['uuid_factura'], $b['uuid_factura'])
        );
        $pendingInvoices = array_fill_keys(array_column($invoices, 'uuid_factura'), true);
        $pendingLines = [];
        foreach ($lineCoverage as $line) {
            $remaining = $line['linked_net_cents'] - $line['paid_cents'];
            if ($remaining <= 0 || !isset($pendingInvoices[$line['uuid_factura']])) {
                continue;
            }
            $pendingLines[] = [
                'uuid_factura' => $line['uuid_factura'],
                'invoice_line_id' => $line['invoice_line_id'],
                'id_insc' => $line['id_insc'],
                'outstanding' => $this->money($remaining),
            ];
        }
        usort($pendingLines, static fn (array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc'])
            ?: ($a['invoice_line_id'] <=> $b['invoice_line_id'])
            ?: strcmp($a['uuid_factura'], $b['uuid_factura'])
        );
        if ($pendingLines === []) {
            throw SifException::conflict('Shared invoice has no verified pending enrollment lines');
        }
        // A fully paid early line must not make its invoice jump ahead of a
        // different invoice with an earlier still-pending enrollment.
        $firstPending = [];
        foreach ($pendingLines as $line) {
            $uuid = $line['uuid_factura'];
            $firstPending[$uuid] ??= $line['id_insc'];
        }
        foreach ($invoices as &$entry) {
            $entry['first_pending_id_insc'] = $firstPending[$entry['uuid_factura']];
        }
        unset($entry);
        usort($invoices, static fn (array $a, array $b): int =>
            ($a['first_pending_id_insc'] <=> $b['first_pending_id_insc'])
            ?: strcmp($a['uuid_factura'], $b['uuid_factura'])
        );
        return [
            'ok' => true,
            'source_type' => $source,
            'uuid_operation' => $operationUuid,
            'idpag' => (int) $matches[1],
            'invoice_uuids' => array_column($invoices, 'uuid_factura'),
            'invoices' => $invoices,
            'pending_enrollment_lines' => $pendingLines,
            'preview_only' => true,
            'posting_enabled' => getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED') === '1',
            'allocations_from_browser_allowed' => false,
            'message' => 'Imports orientatius; el SIF recalcula amb bloquejos abans de registrar.',
        ];
    }

    private function cents(string $value): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict('Invalid exact fiscal amount in preview');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

