<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\AeatEnvironmentPolicy;
use Prisma\Sif\Service\AeatPreflight;
use Prisma\Sif\Tests\Support\Assert;

final class AeatPreflightTest
{
    public function testRejectsMissingOrInsecureConfiguration(): void
    {
        $result = (new AeatPreflight())->check([
            'environment' => 'preproduction',
            'wsdl' => 'http://example.test/service.wsdl',
            'endpoint' => '',
        ]);

        Assert::same(false, $result['ready']);
        Assert::same(false, $result['checks']['wsdl_https']);
        Assert::same(false, $result['checks']['endpoint_https']);
        Assert::same(false, $result['checks']['certificate_readable']);
        Assert::same(false, $result['checks']['issuer_nif_present']);
        Assert::same(false, $result['checks']['issuer_name_present']);
    }

    public function testSystemIdMustBeExactlyTwoUppercaseLettersOrDigits(): void
    {
        foreach (['P', 'abc', 'p1', 'Ñ1', 'P_'] as $invalid) {
            $result = (new AeatPreflight())->check([
                'environment' => 'preproduction',
                'endpoint' => AeatEnvironmentPolicy::TEST_ENDPOINTS[0],
                'system_id' => $invalid,
            ]);
            Assert::same(false, $result['checks']['system_id_exact_format']);
        }

        foreach (['PM', 'P1', '01'] as $valid) {
            $result = (new AeatPreflight())->check([
                'environment' => 'preproduction',
                'endpoint' => AeatEnvironmentPolicy::TEST_ENDPOINTS[0],
                'system_id' => $valid,
            ]);
            Assert::same(true, $result['checks']['system_id_exact_format']);
        }
    }

    public function testProductionEndpointNeedsApprovedReleaseGate(): void
    {
        $base = [
            'environment' => 'production',
            'endpoint' => AeatEnvironmentPolicy::PRODUCTION_ENDPOINTS[0],
        ];
        $blocked = (new AeatPreflight())->check($base);
        Assert::same(false, $blocked['checks']['production_release_gate']);
        Assert::same(false, $blocked['checks']['endpoint_environment_allowed']);

        $allowed = (new AeatPreflight())->check($base + ['release_gate' => 'APPROVED']);
        Assert::same(true, $allowed['checks']['production_release_gate']);
        Assert::same(true, $allowed['checks']['endpoint_environment_allowed']);
    }

    public function testChecksFilesWithoutExposingCertificatePassword(): void
    {
        $temporary = tempnam(sys_get_temp_dir(), 'sif-aeat-');
        if ($temporary === false) {
            Assert::fail('Could not create temporary preflight file');
        }

        try {
            $result = (new AeatPreflight())->check([
                'environment' => 'preproduction',
                'wsdl' => 'https://prewww2.aeat.es/service.wsdl',
                'endpoint' => AeatEnvironmentPolicy::TEST_ENDPOINTS[0],
                'xsd_path' => $temporary,
                'certificate_path' => $temporary,
                'certificate_password' => 'not-returned-secret',
                'issuer_nif' => 'G17881988',
                'issuer_name' => 'Associacio PrisMa',
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PM',
                'system_version' => '1.0.0',
                'installation_id' => 'TEST-01',
            ]);

            Assert::same(true, $result['checks']['xsd_readable']);
            Assert::same(true, $result['checks']['certificate_readable']);
            Assert::same(true, $result['checks']['certificate_password_present']);
            Assert::same(false, $result['checks']['certificate_usable']);
            Assert::same(true, $result['checks']['test_endpoint_allowed']);
            Assert::same(true, $result['checks']['endpoint_environment_allowed']);
            Assert::same(false, $result['ready']);
            if (str_contains(json_encode($result), 'not-returned-secret')) {
                Assert::fail('AEAT preflight must not expose certificate passwords');
            }
        } finally {
            unlink($temporary);
        }
    }
}
