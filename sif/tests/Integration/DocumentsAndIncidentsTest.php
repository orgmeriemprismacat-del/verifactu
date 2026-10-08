<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class DocumentsAndIncidentsTest
{
    public function testRegisterDocumentStoresImmutableHashOnly(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $contents = '%PDF-1.4 test invoice';

        $result = (new DocumentRepository())->registerDocument(
            $db,
            $invoice['uuid_factura'],
            'PDF',
            'factures/2026/A2026-000001.pdf',
            $contents
        );

        $row = $db->query('SELECT TIPUS, PATH_FITXER, HASH_FITXER, ESTAT FROM factura_documents')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same(hash('sha256', $contents), $result['hash']);
        Assert::same('PDF', $row['TIPUS']);
        Assert::same('factures/2026/A2026-000001.pdf', $row['PATH_FITXER']);
        Assert::same(hash('sha256', $contents), $row['HASH_FITXER']);
        Assert::same('CREATED', $row['ESTAT']);
    }

    public function testOpenIncidentStoresOpenFiscalIssue(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());

        $result = (new IncidentRepository())->open(
            $db,
            $invoice['uuid_factura'],
            'PDF_NOT_GENERATED',
            'No s ha pogut generar el PDF immutable.'
        );

        $row = $db->query('SELECT UUID_FACTURA, TIPUS_INCIDENCIA, ESTAT, DETAILS FROM errors_verifactu')
            ->fetch(\PDO::FETCH_ASSOC);

        Assert::same(true, $result['ok']);
        Assert::same($invoice['uuid_factura'], $row['UUID_FACTURA']);
        Assert::same('PDF_NOT_GENERATED', $row['TIPUS_INCIDENCIA']);
        Assert::same('OPEN', $row['ESTAT']);
        Assert::same('No s ha pogut generar el PDF immutable.', $row['DETAILS']);

        $action = $db->query(
            "SELECT ACTION_TYPE, PREVIOUS_STATUS, NEW_STATUS, ACTOR_ID, ACTOR_ROLE, REASON_CODE
             FROM sif_incident_action
             WHERE INCIDENT_ID = " . (int) $result['incident_id'] . "
             ORDER BY ID"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same(true, is_array($action));
        Assert::same('OPEN', $action['ACTION_TYPE']);
        Assert::same(null, $action['PREVIOUS_STATUS']);
        Assert::same('OPEN', $action['NEW_STATUS']);
        Assert::same('sif-system', $action['ACTOR_ID']);
        Assert::same('SYSTEM', $action['ACTOR_ROLE']);
        Assert::same('PDF_NOT_GENERATED', $action['REASON_CODE']);
    }

    public function testJournaledOpenRollsBackHeaderWhenOpenActionCannotBePersisted(): void
    {
        $db = TestDatabase::fresh();
        $repository = new IncidentRepository();
        $seed = 'UC008|ATOMIC-OPEN|TARGET';

        $existing = $repository->openDetailed($db, [
            'resource_type' => 'TEST_CASE',
            'resource_id' => 'UC008-ATOMIC-OPEN-EXISTING',
            'source_type' => 'TEST',
            'source_id' => 'existing',
            'type' => 'EXISTING_INCIDENT',
            'message' => 'Existing incident used to reserve the OPEN journal key.',
            'severity' => 'LOW',
            'correlation_id' => 'UC008-ATOMIC-OPEN:EXISTING',
            'idempotency_key' => 'UC008|ATOMIC-OPEN|EXISTING',
            'reason_code' => 'EXISTING',
        ]);

        (new IncidentActionRepository())->append($db, [
            'incident_id' => (int) $existing['incident_id'],
            'action_type' => 'OPEN',
            'previous_status' => null,
            'new_status' => 'OPEN',
            'severity' => 'LOW',
            'assignee_id' => null,
            'actor_id' => 'test',
            'actor_role' => 'SYSTEM',
            'reason_code' => 'RESERVED_KEY',
            'details' => 'Reserve target OPEN action key with a different payload.',
            'evidence' => null,
            'correlation_id' => 'UC008-ATOMIC-OPEN:EXISTING',
            'idempotency_key' => 'INCIDENT|OPEN|' . hash('sha256', $seed),
        ]);

        Assert::throws(
            SifException::class,
            fn () => $repository->openDetailedWithJournal($db, [
                'resource_type' => 'TEST_CASE',
                'resource_id' => 'UC008-ATOMIC-OPEN-TARGET',
                'source_type' => 'TEST_WORKER',
                'source_id' => 'target-worker',
                'type' => 'TARGET_INCIDENT',
                'message' => 'This header must roll back when OPEN journaling conflicts.',
                'severity' => 'HIGH',
                'correlation_id' => 'UC008-ATOMIC-OPEN:TARGET',
                'idempotency_key' => $seed,
                'reason_code' => 'TARGET',
            ]),
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE IDEMPOTENCY_KEY = 'UC008|ATOMIC-OPEN|TARGET'"
            )->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testJournaledDetailedOpenIsIdempotentWithoutDuplicatingOpenAction(): void
    {
        $db = TestDatabase::fresh();
        $repository = new IncidentRepository();

        $payload = [
            'resource_type' => 'TEST_CASE',
            'resource_id' => 'UC008-AUTO-OPEN',
            'source_type' => 'TEST_WORKER',
            'source_id' => 'worker-job-1',
            'type' => 'AUTOMATED_INCIDENT',
            'message' => 'Automated incident requiring journaled OPEN.',
            'severity' => 'HIGH',
            'correlation_id' => 'UC008-AUTO-OPEN:1',
            'idempotency_key' => 'UC008|AUTO-OPEN|1',
            'reason_code' => 'AUTOMATED_FAILURE',
        ];

        $first = $repository->openDetailedWithJournal($db, $payload);
        $second = $repository->openDetailedWithJournal($db, $payload);

        Assert::same(false, $first['reused']);
        Assert::same(true, $second['reused']);
        Assert::same($first['incident_id'], $second['incident_id']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM sif_incident_action
                 WHERE INCIDENT_ID = " . (int) $first['incident_id'] . "
                   AND ACTION_TYPE = 'OPEN'"
            )->fetchColumn()
        );

        $action = $db->query(
            "SELECT ACTOR_ID, ACTOR_ROLE, CORRELATION_ID
             FROM sif_incident_action
             WHERE INCIDENT_ID = " . (int) $first['incident_id'] . "
               AND ACTION_TYPE = 'OPEN'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('worker-job-1', $action['ACTOR_ID']);
        Assert::same('SYSTEM', $action['ACTOR_ROLE']);
        Assert::same('UC008-AUTO-OPEN:1', $action['CORRELATION_ID']);
    }
}
