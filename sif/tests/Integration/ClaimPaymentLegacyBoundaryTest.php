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

    public function testCanonicalFinalClaimUsesEconomicOnlyWriter(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/facturacio/updLastClaimPay.php'
        );
        $php = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );

        if ($endpoint === false || $php === false) {
            Assert::fail('Unable to read final claim boundary');
        }

        Assert::stringContainsString(
            'SIF_DEBT_CLAIM_LIFECYCLE_ENABLED',
            $endpoint
        );
        Assert::stringContainsString(
            'updateSendMsg_FinalClaimEconomicOnly',
            $endpoint
        );

        $start = strpos(
            $php,
            'public function updateSendMsg_FinalClaimEconomicOnly'
        );
        Assert::same(true, $start !== false);

        $end = strpos($php, "\n\tpublic function ", $start + 20);
        $block = substr(
            $php,
            $start,
            $end === false ? null : $end - $start
        );

        Assert::stringContainsString(
            'updCampReclamatDefaulter',
            $block
        );
        Assert::stringContainsString(
            '__sendMsgAlumn_FinalClaimEconomicOnly',
            $block
        );
        Assert::stringContainsString(
            '__sendMsgRespGrup_LastClaimPay',
            $block
        );
        Assert::same(
            false,
            str_contains(
                $block,
                'updateSendMsg_AlumnCertClaimPayDefaulter'
            )
        );
        Assert::same(
            false,
            str_contains($block, '__donarBaixaMoodle')
        );
        Assert::same(
            false,
            str_contains($block, 'updCampInscripcioBaixaMorosBD')
        );
        Assert::same(
            false,
            str_contains($block, 'updateSendMsg_LastClaimPay_approve')
        );
        Assert::same(
            false,
            str_contains($block, 'updateSendMsg_LastClaimPay_noApprove')
        );
    }

    public function testCanonicalFinalClaimTemplateDoesNotAssertAcademicAction(): void
    {
        $root = dirname(__DIR__, 3);
        $template = file_get_contents(
            $root . '/codi-drive/intranet-actual/Template.php'
        );

        if ($template === false) {
            Assert::fail('Unable to read Template.php');
        }

        $start = strpos(
            $template,
            'public function getTemplate_FinalClaimEconomicOnly'
        );
        Assert::same(true, $start !== false);

        $end = strpos(
            $template,
            "\n\tpublic function ",
            $start + 20
        );
        $block = substr(
            $template,
            $start,
            $end === false ? null : $end - $start
        );

        Assert::stringContainsString(
            'Aquest missatge és una reclamació de pagament',
            $block
        );
        Assert::same(
            false,
            str_contains($block, 'hem hagut de donar-t')
        );
        Assert::same(
            false,
            str_contains($block, 'hem hagut de suspendre')
        );
        Assert::same(
            false,
            str_contains($block, 'et tornarem a donar d’alta')
        );
    }

    public function testFinalClaimTutorMailDoesNotOverrideRecipientWithDebugAddress(): void
    {
        $root = dirname(__DIR__, 3);
        $php = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );

        if ($php === false) {
            Assert::fail('Unable to read Intranet.php');
        }

        Assert::same(
            false,
            str_contains($php, '$correuTo = "merimari051094@gmail.com";')
        );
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


    public function testLegacyClaimPagesLoadDurableMutationHelper(): void
    {
        $root = dirname(__DIR__, 3);

        foreach ([
            'facturacio-primera-reclamacio-pagament.php',
            'facturacio-recordatori-pagament-final.php',
            'facturacio-reclamacio-final.php',
            'facturacio-control-morosos.php',
        ] as $file) {
            $php = file_get_contents(
                $root . '/codi-drive/intranet-actual/' . $file
            );

            if ($php === false) {
                Assert::fail('Unable to read ' . $file);
            }

            Assert::stringContainsString(
                '/js/claim-legacy-mutation.js',
                $php
            );
        }
    }

    public function testLegacyClaimJavascriptSendsDurableRequestId(): void
    {
        $root = dirname(__DIR__, 3);

        $expectations = [
            'facturacio-primera-reclamacio-pagament.js' => 'FIRST',
            'facturacio-recordatori-pagament-final.js' => 'COURSE_END',
            'facturacio-reclamacio-final.js' => 'FINAL',
            'facturacio-control-morosos.min.js' => 'DEFAULTER',
        ];

        foreach ($expectations as $file => $stage) {
            $js = file_get_contents(
                $root . '/codi-drive/intranet-actual/js/' . $file
            );

            if ($js === false) {
                Assert::fail('Unable to read ' . $file);
            }

            Assert::stringContainsString('requestId', $js);
            Assert::stringContainsString(
                'claimMutationRequestId(',
                $js
            );
            Assert::stringContainsString($stage, $js);
        }

        $helper = file_get_contents(
            $root . '/codi-drive/intranet-actual/js/claim-legacy-mutation.js'
        );
        if ($helper === false) {
            Assert::fail('Unable to read claim legacy mutation helper');
        }

        Assert::stringContainsString('randomUuidV4', $helper);
        Assert::stringContainsString('claimMutationReset', $helper);
        Assert::stringContainsString('csrf-token-claim-payment', $helper);
    }

    public function testLegacyClaimMutationEndpointsUseDurableSifExecutor(): void
    {
        $root = dirname(__DIR__, 3);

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

            Assert::stringContainsString(
                'ClaimLegacyMutationExecutor::execute',
                $php
            );
            Assert::stringContainsString(
                "\$_POST['requestId']",
                $php
            );
        }

        $executor = file_get_contents(
            $root . '/codi-drive/intranet-actual/ClaimLegacyMutationExecutor.php'
        );
        if ($executor === false) {
            Assert::fail('Unable to read ClaimLegacyMutationExecutor.php');
        }

        Assert::stringContainsString(
            'SIF_DEBT_CLAIM_LIFECYCLE_ENABLED',
            $executor
        );
        Assert::stringContainsString(
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
            $executor
        );
        Assert::stringContainsString(
            'OUTBOX_GATED_LEGACY_SMTP',
            $executor
        );
        Assert::stringContainsString(
            'claimDelivery',
            $executor
        );
        Assert::stringContainsString(
            'completeDelivery',
            $executor
        );
    }

}
