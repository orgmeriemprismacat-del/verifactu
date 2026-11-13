<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

/** A preflight flag must not turn UC069 into an unsigned fiscal writer. */
final class Uc069DevHttpBoundaryTest
{
    public function testGatePrecedesRuntimeAndAllExistingFiscalProtectionsRemain(): void
    {
        $path = dirname(__DIR__, 2) . '/public/api/factures/before-payment.php';
        $source = file_get_contents($path);
        if (!is_string($source)) {
            Assert::fail('Missing UC069 HTTP gateway');
        }
        $gate = strpos($source, 'Uc069DevHttpGate::permits(');
        $autoload = strpos($source, "require dirname(__DIR__, 3) . '/src/autoload.php'");
        $auth = strpos($source, "))->authenticate(");
        $cmd = strpos($source, 'InvoiceBeforePaymentCommandService(');
        if ($gate === false || $autoload === false || $auth === false || $cmd === false
            || !($gate < $autoload && $autoload < $auth && $auth < $cmd)) {
            Assert::fail('DEV preflight cannot bypass authenticated fiscal command');
        }
        Assert::stringContainsString("SIF_UC069_DEV_HTTP_RELEASE_ENABLED", $source);
        Assert::stringContainsString("UC069_SIF_HTTP_RELEASE_PENDING", $source);
        Assert::stringContainsString("InternalInvoiceBeforePaymentScopeResolver", $source);
        Assert::stringContainsString("InvoiceBeforePaymentHttpInputValidator::normalize", $source);
        Assert::stringContainsString('$commands->preview(', $source);
        Assert::stringContainsString('$commands->confirm(', $source);
        Assert::stringContainsString("'confirmed_fiscal_snapshot'", file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/InvoiceBeforePaymentHttpInputValidator.php'
        ));
        Assert::stringContainsString('InvoiceBeforePaymentFiscalConsentGate::assertCanIssue', file_get_contents(
            dirname(__DIR__, 2) . '/src/Service/InvoiceBeforePaymentService.php'
        ));
    }
}
