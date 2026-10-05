<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ManualTransferIntranetAdapterTest
{
    public function testIntranetAdapterUsesLiveRolesCsrfAndServerToServerSignature(): void
    {
        $root = dirname(__DIR__, 3);

        $client = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/SifInternalApiClient.php'
        );
        $guard = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/SifPaymentSessionGuard.php'
        );
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/ajax/alumnes/registrarTransferenciaSif.php'
        );
        $token = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/ajax/alumnes/obtenirTokenPagamentSif.php'
        );
        $js = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/js/alumnes-pagaments.js'
        );

        foreach ([$client, $guard, $endpoint, $token, $js] as $source) {
            if ($source === false) {
                Assert::fail('Could not read UC-022 intranet adapter source');
            }
        }

        foreach ([
            'viewInvoice',
            'registerPayment',
            'manageEnrollmentCancellation',
            'registerManualTransfer',
            'SIF_INTERNAL_API_URL',
            'SIF_INTERNAL_MANUAL_TRANSFER_SIGNED_PATH',
        ] as $needle) {
            Assert::stringContainsString($needle, $client);
        }
        if (str_contains($client, 'SIF_INTERNAL_API_BASE_URL')) {
            Assert::fail('UC-022 must extend the current SIF client contract instead of replacing it.');
        }

        Assert::stringContainsString('SELECT ROLS FROM usuaris', $guard);
        Assert::stringContainsString('replaceRols', $guard);
        Assert::stringContainsString('hash_equals', $guard);
        Assert::stringContainsString('sif_uc022_payment_csrf', $guard);

        Assert::stringContainsString("REQUEST_METHOD", $endpoint);
        Assert::stringContainsString("'POST'", $endpoint);
        Assert::stringContainsString('HTTP_X_CSRF_TOKEN', $endpoint);
        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertSameOrigin()', $endpoint);
        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertCanEdit', $endpoint);
        Assert::stringContainsString("'/alumnes/pagaments/'", $endpoint);
        Assert::stringContainsString('SifManualTransferGateway::fromEnvironment()', $endpoint);
        Assert::stringContainsString("\$result['_http_status']", $endpoint);
        Assert::stringContainsString('external_bank_event_id', $endpoint);
        Assert::stringContainsString('Card payments must use the Redsys flow', $endpoint);

        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertSameOrigin()', $token);
        Assert::stringContainsString('LegacyInvoiceMutationAuthorization::assertCanEdit', $token);
        Assert::stringContainsString('csrf_token', $token);
        Assert::stringContainsString('Cache-Control: no-store', $token);

        Assert::stringContainsString('ID operació bancària', $js);
        Assert::stringContainsString('obtenirTokenPagamentSif.php', $js);
        Assert::stringContainsString('registrarTransferenciaSif.php', $js);
        Assert::stringContainsString('"X-CSRF-Token": tokenResponse.csrf_token', $js);
        Assert::stringContainsString('external_bank_event_id: payload.reference', $js);
        Assert::stringContainsString("response.status === 'PENDING_RETRY'", $js);
        Assert::stringContainsString("response.status === 'CONFLICT'", $js);
        Assert::stringContainsString(
            "flowVariant === 'CURS' || flowVariant === 'EMPRESA_RESPONSABLE'",
            $js
        );
        Assert::stringContainsString('&& usesUc022', $js);

        foreach ([
            "action: 'REGISTER_PAYMENT'",
            'sif-route-reallocate',
            'analitzarFitxerTPV.php',
            'mostrarModalInfoPag.php',
        ] as $needle) {
            Assert::stringContainsString($needle, $js);
        }

        Assert::stringContainsString('window.location.origin', $js);
        Assert::same(false, str_contains($js, 'https://intranet.prisma.cat/ajax/'));

        if (str_contains($endpoint, 'SifLegacyPaymentProjection')
            || str_contains($endpoint, 'ConnexioWeb')
        ) {
            Assert::fail('UC-022 intranet adapter must not project legacy state locally; SIF owns projection.');
        }

        if (str_contains($endpoint, '$_GET')) {
            Assert::fail('UC-022 secure transfer adapter must not mutate through GET.');
        }
    }
}
