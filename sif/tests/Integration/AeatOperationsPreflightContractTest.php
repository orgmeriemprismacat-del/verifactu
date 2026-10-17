<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

/**
 * Read-only source contract; real auth, DB, and UI tests must run in preproduction.
 */
final class AeatOperationsPreflightContractTest
{
    public function testOperationsPreflightCannotReportReadyWithMissingSchemaOrOutOfScopeF3(): void
    {
        $src = file_get_contents(dirname(__DIR__, 2) . '/public/api/aeat/operations.php');
        if (!is_string($src)) {
            Assert::fail('Cannot inspect AEAT operations API.');
        }

        foreach ([
            'new MigrationRunner(',
            '->inspect($db)',
            'new InvoiceTypeCoverageAuditService()',
            'declared_invoice_scope_valid',
            "'schema_ready'",
            "'required_checks' => \$requiredChecks",
            '&& $schemaReady',
            '&& $scopeReady',
        ] as $required) {
            Assert::stringContainsString($required, $src);
        }

        $schema = strpos($src, 'new MigrationRunner(');
        $scope = strpos($src, 'new InvoiceTypeCoverageAuditService()');
        $response = strpos($src, "'required_checks' => \$requiredChecks");
        Assert::same(true, $schema !== false && $scope !== false && $response !== false);
        Assert::same(true, $schema < $scope && $scope < $response);
    }

    public function testOperationsQueuePreflightUsesReadOnlyFailClosedQueuePolicy(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/public/api/aeat/operations.php');
        if (!is_string($source)) {
            Assert::fail('Cannot inspect AEAT queue preflight API.');
        }

        foreach ([
            'new FiscalQueueMetricsRepository()',
            'new AeatQueueOperationalAlerts()',
            'SIF_AEAT_STALE_LOCK_SECONDS',
            'SIF_AEAT_DEAD_LETTER_ALERT',
            'SIF_AEAT_DUE_ALERT',
            "'queue_operationally_ready'",
            "'queue_alerts' => \$queueAlerts",
            '&& $queueReady',
            "['schema_ready', 'declared_invoice_scope_valid', 'queue_operationally_ready']",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        $metrics = strpos($source, 'new FiscalQueueMetricsRepository()');
        $policy = strpos($source, 'new AeatQueueOperationalAlerts()');
        $ready = strpos($source, '&& $queueReady');
        Assert::same(true, $metrics !== false && $policy !== false && $ready !== false);
        Assert::same(true, $metrics < $policy && $policy < $ready);

        foreach (['new SerialWorker(', 'new SoapTransport(', '->migrate(', '->send('] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail('AEAT operations preflight must not send, migrate or process fiscal records.');
            }
        }
    }

    public function testUnexpectedInternalFailuresDoNotLeakDatabaseOrReleaseSecrets(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/public/api/aeat/operations.php');
        Assert::stringContainsString('catch (SifException $exception)', $src);
        Assert::stringContainsString("'SIF AEAT operation failed'", $src);
        if (str_contains($src, 'JsonResponse::fromThrowable($exception);')
            && !str_contains($src, 'catch (SifException $exception)')
        ) {
            Assert::fail('Generic internal exceptions cannot return their original messages.');
        }
    }
}
