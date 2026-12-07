<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\{AeatNotSentException, SifException};
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Repository\FiscalQueueIncidentRepository;
use Prisma\Sif\Service\{AeatOperationalAlertPublisher, DashboardAuthorizationPolicy, DashboardNotificationService, FiscalQueueProcessor};
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class AeatOperationalAlertPublisherTest
{
    private const DASHBOARD = ['read_roles' => ['AEAT_OPERATOR', 'OTHER_READER'], 'publish_roles' => ['AEAT_PUBLISHER']];
    private const ACTOR = ['actor_id' => 'synthetic-aeat-publisher', 'actor_type' => 'SYSTEM', 'roles' => ['AEAT_PUBLISHER']];

    public function testHistoricalIncidentWithoutEventGetsOneRecoverableAlertAndNoSecondOpen(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $incidentId = $db->query('SELECT ID FROM errors_verifactu')->fetchColumn();
        $db->exec("DELETE FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'");
        Assert::same(true, $this->recover($db)['reused']);
        Assert::same(true, $this->recover($db)['reused']);
        Assert::same($incidentId, $db->query('SELECT ID FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        Assert::same('PUBLISHED', $this->service($db)->processBatch(self::ACTOR, 20, false)['results'][0]['status']);
    }

    public function testExistingCorruptAlertIsNotReplacedWithANewHash(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $db->exec("UPDATE operational_event SET AFTER_HASH=REPEAT('0',64) WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'");
        $this->recover($db);
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        Assert::same(str_repeat('0', 64), $db->query("SELECT AFTER_HASH FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        Assert::same(false, $this->service($db)->processBatch(self::ACTOR, 20, false)['ok']);
    }

    public function testHistoricalAlertRecoveryRollsBackAndRetriesAfterInsertFailure(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $db->exec("DELETE FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'");
        $db->exec("CREATE TRIGGER uc077_fail_recovery_alert BEFORE INSERT ON operational_event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic recovery failure'");
        try {
            Assert::throws(\PDOException::class, fn () => $this->recover($db));
            Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        } finally {
            $db->exec('DROP TRIGGER uc077_fail_recovery_alert');
        }
        $this->recover($db);
        Assert::same('PUBLISHED', $this->service($db)->processBatch(self::ACTOR, 20, false)['results'][0]['status']);
    }

    private function recover(\PDO $db): array
    {
        $row = $db->query('SELECT * FROM errors_verifactu ORDER BY ID LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $payload = [
            'uuid_factura' => $row['UUID_FACTURA'], 'resource_type' => $row['RESOURCE_TYPE'],
            'resource_id' => $row['RESOURCE_ID'], 'source_type' => $row['SOURCE_TYPE'],
            'source_id' => $row['SOURCE_ID'], 'type' => $row['TIPUS_INCIDENCIA'],
            'message' => $row['DETAILS'], 'severity' => $row['SEVERITY'],
            'correlation_id' => $row['CORRELATION_ID'], 'idempotency_key' => $row['IDEMPOTENCY_KEY'],
            'reason_code' => $row['REASON_CODE'],
        ];
        return (new TransactionRunner($db))->run(fn (\PDO $tx): array =>
            (new FiscalQueueIncidentRepository())->openDetailedWithJournal($tx, $payload)
        );
    }

    public function testDryRunThenPublishOnceWithRestrictedVisibilityAndNoFiscalWrites(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $original = $db->query('SELECT PAYLOAD_JSON FROM fiscal_queue')->fetchColumn();
        $service = $this->service($db);
        Assert::same('READY', $service->processBatch(self::ACTOR)['results'][0]['status']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
        Assert::same('PUBLISHED', $service->processBatch(self::ACTOR, 20, false)['results'][0]['status']);
        Assert::same(0, $this->service($db)->processBatch(self::ACTOR, 20, false)['processed']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='DASHBOARD_NOTIFICATION_PUBLISHED'")->fetchColumn());
        Assert::same('SYSTEM', $db->query("SELECT ACTOR_TYPE FROM sif_audit_event WHERE ACTION='DASHBOARD_NOTIFICATION_PUBLISHED'")->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same($original, $db->query('SELECT PAYLOAD_JSON FROM fiscal_queue')->fetchColumn());
        Assert::same('PENDING', $db->query("SELECT STATUS FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        $panel = new DashboardNotificationService($db, new DashboardAuthorizationPolicy(), self::DASHBOARD['read_roles'], self::DASHBOARD['publish_roles'], 'test');
        Assert::same(1, count($panel->feed(['actor_id' => 'operator', 'roles' => ['AEAT_OPERATOR']])['notifications']));
        Assert::same([], $panel->feed(['actor_id' => 'other', 'roles' => ['OTHER_READER']])['notifications']);
        $summary = (string) $db->query('SELECT SUMMARY FROM sif_panel_notification')->fetchColumn();
        Assert::same(false, str_contains($summary, 'Client Exemple'));
        Assert::same(false, str_contains($summary, '12345678Z'));
    }

    public function testUnauthorizedPublisherCannotReadOrPublishAnAlert(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        foreach ([true, false] as $dryRun) {
            Assert::throws(SifException::class, fn () => $this->service($db)->processBatch(
                ['actor_id' => 'operator', 'roles' => ['AEAT_OPERATOR']], 20, $dryRun
            ), 403);
        }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
    }

    public function testTargetsMustBeExplicitAndAuthorizedReaders(): void
    {
        $db = TestDatabase::fresh();
        foreach ([[], ['STUDENT'], ['AEAT_OPERATOR', 'invalid role'], [42]] as $targets) {
            Assert::throws(SifException::class, fn () => new AeatOperationalAlertPublisher($db, self::DASHBOARD, $targets, 'test'), 422);
        }
    }

    public function testCorruptEventIsRetainedWithoutPublishingOrLeakingErrors(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $db->exec("UPDATE operational_event SET AFTER_HASH=REPEAT('0',64) WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'");
        $result = $this->service($db)->processBatch(self::ACTOR, 20, false);
        Assert::same(false, $result['ok']);
        Assert::same('PENDING', $result['results'][0]['status']);
        Assert::same(409, $result['results'][0]['error_code']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
        Assert::same(false, array_key_exists('error', $result['results'][0]));
    }

    public function testPublicationAuditFailureRollsBackAndCanBeRetried(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $db->exec("CREATE TRIGGER uc077_fail_panel_audit BEFORE INSERT ON sif_audit_event FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic publication failure'");
        try {
            $result = $this->service($db)->processBatch(self::ACTOR, 20, false);
            Assert::same(false, $result['ok']);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification_target')->fetchColumn());
        } finally {
            $db->exec('DROP TRIGGER uc077_fail_panel_audit');
        }
        $result = $this->service($db)->processBatch(self::ACTOR, 20, false);
        Assert::same(true, $result['ok']);
        Assert::same('PUBLISHED', $result['results'][0]['status']);
    }

    public function testChangedIncidentBindingDoesNotPublishWrongInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $db->exec("UPDATE errors_verifactu SET RESOURCE_ID='999999'");
        Assert::same(false, $this->service($db)->processBatch(self::ACTOR, 20, false)['ok']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
    }

    public function testPublisherCannotRunInsideUncommittedFiscalTransaction(): void
    {
        $db = TestDatabase::fresh();
        $db->beginTransaction();
        try {
            Assert::throws(\LogicException::class, fn () => $this->service($db)->processBatch(self::ACTOR));
        } finally {
            $db->rollBack();
        }
    }

    public function testPrivateCliDefaultsToDryRunAndRequiresExplicitPublicationEnablement(): void
    {
        $db = TestDatabase::fresh();
        $this->seed($db);
        $this->cli([], true, 1); // Publication flag OFF.
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
        $dryRun = $this->cli([], false, 0);
        Assert::same(true, $dryRun['dry_run']);
        Assert::same('READY', $dryRun['results'][0]['status']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM sif_panel_notification')->fetchColumn());
        $published = $this->cli(['SIF_AEAT_PANEL_ALERTS_ENABLED' => '1'], true, 0);
        Assert::same('PUBLISHED', $published['results'][0]['status']);
        Assert::same(0, $this->cli(['SIF_AEAT_PANEL_ALERTS_ENABLED' => '1'], true, 0)['processed']);
    }

    private function cli(array $overrides, bool $publish, int $expectedExit): array
    {
        $command = [PHP_BINARY];
        $ini = php_ini_loaded_file();
        if (is_string($ini)) { array_push($command, '-c', $ini); }
        $command[] = dirname(__DIR__, 2) . '/scripts/publish-aeat-alerts.php';
        if ($publish) { $command[] = '--publish'; }
        $environment = array_merge(getenv(), [
            'SIF_AEAT_PANEL_ALERTS_ENABLED' => '0',
            'SIF_AEAT_ALERT_PUBLISH_ROLE' => 'AEAT_PUBLISHER',
            'SIF_AEAT_ALERT_TARGET_ROLES' => 'AEAT_OPERATOR',
            'SIF_DASHBOARD_READ_ROLES' => 'AEAT_OPERATOR',
            'SIF_DASHBOARD_PUBLISH_ROLES' => 'AEAT_PUBLISHER',
        ], $overrides);
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new \RuntimeException('Cannot start publisher test CLI'); }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        Assert::same($expectedExit, proc_close($process));
        return json_decode($expectedExit === 0 ? $stdout : $stderr, true, 512, JSON_THROW_ON_ERROR);
    }

    private function service(\PDO $db): AeatOperationalAlertPublisher
    {
        return new AeatOperationalAlertPublisher($db, self::DASHBOARD, ['AEAT_OPERATOR'], 'test');
    }

    private function seed(\PDO $db): void
    {
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|PANEL|ALERT']));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array { throw new AeatNotSentException('Synthetic before-send failure'); }
        };
        (new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(), $transport, 1))->processNext();
    }
}
