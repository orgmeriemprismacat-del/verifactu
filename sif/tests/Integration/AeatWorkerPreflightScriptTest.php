<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\SoapTransport;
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
        Assert::stringContainsString("['declared_invoice_scope_valid']", $source);
        Assert::stringContainsString('aeat_mode', $source);
        Assert::stringContainsString('new InvoiceTypeCoverageAuditService()', $source);
        Assert::stringContainsString('invoice_type_scope', $source);
        Assert::stringContainsString('DEC-AEAT-F3-2026-10-04', $source);
        Assert::stringContainsString('F3_OUT_OF_DECLARED_SCOPE', $source);
        Assert::stringContainsString("'ready_to_send' => false", $source);
        Assert::stringContainsString("\$result['ready_to_send'] = \$result['ok'];", $source);
        Assert::stringContainsString('DATABASE_OR_SCHEMA_CHECK_FAILED', $source);
        if (str_contains($source, "\$exception->getMessage()")) {
            Assert::fail('AEAT CLI preflight must not expose raw database exception messages.');
        }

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
        Assert::stringContainsString('new InvoiceTypeCoverageAuditService()', $source);
        Assert::stringContainsString(
            'SIF invoice type scope is not ready for AEAT worker.',
            $source
        );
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
            $path = $configDir . '/' . $environment . '.runtime-secrets.example.ini';
            $values = parse_ini_file($path, false, INI_SCANNER_RAW);
            if (!is_array($values)) {
                Assert::fail('Could not parse AEAT runtime template: ' . $environment);
            }

            Assert::same('test', $values['SIF_AEAT_MODE'] ?? null);
            Assert::same(SoapTransport::TEST_ENDPOINT, $values['SIF_AEAT_ENDPOINT'] ?? null);
            Assert::same('<issuer-nif>', $values['SIF_ISSUER_NIF'] ?? null);
            Assert::same('<issuer-name>', $values['SIF_ISSUER_NAME'] ?? null);
            Assert::same(
                '<producer-nif-or-issuer-nif>',
                $values['SIF_AEAT_SYSTEM_PRODUCER_NIF'] ?? null
            );
            Assert::same(
                '<producer-name-or-issuer-name>',
                $values['SIF_AEAT_SYSTEM_PRODUCER_NAME'] ?? null
            );
        }

        $productionPath = $configDir . '/production.runtime-secrets.example.ini';
        $production = parse_ini_file($productionPath, false, INI_SCANNER_RAW);
        if (!is_array($production)) {
            Assert::fail('Could not parse AEAT production runtime template');
        }

        Assert::same('production', $production['SIF_AEAT_MODE'] ?? null);
        Assert::same('0', $production['SIF_AEAT_PRODUCTION_ENABLED'] ?? null);
        Assert::same('REL-YYYYMMDD-COMMIT', $production['SIF_AEAT_RELEASE_ID'] ?? null);
        Assert::same(
            '<absolute-private-release-gate-path>',
            $production['SIF_AEAT_RELEASE_GATE_FILE'] ?? null
        );
        Assert::same(
            SoapTransport::PRODUCTION_ENDPOINT,
            $production['SIF_AEAT_ENDPOINT'] ?? null
        );
        Assert::same('<issuer-nif>', $production['SIF_ISSUER_NIF'] ?? null);
        Assert::same('<issuer-name>', $production['SIF_ISSUER_NAME'] ?? null);
        Assert::same(
            '<producer-nif-or-issuer-nif>',
            $production['SIF_AEAT_SYSTEM_PRODUCER_NIF'] ?? null
        );
        Assert::same(
            '<producer-name-or-issuer-name>',
            $production['SIF_AEAT_SYSTEM_PRODUCER_NAME'] ?? null
        );
    }
}
