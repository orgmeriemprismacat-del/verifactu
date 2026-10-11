<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Service\InvoiceDocumentConnector;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceDocumentConnectorTest
{
    public function testGeneralIssueAndReplayHaveOnePdfJob(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);
        $payload = Fixtures::invoicePayload();
        $first = $service->issueInvoice($payload);
        $second = $service->issueInvoice($payload);
        Assert::same('PENDING', $first['document_status']);
        Assert::same(false, $first['document_job']['reused']);
        Assert::same(true, $second['document_job']['reused']);
        Assert::same($first['document_job']['uuid_job'], $second['document_job']['uuid_job']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testQueueOutageCommitsInvoiceAndWorkerRecoversWithoutReissue(): void
    {
        $db = TestDatabase::fresh();
        $previous = getenv('SIF_DOCUMENT_GENERATOR_VERSION');
        try {
            putenv('SIF_DOCUMENT_GENERATOR_VERSION=' . str_repeat('x', 81));
            $first = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        } finally {
            putenv($previous === false ? 'SIF_DOCUMENT_GENERATOR_VERSION' : 'SIF_DOCUMENT_GENERATOR_VERSION=' . $previous);
        }
        Assert::same(true, $first['ok']);
        Assert::same('ERROR', $first['document_status']);
        Assert::same('DOCUMENT_QUEUE_FAILED', $first['document_error_code']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
        $connector = new InvoiceDocumentConnector();
        $transactions = new TransactionRunner($db);
        Assert::same(1, $transactions->run(fn (\PDO $db) => $connector->recoverMissing($db)));
        Assert::same(0, $transactions->run(fn (\PDO $db) => $connector->recoverMissing($db)));
        $db->exec("UPDATE document_job SET STATUS = 'ERROR', ATTEMPTS = MAX_ATTEMPTS");
        $retry = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        Assert::same($first['uuid_factura'], $retry['uuid_factura']);
        Assert::same('ERROR', $retry['document_status']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM document_job')->fetchColumn());
    }

    public function testRecoveryDoesNotRegenerateHistoricalInvoices(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $db->exec('DELETE FROM document_job');
        $db->exec("UPDATE factura SET ESTAT_FACTURA = 'HISTORICAL'");
        Assert::same(0, (new TransactionRunner($db))->run(
            fn (\PDO $db) => (new InvoiceDocumentConnector())->recoverMissing($db)
        ));
    }
}
