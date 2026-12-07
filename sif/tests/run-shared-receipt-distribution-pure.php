<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Tests\Unit\SharedReceiptDistributionCoordinatorTest;
use Prisma\Sif\Tests\Unit\EconomicPaymentDistributionPlannerTest;
use Prisma\Sif\Tests\Unit\SharedInvoiceNetCoverageProjectorTest;
use Prisma\Sif\Tests\Unit\SharedReceiptFundPersistenceServiceTest;
use Prisma\Sif\Tests\Unit\GroupLegacyFullInvoiceGuardTest;
use Prisma\Sif\Tests\Unit\SharedCommercialInvoiceCoverageRepositoryTest;
use Prisma\Sif\Tests\Unit\GroupCoveredReceiptRouteGateTest;
use Prisma\Sif\Tests\Unit\SharedSifReceiptRoutePreparationServiceTest;
use Prisma\Sif\Tests\Unit\SharedReceiptCommercialParticipantPolicyTest;
use Prisma\Sif\Tests\Unit\SharedInstallmentFiscalLineBuilderTest;
use Prisma\Sif\Tests\Unit\SharedInstallmentFiscalLinkPolicyTest;
use Prisma\Sif\Tests\Unit\SharedInstallmentNetSharePlannerTest;
use Prisma\Sif\Tests\Unit\SharedEnrollmentOrderedMixedReceiptTest;
use Prisma\Sif\Tests\Unit\SharedReceiptLegacyLedgerPolicyTest;
use Prisma\Sif\Tests\Unit\SharedReceiptCheckoutPayerResolverTest;
use Prisma\Sif\Tests\Unit\SharedCheckoutFiscalRecipientPreflightGuardTest;
use Prisma\Sif\Tests\Unit\SharedAtomicIntentConfirmationGateTest;
use Prisma\Sif\Tests\Unit\SharedReceiptFirstSettlementIntentGateTest;
use Prisma\Sif\Tests\Unit\PackSharedProjectedBalanceGuardTest;

$passed = 0;
$failed = 0;
foreach ([new EconomicPaymentDistributionPlannerTest(), new SharedReceiptDistributionCoordinatorTest(), new SharedInvoiceNetCoverageProjectorTest(), new SharedReceiptFundPersistenceServiceTest(), new GroupLegacyFullInvoiceGuardTest(), new SharedCommercialInvoiceCoverageRepositoryTest(), new GroupCoveredReceiptRouteGateTest(), new SharedSifReceiptRoutePreparationServiceTest(), new SharedReceiptCommercialParticipantPolicyTest(), new SharedInstallmentFiscalLineBuilderTest(), new SharedInstallmentFiscalLinkPolicyTest(), new SharedInstallmentNetSharePlannerTest(), new SharedEnrollmentOrderedMixedReceiptTest(), new SharedReceiptLegacyLedgerPolicyTest(), new SharedReceiptCheckoutPayerResolverTest(), new SharedCheckoutFiscalRecipientPreflightGuardTest(), new SharedAtomicIntentConfirmationGateTest(), new SharedReceiptFirstSettlementIntentGateTest(), new PackSharedProjectedBalanceGuardTest()] as $test) {
    foreach ((new ReflectionClass($test))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        try {
            $method->invoke($test);
            echo '[PASS] ' . $method->getName() . PHP_EOL;
            ++$passed;
        } catch (Throwable $e) {
            echo '[FAIL] ' . $method->getName() . ': ' . $e->getMessage() . PHP_EOL;
            ++$failed;
        }
    }
}
echo "Shared receipt distribution: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
