<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentDocumentHttpEndpointTest
{
    public function testEndpointRequiresSignedUc004ActorAndExactCurrentPdfRepresentation(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/before-payment-document.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-004 document HTTP endpoint');
        }

        foreach ([
            'InternalApiAuthenticator',
            'InternalApiRequestRepository',
            'InternalInvoiceBeforePaymentScopeResolver',
            'invoice_before_payment_document_signed_path',
            'InvoiceReadRepository',
            'InvoiceBeforePaymentDocumentProjectionService',
            'InvoiceDocumentAccessService',
            'ResolvedDocumentAuthorizationPolicy',
            'PrivateDocumentStore',
            'FiscalDocumentAccessRepository',
            'EMESA_ABANS_COBRAMENT',
            "action === 'status'",
            "action === 'download'",
            "['invoice_scope'] = [",
            "'invoices' => [",
            "=> 'FULL'",
            "invoice_scope_role'] = 'UC004_WRITE'",
            "TIPUS'] ?? '')) !== 'PDF'",
            'hash_equals(',
            'X-SIF-Invoice-UUID',
            'X-SIF-Document-Type: PDF',
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        Assert::stringContainsString("strtoupper((string) (\$_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'", $source);
        Assert::stringContainsString("file_get_contents('php://input')", $source);
        Assert::stringContainsString('authenticate(', $source);

        if (str_contains($source, 'JsonResponse::fromInput()')) {
            Assert::fail('Signed UC-004 document endpoint must authenticate the exact raw request body.');
        }

        if (str_contains($source, 'InternalInvoiceQueryScopeResolver')) {
            Assert::fail('UC-004 document endpoint must not inherit generic invoice-query roles.');
        }

        if (str_contains($source, "payload['actor_id']")
            || str_contains($source, "payload['roles']")
        ) {
            Assert::fail('UC-004 document endpoint must derive actor and roles from signed headers.');
        }

        if (str_contains($source, 'descarregaFactura.php')
            || str_contains($source, 'eliminarArxiu.php')
        ) {
            Assert::fail('UC-004 document endpoint must not fall back to legacy temporary PDF handling.');
        }
    }

    public function testDocumentIdAndActorPayloadHaveNoCoerciveCasts(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/before-payment-document.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-004 document endpoint');
        }

        foreach ([
            'is_int($rawDocumentId)',
            'FILTER_VALIDATE_INT',
            "is_string(\$payload['action'] ?? null)",
            "is_string(\$payload['uuid_factura'] ?? null)",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }
        if (str_contains($source, "(int) (\$payload['document_id'] ?? 0)")) {
            Assert::fail('Document ID must never use a permissive integer cast');
        }
    }

    public function testSignedDocumentPathHasExplicitConfigMapping(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/config/sif.php');
        if ($source === false) {
            Assert::fail('Could not read SIF config');
        }
        Assert::stringContainsString(
            "'invoice_before_payment_document_signed_path' => getenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH')",
            $source
        );
        Assert::stringContainsString(
            "'/api/factures/before-payment-document.php'",
            $source
        );
    }

    public function testStatusAndDownloadDelegateCurrentRepresentationRulesToProjectionService(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/before-payment-document.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-004 document HTTP endpoint');
        }

        Assert::stringContainsString(
            '(new InvoiceBeforePaymentDocumentProjectionService())->project(',
            $source
        );
        Assert::stringContainsString(
            '(new InvoiceBeforePaymentDocumentProjectionService())->assertCurrentDownload(',
            $source
        );
        // Regression: when no document_job exists, validating jobs alone allows
        // an obsolete PDF. Download must also use the ordered document metadata.
        Assert::stringContainsString(
            "assertCurrentDownload(\n            " . '$invoiceRepository->findDocumentMetadata($db, $uuidFactura)',
            $source
        );
    }
}
