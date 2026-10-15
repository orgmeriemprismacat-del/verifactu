<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class DebtClaimInternalApiContractTest
{
    public function testInternalApiIsSignedServerSideAndRoleGated(): void
    {
        $root = dirname(__DIR__, 3);
        $api = file_get_contents(
            $root . '/sif/public/api/debt-claims/manage.php'
        );
        $config = file_get_contents($root . '/sif/config/sif.php');

        if ($api === false || $config === false) {
            Assert::fail('Unable to read debt claim API contract');
        }

        Assert::stringContainsString('InternalApiAuthenticator', $api);
        Assert::stringContainsString('InternalApiRequestRepository', $api);
        Assert::stringContainsString('DebtClaimLifecycleService', $api);
        Assert::stringContainsString(
            "['enabled']",
            $api
        );
        Assert::stringContainsString(
            'Debt claim lifecycle is disabled',
            $api
        );
        Assert::stringContainsString('prepare_notice', $api);
        Assert::stringContainsString('complete_notice', $api);
        Assert::stringContainsString('claim_delivery', $api);
        Assert::stringContainsString('complete_delivery', $api);
        Assert::stringContainsString('view_open', $api);
        Assert::stringContainsString('NotificationOutboxRepository', $api);
        Assert::stringContainsString(
            'NotificationOutboxDeliveryService',
            $api
        );
        Assert::stringContainsString('debt_claim_signed_path', $config);
        Assert::stringContainsString('SIF_DEBT_CLAIM_MANAGE_ROLES', $config);
        Assert::stringContainsString('SIF_DEBT_CLAIM_POLICY_VERSION', $config);
        Assert::stringContainsString(
            'SIF_DEBT_CLAIM_DEFAULTER_REPEAT_DAYS',
            $config
        );
        Assert::stringContainsString(
            'SIF_DEBT_CLAIM_LIFECYCLE_ENABLED',
            $config
        );
    }

    public function testIntranetBridgeUsesAuthenticatedServerActor(): void
    {
        $root = dirname(__DIR__, 3);
        $lifecycle = file_get_contents(
            $root . '/codi-drive/intranet-actual/ClaimLegacyMutationLifecycle.php'
        );
        $client = file_get_contents(
            $root . '/codi-drive/intranet-actual/SifInternalDebtClaimClient.php'
        );

        if ($lifecycle === false || $client === false) {
            Assert::fail('Unable to read debt claim intranet bridge');
        }

        Assert::stringContainsString(
            'SifAuthenticatedActor::fromUser',
            $lifecycle
        );
        Assert::stringContainsString(
            'SIF_INTERNAL_DEBT_CLAIM_URL',
            $client
        );
        Assert::stringContainsString(
            '/api/debt-claims/manage.php',
            $client
        );
        Assert::stringContainsString(
            'UC012|LEGACY|',
            $lifecycle
        );
        Assert::stringContainsString('claimDelivery', $lifecycle);
        Assert::stringContainsString('completeDelivery', $lifecycle);
    }
}


