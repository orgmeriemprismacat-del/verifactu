<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceReconciliationEvidenceVerifier
{
    private const SCHEMA = 'sif-historical-invoice-reconciliation-evidence/v1';

    public function verify(
        string $evidenceFile,
        string $materialEvidenceFile,
        string $expectedEnvironment
    ): array {
        $expectedEnvironment = $this->normalizeEnvironment($expectedEnvironment);
        if (!in_array($expectedEnvironment, ['preproduction', 'production'], true)) {
            throw SifException::validation(
                'Historical reconciliation evidence requires preproduction or production environment'
            );
        }

        $evidenceFile = trim($evidenceFile);
        $real = $evidenceFile === '' ? false : realpath($evidenceFile);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw SifException::unavailable(
                'Historical reconciliation evidence is not available'
            );
        }
        if (is_link($evidenceFile)) {
            throw SifException::validation(
                'Historical reconciliation evidence must not be a symlink'
            );
        }

        $sifRoot = realpath(dirname(__DIR__, 2));
        if ($sifRoot !== false
            && ($real === $sifRoot
                || str_starts_with($real, $sifRoot . DIRECTORY_SEPARATOR))
        ) {
            throw SifException::validation(
                'Historical reconciliation evidence must be outside the SIF release tree'
            );
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = fileperms($real);
            if (!is_int($permissions) || (($permissions & 0077) !== 0)) {
                throw SifException::validation(
                    'Historical reconciliation evidence must be private'
                );
            }
        }

        $raw = file_get_contents($real);
        if (!is_string($raw) || $raw === '') {
            throw SifException::validation(
                'Historical reconciliation evidence is empty'
            );
        }

        try {
            $document = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation(
                'Historical reconciliation evidence is invalid JSON'
            );
        }
        if (!is_array($document)) {
            throw SifException::validation(
                'Historical reconciliation evidence must be a JSON object'
            );
        }

        $environment = $this->normalizeEnvironment(
            (string) ($document['environment'] ?? '')
        );
        $checkedAt = $this->date((string) ($document['checked_at'] ?? ''));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $materialEvidenceHash = strtolower(trim((string) (
            $document['material_evidence_hash'] ?? ''
        )));
        $materialEvidence = (new HistoricalInvoiceMaterialEvidenceVerifier())
            ->load($materialEvidenceFile, $expectedEnvironment);
        $verifiedMaterialEvidenceHash = strtolower(trim((string) (
            $materialEvidence['evidence_hash'] ?? ''
        )));
        $summary = is_array($document['summary'] ?? null)
            ? $document['summary']
            : [];
        $items = is_array($document['items'] ?? null)
            ? $document['items']
            : [];

        $checks = [
            'schema_valid' => ($document['schema'] ?? null) === self::SCHEMA,
            'report_ok' => ($document['ok'] ?? null) === true,
            'scope_valid' => ($document['scope'] ?? null) === 'historical_invoice_inventory',
            'read_only' => ($document['read_only'] ?? null) === true,
            'production_not_authorized_by_report' =>
                ($document['production_authorized'] ?? null) === false,
            'environment_match' => $environment === $expectedEnvironment,
            'checked_at_valid' => $checkedAt !== null && $checkedAt <= $now,
            'operationally_reconciled' =>
                ($document['operationally_reconciled'] ?? null) === true,
            'materially_reconciled' =>
                ($document['materially_reconciled'] ?? null) === true,
            'fully_reconciled' => ($document['fully_reconciled'] ?? null) === true,
            'material_evidence_enabled' =>
                ($document['material_evidence_enabled'] ?? null) === true,
            'material_evidence_hash_valid' =>
                preg_match('/^[0-9a-f]{64}$/D', $materialEvidenceHash) === 1,
            'material_evidence_file_hash_match' =>
                preg_match('/^[0-9a-f]{64}$/D', $verifiedMaterialEvidenceHash) === 1
                && hash_equals($materialEvidenceHash, $verifiedMaterialEvidenceHash),
            'summary_total_matches_items' =>
                (int) ($summary['total'] ?? -1) === count($items),
            'summary_all_imported_match' =>
                (int) ($summary['imported_match'] ?? -1) === count($items),
            'summary_no_blocking' => (int) ($summary['blocking'] ?? -1) === 0,
            'summary_no_not_imported' =>
                (int) ($summary['not_imported'] ?? -1) === 0,
            'summary_no_mismatch' => (int) ($summary['mismatch'] ?? -1) === 0,
            'summary_no_ambiguous' => (int) ($summary['ambiguous'] ?? -1) === 0,
            'summary_no_invalid_legacy' =>
                (int) ($summary['invalid_legacy'] ?? -1) === 0,
            'summary_documents_verified' =>
                (int) ($summary['documents_unverified'] ?? -1) === 0,
            'summary_no_document_evidence_missing' =>
                (int) ($summary['document_evidence_missing'] ?? -1) === 0,
            'items_present' => $items !== [],
            'material_item_set_exact' => $this->materialItemSetExact(
                $items,
                is_array($materialEvidence['items'] ?? null)
                    ? $materialEvidence['items']
                    : []
            ),
            'items_materially_reconciled' => $this->itemsReconciled($items),
            'items_bound_to_material_evidence' => $this->itemsBoundToMaterialEvidence(
                $items,
                is_array($materialEvidence['items'] ?? null)
                    ? $materialEvidence['items']
                    : [],
                $verifiedMaterialEvidenceHash
            ),
        ];

        $failed = array_keys(array_filter(
            $checks,
            static fn (bool $ok): bool => !$ok
        ));
        if ($failed !== []) {
            throw SifException::conflict(
                'Historical reconciliation evidence is not a fully reconciled result'
            );
        }

        return [
            'ok' => true,
            'environment' => $environment,
            'checked_at' => $checkedAt?->format(DATE_ATOM),
            'evidence_hash' => hash('sha256', $raw),
            'material_evidence_hash' => $materialEvidenceHash,
            'verified_material_evidence_hash' => $verifiedMaterialEvidenceHash,
            'item_count' => count($items),
            'checks' => $checks,
        ];
    }

    private function materialItemSetExact(
        array $items,
        array $materialItems
    ): bool {
        $reportIds = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                return false;
            }
            $legacyId = (int) ($item['legacy_id'] ?? 0);
            if ($legacyId <= 0 || isset($reportIds[$legacyId])) {
                return false;
            }
            $reportIds[$legacyId] = true;
        }

        $approvedIds = [];
        foreach ($materialItems as $key => $item) {
            if (!is_array($item)) {
                return false;
            }
            $legacyId = (int) ($item['legacy_id'] ?? $key);
            if ($legacyId <= 0 || isset($approvedIds[$legacyId])) {
                return false;
            }
            $approvedIds[$legacyId] = true;
        }

        $report = array_map('intval', array_keys($reportIds));
        $approved = array_map('intval', array_keys($approvedIds));
        sort($report);
        sort($approved);

        return $report !== [] && $report === $approved;
    }

    private function itemsBoundToMaterialEvidence(
        array $items,
        array $materialItems,
        string $materialEvidenceHash
    ): bool {
        foreach ($items as $item) {
            if (!is_array($item)) {
                return false;
            }

            $legacyId = (int) ($item['legacy_id'] ?? 0);
            $approved = $materialItems[$legacyId] ?? null;
            $public = is_array($item['material_evidence'] ?? null)
                ? $item['material_evidence']
                : null;

            if ($legacyId <= 0 || !is_array($approved) || !is_array($public)) {
                return false;
            }

            $comparisons = [
                [(string) ($item['num_visible'] ?? ''), (string) ($approved['num_visible'] ?? '')],
                [strtolower((string) ($item['uuid_factura'] ?? '')), strtolower((string) ($approved['uuid_factura'] ?? ''))],
                [strtolower((string) ($item['legacy_material_hash'] ?? '')), strtolower((string) ($approved['legacy_material_hash'] ?? ''))],
                [strtolower((string) ($item['sif_material_hash'] ?? '')), strtolower((string) ($approved['sif_material_hash'] ?? ''))],
                [strtolower((string) ($public['source_document_hash'] ?? '')), strtolower((string) ($approved['source_document_hash'] ?? ''))],
                [strtolower((string) ($public['evidence_hash'] ?? '')), strtolower($materialEvidenceHash)],
            ];

            foreach ($comparisons as [$left, $right]) {
                if ($left === '' || $right === '' || !hash_equals($right, $left)) {
                    return false;
                }
            }

            if (($public['matches_current_sif'] ?? null) !== true
                || ($public['source_document_verified'] ?? null) !== true
            ) {
                return false;
            }
        }

        return true;
    }

    private function itemsReconciled(array $items): bool
    {
        foreach ($items as $item) {
            if (!is_array($item)
                || ($item['status'] ?? null) !== 'IMPORTED_MATCH'
                || ($item['materially_reconciled'] ?? null) !== true
            ) {
                return false;
            }

            $reconciliation = is_array($item['reconciliation'] ?? null)
                ? $item['reconciliation']
                : [];
            foreach ([
                'identity',
                'recipient',
                'economic',
                'relations',
                'governance',
                'documents',
                'fiscal',
                'source_material',
            ] as $dimension) {
                $status = (string) ($reconciliation[$dimension]['status'] ?? '');
                if ($status !== 'MATCH'
                    && !($dimension === 'source_material' && $status === 'COVERED')
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    private function normalizeEnvironment(string $value): string
    {
        return match (strtolower(trim($value))) {
            'prod', 'production' => 'production',
            'preprod', 'preproduction' => 'preproduction',
            default => strtolower(trim($value)),
        };
    }

    private function date(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable(
                $value,
                new \DateTimeZone('Europe/Madrid')
            );
        } catch (\Throwable) {
            return null;
        }
    }
}
