<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentHttpEndpointTest
{
    public function testEndpointUsesSignedInternalActorAndAuthoritativeCommandService(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/public/api/factures/before-payment.php'
        );

        if ($source === false) {
            Assert::fail('Could not read invoice-before-payment HTTP endpoint');
        }

        Assert::stringContainsString('InternalApiAuthenticator', $source);
        Assert::stringContainsString('InternalApiRequestRepository', $source);
        Assert::stringContainsString('InternalInvoiceBeforePaymentScopeResolver', $source);
        Assert::stringContainsString('invoice_before_payment_signed_path', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacy($config)', $source);
        Assert::stringContainsString('ConnectionFactory::makeLegacyIntranet($config)', $source);
        Assert::stringContainsString('InvoiceBeforePaymentCommandService', $source);
        Assert::stringContainsString('InvoiceBeforePaymentAeatInputPolicy', $source);
        Assert::stringContainsString("['PROD', 'PRODUCTION', 'PREPROD', 'PREPRODUCTION']", $source);
        Assert::stringContainsString('aeat_tax_code', $source);
        Assert::stringContainsString('aeat_regime_key', $source);
        Assert::stringContainsString('aeat_exemption_reason', $source);
        Assert::stringContainsString('$commands->preview(', $source);
        Assert::stringContainsString('$commands->confirm(', $source);
        Assert::stringContainsString("(string) \$actor['actor_id']", $source);
        Assert::stringContainsString('new InvoiceBeforePaymentCoverageRepository()', $source);
        Assert::stringContainsString('InvoiceBeforePaymentDocumentQueueService', $source);
        Assert::stringContainsString('DocumentJobRepository', $source);
        Assert::stringContainsString('uc004_enqueue_on_issue', $source);
        Assert::stringContainsString('uc004_generator_version', $source);
        Assert::stringContainsString('uc004_renderer_factory_class', $source);
        Assert::stringContainsString('FiscalDocumentRendererFactoryInterface', $source);
        Assert::stringContainsString('is_subclass_of', $source);
        Assert::stringContainsString("['aeat_fields', 'aeat_header']", $source);
        Assert::stringContainsString(
            'Invoice-before-payment AEAT fields are server-owned',
            $source
        );

        if (str_contains($source, "payload['created_by']")) {
            Assert::fail('HTTP endpoint must not trust created_by from the request payload.');
        }

        if (str_contains($source, 'JsonResponse::fromInput()')) {
            Assert::fail('Signed endpoint must authenticate the exact raw request body.');
        }

        if (
            str_contains($source, 'use Prisma\\Sif\\Service\\PaymentService;')
            || str_contains($source, 'new PaymentService(')
            || str_contains($source, 'registerPayment(')
        ) {
            Assert::fail('UC-004 HTTP endpoint must not register an initial payment.');
        }
    }
}
