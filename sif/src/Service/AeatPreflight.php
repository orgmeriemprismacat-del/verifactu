<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\{
    AeatReleaseGate,
    ClientCertificate,
    EvidenceStore,
    SchemaManifest,
    SoapTransport
};

final class AeatPreflight
{
    public function check(array $config): array
    {
        $mode = strtolower(trim((string) ($config['mode'] ?? 'disabled')));
        $endpoint = trim((string) ($config['endpoint'] ?? ''));
        $runtimeEnvironment = trim((string) ($config['runtime_environment'] ?? getenv('SIF_ENV') ?: ''));

        $checks = [
            'aeat_mode_valid' => in_array($mode, ['test', 'production'], true),
            'aeat_mode_test' => $mode === 'test',
            'aeat_mode_production' => $mode === 'production',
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
            'system_id_present' => $this->hasValue($config['system_id'] ?? null),
            'system_version_present' => $this->hasValue($config['system_version'] ?? null),
            'installation_id_present' => $this->hasValue($config['installation_id'] ?? null),
            'test_endpoint_allowed' => $endpoint === SoapTransport::TEST_ENDPOINT,
            'production_endpoint_allowed' => $endpoint === SoapTransport::PRODUCTION_ENDPOINT,
            'endpoint_allowed_for_mode' => ($mode === 'test' && $endpoint === SoapTransport::TEST_ENDPOINT)
                || ($mode === 'production' && $endpoint === SoapTransport::PRODUCTION_ENDPOINT),
        ];

        $checks['system_id_xsd_length'] = is_string($config['system_id'] ?? null)
            && preg_match('/^[A-Z0-9]{2}$/D', $config['system_id']) === 1;
        $checks['certificate_usable'] = false;
        $checks['evidence_directory_private'] = false;
        try {
            (new ClientCertificate(
                (string) ($config['certificate_path'] ?? ''),
                (string) ($config['certificate_password'] ?? '')
            ))->inspect();
            $checks['certificate_usable'] = true;
        } catch (\Throwable) {
            // Never return certificate content, password, paths or exception traces.
        }
        try {
            new EvidenceStore((string) ($config['evidence_directory'] ?? ''));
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
            (new SchemaManifest())->verify(dirname(__DIR__, 2) . '/resources/aeat');
            $checks['bundled_schemas_integrity'] = true;
        } catch (\Throwable) {
        }

        $gateChecks = AeatReleaseGate::fromConfig($config, $runtimeEnvironment)
            ->checks(SoapTransport::PRODUCTION_ENDPOINT);
        foreach ($gateChecks as $name => $value) {
            $checks['release_gate_' . $name] = $value;
        }
        $checks['production_release_gate_ready'] = $mode !== 'production'
            || !in_array(false, $gateChecks, true);

        // SOAP uses cURL and local pinned schemas. Retain legacy diagnostic keys,
        // but a remote WSDL and the PHP SOAP extension are not runtime dependencies.
        // Endpoint-specific and release-gate component keys are diagnostics; the
        // unified mode/gate checks below are the fail-closed requirements.
        $required = [];
        foreach ($checks as $name => $value) {
            if (in_array($name, [
                'soap_extension',
                'wsdl_https',
                'xsd_readable',
                'test_endpoint_allowed',
                'production_endpoint_allowed',
                'aeat_mode_test',
                'aeat_mode_production',
            ], true)) {
                continue;
            }
            if (str_starts_with($name, 'release_gate_')) {
                continue;
            }
            $required[$name] = $value;
        }

        // The extra runtime stop switch is not a technical check or release approval.
        $sendEnabled = FiscalRuntimeFlags::aeatEnabled()
            && ($config['send_enabled'] ?? true) === true;

        return self::readiness(!in_array(false, $required, true), $sendEnabled) + [
            'checks' => $checks,
            'required_checks' => array_keys($required),
        ];
    }

    /** Project readiness without bypassing any caller's technical checks. */
    public static function readiness(bool $technicalReady, bool $sendEnabled): array
    {
        $readyToSend = $technicalReady && $sendEnabled;
        return [
            'technical_ready' => $technicalReady,
            'aeat_send_enabled' => $sendEnabled,
            'ready_to_send' => $readyToSend,
            // Legacy readiness consumers must not mistake a paused system for send-ready.
            'ready' => $readyToSend,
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
