<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\AeatPreflight;
use Prisma\Sif\Tests\Support\Assert;

final class AeatPreflightTest
{
    public function testTechnicalReadinessAndSendFlagAreIndependent(): void
    {
        foreach ([false, true] as $technical) {
            foreach ([false, true] as $enabled) {
                $result = AeatPreflight::readiness($technical, $enabled);
                Assert::same($technical, $result['technical_ready']);
                Assert::same($enabled, $result['aeat_send_enabled']);
                Assert::same($technical && $enabled, $result['ready_to_send']);
                Assert::same($technical && $enabled, $result['ready']);
            }
        }

        $old = getenv('SIF_AEAT_ENABLED');
        try {
            putenv('SIF_AEAT_ENABLED=0');
            $result = (new AeatPreflight())->check(['send_enabled' => true]);
            Assert::same(false, $result['aeat_send_enabled']);
            Assert::same(false, $result['ready_to_send']);
            putenv('SIF_AEAT_ENABLED=1');
            $result = (new AeatPreflight())->check(['send_enabled' => false]);
            Assert::same(false, $result['aeat_send_enabled']);
            putenv('SIF_AEAT_ENABLED=invalid');
            $rejected = false;
            try {
                (new AeatPreflight())->check([]);
            } catch (\\InvalidArgumentException) {
                $rejected = true;
            }
            Assert::same(true, $rejected);
        } finally {
            putenv($old === false ? 'SIF_AEAT_ENABLED' : 'SIF_AEAT_ENABLED=' . $old);
        }
    }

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

}
