<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class FiscalCorrectionIntranetProxyContractTest
{
    public function testUc074ProxyRequiresSessionPermissionOriginCsrfAndSignedClient(): void
    {
        $root = dirname(__DIR__, 3);
        $proxy = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/sifClassificarCorreccioFiscal.php'
        );
        $client = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/SifInternalApiClient.php'
        );
        $normalizer = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/SifRectificationInput.php'
        );

        foreach ([
            "REQUEST_METHOD",
            "!== 'POST'",
            'SIF_UC074_CLASSIFICATION_UI_ENABLED',
            'LegacyInvoiceReadContext::open()',
            'LegacyInvoiceMutationAuthorization::assertSameOrigin()',
            'SifRectificationAccess::resolve',
            'SifRectificationAccess::assertCsrf',
            'SifRectificationInput::normalizeCorrection',
            'SifRectificationInput::normalizeApproval',
            'approveFiscalRectification',
        ] as $required) {
            Assert::stringContainsString($required, $proxy);
        }

        foreach ([
            'SIF_UC074_CLASSIFICATION_API_URL',
            'SIF_INTERNAL_UC074_SIGNED_PATH',
            '/api/factures/classify-correction.php',
            'approveFiscalRectification',
            'requestTo(',
            "hash_hmac('sha256'",
        ] as $required) {
            Assert::stringContainsString($required, $client);
        }

        foreach ([
            'Camp d’aprovació UC-074 no permès',
            'normalizeApproval',
            "'R1', 'R2', 'R3', 'R4', 'R5'",
            "'DIFERENCIES', 'SUBSTITUCIO'",
        ] as $required) {
            Assert::stringContainsString($required, $normalizer);
        }

        foreach ([
            'UPDATE factura',
            'DELETE FROM factura',
            'aeat_fields',
            'aeat_header',
        ] as $forbidden) {
            if (stripos($proxy, $forbidden) !== false) {
                Assert::fail('UC-074 intranet proxy must not own fiscal persistence or AEAT fields: ' . $forbidden);
            }
        }
    }

    public function testPageAndJavascriptExposeApprovalHelperButNoManualUc005Selector(): void
    {
        $root = dirname(__DIR__, 3);
        $page = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/alumnes-factura.php'
        );
        $javascript = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-factura.js'
        );

        Assert::stringContainsString('SIF_UC074_CLASSIFICATION_UI_ENABLED', $page);
        Assert::stringContainsString('window.sifUc074ClassificationConfig', $page);
        Assert::stringContainsString('uc074ApproveFiscalRectification', $javascript);
        Assert::stringContainsString('sifClassificarCorreccioFiscal.php', $javascript);
        Assert::stringContainsString('approve_rectification', $javascript);
        Assert::stringContainsString('approval:', $javascript);

        if (str_contains($javascript, '<select')
            || str_contains($javascript, 'name="invoice_type"')
        ) {
            Assert::fail(
                'The UC-005 invoice panel must not grow an inline manual R1-R5 selector'
            );
        }
    }
}
