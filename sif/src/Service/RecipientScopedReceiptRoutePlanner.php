<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Exact selected-line routing; no unselected enrollment can spend a cent. */
final class RecipientScopedReceiptRoutePlanner
{
    /** Pure deterministic pre-bank check, repeated under settlement locks. */
    public function preflight(array $receipt, array $scope): array
    {
        $route = $this->plan($receipt, $scope);
        if ($route['new_invoice_amount'] === null) return ['route' => $route, 'invoice_payload' => null];
        $covered = [];
        foreach ($scope['selected_lines'] as $line) $covered[$line['uuid_line']] = $line['covered_before'];
        $built = (new SharedInstallmentFiscalLineBuilder())->build(
            $scope['selected_lines'], $covered, $route['new_net_by_line'],
            $route['new_invoice_amount'], $receipt['recipient_key']
        );
        $sourceId = $receipt['source_type'] === 'GRUP' ? $receipt['idpag']
            : (int) ($receipt['snapshot']['pack']['ID_PACK'] ?? $receipt['snapshot']['pack']['id_pack'] ?? 0);
        if ($sourceId <= 0) throw SifException::conflict('Recipient receipt lost its commercial source identity');
        $common = [
            'idpag' => $receipt['idpag'], 'ds_order' => $receipt['ds_order'],
            'visible_alumne' => $receipt['source_type'] === 'GRUP' ? 0 : 1,
        ];
        $relations = [['source_type' => $receipt['source_type'], 'source_id' => $sourceId] + $common];
        foreach ($built['net_line_links'] as $link) {
            $relations[] = ['source_type' => 'INSCRIPCIO', 'source_id' => $link['id_insc']] + $common;
        }
        $payload = (new InvoicePayloadValidator())->validate([
            'idempotency_key' => $route['invoice_idempotency_key'],
            'series' => 'A', 'type' => 'F1', 'source_channel' => 'REDSYS',
            'source_type' => $receipt['source_type'], 'created_by' => 'redsys-recipient-scoped',
            'uuid_operation' => $receipt['uuid_operation'], 'billing' => $receipt['billing'],
            'totals' => $built['totals'], 'lines' => $built['lines'],
            'shared_net_line_links' => $built['net_line_links'], 'relations' => $relations,
        ]);
        (new SharedInstallmentFiscalLinkPolicy())->validate($payload);
        (new \Prisma\Sif\Aeat\FiscalMapper())->assertQualifiedInvoiceLines($payload['lines'], $payload['totals']);
        return ['route' => $route, 'invoice_payload' => $payload];
    }

    public function plan(array $receipt, array $scope): array
    {
        $lines = $scope['selected_lines'] ?? null;
        $coverage = $scope['invoice_coverage'] ?? null;
        if (!is_array($lines) || !is_array($coverage) || $lines === []) {
            throw SifException::conflict('Recipient receipt lacks locked selected commercial coverage');
        }
        $byLine = []; $selected = [];
        foreach ($lines as $line) {
            $uuid = $line['uuid_line'] ?? null; $id = $line['id_insc'] ?? null;
            if (!is_string($uuid) || isset($byLine[$uuid]) || !is_int($id) || isset($selected[$id])
                || ($line['recipient_key'] ?? null) !== $receipt['recipient_key']) {
                throw SifException::conflict('Recipient selected commercial family is ambiguous');
            }
            $byLine[$uuid] = $line; $selected[$id] = true;
        }
        $ids = array_keys($selected); sort($ids, SORT_NUMERIC);
        if ($ids !== $receipt['selected_inscription_ids']) {
            throw SifException::conflict('Recipient settlement selected enrollment family changed');
        }
        usort($coverage, static fn(array $a, array $b): int =>
            ($a['issue_order'] <=> $b['issue_order']) ?: strcmp($a['uuid_factura'], $b['uuid_factura']));
        $links = [];
        foreach ($coverage as $invoice) {
            foreach (($invoice['links'] ?? []) as $link) {
                $uuid = $link['uuid_line'] ?? null;
                if (!isset($byLine[$uuid])) continue;
                if (($invoice['recipient_key'] ?? null) !== $receipt['recipient_key']) {
                    throw SifException::conflict('Recipient receipt cannot pay another frozen invoice receiver');
                }
                $due = RecipientScopedReceiptContract::cents($link['linked_amount'] ?? null)
                    - RecipientScopedReceiptContract::cents($link['paid_before'] ?? null);
                if ($due < 0 || ($link['id_insc'] ?? null) !== $byLine[$uuid]['id_insc']
                    || !is_int($link['invoice_line_id'] ?? null) || $link['invoice_line_id'] <= 0) {
                    throw SifException::conflict('Recipient fiscal line does not match its selected enrollment');
                }
                $links[$uuid][] = $link + ['uuid_factura' => $invoice['uuid_factura'], 'due' => $due];
            }
        }
        $invoiceAmounts = []; $attributions = []; $new = []; $newTotal = 0;
        foreach ($receipt['allocations'] as $allocation) {
            $uuid = $allocation['uuid_line'];
            $line = $byLine[$uuid] ?? null;
            $pending = RecipientScopedReceiptContract::cents($allocation['amount']);
            if (!is_array($line) || $line['id_insc'] !== $allocation['id_insc']
                || $pending > RecipientScopedReceiptContract::cents($line['pending_amount'] ?? null)) {
                throw SifException::conflict('Recipient receipt exceeds the selected current commercial debt');
            }
            foreach (($links[$uuid] ?? []) as $link) {
                $apply = min($pending, $link['due']);
                if ($apply === 0) continue;
                $invoice = $link['uuid_factura'];
                $invoiceAmounts[$invoice] = ($invoiceAmounts[$invoice] ?? 0) + $apply;
                $attributions[] = [
                    'uuid_factura' => $invoice, 'invoice_line_id' => $link['invoice_line_id'],
                    'id_insc' => $line['id_insc'], 'uuid_line' => $uuid,
                    'amount' => RecipientScopedReceiptContract::money($apply),
                ];
                $pending -= $apply;
                if ($pending === 0) break;
            }
            $unbilled = RecipientScopedReceiptContract::cents($line['net_amount'])
                - RecipientScopedReceiptContract::cents($line['covered_before']);
            if ($pending > $unbilled || $unbilled < 0) {
                throw SifException::conflict('Recipient receipt has unreconciled prior fiscal coverage');
            }
            $new[$uuid] = RecipientScopedReceiptContract::money($pending);
            $newTotal += $pending;
        }
        ksort($invoiceAmounts, SORT_STRING);
        $invoiceAllocations = [];
        foreach ($invoiceAmounts as $invoice => $amount) {
            $invoiceAllocations[] = ['uuid_factura' => $invoice, 'amount' => RecipientScopedReceiptContract::money($amount)];
        }
        if (array_sum($invoiceAmounts) + $newTotal !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])) {
            throw SifException::conflict('Recipient fiscal routing does not balance the confirmed receipt');
        }
        return [
            'source_type' => $receipt['source_type'], 'idpag' => $receipt['idpag'],
            'uuid_operation' => $receipt['uuid_operation'], 'receipt_reference' => $receipt['ds_order'],
            'receipt_amount' => $receipt['receipt_amount'], 'fiscal_recipient_key' => $receipt['recipient_key'],
            'invoice_allocations' => $invoiceAllocations,
            'new_invoice_amount' => $newTotal > 0 ? RecipientScopedReceiptContract::money($newTotal) : null,
            'invoice_idempotency_key' => $newTotal > 0 ? 'SIF|UC088|RECEIPT:' . hash('sha256', $receipt['ds_order']) : null,
            'fiscal_action' => $newTotal === 0 ? 'REGISTER_COLLECTION_ON_ISSUED_INVOICES'
                : ($invoiceAllocations === [] ? 'ISSUE_INVOICE_FOR_UNBILLED_RECEIPT' : 'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER'),
            'existing_attributions' => $attributions, 'new_net_by_line' => $new,
        ];
    }
}
