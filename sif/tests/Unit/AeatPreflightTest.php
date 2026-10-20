<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\AeatPreflight;
use Prisma\Sif\Tests\Support\Assert;

final class AeatPreflightTest
{
    public function testRejectsMissingOrInsecureConfiguration(): void
    {
        $result = (new AeatPreflight())->check([
            'mode' => 'disabled',
            'wsdl' => 'http://example.test/service.wsdl',
            'endpoint' => '',
        ]);

        Assert::same(false, $result['ready']);
        Assert::same(false, $result['checks']['aeat_mode_test']);
        Assert::same(false, $result['checks']['wsdl_https']);
        Assert::same(false, $result['checks']['endpoint_https']);
        Assert::same(false, $result['checks']['certificate_readable']);
        Assert::same(false, $result['checks']['issuer_nif_present']);
        Assert::same(true, in_array('endpoint_allowed_for_mode', $result['required_checks'], true));
        Assert::same(false, in_array('production_endpoint_allowed', $result['required_checks'], true));
    }

    public function testChecksFilesWithoutExposingCertificatePassword(): void
    {
        $temporary = tempnam(sys_get_temp_dir(), 'sif-aeat-');
        if ($temporary === false) {
            Assert::fail('Could not create temporary preflight file');
        }

        try {
            $result = (new AeatPreflight())->check([
                'mode' => 'test',
                'wsdl' => 'https://prewww2.aeat.es/service.wsdl',
                'endpoint' => 'https://prewww1.aeat.es/service',
                'xsd_path' => $temporary,
                'certificate_path' => $temporary,
                'certificate_password' => 'not-returned-secret',
                'issuer_nif' => 'G00000000',
                'system_id' => '01',
                'system_version' => '1.0.0',
                'installation_id' => 'TEST-01',
            ]);

            Assert::same(true, $result['checks']['aeat_mode_test']);
            Assert::same(true, $result['checks']['xsd_readable']);
            Assert::same(true, $result['checks']['certificate_readable']);
            Assert::same(true, $result['checks']['certificate_password_present']);
            Assert::same(false, $result['checks']['certificate_usable']);
            Assert::same(false, $result['checks']['test_endpoint_allowed']);
            Assert::same(false, $result['ready']);
            if (str_contains(json_encode($result), 'not-returned-secret')) {
                Assert::fail('AEAT preflight must not expose certificate passwords');
            }
        } finally {
            unlink($temporary);
        }
    }

    public function testProductionModeRequiresPrivateReleaseGate(): void
    {
        $result = (new AeatPreflight())->check([
            'runtime_environment' => 'production',
            'mode' => 'production',
            'endpoint' => \Prisma\Sif\Aeat\SoapTransport::PRODUCTION_ENDPOINT,
        ]);

        Assert::same(true, $result['checks']['aeat_mode_valid']);
        Assert::same(true, $result['checks']['production_endpoint_allowed']);
        Assert::same(true, $result['checks']['endpoint_allowed_for_mode']);
        Assert::same(false, $result['checks']['production_release_gate_ready']);
        Assert::same(false, $result['ready']);
    }


    public function testSystemIdRequiresExactlyTwoUppercaseAsciiLettersOrDigits(): void
    {
        $preflight = new AeatPreflight();

        foreach (['AB', 'A0', '09', 'ZZ'] as $systemId) {
            $result = $preflight->check(['system_id' => $systemId]);
            Assert::same(true, $result['checks']['system_id_xsd_length']);
        }

        foreach (['A', 'ABC', 'a1', 'Ab', 'Ñ1', 'A_', ' A', 'A '] as $systemId) {
            $result = $preflight->check(['system_id' => $systemId]);
            Assert::same(false, $result['checks']['system_id_xsd_length']);
        }
    }

    public function testWorkerLimitsAreRequiredAndMalformedExplicitValuesCannotPass(): void
    {
        $keys = ['SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS', 'SIF_AEAT_MAX_RETRY_SECONDS'];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = getenv($key);
            putenv($key);
        }

        try {
            $preflight = new AeatPreflight();
            $config = ['max_attempts' => 3, 'base_retry_seconds' => 60, 'max_retry_seconds' => 3600];
            $result = $preflight->check($config);
            Assert::same(true, $result['checks']['aeat_worker_limits_valid']);
            Assert::same(true, in_array('aeat_worker_limits_valid', $result['required_checks'], true));

            foreach (['0', '', '-1', '2.5', 'anything', ((string) PHP_INT_MAX) . '0'] as $raw) {
                putenv('SIF_AEAT_MAX_ATTEMPTS=' . $raw);
                $result = $preflight->check($config);
                Assert::same(false, $result['checks']['aeat_worker_limits_valid']);
                Assert::same(false, $result['ready']);
            }
            putenv('SIF_AEAT_MAX_ATTEMPTS=0003');
            Assert::same(true, $preflight->check($config)['checks']['aeat_worker_limits_valid']);

            putenv('SIF_AEAT_MAX_ATTEMPTS');
            putenv('SIF_AEAT_BASE_RETRY_SECONDS=0');
            Assert::same(false, $preflight->check($config)['checks']['aeat_worker_limits_valid']);
            putenv('SIF_AEAT_BASE_RETRY_SECONDS');
            putenv('SIF_AEAT_MAX_RETRY_SECONDS=0');
            Assert::same(false, $preflight->check($config)['checks']['aeat_worker_limits_valid']);
        } finally {
            foreach ($saved as $key => $value) {
                $value === false ? putenv($key) : putenv($key . '=' . $value);
            }
        }
    }

}
