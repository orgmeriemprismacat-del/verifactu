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
        Assert::stringContainsString('new FiscalQueueMetricsRepository()', $source);
        Assert::stringContainsString('new AeatQueueOperationalAlerts()', $source);
        Assert::stringContainsString('->evaluate($metrics, $deadLetterThreshold, $dueThreshold, $maxAttempts, $aeatEnabled)', $source);
        $alertsPolicy = file_get_contents(dirname(__DIR__, 2) . '/src/Service/AeatQueueOperationalAlerts.php');
        if (!is_string($alertsPolicy)) {
            Assert::fail('Could not inspect AEAT operational queue alert policy.');
        }
        foreach (['DEAD_LETTER_THRESHOLD', 'AEAT_REVIEW_REQUIRED', 'DUE_QUEUE_THRESHOLD', 'STALE_WORKER_LOCK'] as $alert) {
            Assert::stringContainsString($alert, $alertsPolicy);
        }
        Assert::stringContainsString('production_release_gate_ready', $source);
        Assert::stringContainsString('aeat_mode', $source);
        Assert::stringContainsString('new InvoiceTypeCoverageAuditService()', $source);
        Assert::stringContainsString('invoice_type_scope', $source);
        Assert::stringContainsString('DEC-AEAT-F3-2026-10-04', $source);
        Assert::stringContainsString('F3_OUT_OF_DECLARED_SCOPE', $source);

        Assert::stringContainsString("'ready_to_send' => false", $source);
        Assert::stringContainsString("\$result['ready_to_send'] = \$result['technical_ready']", $source);
        Assert::stringContainsString("&& \$result['aeat_send_enabled'] === true", $source);
        Assert::stringContainsString("'AEAT_SEND_DISABLED'", $source);
        Assert::stringContainsString('DATABASE_OR_SCHEMA_CHECK_FAILED', $source);
        Assert::stringContainsString("'configuration_error' => 'AEAT_CONFIGURATION_CHECK_FAILED'", $source);
        Assert::stringContainsString("'alerts' => ['CONFIGURATION_INVALID']", $source);
        Assert::stringContainsString("'checks' => ['config_ready' => false, 'schema_ready' => false]", $source);
        $bootstrapTry = strpos($source, "try {");
        $bootstrapConfig = strpos($source, "require dirname(__DIR__) . '/config/sif.php'");
        $firstDb = strpos($source, 'ConnectionFactory::make($config)');
        Assert::same(true, $bootstrapTry !== false && $bootstrapConfig !== false && $firstDb !== false);
        Assert::same(true, $bootstrapTry < $bootstrapConfig && $bootstrapConfig < $firstDb);

        Assert::stringContainsString('new MigrationRunner(', $source);
        Assert::stringContainsString('->inspect($db)', $source);
        Assert::stringContainsString("'schema_ready' => false", $source);
        Assert::stringContainsString('SCHEMA_NOT_READY', $source);
        Assert::same(true, strpos($source, 'new MigrationRunner(') < strpos($source, 'new FiscalQueueMetricsRepository()'));
        Assert::same(true, strpos($source, 'new MigrationRunner(') < strpos($source, 'new InvoiceTypeCoverageAuditService()'));
        if (str_contains($source, '->migrate(')) {
            Assert::fail('AEAT CLI preflight must remain read-only and must never apply migrations.');
        }
        if (str_contains($source, '$exception->getMessage()')) {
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

        if (str_contains($source, "getenv('SIF_ENV') !== 'preproduction'")) {
            Assert::fail('AEAT test sending must not require the application environment to be preproduction');
        }

        // Configuration, private INI and release gate exceptions are redacted
        // without changing the authorized SOAP/claim execution path.
        Assert::stringContainsString('AEAT worker configuration invalid; no record was sent.', $source);
        Assert::stringContainsString('AEAT worker release gate denied; no record was sent.', $source);
        Assert::stringContainsString('AEAT worker preflight failed; no record was sent.', $source);
        $configTry = strpos($source, 'set_error_handler(');
        $configRequire = strpos($source, "require dirname(__DIR__) . '/config/sif.php'");
        $configRestore = strpos($source, 'restore_error_handler();');
        Assert::same(true, $configTry !== false && $configRequire !== false && $configRestore !== false);
        Assert::same(true, $configTry < $configRequire && $configRequire < $configRestore);
        if (str_contains($source, '$exception->getMessage()')) {
            Assert::fail('AEAT worker must not leak bootstrap/release exception details.');
        }

        // This is the only authorized CLI transport route: the mandatory
        // AeatPreflight gate (including raw retry settings) must run before SOAP.
        $preflight = strpos($source, '(new AeatPreflight())->check($aeat)');
        $gate = strpos($source, "if ((\$preflight['ready'] ?? false) !== true)");
        $transport = strpos($source, 'new SoapTransport(');
        Assert::same(true, $preflight !== false && $gate !== false && $transport !== false);
        Assert::same(true, $preflight < $gate && $gate < $transport);

        // The authoritative validation now happens when config/sif.php parses
        // raw AEAT retry settings, before either preflight or transport starts.
        $configSource = (string) file_get_contents(dirname(__DIR__, 2) . '/config/sif.php');
        Assert::stringContainsString('$positiveAeatRetrySetting', $configSource);
        foreach (['SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS', 'SIF_AEAT_MAX_RETRY_SECONDS'] as $name) {
            Assert::stringContainsString("'{$name}'", $configSource);
        }
        if (str_contains($configSource, "getenv('SIF_AEAT_MAX_ATTEMPTS') ?: 3")) {
            Assert::fail('Explicit zero must not bypass the canonical retry parser.');
        }
    }
}
