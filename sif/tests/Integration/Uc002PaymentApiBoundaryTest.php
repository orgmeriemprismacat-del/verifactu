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
    }

    public function testGenericPaymentApiCannotBypassUc006RefundProvenance(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/public/api/payments/register.php');
        if (!is_string($source)) {
            Assert::fail('Could not load signed payment registration API');
        }
        Assert::stringContainsString("=== 'REFUND'", $source);
        Assert::stringContainsString(
            'Generic payment registration cannot create REFUND',
            $source
        );
        Assert::stringContainsString('source-fund provenance', $source);
        // Keep this veto before the generic PaymentService constructor,
        // so a signed role cannot turn a REFUND into an untracked payment.
        $veto = strpos($source, "=== 'REFUND'");
        $issuer = strpos($source, 'new PaymentService(');
        Assert::same(true, $veto !== false && $issuer !== false && $veto < $issuer);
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
