<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RectificationIntranetPreflightContractTest
{
    public function testUc005IntranetPreflightIsReadOnlyAndCoversBothUiBoundaries(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/preflight-uc005-rectification.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-005 intranet preflight');
        }

        foreach ([
            "PHP_SAPI !== 'cli'",
            "['test', 'preproduction']",
            'SIF_UC005_RECTIFICATION_UI_ENABLED',
            'SIF_UC074_CLASSIFICATION_UI_ENABLED',
            'SIF_UC074_CLASSIFICATION_UI_ROLES',
            'SIF_UC074_CLASSIFICATION_WRITE_ROLES',
            'uc074_ui_roles_configured',
            'SIF_INTERNAL_API_URL',
            'SIF_RECTIFICATION_API_URL',
            'SIF_UC074_CLASSIFICATION_API_URL',
            'SIF_INTERNAL_API_KEY_ID',
            'SIF_INTERNAL_API_SECRET',
            'SIF_INTERNAL_RECTIFICATION_SIGNED_PATH',
            'SIF_INTERNAL_UC074_SIGNED_PATH',
            'alumnes-factura.php',
            'js/alumnes-factura.js',
            'SifInternalApiClient.php',
            'SifRectificationAccess.php',
            'SifAuthenticatedActor.php',
            'SifRectificationInput.php',
            'sifRectificarFactura.php',
            'sifClassificarCorreccioFiscal.php',
            "'read_only' => true",
        ] as $required) {
            Assert::stringContainsString($required, $source);
        }

        $rolesStart = strpos($source, '$classificationUiRoles');
        $rolesEnd = strpos($source, '$checks = [', $rolesStart === false ? 0 : $rolesStart);
        $rolesBlock = $rolesStart === false || $rolesEnd === false
            ? ''
            : substr($source, $rolesStart, $rolesEnd - $rolesStart);
        if ($rolesBlock === '' || str_contains($rolesBlock, 'SIF_RECTIFICATION_WRITE_ROLES')) {
            Assert::fail('UC-074 intranet preflight must not inherit UC-005 rectification roles');
        }

        foreach ([
            'INSERT INTO ',
            'UPDATE ',
            'DELETE FROM ',
            'file_put_contents(',
            'curl_exec(',
        ] as $mutation) {
            if (str_contains($source, $mutation)) {
                Assert::fail(
                    'UC-005 intranet preflight must not mutate or call the SIF: ' . $mutation
                );
            }
        }

        if (str_contains($source, "'secret' =>")
            || str_contains($source, "'password' =>")
        ) {
            Assert::fail('UC-005 intranet preflight must not expose secrets');
        }
    }
}
