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
