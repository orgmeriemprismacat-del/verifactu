<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\ScriptRunner;
use Prisma\Sif\Tests\Support\TestDatabase;

final class Uc001RuntimeTraceExportTest
{
    public function testEmptyRuntimeRemainsPending(): void
    {
        TestDatabase::fresh();
        $output = ScriptRunner::run('scripts/export-uc001-runtime-trace.php');
        Assert::same(2, $output['exit_code']);
        Assert::same('', $output['stderr']);
        $result = json_decode($output['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same('TRACE_NOT_FOUND_PENDING', $result['status']);
        Assert::same(false, $result['production_evidence']);
        Assert::same(0, $result['event_count']);
    }

    public function testTraceIsBoundedRedactedAndDoesNotWrite(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC001|TRACE|SYNTHETIC', 'created_by' => 'synthetic-private-actor',
            'billing' => ['name' => 'synthetic-private-recipient'],
        ]));
        $row = $db->query('SELECT * FROM sif_audit_event LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $insert = $db->prepare('INSERT INTO sif_audit_event
            (UUID_EVENT, REQUEST_ID, CORRELATION_ID, ACTION, RESULT, RESOURCE_TYPE, RESOURCE_ID,
             SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE, ACTOR_ID, OCCURRED_AT)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        for ($i = 0; $i < 51; $i++) {
            $insert->execute([sprintf('11111111-1111-4111-8111-%012d', $i),
                $row['REQUEST_ID'], $row['CORRELATION_ID'], 'ISSUE_INVOICE', 'SUCCESS', 'FACTURA',
                $invoice['uuid_factura'], 'PROD', 'INTRANET', 'HUMAN', 'synthetic-private-actor', $row['OCCURRED_AT']]);
        }
        $tables = ['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'sif_audit_event', 'operational_event'];
        $counts = static function () use ($db, $tables): array {
            return array_map(static fn ($table) => (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(), $tables);
        };
        $before = $counts();
        $output = ScriptRunner::run('scripts/export-uc001-runtime-trace.php', ['SIF_RELEASE_COMMIT' => str_repeat('a', 40)]);
        Assert::same(0, $output['exit_code']);
        Assert::same('', $output['stderr']);
        $result = json_decode($output['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same(50, $result['event_count']);
        Assert::same(false, $result['production_evidence']);
        Assert::same('test', $result['environment']);
        Assert::same(str_repeat('a', 40), $result['runtime_release_commit']);
        Assert::same(hash('sha256', $invoice['uuid_factura']), $result['events'][0]['resource_ref_sha256']);
        Assert::same(1, $result['events'][0]['persisted_counts']['invoice_count']);
        Assert::same(1, $result['events'][0]['persisted_counts']['alta_count']);
        Assert::same('UNVERIFIED', $result['events'][0]['event_timezone']);
        foreach (['synthetic-private-actor', 'synthetic-private-recipient', $invoice['uuid_factura'],
            'mysql:host=', 'CHANGESET_JSON', 'ACTOR_ID'] as $private) {
            Assert::same(false, str_contains($output['stdout'], $private));
        }
        Assert::same($before, $counts());
    }

    public function testWrongProductionDatabaseNeverQualifiesAndErrorIsGeneric(): void
    {
        $output = ScriptRunner::run('scripts/export-uc001-runtime-trace.php', ['SIF_ENV' => 'production']);
        Assert::same(2, $output['exit_code']);
        Assert::same('', $output['stderr']);
        $result = json_decode($output['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same('TRACE_UNAVAILABLE_PENDING', $result['status']);
        Assert::same(false, $result['production_evidence']);
        Assert::same(false, str_contains($output['stdout'], (string) getenv('SIF_DB_DSN')));
    }

    public function testAmbiguousTestDsnIsRejectedBeforeConnection(): void
    {
        $output = ScriptRunner::run('scripts/export-uc001-runtime-trace.php', [
            'SIF_DB_DSN' => 'mysql:host=127.0.0.1;host=remote.invalid;dbname=sif_test_uc001_channel',
        ]);
        Assert::same(2, $output['exit_code']);
        Assert::same('', $output['stderr']);
        $result = json_decode($output['stdout'], true, 512, JSON_THROW_ON_ERROR);
        Assert::same('TRACE_UNAVAILABLE_PENDING', $result['status']);
        Assert::same(false, $result['production_evidence']);
        Assert::same(false, str_contains($output['stdout'], 'remote.invalid'));
    }
}
