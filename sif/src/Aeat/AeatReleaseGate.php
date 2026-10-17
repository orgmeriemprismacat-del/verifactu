<?php

namespace Prisma\Sif\Aeat;

/**
 * Fail-closed authorization boundary for AEAT production transport.
 *
 * The gate is deliberately independent from the queue/worker so direct
 * construction of a production SoapTransport cannot bypass release approval.
 */
final class AeatReleaseGate
{
    private const SCHEMA = 'sif-aeat-production-release/v1';

    public function __construct(
        private string $runtimeEnvironment,
        private bool $productionEnabled,
        private string $releaseId,
        private string $gateFile,
        // Optional filesystem root for isolated layout tests; defaults to deployed SIF root.
        private ?string $runtimeRoot = null
    ) {}

    public static function fromConfig(array $config, string $runtimeEnvironment): self
    {
        return new self(
            trim($runtimeEnvironment),
            ($config['production_enabled'] ?? false) === true,
            trim((string) ($config['release_id'] ?? '')),
            trim((string) ($config['release_gate_file'] ?? ''))
        );
    }

    public function checks(string $expectedEndpoint): array
    {
        // This is also called by an already constructed transport at delivery
        // time. Permissions or path resolution may have changed since its last
        // check; cached stat/realpath results cannot authorize a new send.
        clearstatcache(true);

        $checks = [
            'runtime_environment_production' => $this->runtimeEnvironment === 'production',
            'production_enabled' => $this->productionEnabled,
            'release_id_valid' => preg_match(
                '/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/D',
                $this->releaseId
            ) === 1,
            'release_gate_file_readable' => false,
            'release_gate_file_not_symlink' => false,
            'release_gate_file_outside_sif' => false,
            'release_gate_file_private' => false,
            'release_gate_schema_valid' => false,
            'release_gate_approved' => false,
            'release_gate_environment_match' => false,
            'release_gate_endpoint_match' => false,
            'release_gate_release_id_match' => false,
        ];

        if ($this->gateFile === '' || !is_file($this->gateFile) || !is_readable($this->gateFile)) {
            return $checks;
        }

        $checks['release_gate_file_readable'] = true;
        $checks['release_gate_file_not_symlink'] = !is_link($this->gateFile);
        if (!$checks['release_gate_file_not_symlink']) {
            return $checks;
        }

        $realGate = realpath($this->gateFile);
        // Keep the existing diagnostic key for backward compatibility, but
        // align its policy with certificate/evidence storage: a private/ folder
        // in a flat PAY tree is safe when outside public/ and any Git checkout.
        // A nested PAY deployment may instead use the parent's private/.
        $checks['release_gate_file_outside_sif'] = $realGate !== false
            && PrivateRuntimePathPolicy::allows($realGate, $this->runtimeRoot);
        if (!$checks['release_gate_file_outside_sif']) {
            return $checks;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $checks['release_gate_file_private'] = true;
        } else {
            $permissions = fileperms($this->gateFile);
            $checks['release_gate_file_private'] = is_int($permissions)
                && (($permissions & 0077) === 0);
        }
        if (!$checks['release_gate_file_private']) {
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

        $checks['release_gate_schema_valid'] = ($document['schema'] ?? null) === self::SCHEMA;
        $checks['release_gate_approved'] = ($document['approved'] ?? null) === true;
        $checks['release_gate_environment_match'] = ($document['environment'] ?? null) === 'production';
        $checks['release_gate_endpoint_match'] = is_string($document['endpoint'] ?? null)
            && hash_equals($expectedEndpoint, $document['endpoint']);
        $checks['release_gate_release_id_match'] = is_string($document['release_id'] ?? null)
            && $this->releaseId !== ''
            && hash_equals($this->releaseId, $document['release_id']);

        return $checks;
    }

    public function assertProductionAllowed(string $expectedEndpoint): void
    {
        if (in_array(false, $this->checks($expectedEndpoint), true)) {
            throw new \RuntimeException('AEAT production release gate is closed.');
        }
    }

    public function releaseId(): string
    {
        return $this->releaseId;
    }
}
