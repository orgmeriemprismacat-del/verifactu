<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Service\WebInvoiceRelationOutbox;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class WebInvoiceRelationOutboxIntegrationTest
{
    public function testFiscalCommitIncludesOutboxAndReplayedIssueDoesNotDuplicate(): void
    {
        $db = TestDatabase::fresh();
        $previous = getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED');
        try {
            putenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1');
            $issuer = IssueInvoiceTest::serviceFor($db);
            $payload = Fixtures::invoicePayload(['idempotency_key'=>'WEBBRIDGE|TEST|ISSUE']);
            $first = $issuer->issueInvoice($payload);
            Assert::same(true, $first['ok']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM web_invoice_relation_outbox')->fetchColumn());
            Assert::same(
                (string) $first['uuid_factura'],
                (string) $db->query('SELECT UUID_FACTURA FROM web_invoice_relation_outbox')->fetchColumn()
            );
            $second = $issuer->issueInvoice($payload);
            Assert::same((string) $first['uuid_factura'], (string) $second['uuid_factura']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM web_invoice_relation_outbox')->fetchColumn());

            $outbox = new WebInvoiceRelationOutbox();
            $claim = $outbox->claim($db);
            Assert::same((string) $first['uuid_factura'], (string) $claim['uuid']);
            Assert::same(true, $outbox->finish($db, $claim, 'DONE', 'LINK_VERIFIED'));
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM web_invoice_relation_projection_event'
            )->fetchColumn());
            Assert::same(null, $outbox->claim($db));
        } finally {
            $this->restoreFlag($previous);
        }
    }

    public function testTransactionFailureCannotPersistInvoiceOrProjectionEvent(): void
    {
        $db = TestDatabase::fresh();
        $previous = getenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED');
        try {
            putenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED=1');
            $issuer = IssueInvoiceTest::serviceFor($db);
            try {
                $issuer->issueInvoice(
                    Fixtures::invoicePayload(['idempotency_key'=>'WEBBRIDGE|TEST|ROLLBACK']),
                    static function (): void { throw new \RuntimeException('forced precommit rollback'); }
                );
                throw new \RuntimeException('Expected precommit rollback');
            } catch (\RuntimeException $error) {
                Assert::same('forced precommit rollback', $error->getMessage());
            }
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(0, (int) $db->query(
                'SELECT COUNT(*) FROM web_invoice_relation_outbox'
            )->fetchColumn());
        } finally {
            $this->restoreFlag($previous);
        }
    }

    private function restoreFlag(string|false $previous): void
    {
        if ($previous === false) putenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED');
        else putenv('SIF_WEB_FACT_RELS_OUTBOX_ENABLED=' . $previous);
    }
}
