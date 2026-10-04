<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\AeatEnvironmentPolicy;

final class AeatPreflight
{
    public function check(array $config): array
    {
        $environment = (new AeatEnvironmentPolicy())->normalize(
            (string) ($config['environment'] ?? getenv('SIF_ENV') ?: 'DEVELOPMENT')
        );
        $endpoint = (string) ($config['endpoint'] ?? '');
        $releaseGate = $config['release_gate'] ?? (getenv('SIF_AEAT_RELEASE_GATE') ?: '');

        $checks = [
            'soap_extension' => extension_loaded('soap'),
            'curl_extension' => extension_loaded('curl'),
            'dom_extension' => extension_loaded('dom'),
            'openssl_extension' => extension_loaded('openssl'),
            'wsdl_https' => $this->isHttpsUrl($config['wsdl'] ?? null),
            'endpoint_https' => $this->isHttpsUrl($endpoint),
            'xsd_readable' => $this->isReadableFile($config['xsd_path'] ?? null),
            'certificate_readable' => $this->isReadableFile($config['certificate_path'] ?? null),
            'certificate_password_present' => $this->hasValue($config['certificate_password'] ?? null),
            'issuer_nif_present' => $this->hasValue($config['issuer_nif'] ?? null),
            'issuer_name_present' => $this->hasValue($config['issuer_name'] ?? getenv('SIF_ISSUER_NAME') ?: null),
            'system_name_present' => $this->hasValue($config['system_name'] ?? null),
            'system_id_present' => $this->hasValue($config['system_id'] ?? null),
            'system_version_present' => $this->hasValue($config['system_version'] ?? null),
            'installation_id_present' => $this->hasValue($config['installation_id'] ?? null),
        ];

        $checks['system_id_exact_format'] = is_string($config['system_id'] ?? null)
            && preg_match('/^[A-Z0-9]{2}$/D', trim($config['system_id'])) === 1;
        // Preserve the old diagnostic key for dashboards, but make it strict too.
        $checks['system_id_xsd_length'] = $checks['system_id_exact_format'];

        $checks['environment_supported_for_delivery'] = in_array(
            $environment,
            ['PREPRODUCTION', 'PRODUCTION'],
            true
        );
        $checks['endpoint_environment_allowed'] = (new AeatEnvironmentPolicy())->endpointAllowed(
            $environment,
            $endpoint,
            $releaseGate
        );
        $checks['test_endpoint_allowed'] = $environment === 'PREPRODUCTION'
            && in_array($endpoint, AeatEnvironmentPolicy::TEST_ENDPOINTS, true);
        $checks['production_endpoint_allowed'] = $environment === 'PRODUCTION'
            && in_array($endpoint, AeatEnvironmentPolicy::PRODUCTION_ENDPOINTS, true);
        $checks['production_release_gate'] = $environment !== 'PRODUCTION'
            || strtoupper(trim((string) $releaseGate)) === 'APPROVED';

        $defaultExemption = strtoupper(trim((string) ($config['default_exemption_reason'] ?? '')));
        $checks['default_exemption_reason_valid_or_empty'] = $defaultExemption === ''
            || in_array($defaultExemption, ['E1','E2','E3','E4','E5','E6','E7','E8'], true);

        $checks['certificate_usable'] = false;
        $checks['evidence_directory_private'] = false;
        try {
            (new \Prisma\Sif\Aeat\ClientCertificate(
                (string) ($config['certificate_path'] ?? ''),
                (string) ($config['certificate_password'] ?? '')
            ))->inspect();
            $checks['certificate_usable'] = true;
        } catch (\Throwable) {
            // Never return certificate content, password, paths or exception traces.
        }
        try {
            new \Prisma\Sif\Aeat\EvidenceStore((string) ($config['evidence_directory'] ?? ''));
            $checks['evidence_directory_private'] = true;
        } catch (\Throwable) {
        }

        $checks['bundled_schemas_readable'] = true;
        foreach ([
            'SuministroLR.xsd',
            'SuministroInformacion.xsd',
            'RespuestaSuministro.xsd',
            'xmldsig-core-schema.xsd',
        ] as $file) {
            $checks['bundled_schemas_readable'] = $checks['bundled_schemas_readable']
                && is_readable(dirname(__DIR__, 2) . '/resources/aeat/' . $file);
        }
        $checks['bundled_schemas_integrity'] = false;
        try {
            (new \Prisma\Sif\Aeat\SchemaManifest())->verify(dirname(__DIR__, 2) . '/resources/aeat');
            $checks['bundled_schemas_integrity'] = true;
        } catch (\Throwable) {
        }

        // SOAP uses cURL and local pinned schemas. Retain legacy diagnostic keys,
        // but a remote WSDL and the PHP SOAP extension are not runtime dependencies.
        $diagnosticOnly = [
            'soap_extension',
            'wsdl_https',
            'xsd_readable',
            // Exactly one of these two is expected to be false by environment.
            'test_endpoint_allowed',
            'production_endpoint_allowed',
        ];
        $required = array_diff_key($checks, array_flip($diagnosticOnly));

        return [
            'ready' => !in_array(false, $required, true),
            'environment' => $environment,
            'checks' => $checks,
        ];
    }

    private function isHttpsUrl(mixed $value): bool
    {
        return is_string($value)
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($value, PHP_URL_SCHEME)) === 'https';
    }

    private function isReadableFile(mixed $value): bool
    {
        return is_string($value) && $value !== '' && is_file($value) && is_readable($value);
    }

    private function hasValue(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
