<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ClaimPaymentLegacyBoundaryTest
{
    public function testRecordatoriPageDoesNotKeepStaleUndefinedHandler(): void
    {
        $root = dirname(__DIR__, 3);
        $path = $root . '/codi-drive/intranet-actual/js/facturacio-recordatori-pagament-final.js';
        $js = file_get_contents($path);

        if ($js === false) {
            Assert::fail('Unable to read recordatori JS');
        }

        Assert::same(false, str_contains($js, '#upd-baixes'));
        Assert::same(false, str_contains($js, 'confirmaReclamacio()'));
        Assert::stringContainsString('#confirma-reclamacio', $js);
        Assert::stringContainsString('confirmaRecordatori', $js);
    }

    public function testMorosityEntityMailBranchesUseLoadedCourseName(): void
    {
        $root = dirname(__DIR__, 3);
        $path = $root . '/codi-drive/intranet-actual/Intranet.php';
        $php = file_get_contents($path);

        if ($php === false) {
            Assert::fail('Unable to read Intranet.php');
        }

        $wrong = <<<'PHP'
$this->__sendMsgRespEntity_EntityClaimPayDefaulter($nom, $cognoms,
			$correu, $titol, $dataf, $idpag, $tipusInsc, $entitat);
PHP;
        $correct = <<<'PHP'
$this->__sendMsgRespEntity_EntityClaimPayDefaulter($nom, $cognoms,
			$correu, $nomCurs, $dataf, $idpag, $tipusInsc, $entitat);
PHP;

        Assert::same(0, substr_count($php, $wrong));
        Assert::same(2, substr_count($php, $correct));
    }

    public function testSortedClaimTablesKeepInscriptionIdentityForSifPaymentButton(): void
    {
        $root = dirname(__DIR__, 3);
        $path = $root . '/codi-drive/intranet-actual/Intranet.php';
        $php = file_get_contents($path);

        if ($php === false) {
            Assert::fail('Unable to read Intranet.php');
        }

        foreach ([
            '__resultsLastClaimOrderBy',
            '__resultsClaimMorosEntitatOrderBy',
            '__resultsClaimMorosAlumnesAprovatsSenseCertificatOrderBy',
            '__resultsClaimMorosAlumnesAprovatsCertificatOrderBy',
        ] as $functionName) {
            $start = strpos($php, 'public function ' . $functionName);
            Assert::same(true, $start !== false);

            $end = strpos($php, "\n\tpublic function ", $start + 20);
            $block = substr($php, $start, $end === false ? null : $end - $start);

            Assert::stringContainsString('data-id-insc=', $block);
        }
    }


    public function testLegacyClaimMutationEndpointsUseSharedSecurityGuard(): void
    {
        $root = dirname(__DIR__, 3);
        $guard = file_get_contents($root . '/codi-drive/intranet-actual/ClaimLegacyMutationGuard.php');

        if ($guard === false) {
            Assert::fail('Unable to read ClaimLegacyMutationGuard.php');
        }

        Assert::stringContainsString("REQUEST_METHOD", $guard);
        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertSameOrigin', $guard);
        Assert::stringContainsString("csrf_claim_payment", $guard);
        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertCanEdit', $guard);

        foreach ([
            'updDadesPrimeraReclamacio.php',
            'updDadesRecordatoriPagament.php',
            'updLastClaimPay.php',
            'updEntityClaimPayDefaulter.php',
            'updAlumnNoCertClaimPayDefaulter.php',
            'updAlumnCertClaimPayDefaulter.php',
        ] as $file) {
            $php = file_get_contents(
                $root . '/codi-drive/intranet-actual/ajax/facturacio/' . $file
            );

            if ($php === false) {
                Assert::fail('Unable to read ' . $file);
            }

            Assert::stringContainsString('ClaimLegacyMutationGuard::assertAllowed', $php);
            Assert::stringContainsString('ClaimLegacyMutationGuard::positiveInscriptionId', $php);
        }
    }

    public function testLegacyClaimMutationJavascriptSendsCsrfToken(): void
    {
        $root = dirname(__DIR__, 3);

        foreach ([
            'facturacio-primera-reclamacio-pagament.js',
            'facturacio-recordatori-pagament-final.js',
            'facturacio-reclamacio-final.js',
            'facturacio-control-morosos.min.js',
        ] as $file) {
            $js = file_get_contents($root . '/codi-drive/intranet-actual/js/' . $file);

            if ($js === false) {
                Assert::fail('Unable to read ' . $file);
            }

            Assert::stringContainsString('function claimCsrfToken', $js);
            Assert::stringContainsString('csrf-token-claim-payment', $js);
            Assert::stringContainsString('csrfToken', $js);
            Assert::stringContainsString('claimCsrfToken()', $js);
        }
    }

}
