<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class StudentEconomicInternalApiContractTest
{
    public function testSignedReadOnlyEndpointAndIntranetAdapterExposeExpectedContract(): void
    {
        $root = dirname(__DIR__, 3);
        $api = file_get_contents($root . '/sif/public/api/students/economics.php');
        $client = file_get_contents($root . '/codi-drive/intranet-actual/SifInternalApiClient.php');
        $proxy = file_get_contents($root . '/codi-drive/intranet-actual/ajax/alumnes/sifSituacioEconomica.php');
        $config = file_get_contents($root . '/sif/config/sif.php');

        if ($api === false || $client === false || $proxy === false || $config === false) {
            Assert::fail('Could not read student economic internal API contract files');
        }

        Assert::stringContainsString("REQUEST_METHOD", $api);
        Assert::stringContainsString("InternalApiAuthenticator", $api);
        Assert::stringContainsString("student_economics_signed_path", $api);
        Assert::stringContainsString("InternalStudentEconomicScopeResolver", $api);
        Assert::stringContainsString("StudentEconomicReadService", $api);
        Assert::stringContainsString("ResolvedInvoiceVisibilityPolicy", $api);
        Assert::stringContainsString("Cache-Control: private, no-store", $api);

        Assert::stringContainsString("public function viewStudentEconomics", $client);
        Assert::stringContainsString("SIF_STUDENT_ECONOMIC_API_URL", $client);
        Assert::stringContainsString("SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH", $client);
        Assert::stringContainsString("requestTo(", $client);

        Assert::stringContainsString("SIF_STUDENT_ECONOMIC_READ_ENABLED", $proxy);
        Assert::stringContainsString("LegacyInvoiceMutationAuthorization::assertSameOrigin", $proxy);
        Assert::stringContainsString("SifAuthenticatedActor::fromUser", $proxy);
        Assert::stringContainsString("viewStudentEconomics", $proxy);

        Assert::stringContainsString("SIF_STUDENT_ECONOMIC_FULL_READ_ROLES", $config);
        Assert::stringContainsString("SIF_STUDENT_ECONOMIC_MINIMAL_READ_ROLES", $config);
        Assert::stringContainsString("SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH", $config);
    }
}
