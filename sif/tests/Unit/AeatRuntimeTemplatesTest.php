<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{AeatReleaseGate, SoapTransport};
use Prisma\Sif\Tests\Support\Assert;

final class AeatRuntimeTemplatesTest
{
    public function testParsedTemplatesUseTheEndpointOfTheirDeclaredMode(): void
    {
        foreach (['development', 'test', 'preproduction', 'production'] as $environment) {
            $values = $this->values($environment);
            Assert::same($environment, $values['SIF_ENV']);
            Assert::same('0', $values['SIF_AEAT_ENABLED'] ?? null);
            Assert::same('0', $values['SIF_FISCAL_QR_ENABLED'] ?? null);
            Assert::same('0', $values['SIF_AEAT_INCIDENT_MAIL_ENABLED'] ?? null);
            if ($environment === 'preproduction') {
                Assert::same('0', $values['SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED'] ?? null);
            }
            Assert::same($environment === 'production' ? 'production' : 'test', $values['SIF_AEAT_MODE']);
            Assert::same(
                $environment === 'production' ? SoapTransport::PRODUCTION_ENDPOINT : SoapTransport::TEST_ENDPOINT,
                $values['SIF_AEAT_ENDPOINT']
            );
        }
    }

    public function testProductionReferenceCannotAuthorizeARelease(): void
    {
        $values = $this->values('production');
        Assert::same('0', $values['SIF_AEAT_PRODUCTION_ENABLED'] ?? null);
        Assert::same('REL-YYYYMMDD-COMMIT', $values['SIF_AEAT_RELEASE_ID'] ?? null);
        Assert::same('<absolute-private-release-gate-path>', $values['SIF_AEAT_RELEASE_GATE_FILE'] ?? null);
        $gate = AeatReleaseGate::fromConfig([
            'production_enabled' => $values['SIF_AEAT_PRODUCTION_ENABLED'] === '1',
            'release_id' => $values['SIF_AEAT_RELEASE_ID'],
            'release_gate_file' => $values['SIF_AEAT_RELEASE_GATE_FILE'],
        ], $values['SIF_ENV']);
        Assert::throws(\RuntimeException::class, fn () => $gate->assertProductionAllowed(SoapTransport::PRODUCTION_ENDPOINT));
    }

    public function testEveryTemplateExplicitlyDocumentsIssuerAndProducerIdentity(): void
    {
        foreach (['development', 'test', 'preproduction', 'production'] as $environment) {
            $values = $this->values($environment);
            foreach (['SIF_ISSUER_NIF', 'SIF_ISSUER_NAME', 'SIF_AEAT_SYSTEM_PRODUCER_NIF', 'SIF_AEAT_SYSTEM_PRODUCER_NAME'] as $key) {
                Assert::same(true, is_string($values[$key] ?? null) && trim($values[$key]) !== '');
            }
        }
    }

    /**
     * Historical #213 assumed one issuer placeholder in all environments.
     * Current reference templates deliberately isolate DEV and TEST identities
     * from the legal issuer on PRE and PROD. Do not reintroduce that old test.
     */
    public function testReferenceIssuersRemainEnvironmentSpecificAndProducerNonPersonal(): void
    {
        $issuers = [
            'development' => ['<development-test-issuer-nif>', 'Emissor de prova (DEV)'],
            'test' => ['<isolated-test-issuer-nif>', 'Emissor de prova (TEST)'],
            'preproduction' => ['<legal-issuer-nif>', '<legal-issuer-name>'],
            'production' => ['<legal-issuer-nif>', '<legal-issuer-name>'],
        ];
        foreach ($issuers as $environment => [$nif, $name]) {
            $values = $this->values($environment);
            Assert::same($nif, $values['SIF_ISSUER_NIF'] ?? null);
            Assert::same($name, $values['SIF_ISSUER_NAME'] ?? null);
            Assert::same(
                '<producer-nif-or-issuer-nif>',
                $values['SIF_AEAT_SYSTEM_PRODUCER_NIF'] ?? null
            );
            Assert::same(
                '<producer-name-or-issuer-name>',
                $values['SIF_AEAT_SYSTEM_PRODUCER_NAME'] ?? null
            );
        }
    }

    public function testTemplatesHaveNoDuplicateAssignmentsHiddenByTheIniParser(): void
    {
        foreach (['development', 'test', 'preproduction', 'production'] as $environment) {
            $source = file_get_contents($this->path($environment));
            Assert::same(true, is_string($source));
            preg_match_all('/^\s*([A-Z][A-Z0-9_]*)\s*=/m', $source, $matches);
            Assert::same(count($matches[1]), count(array_unique($matches[1])));
        }
    }

    private function values(string $environment): array
    {
        $values = parse_ini_file($this->path($environment), false, INI_SCANNER_RAW);
        if (!is_array($values)) {
            Assert::fail('Could not parse AEAT runtime reference: ' . $environment);
        }
        return $values;
    }

    private function path(string $environment): string
    {
        return dirname(__DIR__, 2) . '/config/environments/' . $environment . '.runtime-secrets.example.ini';
    }
}
