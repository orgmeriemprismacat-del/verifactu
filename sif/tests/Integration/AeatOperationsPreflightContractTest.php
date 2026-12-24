<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Service\AeatQueueOperationalAlerts;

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
            "'queue_head' => \$queueHead",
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

    public function testHeadSnapshotIsReadOnlyAndMatchesSerialWorkerOrdering(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/src/Repository/FiscalQueueMetricsRepository.php');
        $scheduler = file_get_contents($root . '/src/Repository/FiscalQueueSchedulingHead.php');
        $worker = file_get_contents($root . '/src/Aeat/SerialWorker.php');
        $claims = file_get_contents($root . '/src/Repository/FiscalQueueRepository.php');
        if (!is_string($source) || !is_string($scheduler) || !is_string($worker) || !is_string($claims)) {
            Assert::fail('Cannot inspect fiscal queue metrics and shared scheduling path.');
        }

        foreach ([
            '$scheduler = new FiscalQueueSchedulingHead();',
            '$terminal = $scheduler->terminalCounts($db);',
            "if (\$terminal['total'] !== \$counts['DEAD_LETTER'])",
            '$headRow = $scheduler->next($db);',
            "\$id = \$this->nonNegativeInteger(\$headRow['ID'] ?? null);",
            "\$attempts = \$this->nonNegativeInteger(\$headRow['ATTEMPTS'] ?? null);",
            "'queue_id' => \$id",
            "'attempts' => \$attempts",
            "if (\$status === 'PROCESSING'",
            "\$headRow['LOCKED_AT'] === null || \$attempts < 1",
            "'head' => \$head",
            "'resolved_terminal' => \$terminal['resolved']",
            "'unresolved_dead_letter' => \$terminal['unresolved']",
            "'flow_control_hold' => \$this->hasFlowControlHold(\$db)",
            'SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1',
            'LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)',
            '$stale->execute([$staleLockSeconds]);',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
        // The worker, locked claim and read-only metrics must use the same FIFO
        // selector. Internal evidence reads need complete rows; only the safe
        // projected fields above may leave the metrics repository.
        Assert::stringContainsString('(new FiscalQueueSchedulingHead())->next($this->db)', $worker);
        Assert::stringContainsString('(new FiscalQueueSchedulingHead())->next($db, true)', $claims);
        foreach ([
            'bool $forUpdate = false',
            "FROM fiscal_queue WHERE STATUS <> 'SENT'",
            ' AND ID > ?',
            ' ORDER BY ID LIMIT 1',
            "(\$forUpdate ? ' FOR UPDATE' : '')",
            "(\$row['STATUS'] ?? null) !== 'DEAD_LETTER'",
            '$certificates->verified($db, $row) === null',
            'return $row;',
            "\$after = (int) \$row['ID'];",
        ] as $required) {
            Assert::stringContainsString($required, $scheduler);
        }
        Assert::same(true, strpos($scheduler, '$certificates->verified($db, $row) === null')
            < strpos($scheduler, "\$after = (int) \$row['ID'];"));
        foreach ([$source, $scheduler] as $readOnlySource) {
            if (preg_match('/\\b(?:INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|TRUNCATE)\\s+(?:INTO|FROM|TABLE|fiscal_queue)\\b/i', $readOnlySource) === 1) {
                Assert::fail('AEAT operational metrics and scheduling helper must remain read-only.');
            }
            foreach (['->exec(', '->claimNext(', '->record(', '->append(', '->send('] as $forbidden) {
                if (str_contains($readOnlySource, $forbidden)) {
                    Assert::fail('Read-only queue projection must not invoke mutations or transport.');
                }
            }
        }
        if (str_contains($source, "LOCKED_AT < ?")
            || str_contains($source, "DateTimeImmutable('now')")) {
            Assert::fail('Stale AEAT locks must use the database clock.');
        }
        if (str_contains($source, 'SELECT *') || str_contains($source, 'UUID_FACTURA')) {
            Assert::fail('Queue head snapshot must not expose fiscal payload or payer identifiers.');
        }
    }

    public function testMysqlTimezoneRegressionRestoresPhpTimezoneInExecutableCode(): void
    {
        // Check the real integration-test source without opening MySQL.
        // A previous escaped "\\n" inside a // comment swallowed the saved
        // timezone assignment, so php -l alone could not catch the defect.
        $source = (string) file_get_contents(__DIR__ . '/FiscalQueueMetricsRepositoryTest.php');
        if (str_contains($source, "clock\\n")) {
            Assert::fail('Escaped newline must not swallow the timezone initializer.');
        }

        $executable = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $executable .= is_array($token) ? $token[1] : $token;
        }
        foreach ([
            '$previousTimezone = date_default_timezone_get();',
            "date_default_timezone_set('Pacific/Honolulu');",
            'date_default_timezone_set($previousTimezone);',
            'LOCKED_AT = DATE_SUB(NOW(), INTERVAL ? SECOND)',
            'testStaleLocksUseDatabaseClockAcrossPhpTimezone'
        ] as $required) {
            Assert::stringContainsString($required, $executable);
        }
        Assert::same(true,
            strpos($executable, '$previousTimezone = date_default_timezone_get();')
                < strpos($executable, "date_default_timezone_set('Pacific/Honolulu');"));
        Assert::stringContainsString('finally {', $executable);
        Assert::stringContainsString('->snapshot($db, 900)', $executable);
    }

    public function testOperationalPolicyRejectsBlockedHeadAndDurableFlowHold(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Service/AeatQueueOperationalAlerts.php');
        if (!is_string($source)) {
            Assert::fail('Cannot inspect AEAT operational alert policy.');
        }
        foreach ([
            'AEAT_REVIEW_REQUIRED',
            'AEAT_DEAD_LETTER_HEAD_BLOCKED',
            'AEAT_FLOW_CONTROL_HOLD',
            "\$headStatus === 'DEAD_LETTER'",
            "\$metrics['flow_control_hold']",
            "\$metrics['resolved_terminal']",
            "\$metrics['unresolved_dead_letter']",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        // A certified historical rejection does not clear global HOLD or a
        // different unresolved head. Pure policy checks; no queue or DB access.
        $metrics = [
            'counts' => ['PENDING' => 1, 'PROCESSING' => 0, 'RETRY' => 0,
                'REVIEW' => 0, 'SENT' => 0, 'DEAD_LETTER' => 1],
            'resolved_terminal' => 1, 'unresolved_dead_letter' => 0,
            'due' => 0, 'stale_locks' => 0, 'flow_control_hold' => true,
            'head' => ['queue_id' => 2, 'status' => 'PENDING', 'attempts' => 0,
                'next_retry_at' => null, 'locked_at' => null],
        ];
        $alerts = new AeatQueueOperationalAlerts();
        Assert::same(['AEAT_FLOW_CONTROL_HOLD'], $alerts->evaluate($metrics, 3, 100, 3));
        $metrics['counts']['PENDING'] = 0;
        $metrics['counts']['DEAD_LETTER'] = 2;
        $metrics['unresolved_dead_letter'] = 1;
        $metrics['head']['status'] = 'DEAD_LETTER';
        Assert::same(['AEAT_DEAD_LETTER_HEAD_BLOCKED', 'AEAT_FLOW_CONTROL_HOLD'],
            $alerts->evaluate($metrics, 3, 100, 3));
    }

    public function testOperationalThresholdsRejectExplicitOverridesAcrossCliAndApi(): void
    {
        $root = dirname(__DIR__, 2);
        $policy = (string) file_get_contents($root . '/src/Service/AeatQueueOperationalAlerts.php');
        Assert::stringContainsString('public static function positiveThreshold(', $policy);

        $policySource = (string) file_get_contents($root . '/src/Service/AeatQueueOperationalAlerts.php');
        Assert::stringContainsString('public static function staleLockSeconds(', $policySource);
        Assert::stringContainsString('if ($seconds < 60)', $policySource);
        $cliSource = (string) file_get_contents($root . '/scripts/preflight-aeat-worker.php');
        Assert::same(true, strpos($cliSource, 'staleLockSeconds(getenv(')
            < strpos($cliSource, 'ConnectionFactory::make($config)'));

        foreach ([
            $root . '/scripts/preflight-aeat-worker.php',
            $root . '/public/api/aeat/operations.php',
        ] as $path) {
            $source = file_get_contents($path);
            if (!is_string($source)) {
                Assert::fail('Cannot inspect AEAT threshold consumer.');
            }
            foreach ([
                'SIF_AEAT_STALE_LOCK_SECONDS' => 900,
                'SIF_AEAT_DEAD_LETTER_ALERT' => 1,
                'SIF_AEAT_DUE_ALERT' => 100,
            ] as $name => $default) {
                $expectedCall = $name === 'SIF_AEAT_STALE_LOCK_SECONDS'
                    ? "AeatQueueOperationalAlerts::staleLockSeconds(getenv('" . $name . "'))"
                    : "AeatQueueOperationalAlerts::positiveThreshold(getenv('" . $name . "'), " . $default . ")";
                Assert::stringContainsString($expectedCall, $source);
                if (str_contains($source, "getenv('" . $name . "') ?:")) {
                    Assert::fail('AEAT threshold must not silently default an explicit zero: ' . $name);
                }
            }
        }
    }

    public function testAttemptBudgetMatchesWorkerAndBlocksExhaustedHead(): void
    {
        $root = dirname(__DIR__, 2);
        $cli = (string) file_get_contents($root . '/scripts/preflight-aeat-worker.php');
        $api = (string) file_get_contents($root . '/public/api/aeat/operations.php');
        $worker = (string) file_get_contents($root . '/scripts/run-aeat-worker.php');
        $policy = (string) file_get_contents($root . '/src/Service/AeatQueueOperationalAlerts.php');

        Assert::stringContainsString("\$aeat['max_attempts']", $worker);
        Assert::stringContainsString('$maxAttempts = $config[\'aeat\'][\'max_attempts\'] ?? 3;', $cli);
        Assert::stringContainsString('->evaluate($metrics, $deadLetterThreshold, $dueThreshold, $maxAttempts, $aeatEnabled)', $cli);
        Assert::stringContainsString("\$config['aeat']['max_attempts'] ?? 3", $api);
        Assert::stringContainsString('AEAT_HEAD_ATTEMPTS_EXHAUSTED', $policy);

        $snapshot = [
            'counts' => [
                'PENDING' => 1, 'PROCESSING' => 0, 'RETRY' => 0,
                'REVIEW' => 0, 'SENT' => 0, 'DEAD_LETTER' => 0,
            ],
            'due' => 1,
            'stale_locks' => 0,
            'head' => [
                'queue_id' => 1, 'status' => 'PENDING', 'attempts' => 3,
                'next_retry_at' => null, 'locked_at' => null,
            ],
            'flow_control_hold' => false,
        ];
        $alerts = new AeatQueueOperationalAlerts();
        Assert::same(['AEAT_HEAD_ATTEMPTS_EXHAUSTED'], $alerts->evaluate($snapshot, 1, 100, 3));
        Assert::same([], $alerts->evaluate($snapshot, 1, 100, 4));
        $snapshot['counts']['DEAD_LETTER'] = 1;
        $snapshot['resolved_terminal'] = 1;
        $snapshot['unresolved_dead_letter'] = 0;
        Assert::same(['AEAT_HEAD_ATTEMPTS_EXHAUSTED'], $alerts->evaluate($snapshot, 1, 100, 3));
        Assert::same([], $alerts->evaluate($snapshot, 1, 100, 4));
    }

    public function testUnexpectedInternalFailuresDoNotLeakDatabaseOrReleaseSecrets(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/public/api/aeat/operations.php');
        // Do not confuse the legitimate typed SifException handler with the
        // final unexpected Throwable handler. The former can use fromThrowable;
        // the latter must not expose any exception content or release paths.
        $typedCatch = strpos($src, '} catch (SifException $exception) {');
        $genericMarker = '} catch (\\Throwable $exception) {';
        $genericCatch = strpos($src, $genericMarker);
        Assert::same(true, $typedCatch !== false && $genericCatch !== false
            && $typedCatch < $genericCatch);
        $genericBody = substr($src, $genericCatch + strlen($genericMarker));
        Assert::stringContainsString('JsonResponse::send([', $genericBody);
        Assert::stringContainsString("'error' => 'SIF AEAT operation failed'", $genericBody);
        Assert::stringContainsString('], 500);', $genericBody);
        foreach (['$exception', 'JsonResponse::fromThrowable(', 'getMessage(', 'getTrace(', 'print_r('] as $forbidden) {
            if (str_contains($genericBody, $forbidden)) {
                Assert::fail('Unexpected AEAT API errors must remain redacted: ' . $forbidden);
            }
        }
    }
}
