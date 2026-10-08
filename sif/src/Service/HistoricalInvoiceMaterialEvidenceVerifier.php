<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class HistoricalInvoiceMaterialEvidenceVerifier
{
    private const SCHEMA = 'sif-historical-invoice-material-evidence/v1';

    public function load(
        string $evidenceFile,
        string $expectedEnvironment = 'preproduction'
    ): array {
        $expectedEnvironment = $this->normalizeEnvironment($expectedEnvironment);
        if (!in_array($expectedEnvironment, ['preproduction', 'production'], true)) {
            throw SifException::validation(
                'Historical material evidence requires preproduction or production environment'
            );
        }
        $evidenceFile = trim($evidenceFile);
        $real = $evidenceFile === '' ? false : realpath($evidenceFile);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw SifException::unavailable(
                'Historical material reconciliation evidence is not available'
            );
        }
        if (is_link($evidenceFile)) {
            throw SifException::validation(
                'Historical material reconciliation evidence must not be a symlink'
            );
        }

        $sifRoot = realpath(dirname(__DIR__, 2));
        if ($sifRoot !== false
            && ($real === $sifRoot || str_starts_with($real, $sifRoot . DIRECTORY_SEPARATOR))
        ) {
            throw SifException::validation(
                'Historical material reconciliation evidence must be outside the SIF release tree'
            );
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $permissions = fileperms($real);
            if (!is_int($permissions) || (($permissions & 0077) !== 0)) {
                throw SifException::validation(
                    'Historical material reconciliation evidence must be private'
                );
            }
        }

        $raw = file_get_contents($real);
        if (!is_string($raw) || $raw === '') {
            throw SifException::validation(
                'Historical material reconciliation evidence is empty'
            );
        }

        try {
            $document = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation(
                'Historical material reconciliation evidence is invalid JSON'
            );
        }

        if (!is_array($document)) {
            throw SifException::validation(
                'Historical material reconciliation evidence must be a JSON object'
            );
        }

        $evidenceEnvironment = $this->normalizeEnvironment(
            (string) ($document['environment'] ?? '')
        );
        if (($document['schema'] ?? null) !== self::SCHEMA
            || ($document['approved'] ?? null) !== true
            || $evidenceEnvironment !== $expectedEnvironment
        ) {
            throw SifException::conflict(
                'Historical material reconciliation evidence does not match the required environment'
            );
        }

        $approvedBy = trim((string) ($document['approved_by'] ?? ''));
        $approvedAt = $this->date((string) ($document['approved_at'] ?? ''));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        if ($approvedBy === '' || $approvedAt === null || $approvedAt > $now) {
            throw SifException::conflict(
                'Historical material reconciliation evidence approval is invalid'
            );
        }

        $items = $document['items'] ?? null;
        if (!is_array($items) || $items === []) {
            throw SifException::validation(
                'Historical material reconciliation evidence requires items'
            );
        }

        $normalized = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation(
                    "Invalid historical material evidence item {$index}"
                );
            }

            $legacyId = $this->positiveInt(
                $item['legacy_id'] ?? null,
                "historical material evidence item {$index} legacy_id"
            );
            if (isset($normalized[$legacyId])) {
                throw SifException::validation(
                    'Duplicate historical material evidence legacy_id'
                );
            }

            $numVisible = trim((string) ($item['num_visible'] ?? ''));
            $uuidFactura = strtolower(trim((string) ($item['uuid_factura'] ?? '')));
            $sourceDocumentHash = strtolower(trim((string) ($item['source_document_hash'] ?? '')));
            $legacyMaterialHash = strtolower(trim((string) ($item['legacy_material_hash'] ?? '')));
            $sifMaterialHash = strtolower(trim((string) ($item['sif_material_hash'] ?? '')));
            $reviewReference = trim((string) ($item['review_reference'] ?? ''));

            if ($numVisible === ''
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuidFactura) !== 1
                || preg_match('/^[0-9a-f]{64}$/D', $sourceDocumentHash) !== 1
                || preg_match('/^[0-9a-f]{64}$/D', $legacyMaterialHash) !== 1
                || preg_match('/^[0-9a-f]{64}$/D', $sifMaterialHash) !== 1
                || $reviewReference === ''
                || strtoupper(trim((string) ($item['fiscal_review'] ?? ''))) !== 'MATCH'
                || strtoupper(trim((string) ($item['source_material_review'] ?? ''))) !== 'MATCH'
            ) {
                throw SifException::validation(
                    "Incomplete historical material evidence item {$index}"
                );
            }

            $normalized[$legacyId] = [
                'legacy_id' => $legacyId,
                'num_visible' => $numVisible,
                'uuid_factura' => $uuidFactura,
                'source_document_hash' => $sourceDocumentHash,
                'legacy_material_hash' => $legacyMaterialHash,
                'sif_material_hash' => $sifMaterialHash,
                'fiscal_review' => 'MATCH',
                'source_material_review' => 'MATCH',
                'review_reference_hash' => hash('sha256', $reviewReference),
                'approved_by_hash' => hash('sha256', $approvedBy),
                'approved_at' => $approvedAt->format(DATE_ATOM),
            ];
        }

        return [
            'ok' => true,
            'environment' => $evidenceEnvironment,
            'evidence_hash' => hash('sha256', $raw),
            'approved_at' => $approvedAt->format(DATE_ATOM),
            'items' => $normalized,
        ];
    }

    private function normalizeEnvironment(string $value): string
    {
        return match (strtolower(trim($value))) {
            'prod', 'production' => 'production',
            'preprod', 'preproduction' => 'preproduction',
            default => strtolower(trim($value)),
        };
    }

    private function positiveInt(mixed $value, string $label): int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value <= 0) {
            throw SifException::validation("Invalid {$label}");
        }

        return $value;
    }

    private function date(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('Europe/Madrid'));
        } catch (\Throwable) {
            return null;
        }
    }
}
