<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysCourseCandidateAssetTest
{
    public function testCandidateCoursePaymentPageUsesVersionedRepositoryAsset(): void
    {
        $root = dirname(__DIR__, 3);
        $pagePath = $root . '/codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php';
        $assetPath = $root . '/codi-drive/pay-prisma-cat-canvis-verifactu/js/mostrarEfectuarPagament.js';

        Assert::same(true, is_file($assetPath));

        $page = file_get_contents($pagePath);
        $asset = file_get_contents($assetPath);
        if ($page === false || $asset === false) {
            Assert::fail('Could not read candidate course payment page or JS asset');
        }

        Assert::stringContainsString(
            'https://pay.prisma.cat/js/mostrarEfectuarPagament.js?ver=2.0',
            $page
        );
        Assert::stringContainsString("$('#frm').submit()", $asset);
        Assert::stringContainsString("$('#form_enviar_dades').click", $asset);
        Assert::stringContainsString("$('#form_cancelar_dades').click", $asset);

        foreach ([
            'REDSYS_MERCHANT_KEY',
            'SIF_REDSYS_INTERNAL_API_SECRET',
            'Ds_Signature',
            'createMerchantSignature',
        ] as $serverOnlyToken) {
            if (str_contains($asset, $serverOnlyToken)) {
                Assert::fail(
                    'Candidate browser JS must not contain server-side payment authority: '
                    . $serverOnlyToken
                );
            }
        }
    }
}
