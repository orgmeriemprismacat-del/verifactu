<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

final class HistoricalInvoiceCustodyProductionGate
{
    private const SCHEMA = 'sif-historical-invoice-custody-release/v1';

    public function __construct(
        private string $runtimeEnvironment,
        private bool $productionEnabled,
        private string $releaseId,
        private string $gateFile
    ) {
    }

    public static function fromConfig(array $config, string $runtimeEnvironment): self
    {
        $migration = is_array($config['historical_invoice_migration'] ?? null)
            ? $config['historical_invoice_migration']
            : [];

        return new self(
            strtolower(trim($runtimeEnvironment)),
            ($migration['custody_production_enabled'] ?? false) === true,
            trim((string) ($migration['release_id'] ?? '')),
            trim((string) ($migration['custody_gate_file'] ?? ''))
        );
    }

    public function checks(
        string $batchId,
        string $uuidFactura,
        string $documentType,
        string $documentHash,
        string $issuerNif,
        string $actorRole
    ): array {
        $batchId = trim($batchId);
        $uuidFactura = strtolower(trim($uuidFactura));
        $documentType = strtoupper(trim($documentType));
        $documentHash = strtolower(trim($documentHash));
        $issuerNif = strtoupper(trim($issuerNif));
        $actorRole = strtoupper(trim($actorRole));

        $checks = [
            'runtime_environment_production' => $this->runtimeEnvironment === 'production',
            'production_enabled' => $this->productionEnabled,
            'release_id_valid' => preg_match(
                '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D',
                $this->releaseId
            ) === 1,
            'batch_id_valid' => preg_match(
                '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D',
                $batchId
            ) === 1,
            'uuid_factura_valid' => preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',
                $uuidFactura
            ) === 1,
            'document_type_valid' => in_array($documentType, ['PDF', 'XML'], true),
            'document_hash_valid' => preg_match('/^[0-9a-f]{64}$/D', $documentHash) === 1,
            'issuer_nif_valid' => $issuerNif !== '' && mb_strlen($issuerNif, 'UTF-8') <= 20,
            'actor_role_valid' => $actorRole !== '' && mb_strlen($actorRole, 'UTF-8') <= 80,
            'gate_file_readable' => false,
            'gate_file_not_symlink' => false,
            'gate_file_outside_sif' => false,
            'gate_file_private' => false,
            'gate_schema_valid' => false,
            'gate_approved' => false,
            'gate_environment_match' => false,
            'gate_release_id_match' => false,
            'gate_batch_id_match' => false,
            'gate_issuer_match' => false,
            'gate_uuid_match' => false,
            'gate_document_type_match' => false,
            'gate_document_hash_match' => false,
            'gate_actor_role_authorized' => false,
            'gate_approved_by_present' => false,
            'gate_approved_at_valid' => false,
            'gate_not_expired' => false,
        ];

        if ($this->gateFile === '' || !is_file($this->gateFile) || !is_readable($this->gateFile)) {
            return $checks;
        }

        $checks['gate_file_readable'] = true;
        $checks['gate_file_not_symlink'] = !is_link($this->gateFile);
        if (!$checks['gate_file_not_symlink']) {
            return $checks;
        }

        $realGate = realpath($this->gateFile);
        $sifRoot = realpath(dirname(__DIR__, 2));
        if ($realGate !== false && $sifRoot !== false) {
            $normalGate = strtolower(str_replace('\\', '/', $realGate));
            $normalRoot = rtrim(strtolower(str_replace('\\', '/', $sifRoot)), '/') . '/';
            $checks['gate_file_outside_sif'] = !str_starts_with($normalGate, $normalRoot);
        }
        if (!$checks['gate_file_outside_sif']) {
            return $checks;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $checks['gate_file_private'] = true;
        } else {
            $permissions = fileperms($this->gateFile);
            $checks['gate_file_private'] = is_int($permissions)
                && (($permissions & 0077) === 0);
        }
        if (!$checks['gate_file_private']) {
            return $checks;
        }

        $raw = file_get_contents($this->gateFile);
        if (!is_string($raw) || $raw === '') {
            return $checks;
        }

        try {
            $document = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $checks;
        }
        if (!is_array($document)) {
            return $checks;
        }

        $checks['gate_schema_valid'] = ($document['schema'] ?? null) === self::SCHEMA;
        $checks['gate_approved'] = ($document['approved'] ?? null) === true;
        $checks['gate_environment_match'] = ($document['environment'] ?? null) === 'production';
        $checks['gate_release_id_match'] = is_string($document['release_id'] ?? null)
            && $this->releaseId !== ''
            && hash_equals($this->releaseId, (string) $document['release_id']);
        $checks['gate_batch_id_match'] = is_string($document['batch_id'] ?? null)
            && hash_equals($batchId, (string) $document['batch_id']);
        $checks['gate_issuer_match'] = is_string($document['issuer_nif'] ?? null)
            && hash_equals(
                $issuerNif,
                strtoupper(trim((string) $document['issuer_nif']))
            );
        $checks['gate_uuid_match'] = is_string($document['uuid_factura'] ?? null)
            && hash_equals(
                $uuidFactura,
                strtolower(trim((string) $document['uuid_factura']))
            );
        $checks['gate_document_type_match'] = is_string($document['document_type'] ?? null)
            && hash_equals(
                $documentType,
                strtoupper(trim((string) $document['document_type']))
            );
        $checks['gate_document_hash_match'] = is_string($document['document_hash'] ?? null)
            && hash_equals(
                $documentHash,
                strtolower(trim((string) $document['document_hash']))
            );

        $authorizedRoles = is_array($document['authorized_roles'] ?? null)
            ? array_values(array_unique(array_map(
                static fn (mixed $value): string => strtoupper(trim((string) $value)),
                $document['authorized_roles']
            )))
            : [];
        $checks['gate_actor_role_authorized'] = in_array($actorRole, $authorizedRoles, true);
        $checks['gate_approved_by_present'] = trim((string) ($document['approved_by'] ?? '')) !== '';

        $approvedAt = $this->date((string) ($document['approved_at'] ?? ''));
        $expiresAt = $this->date((string) ($document['expires_at'] ?? ''));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
        $checks['gate_approved_at_valid'] = $approvedAt !== null && $approvedAt <= $now;
        $checks['gate_not_expired'] = $expiresAt !== null && $expiresAt > $now;

        return $checks;
    }

    public function assertProductionAllowed(
        string $batchId,
        string $uuidFactura,
        string $documentType,
        string $documentHash,
        string $issuerNif,
        string $actorRole
    ): void {
        if (in_array(false, $this->checks(
            $batchId,
            $uuidFactura,
            $documentType,
            $documentHash,
            $issuerNif,
            $actorRole
        ), true)) {
            throw new \RuntimeException(
                'Historical invoice custody production release gate is closed.'
            );
        }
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
