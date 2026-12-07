<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class InvoiceDocumentAccessServiceTest
{
    public function testVerifiedDocumentIsReturnedAndAllowedAccessIsAudited(): void
    {
        [$db, $invoice, $id, $root, $bytes] = $this->fixture();
        try {
            $result = $this->service($db, $root)->download($this->actor($invoice['uuid_factura'], 'FULL', 'uc007-ok'), $id);
            Assert::same($bytes, $result['bytes']);
            Assert::same($id, $result['document']['id']);
            $this->assertLastAudit($db, 'ALLOWED', 'OK');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testCreatedDocumentCannotBeDownloadedBeforeReadyAndIsAudited(): void
    {
        [$db, $invoice, $id, $root] = $this->fixture();
        try {
            // CREATED may carry a registered hash but is not yet a published
            // READY document: never return bytes based on that metadata alone.
            $db->prepare("UPDATE factura_documents SET ESTAT = 'CREATED' WHERE ID = ?")
                ->execute([$id]);
            Assert::throws(
                SifException::class,
                fn () => $this->service($db, $root)->download(
                    $this->actor($invoice['uuid_factura'], 'FULL', 'uc078-not-ready'),
                    $id
                ),
                503
            );
            $this->assertLastAudit($db, 'FAILED', 'DOCUMENT_STATUS');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testArchivedImmutableDocumentRetainsAuthorizedAccess(): void
    {
        [$db, $invoice, $id, $root, $bytes] = $this->fixture();
        try {
            $db->prepare("UPDATE factura_documents SET ESTAT = 'ARCHIVED' WHERE ID = ?")
                ->execute([$id]);
            $result = $this->service($db, $root)->download(
                $this->actor($invoice['uuid_factura'], 'FULL', 'uc078-archived'),
                $id
            );
            Assert::same('ARCHIVED', $result['document']['status']);
            Assert::same($bytes, $result['bytes']);
            $this->assertLastAudit($db, 'ALLOWED', 'OK');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testAuditRecordsRoleThatActuallyGrantedFullScope(): void
    {
        [$db, $invoice, $id, $root] = $this->fixture();
        try {
            $actor = $this->actor($invoice['uuid_factura'], 'FULL', 'uc007-role');
            $actor['roles'] = ['SUPORT', 'FACTURACIO'];
            $actor['invoice_scope_role'] = 'FACTURACIO';

            $this->service($db, $root)->download($actor, $id);

            $row = $db->query(
                'SELECT ACTOR_ROLE FROM fiscal_document_access ORDER BY ID DESC LIMIT 1'
            )->fetch(\PDO::FETCH_ASSOC);

            Assert::same('FACTURACIO', $row['ACTOR_ROLE']);
        } finally {
            $this->cleanup($root);
        }
    }

    public function testMinimalScopeIsDeniedAndAudited(): void
    {
        [$db, $invoice, $id, $root] = $this->fixture();
        try {
            Assert::throws(
                SifException::class,
                fn () => $this->service($db, $root)->download($this->actor($invoice['uuid_factura'], 'MINIMAL', 'uc007-denied'), $id),
                403
            );
            $this->assertLastAudit($db, 'DENIED', 'INVOICE_SCOPE');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testHashMismatchFailsClosedAndIsAudited(): void
    {
        [$db, $invoice, $id, $root] = $this->fixture();
        try {
            file_put_contents($root . '/invoice.pdf', '%PDF tampered');
            Assert::throws(
                SifException::class,
                fn () => $this->service($db, $root)->download($this->actor($invoice['uuid_factura'], 'FULL', 'uc007-hash'), $id),
                409
            );
            $this->assertLastAudit($db, 'FAILED', 'HASH_MISMATCH');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testMissingBytesFailClosedAndAreAudited(): void
    {
        [$db, $invoice, $id, $root] = $this->fixture();
        try {
            unlink($root . '/invoice.pdf');
            Assert::throws(
                SifException::class,
                fn () => $this->service($db, $root)->download($this->actor($invoice['uuid_factura'], 'FULL', 'uc007-missing'), $id),
                503
            );
            $this->assertLastAudit($db, 'FAILED', 'STORAGE_UNAVAILABLE');
        } finally {
            $this->cleanup($root);
        }
    }

    public function testPathOutsidePrivateRootIsRejectedAndAudited(): void
    {
        [$db, $invoice, $id, $root, $bytes] = $this->fixture();
        $outside = sys_get_temp_dir() . '/uc007-outside-' . bin2hex(random_bytes(8));
        mkdir($outside, 0700, true);
        file_put_contents($outside . '/outside.pdf', $bytes);

        try {
            $db->prepare('UPDATE factura_documents SET PATH_FITXER = ? WHERE ID = ?')
                ->execute([$outside . '/outside.pdf', $id]);

            Assert::throws(
                SifException::class,
                fn () => $this->service($db, $root)->download(
                    $this->actor($invoice['uuid_factura'], 'FULL', 'uc007-path'),
                    $id
                ),
                403
            );
            $this->assertLastAudit($db, 'FAILED', 'PATH_OUTSIDE_STORAGE');
        } finally {
            $this->cleanup($root);
            $this->cleanup($outside);
        }
    }

    private function fixture(): array
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC007|DOC|' . bin2hex(random_bytes(4)),
        ]));
        $root = sys_get_temp_dir() . '/uc007-' . bin2hex(random_bytes(8));
        mkdir($root, 0700, true);
        $bytes = '%PDF-1.4 immutable UC007';
        file_put_contents($root . '/invoice.pdf', $bytes);
        (new DocumentRepository())->registerDocument(
            $db, $invoice['uuid_factura'], 'PDF', 'invoice.pdf', $bytes, 'READY'
        );
        $id = (int) $db->query('SELECT ID FROM factura_documents ORDER BY ID DESC LIMIT 1')->fetchColumn();
        return [$db, $invoice, $id, $root, $bytes];
    }

    private function service(\PDO $db, string $root): InvoiceDocumentAccessService
    {
        return new InvoiceDocumentAccessService(
            $db,
            new DocumentAccessRepository(),
            new InvoiceReadRepository(),
            new ResolvedDocumentAuthorizationPolicy(),
            new PrivateDocumentStore($root),
            new FiscalDocumentAccessRepository(new UuidGenerator())
        );
    }

    private function actor(string $uuid, string $projection, string $requestId): array
    {
        return [
            'actor_id' => 'operator-uc007',
            'roles' => ['FACTURACIO'],
            'source_channel' => 'INTRANET',
            'request_id' => $requestId,
            'invoice_scope' => ['invoices' => [$uuid => $projection]],
        ];
    }

    private function assertLastAudit(\PDO $db, string $result, string $reason): void
    {
        $row = $db->query('SELECT RESULT, REASON_CODE FROM fiscal_document_access ORDER BY ID DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        Assert::same($result, $row['RESULT']);
        Assert::same($reason, $row['REASON_CODE']);
    }

    private function cleanup(string $root): void
    {
        foreach (glob($root . '/*') ?: [] as $file) {
            if (is_file($file)) unlink($file);
        }
        if (is_dir($root)) rmdir($root);
    }
}
