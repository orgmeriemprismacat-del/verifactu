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
            'InvoiceDocumentAccessService',
            'ResolvedDocumentAuthorizationPolicy',
            'PrivateDocumentStore',
            'FiscalDocumentAccessRepository',
            'EMESA_ABANS_COBRAMENT',
            "action === 'status'",
            "action === 'download'",
            'FACTURA_DOCUMENT_ID',
            "'COMPLETED'",
            'current completed UC-004 PDF representation',
            "['invoices' => [",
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

    public function testStatusDoesNotExposeStalePdfWhenLatestJobIsNotCompleted(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/before-payment-document.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-004 document HTTP endpoint');
        }

        Assert::stringContainsString("if (\$jobStatus === 'COMPLETED' && \$jobDocumentId > 0)", $source);
        Assert::stringContainsString("in_array(\$jobDocumentStatus, ['CREATED', 'READY', 'ARCHIVED'], true)", $source);
        Assert::stringContainsString("\$documentStatus = 'ERROR'", $source);
        Assert::stringContainsString("\$downloadAvailable = true", $source);
        Assert::stringContainsString("\$downloadAvailable = false", $source);
    }
}
