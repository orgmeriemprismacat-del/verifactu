<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class AeatWorkerPreflightScriptTest
{
    public function testPreflightReportsReadinessMetricsAndAlertsWithoutSending(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/preflight-aeat-worker.php');
        if ($source === false) {
            Assert::fail('Could not read AEAT worker preflight script');
        }

        Assert::stringContainsString("config/load-runtime-secrets.php", $source);
        Assert::stringContainsString('new AeatPreflight()', $source);
        Assert::stringContainsString('new MigrationRunner(', $source);
        Assert::stringContainsString('SIF_SCHEMA_NOT_READY', $source);
        Assert::stringContainsString('new FiscalQueueMetricsRepository()', $source);
        Assert::stringContainsString('DEAD_LETTER_THRESHOLD', $source);
        Assert::stringContainsString('DUE_QUEUE_THRESHOLD', $source);
        Assert::stringContainsString('STALE_WORKER_LOCK', $source);
        Assert::stringContainsString('production_release_gate_ready', $source);
        Assert::stringContainsString("'required_checks'", $source);
        Assert::stringContainsString("['schema_ready']", $source);
        Assert::stringContainsString('aeat_mode', $source);
        Assert::stringContainsString('new InvoiceTypeCoverageAuditService()', $source);
        Assert::stringContainsString('invoice_type_scope', $source);
        Assert::stringContainsString('DEC-AEAT-F3-2026-10-04', $source);
        Assert::stringContainsString('F3_OUT_OF_DECLARED_SCOPE', $source);

        foreach (['new FiscalQueueProcessor(', 'processNext(', 'processBatch(', '->send('] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('AEAT preflight must not send or process fiscal records: ' . $forbidden);
            }
        }
    }

    public function testWorkerSeparatesApplicationEnvironmentFromAeatMode(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/scripts/run-aeat-worker.php');
        if ($source === false) {
            Assert::fail('Could not read AEAT worker script');
        }

        Assert::stringContainsString("SIF_AEAT_MODE=test", $source);
        Assert::stringContainsString("'development', 'test', 'preproduction'", $source);
        Assert::stringContainsString("--send-test", $source);
        Assert::stringContainsString("SIF_AEAT_MODE=production", $source);
        Assert::stringContainsString("--send-production", $source);
        Assert::stringContainsString('new MigrationRunner(', $source);
        Assert::stringContainsString('SIF schema is not ready for AEAT worker.', $source);
        Assert::stringContainsString(
            "\$submissionEnvironment = \$mode === 'production' ? 'production' : 'preproduction';",
            $source
        );
        Assert::stringContainsString(
            "\$submissionReleaseId = \$mode === 'production'",
            $source
        );

        if (str_contains($source, "getenv('SIF_ENV') !== 'preproduction'")) {
            Assert::fail('AEAT test sending must not require the application environment to be preproduction');
        }
    }

    public function testRuntimeEnvironmentTemplatesContainRequiredAeatIdentityAndCanonicalEndpoints(): void
    {
        $configDir = dirname(__DIR__, 2) . '/config/environments';
        foreach (['development', 'test', 'preproduction'] as $environment) {
            $source = file_get_contents($configDir . '/' . $environment . '.runtime-secrets.example.ini');
            if ($source === false) {
                Assert::fail('Could not read AEAT runtime template: ' . $environment);
            }
            Assert::stringContainsString('SIF_AEAT_MODE="test"', $source);
            Assert::stringContainsString(
                'SIF_AEAT_ENDPOINT="https://prewww1.aeat.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP"',
                $source
            );
            Assert::stringContainsString('SIF_ISSUER_NIF="<issuer-nif>"', $source);
            Assert::stringContainsString('SIF_ISSUER_NAME="<issuer-name>"', $source);
            Assert::stringContainsString('SIF_AEAT_SYSTEM_PRODUCER_NIF=', $source);
            Assert::stringContainsString('SIF_AEAT_SYSTEM_PRODUCER_NAME=', $source);
        }

        $production = file_get_contents($configDir . '/production.runtime-secrets.example.ini');
        if ($production === false) {
            Assert::fail('Could not read AEAT production runtime template');
        }
        Assert::stringContainsString('SIF_AEAT_MODE="production"', $production);
        Assert::stringContainsString('SIF_AEAT_PRODUCTION_ENABLED="0"', $production);
        Assert::stringContainsString('SIF_AEAT_RELEASE_ID="REL-YYYYMMDD-COMMIT"', $production);
        Assert::stringContainsString('SIF_AEAT_RELEASE_GATE_FILE=', $production);
        Assert::stringContainsString(
            'SIF_AEAT_ENDPOINT="https://www1.agenciatributaria.gob.es/wlpl/TIKE-CONT/ws/SistemaFacturacion/VerifactuSOAP"',
            $production
        );
        Assert::stringContainsString('SIF_ISSUER_NIF="<issuer-nif>"', $production);
        Assert::stringContainsString('SIF_ISSUER_NAME="<issuer-name>"', $production);
        Assert::stringContainsString('SIF_AEAT_SYSTEM_PRODUCER_NIF=', $production);
        Assert::stringContainsString('SIF_AEAT_SYSTEM_PRODUCER_NAME=', $production);
    }
}
