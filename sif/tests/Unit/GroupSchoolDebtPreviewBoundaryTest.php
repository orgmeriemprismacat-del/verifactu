<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

/**
 * Static boundary checks only: these do not replace signed HTTP, role,
 * MySQL or cross-domain integration tests.
 */
final class GroupSchoolDebtPreviewBoundaryTest
{
    public function testInternalEndpointUsesSignedFinanceOnlyPreview(): void
    {
        $path = dirname(__DIR__, 2) . '/public/api/groups/school-debt-preview.php';
        $code = file_get_contents($path);
        Assert::same(true, is_string($code));
        foreach ([
            'InternalApiAuthenticator',
            '->authenticate(',
            'SIF_GROUP_SCHOOL_DEBT_PREVIEW_ENABLED',
            "in_array('PAYMENT_CHANNEL'",
            "(\$payload['action'] ?? null) !== 'preview'",
            "array_diff(array_keys(\$payload), ['action', 'uuid_operation', 'idpag'])",
            'GroupSchoolDebtReadService',
        ] as $needle) {
            Assert::same(true, str_contains($code, $needle));
        }
        foreach ([
            'GroupSchoolPayerTakeoverCommitService',
            'WithdrawnDebtPaymentLinkService',
            'registerPayment(',
            'issueInvoice(',
        ] as $forbidden) {
            Assert::same(false, str_contains($code, $forbidden));
        }
    }

    public function testIntranetBridgeKeepsPaymentActionsUnavailable(): void
    {
        $root = dirname(__DIR__, 3);
        $admin = file_get_contents($root . '/intranet/SifPaymentLinkAdminService.php');
        $client = file_get_contents($root . '/intranet/SifInternalApiClient.php');
        Assert::same(true, is_string($admin));
        Assert::same(true, is_string($client));
        foreach ([
            'function previewGroupSchoolDebt(',
            'SIF_GROUP_SCHOOL_DEBT_PREVIEW_ENABLED',
            "'READ_ONLY_FISCAL_REVIEW_REQUIRED'",
            "(\$result['can_commit_takeover'] ?? null) !== false",
            "(\$result['can_start_redsys'] ?? null) !== false",
            "(\$result['can_issue_invoice'] ?? null) !== false",
            "(\$result['can_issue_payment_link'] ?? null) !== false",
        ] as $needle) {
            Assert::same(true, str_contains($admin, $needle));
        }
        Assert::same(true, str_contains($client,
            "SIF_INTERNAL_GROUP_SCHOOL_DEBT_PREVIEW_SIGNED_PATH"
        ));
        Assert::same(true, str_contains($client,
            "'action' => 'preview'"
        ));
    }
}
