<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc002PaymentApiBoundaryTest
{
    public function testPaymentRegistrationApiIsPostOnlyAndUsesInternalAuthentication(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/public/api/payments/register.php');

        if (!is_string($source)) {
            Assert::fail('Could not load UC-002 payment registration API');
        }

        Assert::stringContainsString("REQUEST_METHOD", $source);
        Assert::stringContainsString("!== 'POST'", $source);
        Assert::stringContainsString('InternalApiAuthenticator', $source);
        Assert::stringContainsString('InternalApiRequestRepository', $source);
        Assert::stringContainsString("'payment_signed_path'", $source);
        Assert::stringContainsString("'write_roles'", $source);
        Assert::stringContainsString('array_intersect($roles, $allowedRoles)', $source);
        Assert::stringContainsString("Payment registration role is not authorized", $source);
        Assert::stringContainsString("Cache-Control: private, no-store", $source);
        Assert::stringContainsString('InstallmentEnrollmentFundAllocationService', $source);
        Assert::stringContainsString('PaymentEnrollmentFundAllocationService', $source);
        Assert::stringContainsString('assertAttributionContract(', $source);
        Assert::stringContainsString('EnrollmentFundMovementRepository', $source);
        Assert::stringContainsString("'enrollment_allocations'", $source);
        Assert::stringContainsString("'INSTALLMENT_PAYMENT'", $source);
        Assert::stringContainsString("'enrollment_fund_allocation'", $source);
        Assert::stringContainsString('registerPaymentInTransaction', $source);
        Assert::stringContainsString('PaymentOutcomeMapper', $source);
        Assert::stringContainsString("\$result['outcome'] = \$outcomes->success(\$result)", $source);
        Assert::stringContainsString("'outcome' => \$outcomes->failure(\$exception)", $source);
        Assert::stringContainsString("'VALIDATION_REJECTED'", $source);
        Assert::stringContainsString("'ACCESS_DENIED'", $source);
        Assert::stringContainsString("'result' => 'REJECTED'", $source);
        Assert::stringContainsString("'UC002_ACCESS_DENIED'", $source);
        Assert::stringContainsString("'CLAIM_PAYMENT'", $source);
        Assert::stringContainsString("'UC002_CLAIM_ROUTE_REQUIRED'", $source);
        Assert::stringContainsString(
            'Claim payments must use the dedicated UC-024 endpoint',
            $source
        );
        Assert::stringContainsString("'UC002_MOVEMENT_ROUTE_REQUIRED'", $source);
        Assert::stringContainsString(
            'Non-charge payments must use their dedicated SIF flows',
            $source
        );
        Assert::stringContainsString("'UC002_RECONCILIATION_ROUTE_REQUIRED'", $source);
        Assert::stringContainsString(
            'TPV and Redsys payments must use the dedicated reconciliation flow',
            $source
        );
        Assert::stringContainsString("'UC002_TRANSFER_BANK_REQUIRED'", $source);
        Assert::stringContainsString(
            'Intranet transfer payments require bank metadata',
            $source
        );
        Assert::stringContainsString("'UC002_EXTERNAL_RECEIPT_REQUIRED'", $source);
        Assert::stringContainsString(
            'Intranet manual payments require a stable external reference',
            $source
        );
        Assert::stringContainsString("'UC002_COMPENSATION_ROUTE_REQUIRED'", $source);
        Assert::stringContainsString(
            'Credit compensations must use the dedicated UC-006 flow',
            $source
        );
        Assert::stringContainsString("'CREDIT_COMPENSATION'", $source);
        $compensationGuard = strpos(
            $source,
            "'UC002_COMPENSATION_ROUTE_REQUIRED'"
        );
        $movementGuard = strpos(
            $source,
            "'UC002_MOVEMENT_ROUTE_REQUIRED'"
        );
        if ($compensationGuard === false
            || $movementGuard === false
            || $compensationGuard >= $movementGuard
        ) {
            Assert::fail(
                'Dedicated UC-006 compensation handoff must precede the generic non-CHARGE guard.'
            );
        }
    }

    public function testPaymentRegistrationApiUsesSignedActorInsteadOfPayloadActor(): void
    {
        $root = dirname(__DIR__, 2);
        $source = file_get_contents($root . '/public/api/payments/register.php');

        if (!is_string($source)) {
            Assert::fail('Could not load UC-002 payment registration API');
        }

        Assert::stringContainsString("\$result['actor_id'] = (string) (\$actor['actor_id'] ?? '')", $source);
        Assert::stringContainsString("\$result['request_id'] = (string) (\$actor['request_id'] ?? '')", $source);
        Assert::same(false, str_contains($source, "\$payload['actor_id']"));
    }

    public function testPaymentRegistrationConfigurationIsFailClosedByDefault(): void
    {
        $root = dirname(__DIR__, 2);
        $config = file_get_contents($root . '/config/sif.php');

        if (!is_string($config)) {
            Assert::fail('Could not load SIF payment configuration');
        }

        Assert::stringContainsString('SIF_INTERNAL_PAYMENT_SIGNED_PATH', $config);
        Assert::stringContainsString('SIF_PAYMENT_WRITE_ROLES', $config);
        Assert::stringContainsString("getenv('SIF_PAYMENT_WRITE_ROLES') ?: ''", $config);
    }
}
