<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * UC-053: read-only comparison of explicitly scoped, non-sensitive snapshots.
 * This is a diagnostic, not a reconciler, a ledger writer or proof of completeness.
 */
final class LegacyDivergenceSnapshotInspector
{
    public function inspect(array $snapshot): array
    {
        $result = $this->inspectIdentity($snapshot);
        // Preserve #918/#992 identity contracts exactly unless the trusted
        // detailed reader explicitly supplies its richer evidence contract.
        if (($snapshot['detail_version'] ?? null) !== 1) return $result;
        $invoices = $legacy = $linkedInvoices = $linkedEnrollments = $counts = [];
        foreach ($snapshot['sif_invoices'] as $row) $invoices[$this->uuid($row['uuid_factura'])] = $row;
        foreach ($snapshot['legacy_inscriptions'] as $row) $legacy[$this->id($row['id'])] = $row;
        $relations = [];
        foreach ($snapshot['sif_relations'] as $row) {
            if (strtoupper(trim($row['source_type'])) !== 'INSCRIPCIO') continue;
            $uuid = $this->uuid($row['uuid_factura']); $id = $this->id($row['source_id']);
            $linkedInvoices[$uuid][$id] = true; $linkedEnrollments[$id][$uuid] = true;
            $relations[$uuid . '|' . $id][] = $row;
        }
        foreach ($result['items'] as &$item) {
            $uuid = $item['uuid_factura']; $id = $item['source_id'];
            $rows = $relations[(string)$uuid . '|' . (string)$id] ?? [];
            if ($item['source_type'] === 'INSCRIPCIO' && $uuid !== null && $rows !== []) {
                $relation = $rows[0];
                $item['line_id'] = isset($relation['line_id']) ? $this->id($relation['line_id']) : null;
                $item += $this->details($snapshot, $relation, $invoices[$uuid] ?? null,
                    $legacy[$id] ?? null, $item['diagnostic_code'], count($linkedEnrollments[$id] ?? []));
            } else {
                $item += ['line_id' => null, 'comparison_codes' => [$item['diagnostic_code']], 'checks_complete' => false];
            }
        }
        unset($item);
        foreach (($snapshot['requested_scope']['invoice_uuids'] ?? []) as $uuid) {
            $uuid = $this->uuid($uuid);
            if (isset($invoices[$uuid]) || isset($linkedInvoices[$uuid])) continue;
            $code = $snapshot['scope_complete'] ? 'SIF_INVOICE_NOT_IN_SNAPSHOT' : 'SCOPE_INCOMPLETE';
            $result['items'][] = ['source_type' => 'SIF_INVOICE', 'source_id' => null, 'uuid_factura' => $uuid,
                'relation_type' => null, 'line_id' => null, 'diagnostic_code' => $code,
                'comparison_codes' => [$code], 'checks_complete' => false, 'resolution_status' => 'NOT_VERIFIED'];

        }
        foreach (($snapshot['web_relations'] ?? []) as $link) {
            $uuid = $this->uuid($link['uuid_factura'] ?? null);
            if (isset($invoices[$uuid])) continue;
            $code = $snapshot['scope_complete'] ? 'WEB_DOCUMENT_NOT_IN_SIF_SNAPSHOT' : 'SCOPE_INCOMPLETE';
            $result['items'][] = ['source_type' => 'WEB_DOCUMENT', 'source_id' => null, 'uuid_factura' => $uuid,
                'factura_relacionada' => $link['factura_relacionada'] ?? null,
                'relation_type' => null, 'line_id' => null, 'diagnostic_code' => $code,
                'comparison_codes' => [$code], 'checks_complete' => false, 'resolution_status' => 'NOT_VERIFIED'];

        }
        foreach (($snapshot['requested_scope']['enrollment_ids'] ?? []) as $id) {
            $id = $this->id($id);
            if (isset($legacy[$id]) || isset($linkedEnrollments[$id])) continue;
            $code = $snapshot['scope_complete'] ? 'LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT' : 'SCOPE_INCOMPLETE';
            $result['items'][] = ['source_type' => 'INSCRIPCIO', 'source_id' => $id, 'uuid_factura' => null,
                'relation_type' => null, 'line_id' => null, 'diagnostic_code' => $code,
                'comparison_codes' => [$code], 'checks_complete' => false, 'resolution_status' => 'NOT_VERIFIED'];

        }
        // Count each detailed diagnostic once, including orphan WEB rows and
        // requested-scope absences. Identity-only counters remain untouched.
        foreach ($result['items'] as $item) $counts[$item['diagnostic_code']] = ($counts[$item['diagnostic_code']] ?? 0) + 1;
        ksort($counts); $result['summary'] = $counts;
        return $result;
    }

    private function inspectIdentity(array $snapshot): array
    {
        $inventoryMode = $snapshot['inventory_mode'] ?? 'FULL';
        if (!in_array($inventoryMode, ['FULL','RELATIONS_ONLY'], true)) {
            throw new \InvalidArgumentException('Invalid inventory mode');
        }
        foreach (['scope_complete', 'sif_invoices', 'sif_relations', 'legacy_inscriptions'] as $key) {
            if (!array_key_exists($key, $snapshot)) {
                throw new \InvalidArgumentException('Missing snapshot field: ' . $key);
            }
        }
        if (!is_bool($snapshot['scope_complete']) || !is_array($snapshot['sif_invoices'])
            || !is_array($snapshot['sif_relations']) || !is_array($snapshot['legacy_inscriptions'])) {
            throw new \InvalidArgumentException('Invalid snapshot shape');
        }

        $invoices = [];
        foreach ($snapshot['sif_invoices'] as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Invalid SIF invoice row');
            }
            $uuid = $this->uuid($row['uuid_factura'] ?? null);
            if (isset($invoices[$uuid])) {
                throw new \InvalidArgumentException('Duplicate invoice in snapshot');
            }
            $invoices[$uuid] = true;
        }

        $legacy = [];
        foreach ($snapshot['legacy_inscriptions'] as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Invalid legacy inscription row');
            }
            $id = $this->id($row['id'] ?? null);
            if (isset($legacy[$id])) {
                throw new \InvalidArgumentException('Duplicate inscription in snapshot');
            }
            $legacy[$id] = true;
        }

        $relations = [];
        $seen = [];
        $invoicesPerInscription = [];
        $skipped = 0;
        foreach ($snapshot['sif_relations'] as $row) {
            if (!is_array($row) || !is_string($row['source_type'] ?? null)) {
                throw new \InvalidArgumentException('Invalid SIF relation row');
            }
            if (strtoupper(trim($row['source_type'])) !== 'INSCRIPCIO') {
                $skipped++;
                continue; // REGAL, GROUP and other source kinds are not inferred.
            }
            $uuid = $this->uuid($row['uuid_factura'] ?? null);
            $id = $this->id($row['source_id'] ?? null);
            $type = $row['relation_type'] ?? 'SOURCE';
            if (!is_string($type) || trim($type) === '' || strlen($type) > 80) {
                throw new \InvalidArgumentException('Invalid relation type');
            }
            $type = strtoupper(trim($type));
            $key = $uuid . '|' . $id . '|' . $type;
            $duplicate = isset($seen[$key]);
            $seen[$key] = true;
            $relations[] = compact('uuid', 'id', 'type', 'duplicate');
            $invoicesPerInscription[$id][$uuid] = true;
        }

        usort($relations, static fn (array $a, array $b): int =>
            [$a['id'], $a['uuid'], $a['type']] <=> [$b['id'], $b['uuid'], $b['type']]);
        $items = [];
        $counts = [];
        foreach ($relations as $relation) {
            $uuid = $relation['uuid'];
            $id = $relation['id'];
            if ($relation['duplicate']) {
                $code = 'DUPLICATE_SNAPSHOT_RELATION';
            } elseif (!isset($invoices[$uuid])) {
                $code = $snapshot['scope_complete'] ? 'SIF_INVOICE_NOT_IN_SNAPSHOT' : 'SCOPE_INCOMPLETE';
            } elseif (!isset($legacy[$id])) {
                $code = $snapshot['scope_complete'] ? 'LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT' : 'SCOPE_INCOMPLETE';
            } elseif (count($invoicesPerInscription[$id]) > 1) {
                $code = 'MULTIPLE_INVOICES_REQUIRE_HISTORY_REVIEW';
            } else {
                $code = 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED';
            }
            $items[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $id,
                'uuid_factura' => $uuid,
                'relation_type' => $relation['type'],
                'diagnostic_code' => $code,
                'resolution_status' => 'NOT_VERIFIED',
            ];
            $counts[$code] = ($counts[$code] ?? 0) + 1;
        }
        ksort($counts);
        if ($inventoryMode === 'FULL') {
            $linkedInvoices = [];
            $linkedEnrollments = [];
            foreach ($relations as $relation) {
                $linkedInvoices[$relation['uuid']] = true;
                $linkedEnrollments[$relation['id']] = true;
            }
            // Inventory rows without a bridge are visible, but absence of a
            // bridge never proves a missing fiscal operation or an unpaid debt.
            foreach (array_keys($invoices) as $uuid) {
                if (isset($linkedInvoices[$uuid])) continue;
                $code = $snapshot['scope_complete']
                    ? 'UNLINKED_SIF_INVOICE_REQUIRES_SCOPE_REVIEW' : 'SCOPE_INCOMPLETE';
                $items[] = ['source_type' => 'INVOICE', 'source_id' => $uuid,
                    'uuid_factura' => $uuid, 'relation_type' => 'NO_INSCRIPTION_RELATION',
                    'diagnostic_code' => $code, 'resolution_status' => 'NOT_VERIFIED'];
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
            foreach (array_keys($legacy) as $id) {
                if (isset($linkedEnrollments[$id])) continue;
                $code = $snapshot['scope_complete']
                    ? 'UNLINKED_LEGACY_INSCRIPTION_REQUIRES_SCOPE_REVIEW' : 'SCOPE_INCOMPLETE';
                $items[] = ['source_type' => 'INSCRIPCIO', 'source_id' => (string)$id,
                    'uuid_factura' => null, 'relation_type' => 'NO_SIF_RELATION',
                    'diagnostic_code' => $code, 'resolution_status' => 'NOT_VERIFIED'];
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
            ksort($counts);
        }
        return [
            'ok' => true,
            'diagnostic_only' => true,
            'inspector_version' => 'UC053-IDENTITY-V2',
            'inventory_mode' => $inventoryMode,
            'uc053_complete' => false,
            'creates_invoices' => false,
            'creates_payments' => false,
            'writes_any_database' => false,
            'scope_complete_as_declared_by_exporter' => $snapshot['scope_complete'],
            'skipped_non_inscription_relations' => $skipped,
            'summary' => $counts,
            'items' => $items,
        ];
    }

    /** Detailed evidence is emitted by the live reader, never inferred from IDs. */
    private function details(array $snapshot, array $relation, ?array $invoice, ?array $legacy, string $code, int $invoiceCount): array
    {
        $issues = [];
        if (!$snapshot['scope_complete']) $issues[] = 'SCOPE_INCOMPLETE';
        if ($code !== 'REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED') $issues[] = $code;
        if (($snapshot['detail_version'] ?? null) !== 1 || $invoice === null || $legacy === null) {
            return ['comparison_codes' => $issues ?: ['DETAILED_EVIDENCE_UNAVAILABLE'], 'checks_complete' => false];
        }
        $uuid = strtolower($relation['uuid_factura']);
        $group = $relation['factura_relacionada'] ?? null;
        if ($group === null || ($legacy['factura_relacionada'] ?? null) === null) {
            $issues[] = 'WEB_GROUP_UNASSIGNED';
        } elseif ((string) $group !== (string) $legacy['factura_relacionada']) {
            $issues[] = 'WEB_GROUP_CONFLICT';
        }
        if (!isset($relation['idpag'], $legacy['idpag'])) $issues[] = 'IDPAG_EVIDENCE_UNAVAILABLE';
        elseif ((string) $relation['idpag'] !== (string) ($legacy['idpag'] ?? '')) {
            $issues[] = 'IDPAG_CONFLICT';
        }
        // Once UC-047's versioned schema exists, the immutable notes are
        // history, never evidence of the currently projected payment state.
        $summaryContract = $snapshot['summary_contract'] ?? 'LEGACY_NOTES';
        if ($summaryContract === 'UC047_VERSIONED_V1') {
            foreach ((new LegacyVersionedSummaryEvidence())->classify(
                $snapshot, $invoice, $uuid, $this->id($legacy['id'])
            ) as $summaryIssue) {
                $issues[] = $summaryIssue;
            }
        } elseif ($summaryContract === 'LEGACY_NOTES') {
            $markers = array_values(array_filter($legacy['summary_markers'] ?? [],
                static fn(array $m): bool => ($m['uuid_factura'] ?? '') === $uuid));
            if (count($markers) !== 1) {
                $issues[] = $markers === [] ? 'SUMMARY_MARKER_MISSING' : 'SUMMARY_MARKER_DUPLICATE';
            } elseif (($markers[0]['num_visible'] ?? null) !== ($invoice['num_visible'] ?? null)
                || ($markers[0]['estat_cobrament'] ?? null) !== ($invoice['estat_cobrament'] ?? null)) {
                $issues[] = 'SUMMARY_STATE_CONFLICT';
            }
        } else {
            $issues[] = 'SUMMARY_EVIDENCE_CONTRACT_UNSUPPORTED';
        }
        $links = array_values(array_filter($snapshot['web_relations'] ?? [],
            static fn(array $r): bool => ($r['uuid_factura'] ?? '') === $uuid
                && (string) ($r['factura_relacionada'] ?? '') === (string) $group));
        if (count($links) !== 1) $issues[] = $links === [] ? 'WEB_LINK_MISSING' : 'WEB_LINK_DUPLICATE';
        elseif (($links[0]['sync_state'] ?? '') !== 'VERIFIED'
            || ($links[0]['document_type'] ?? '') !== (str_starts_with($invoice['tipus_factura'] ?? '', 'R') ? 'RECTIFICATIVA' : 'INVOICE')) {
            $issues[] = 'WEB_LINK_CONFLICT';
        }
        // A receipt total is never divided among participants here. Lifecycle
        // and shared-family amounts require their own fund attribution proof.
        if ($invoiceCount !== 1 || ($invoice['enrollment_count'] ?? 0) !== 1
            || !in_array($invoice['tipus_factura'] ?? '', ['F1', 'F2'], true)
            || ($invoice['estat_factura'] ?? '') !== 'ISSUED'
            || ($invoice['economic_scope_simple'] ?? false) !== true) {
            $issues[] = 'ECONOMIC_HISTORY_REVIEW';
        } elseif (!array_key_exists('paid_amount', $invoice) || !array_key_exists('paid_amount', $legacy)) {
            $issues[] = 'PAYMENT_EVIDENCE_UNAVAILABLE';
        } elseif ($this->money($invoice['paid_amount']) !== $this->money($legacy['paid_amount'])) {
            $issues[] = 'PAYMENT_AMOUNT_CONFLICT';
        }
        if (($invoice['economic_scope_simple'] ?? false) === true) {
            if (!isset($invoice['calculated_payment_state'])) $issues[] = 'PAYMENT_STATE_EVIDENCE_UNAVAILABLE';
            elseif ($invoice['calculated_payment_state'] !== ($invoice['estat_cobrament'] ?? null)) $issues[] = 'SIF_PAYMENT_STATE_CONFLICT';
        }
        if (isset($invoice['total'], $invoice['paid_amount'], $legacy['paid_amount'])
            && ($this->money($invoice['total']) < 0 || $this->money($invoice['paid_amount']) < 0
                || $this->money($legacy['paid_amount']) < 0
                || $this->money($invoice['paid_amount']) > $this->money($invoice['total']))) {
            $issues[] = 'PAYMENT_BALANCE_REVIEW';
        }
        if (isset($invoice['total'], $legacy['due_amount'])
            && $this->money($invoice['total']) !== $this->money($legacy['due_amount'])) {
            $issues[] = 'COMMERCIAL_AMOUNT_REVIEW';
        }
        if (isset($legacy['paid_amount']) && $this->money($legacy['paid_amount']) > 0
            && trim((string) ($legacy['payment_date'] ?? '')) === '') $issues[] = 'PAYMENT_DATE_MISSING';
        $issues = array_values(array_unique($issues));
        sort($issues, SORT_STRING);
        return ['comparison_codes' => $issues, 'checks_complete' => $issues === [],
            'observed' => ['sif' => $invoice, 'web' => $legacy,
                'relation' => $relation, 'web_links' => $links],
            'verified_dimensions' => ['identity', 'group', 'summary', 'web_link', 'simple_invoice_payment'],
            'excluded_dimensions' => ['academic_access', 'pdf_custody', 'bank_settlement', 'aeat_transport']];
    }

    private function money(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) throw new \InvalidArgumentException('Exact amount required');
        return \Prisma\Sif\Domain\DecimalAmount::cents($value);
    }

    private function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value
        ) !== 1) {
            throw new \InvalidArgumentException('Invalid UUID_FACTURA');
        }
        return strtolower($value);
    }

    private function id(mixed $value): string
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)) {
            throw new \InvalidArgumentException('Invalid enrollment ID');
        }
        return (string) $value;
    }
}
