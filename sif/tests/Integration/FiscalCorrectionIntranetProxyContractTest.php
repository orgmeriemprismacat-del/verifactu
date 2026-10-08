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
        Assert::stringContainsString('SIF_UC074_CLASSIFICATION_UI_ROLES', $page);
        Assert::stringContainsString('SIF_UC074_CLASSIFICATION_WRITE_ROLES', $page);
        Assert::stringContainsString('SifAuthenticatedActor::fromUser', $page);
        Assert::stringContainsString('array_intersect', $page);
        $uiRoleBlockStart = strpos($page, '$configuredUc074UiRoles');
        $uiRoleBlockEnd = strpos($page, 'try {', $uiRoleBlockStart === false ? 0 : $uiRoleBlockStart);
        $uiRoleBlock = $uiRoleBlockStart === false || $uiRoleBlockEnd === false
            ? ''
            : substr($page, $uiRoleBlockStart, $uiRoleBlockEnd - $uiRoleBlockStart);
        if ($uiRoleBlock === '' || str_contains($uiRoleBlock, 'SIF_RECTIFICATION_WRITE_ROLES')) {
            Assert::fail('UC-074 UI roles must not inherit UC-005 rectification roles');
        }

        Assert::stringContainsString('window.sifUc074ClassificationConfig', $page);
        Assert::stringContainsString('uc074ApproveFiscalRectification', $javascript);
        Assert::stringContainsString('sifClassificarCorreccioFiscal.php', $javascript);
        Assert::stringContainsString('approve_rectification', $javascript);
        Assert::stringContainsString('approval:', $javascript);

        Assert::stringContainsString('function uc074RenderClassificationPanel', $javascript);
        Assert::stringContainsString('uc074-invoice-type', $javascript);
        Assert::stringContainsString('R1 · error fundat en dret', $javascript);
        Assert::stringContainsString('R2 · concurs de creditors', $javascript);
        Assert::stringContainsString('R3 · crèdit incobrable', $javascript);
        Assert::stringContainsString('R4 · resta de causes', $javascript);
        if (str_contains($javascript, "['R5', 'R5 · rectificació de factura simplificada']")) {
            Assert::fail('UC-074 UI must not offer R5 while F2 functional flow is not accredited');
        }
        Assert::stringContainsString(
            'Les factures F2 estan admeses tècnicament pel SIF',
            $javascript
        );
        Assert::stringContainsString(
            'No es pot aprovar R5 des d’aquest panell',
            $javascript
        );
        Assert::stringContainsString('el sistema no el dedueix automàticament', $javascript);
        Assert::stringContainsString('uc074-mode', $javascript);
        Assert::stringContainsString('Aprovar classificació RECTIFICATION', $javascript);
        Assert::stringContainsString("iva_regim || '').toUpperCase() === 'EXEMPT'", $javascript);
        Assert::stringContainsString('perfil simple exempt suportat', $javascript);
        Assert::stringContainsString('desglossament explícit', $javascript);
        Assert::stringContainsString('derivar a subsanació', $javascript);
        Assert::stringContainsString('estat_aeat_divergent', $javascript);
        Assert::stringContainsString('NO_VERIFACTU', $javascript);
        Assert::stringContainsString('tractament històric corresponent', $javascript);
        Assert::stringContainsString('invoice.is_rectificative === true', $javascript);
        Assert::stringContainsString(
            'política fiscal específica per rectificar una rectificativa',
            $javascript
        );
        Assert::stringContainsString('Cal reconciliar-los abans de classificar', $javascript);
        Assert::stringContainsString("estat_aeat || '').toUpperCase() === 'REJECTED'", $javascript);
        Assert::stringContainsString('uc074NormalizeExactDecimal', $javascript);
        Assert::stringContainsString('uc074-billing-fields', $javascript);
        Assert::stringContainsString('uc074-billing-name', $javascript);
        Assert::stringContainsString('uc074-billing-nif', $javascript);
        Assert::stringContainsString('uc074-billing-address', $javascript);
        Assert::stringContainsString('uc074-billing-cp', $javascript);
        Assert::stringContainsString('uc074-billing-city', $javascript);
        Assert::stringContainsString('uc074-billing-province', $javascript);
        Assert::stringContainsString('uc074-billing-country', $javascript);
        Assert::stringContainsString('uc074-billing-email', $javascript);
        Assert::stringContainsString("mode === 'SUBSTITUCIO'", $javascript);
        Assert::stringContainsString('correction.billing = billingCorrection', $javascript);
        Assert::stringContainsString('nom/raó social i el NIF/CIF', $javascript);
        if (str_contains($javascript, 'Number(amount).toFixed(2)')) {
            Assert::fail('UC-074 UI must not round fiscal amounts through JavaScript float');
        }

        $uc005Start = strpos($javascript, 'function uc005RenderRectificationPanel');
        $uc005End = strpos($javascript, 'function uc005BindRectificationPanel');
        $uc005Panel = $uc005Start === false || $uc005End === false
            ? ''
            : substr($javascript, $uc005Start, $uc005End - $uc005Start);
        if ($uc005Panel === '' || str_contains($uc005Panel, '<select')) {
            Assert::fail(
                'UC-074 may expose an approval form, but UC-005 must remain selector-free'
            );
        }
    }
}
